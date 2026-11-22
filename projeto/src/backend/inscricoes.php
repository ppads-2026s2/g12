<?php
/**
 * inscricoes.php — inscrição, cancelamento, fila de espera e gestão pelo organizador.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * ---------------------------------------------------------------------------
 * COMO AS REGRAS SÃO PROTEGIDAS
 *
 * Cada operação roda numa transação (transacao(), config.php) e começa
 * travando a linha da SESSÃO com SELECT ... FOR UPDATE. Duas requisições para a
 * mesma sessão são atendidas uma de cada vez — é isso que impede dois
 * participantes de pegarem a última vaga ao mesmo tempo.
 *
 * Ordem dos locks (sempre a mesma, para não haver deadlock):
 *     sessão  ->  usuário  ->  linhas de inscricoes
 * A inscrição também trava a linha do USUÁRIO, para um mesmo participante não
 * conseguir, com duas abas, entrar em duas sessões de horários sobrepostos.
 *
 * Travas no próprio banco (migrations/003), que valem mesmo se o PHP falhar:
 *   - UNIQUE (sessao_id, usuario_id): nunca duas inscrições do mesmo par;
 *   - chaves estrangeiras: sem inscrição de usuário ou sessão que não existe.
 *
 * Invariante mantida a cada operação: se há fila de espera, não há vaga livre.
 * Quem libera uma vaga (cancelamento, remoção, aumento de vagas) chama
 * inscr_promover_fila() na mesma transação.
 * ---------------------------------------------------------------------------
 */

/** Ordem da fila: quem entrou primeiro; o id desempata. */
const INSCR_ORDEM_FILA = 'entrou_em, id';

/* -------------------------------------------------------------------------
 * Auxiliares
 * ---------------------------------------------------------------------- */

function inscr_hora(string $valor): string
{
    return substr($valor, 0, 5);   // o TIME do MySQL volta como HH:MM:SS
}

function inscr_data_br(string $data): string
{
    return implode('/', array_reverse(explode('-', $data)));
}

/** A sessão já começou (ou terminou)? Inscrição e cancelamento só valem antes. */
function inscr_sessao_ja_comecou(array $sessao): bool
{
    $inicio = DateTime::createFromFormat('Y-m-d H:i', $sessao['data'] . ' ' . inscr_hora($sessao['hora_inicio']));

    return $inicio !== false && $inicio <= new DateTime('now');
}

/** Trava a linha da sessão até o fim da transação. Lança 404 se não existir. */
function inscr_travar_sessao(PDO $pdo, int $sessao_id): array
{
    $consulta = $pdo->prepare('SELECT * FROM sessoes WHERE id = ? FOR UPDATE');
    $consulta->execute([$sessao_id]);
    $sessao = $consulta->fetch();

    if (!$sessao) {
        throw new ErroNegocio('Sessão não encontrada.', 404);
    }

    return $sessao;
}

/** Trava a linha do usuário (serializa as inscrições de uma mesma pessoa). */
function inscr_travar_usuario(PDO $pdo, int $usuario_id): void
{
    $consulta = $pdo->prepare('SELECT id, ativo FROM usuarios WHERE id = ? FOR UPDATE');
    $consulta->execute([$usuario_id]);
    $usuario = $consulta->fetch();

    if (!$usuario) {
        throw new ErroNegocio('Usuário não encontrado.', 404);
    }
    // Conta desativada no meio da requisição (o admin pode desativar a qualquer hora).
    if ((int) $usuario['ativo'] !== 1) {
        throw new ErroNegocio('Sua conta está desativada.', 403);
    }
}

/** Quantas vagas da sessão estão ocupadas. Leitura com lock: vê o dado mais recente. */
function inscr_contar_confirmadas(PDO $pdo, int $sessao_id): int
{
    $consulta = $pdo->prepare(
        "SELECT id FROM inscricoes WHERE sessao_id = ? AND estado = 'confirmada' FOR UPDATE"
    );
    $consulta->execute([$sessao_id]);

    return count($consulta->fetchAll());
}

/** Posição (1, 2, ...) de uma inscrição na fila de espera da sessão. */
function inscr_posicao_na_fila(PDO $pdo, int $inscricao_id): ?int
{
    $consulta = $pdo->prepare(
        "SELECT (
             SELECT COUNT(*) FROM inscricoes f
             WHERE f.sessao_id = i.sessao_id AND f.estado = 'espera'
               AND (f.entrou_em < i.entrou_em OR (f.entrou_em = i.entrou_em AND f.id <= i.id))
         ) AS posicao
         FROM inscricoes i WHERE i.id = ? AND i.estado = 'espera'"
    );
    $consulta->execute([$inscricao_id]);
    $posicao = $consulta->fetchColumn();

    return $posicao === false ? null : (int) $posicao;
}

/**
 * Promove, na ordem da fila, tantos participantes quantas forem as vagas livres.
 * A sessão PRECISA estar travada pela transação que chama.
 *
 * @param int $vagas capacidade vigente da sessão (passe o valor novo ao editá-la)
 * @return int[] ids dos usuários promovidos
 */
function inscr_promover_fila(PDO $pdo, int $sessao_id, int $vagas): array
{
    $livres = $vagas - inscr_contar_confirmadas($pdo, $sessao_id);
    if ($livres <= 0) {
        return [];
    }

    $consulta = $pdo->prepare(
        "SELECT id, usuario_id FROM inscricoes
         WHERE sessao_id = ? AND estado = 'espera'
         ORDER BY " . INSCR_ORDEM_FILA . "
         LIMIT " . (int) $livres . " FOR UPDATE"
    );
    $consulta->execute([$sessao_id]);
    $fila = $consulta->fetchAll();

    $promover = $pdo->prepare("UPDATE inscricoes SET estado = 'confirmada' WHERE id = ?");
    foreach ($fila as $linha) {
        $promover->execute([(int) $linha['id']]);
    }

    return array_map(fn(array $l): int => (int) $l['usuario_id'], $fila);
}

/**
 * Cancela todas as inscrições ativas da sessão (confirmadas e em espera).
 * Usada quando a sessão ou o evento é cancelado. A sessão deve estar travada.
 *
 * @return int quantas inscrições foram canceladas
 */
function inscr_cancelar_todas_da_sessao(PDO $pdo, int $sessao_id): int
{
    $consulta = $pdo->prepare(
        "UPDATE inscricoes SET estado = 'cancelada'
         WHERE sessao_id = ? AND estado IN ('confirmada', 'espera')"
    );
    $consulta->execute([$sessao_id]);

    return $consulta->rowCount();
}

/** Quantas inscrições ativas a sessão tem (confirmadas + espera). */
function inscr_contar_ativas(PDO $pdo, int $sessao_id): int
{
    $consulta = $pdo->prepare(
        "SELECT COUNT(*) FROM inscricoes WHERE sessao_id = ? AND estado IN ('confirmada', 'espera')"
    );
    $consulta->execute([$sessao_id]);

    return (int) $consulta->fetchColumn();
}

/* -------------------------------------------------------------------------
 * Leituras usadas no catálogo
 * ---------------------------------------------------------------------- */

/**
 * Ocupação de todas as sessões numa consulta só: [sessao_id => [confirmadas, espera]].
 * Guardada por requisição, para o catálogo não fazer uma consulta por sessão.
 */
function inscr_ocupacao_por_sessao(): array
{
    static $mapa = null;

    if ($mapa === null) {
        $mapa = [];
        $linhas = db()->query(
            "SELECT sessao_id,
                    SUM(estado = 'confirmada') AS confirmadas,
                    SUM(estado = 'espera')     AS espera
             FROM inscricoes GROUP BY sessao_id"
        )->fetchAll();
        foreach ($linhas as $linha) {
            $mapa[(int) $linha['sessao_id']] = [
                'confirmadas' => (int) $linha['confirmadas'],
                'espera'      => (int) $linha['espera'],
            ];
        }
    }

    return $mapa;
}

/**
 * Situação do usuário em cada sessão onde tem inscrição ativa:
 * [sessao_id => ['estado' => ..., 'posicao' => int|null]].
 */
function inscr_situacao_do_usuario(int $usuario_id): array
{
    static $cache = [];   // o catálogo chama isto uma vez por sessão listada
    if (isset($cache[$usuario_id])) {
        return $cache[$usuario_id];
    }

    $consulta = db()->prepare(
        "SELECT i.sessao_id, i.estado,
                CASE WHEN i.estado = 'espera' THEN (
                    SELECT COUNT(*) FROM inscricoes f
                    WHERE f.sessao_id = i.sessao_id AND f.estado = 'espera'
                      AND (f.entrou_em < i.entrou_em OR (f.entrou_em = i.entrou_em AND f.id <= i.id))
                ) END AS posicao
         FROM inscricoes i
         WHERE i.usuario_id = ? AND i.estado IN ('confirmada', 'espera')"
    );
    $consulta->execute([$usuario_id]);

    $mapa = [];
    foreach ($consulta->fetchAll() as $linha) {
        $mapa[(int) $linha['sessao_id']] = [
            'estado'  => $linha['estado'],
            'posicao' => $linha['posicao'] === null ? null : (int) $linha['posicao'],
        ];
    }

    return $cache[$usuario_id] = $mapa;
}

/* =========================================================================
 * PARTICIPANTE
 * ====================================================================== */

/**
 * POST inscrever { sessao_id } — vaga confirmada ou, se lotada, fila de espera.
 */
function acao_inscrever(array $corpo, array $usuario): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');

    $resultado = transacao(function (PDO $pdo) use ($sessao_id, $usuario): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);
        inscr_travar_usuario($pdo, $usuario['id']);

        if ($sessao['estado'] !== 'ativa') {
            throw new ErroNegocio('Esta sessão foi cancelada e não aceita inscrições.', 409);
        }
        if (inscr_sessao_ja_comecou($sessao)) {
            throw new ErroNegocio('Esta sessão já começou; as inscrições estão encerradas.', 409);
        }

        // Inscrição já existente (a linha é única por sessão + usuário).
        $consulta = $pdo->prepare('SELECT id, estado FROM inscricoes WHERE sessao_id = ? AND usuario_id = ? FOR UPDATE');
        $consulta->execute([$sessao_id, $usuario['id']]);
        $existente = $consulta->fetch();

        if ($existente && $existente['estado'] === 'confirmada') {
            throw new ErroNegocio('Você já está inscrito nesta sessão.', 409);
        }
        if ($existente && $existente['estado'] === 'espera') {
            $posicao = inscr_posicao_na_fila($pdo, (int) $existente['id']);
            throw new ErroNegocio("Você já está na fila de espera desta sessão (posição $posicao).", 409);
        }

        // Sobreposição: o mesmo participante não pode estar em duas sessões que
        // se cruzam no tempo, nem na fila de uma e confirmado em outra. Mesma
        // condição estrita do conflito de espaço: horários encostados são aceitos.
        $consulta = $pdo->prepare(
            "SELECT s.titulo, s.hora_inicio, s.hora_fim, i.estado
             FROM inscricoes i
             JOIN sessoes s ON s.id = i.sessao_id
             WHERE i.usuario_id = ?
               AND i.estado IN ('confirmada', 'espera')
               AND s.estado = 'ativa'
               AND s.id <> ?
               AND s.data = ?
               AND ? < s.hora_fim
               AND ? > s.hora_inicio
             ORDER BY s.hora_inicio
             LIMIT 1"
        );
        $consulta->execute([
            $usuario['id'], $sessao_id, $sessao['data'],
            $sessao['hora_inicio'], $sessao['hora_fim'],
        ]);
        $choque = $consulta->fetch();
        if ($choque) {
            throw new ErroNegocio(sprintf(
                'Você já %s "%s" das %s às %s, que se sobrepõe a esta sessão. Cancele aquela inscrição ou escolha outra sessão.',
                $choque['estado'] === 'espera' ? 'está na fila de' : 'está inscrito em',
                $choque['titulo'],
                inscr_hora($choque['hora_inicio']),
                inscr_hora($choque['hora_fim'])
            ), 409);
        }

        // Capacidade. Se por qualquer motivo houver fila, ninguém fura a fila.
        $confirmadas = inscr_contar_confirmadas($pdo, $sessao_id);
        $ha_vaga = $confirmadas < (int) $sessao['vagas'];
        $estado  = $ha_vaga ? 'confirmada' : 'espera';

        if ($existente) {   // estava cancelada: reaproveita a linha, volta ao fim da fila
            $pdo->prepare('UPDATE inscricoes SET estado = ?, entrou_em = CURRENT_TIMESTAMP(6) WHERE id = ?')
                ->execute([$estado, (int) $existente['id']]);
            $inscricao_id = (int) $existente['id'];
        } else {
            $pdo->prepare('INSERT INTO inscricoes (sessao_id, usuario_id, estado) VALUES (?, ?, ?)')
                ->execute([$sessao_id, $usuario['id'], $estado]);
            $inscricao_id = (int) $pdo->lastInsertId();
        }

        return [
            'inscricao_id' => $inscricao_id,
            'sessao_id'    => $sessao_id,
            'estado'       => $estado,
            'posicao'      => $estado === 'espera' ? inscr_posicao_na_fila($pdo, $inscricao_id) : null,
        ];
    });

    json_ok($resultado);
}

/**
 * POST cancelar_inscricao { sessao_id } — o participante cancela a própria inscrição.
 * Liberando vaga confirmada, o primeiro da fila é promovido na mesma transação.
 */
function acao_cancelar_inscricao(array $corpo, array $usuario): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');

    $resultado = transacao(function (PDO $pdo) use ($sessao_id, $usuario): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);

        $consulta = $pdo->prepare(
            "SELECT id, estado FROM inscricoes
             WHERE sessao_id = ? AND usuario_id = ? AND estado IN ('confirmada', 'espera') FOR UPDATE"
        );
        $consulta->execute([$sessao_id, $usuario['id']]);
        $inscricao = $consulta->fetch();

        if (!$inscricao) {
            throw new ErroNegocio('Você não tem inscrição ativa nesta sessão.', 404);
        }
        if (inscr_sessao_ja_comecou($sessao)) {
            throw new ErroNegocio('Esta sessão já começou; não é mais possível cancelar a inscrição.', 409);
        }

        $pdo->prepare("UPDATE inscricoes SET estado = 'cancelada' WHERE id = ?")
            ->execute([(int) $inscricao['id']]);

        if ($inscricao['estado'] === 'confirmada') {
            inscr_promover_fila($pdo, $sessao_id, (int) $sessao['vagas']);
        }

        return ['sessao_id' => $sessao_id, 'estado' => 'cancelada'];
    });

    json_ok($resultado);
}

/**
 * GET minhas_inscricoes — inscrições do participante logado, com a posição na fila.
 * Por padrão só as ativas; ?incluir_canceladas=1 traz o histórico.
 */
function acao_minhas_inscricoes(array $usuario): void
{
    $estados = isset($_GET['incluir_canceladas']) && $_GET['incluir_canceladas'] === '1'
        ? "'confirmada', 'espera', 'cancelada'"
        : "'confirmada', 'espera'";

    $consulta = db()->prepare(
        "SELECT i.id AS inscricao_id, i.usuario_id, i.estado, i.entrou_em,
                CASE WHEN i.estado = 'espera' THEN (
                    SELECT COUNT(*) FROM inscricoes f
                    WHERE f.sessao_id = i.sessao_id AND f.estado = 'espera'
                      AND (f.entrou_em < i.entrou_em OR (f.entrou_em = i.entrou_em AND f.id <= i.id))
                ) END AS posicao,
                s.id AS sessao_id, s.titulo, s.data, s.hora_inicio, s.hora_fim,
                s.estado AS sessao_estado,
                e.id AS evento_id, e.nome AS evento_nome,
                l.id AS local_id, l.nome AS local_nome,
                p.estado AS presenca_estado, p.origem AS presenca_origem
         FROM inscricoes i
         JOIN sessoes s ON s.id = i.sessao_id
         JOIN eventos e ON e.id = s.evento_id
         JOIN locais  l ON l.id = s.local_id
         LEFT JOIN presencas p
                ON p.sessao_id = i.sessao_id AND p.usuario_id = i.usuario_id AND p.estado <> 'removida'
         WHERE i.usuario_id = ? AND i.estado IN ($estados)
         ORDER BY s.data, s.hora_inicio, s.id"
    );
    $consulta->execute([$usuario['id']]);

    $saida = array_map(function (array $l): array {
        $comecou = inscr_sessao_ja_comecou(['data' => $l['data'], 'hora_inicio' => $l['hora_inicio']]);

        return [
            'inscricao_id'   => (int) $l['inscricao_id'],
            'estado'         => $l['estado'],
            'posicao'        => $l['posicao'] === null ? null : (int) $l['posicao'],
            'pode_cancelar'  => in_array($l['estado'], ['confirmada', 'espera'], true) && !$comecou,
            // Sprint 4: código que o participante mostra na entrada (só inscrição
            // confirmada em sessão ativa) e a situação da presença dele.
            'codigo_checkin' => $l['estado'] === 'confirmada' && $l['sessao_estado'] === 'ativa'
                ? pres_formatar_codigo(pres_codigo_checkin($l))
                : null,
            'presenca'       => $l['presenca_estado'] === null
                ? null
                : ['estado' => $l['presenca_estado'], 'origem' => $l['presenca_origem']],
            'sessao'         => [
                'id'          => (int) $l['sessao_id'],
                'titulo'      => $l['titulo'],
                'data'        => $l['data'],
                'hora_inicio' => inscr_hora($l['hora_inicio']),
                'hora_fim'    => inscr_hora($l['hora_fim']),
                'estado'      => $l['sessao_estado'],
                'ja_comecou'  => $comecou,
            ],
            'evento'         => ['id' => (int) $l['evento_id'], 'nome' => $l['evento_nome']],
            'local'          => ['id' => (int) $l['local_id'],  'nome' => $l['local_nome']],
        ];
    }, $consulta->fetchAll());

    json_ok($saida);
}

/* =========================================================================
 * ORGANIZADOR
 * ====================================================================== */

/**
 * Monta, para uma sessão, a lista de confirmados e a fila de espera.
 *
 * @return array{sessao: array, vagas: int, confirmadas: int, vagas_livres: int, inscritos: array, fila: array}
 */
function inscr_montar_gestao_da_sessao(array $sessao): array
{
    $consulta = db()->prepare(
        "SELECT i.id AS inscricao_id, i.estado, i.entrou_em,
                u.id AS usuario_id, u.usuario, u.nome
         FROM inscricoes i
         JOIN usuarios u ON u.id = i.usuario_id
         WHERE i.sessao_id = ? AND i.estado IN ('confirmada', 'espera')
         ORDER BY i.entrou_em, i.id"
    );
    $consulta->execute([(int) $sessao['id']]);

    $inscritos = [];
    $fila      = [];
    foreach ($consulta->fetchAll() as $linha) {
        $item = [
            'inscricao_id' => (int) $linha['inscricao_id'],
            'usuario'      => [
                'id'      => (int) $linha['usuario_id'],
                'usuario' => $linha['usuario'],
                'nome'    => $linha['nome'],
            ],
            'entrou_em'    => $linha['entrou_em'],
        ];
        if ($linha['estado'] === 'confirmada') {
            $inscritos[] = $item;
        } else {
            $item['posicao'] = count($fila) + 1;
            $fila[] = $item;
        }
    }

    $vagas = (int) $sessao['vagas'];

    return [
        'sessao' => [
            'id'          => (int) $sessao['id'],
            'titulo'      => $sessao['titulo'],
            'data'        => $sessao['data'],
            'hora_inicio' => inscr_hora($sessao['hora_inicio']),
            'hora_fim'    => inscr_hora($sessao['hora_fim']),
            'estado'      => $sessao['estado'],
            'evento'      => ['id' => (int) $sessao['evento_id'], 'nome' => $sessao['evento_nome']],
            'local'       => ['id' => (int) $sessao['local_id'],  'nome' => $sessao['local_nome']],
        ],
        'vagas'        => $vagas,
        'confirmadas'  => count($inscritos),
        'vagas_livres' => max(0, $vagas - count($inscritos)),
        'inscritos'    => $inscritos,
        'fila'         => $fila,
    ];
}

/**
 * GET listar_inscricoes?sessao_id=N | ?evento_id=N — inscritos e fila de espera.
 * Sempre devolve uma lista (uma posição por sessão), para a tela tratar os dois casos igual.
 */
function acao_listar_inscricoes(): void
{
    $base = "SELECT s.*, e.nome AS evento_nome, l.nome AS local_nome
             FROM sessoes s
             JOIN eventos e ON e.id = s.evento_id
             JOIN locais  l ON l.id = s.local_id";

    if (isset($_GET['sessao_id']) && $_GET['sessao_id'] !== '') {
        $id = ler_inteiro_positivo($_GET, 'sessao_id', 'sessao_id');
        $consulta = db()->prepare("$base WHERE s.id = ?");
        $consulta->execute([$id]);
        $sessoes = $consulta->fetchAll();
        if (!$sessoes) {
            json_erro('Sessão não encontrada.', 404);
        }
    } elseif (isset($_GET['evento_id']) && $_GET['evento_id'] !== '') {
        $id = ler_inteiro_positivo($_GET, 'evento_id', 'evento_id');
        $consulta = db()->prepare("$base WHERE s.evento_id = ? ORDER BY s.data, s.hora_inicio, s.id");
        $consulta->execute([$id]);
        $sessoes = $consulta->fetchAll();
        if (!$sessoes && !repo_buscar('eventos', $id)) {
            json_erro('Evento não encontrado.', 404);
        }
    } else {
        json_erro('Informe sessao_id ou evento_id.');
    }

    json_ok(array_map('inscr_montar_gestao_da_sessao', $sessoes));
}

/**
 * POST remover_inscricao { inscricao_id } — o organizador tira um participante
 * (da vaga ou da fila). Se liberou vaga, o primeiro da fila é promovido.
 */
function acao_remover_inscricao(array $corpo): void
{
    $inscricao_id = ler_inteiro_positivo($corpo, 'inscricao_id', 'Inscrição');

    $consulta = db()->prepare('SELECT sessao_id FROM inscricoes WHERE id = ?');
    $consulta->execute([$inscricao_id]);
    $sessao_id = $consulta->fetchColumn();
    if ($sessao_id === false) {
        json_erro('Inscrição não encontrada.', 404);
    }
    $sessao_id = (int) $sessao_id;

    $resultado = transacao(function (PDO $pdo) use ($inscricao_id, $sessao_id): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);

        // Relê já com a sessão travada: outra requisição pode ter cancelado antes.
        $consulta = $pdo->prepare('SELECT id, estado FROM inscricoes WHERE id = ? FOR UPDATE');
        $consulta->execute([$inscricao_id]);
        $inscricao = $consulta->fetch();

        if (!$inscricao || !in_array($inscricao['estado'], ['confirmada', 'espera'], true)) {
            throw new ErroNegocio('Esta inscrição já estava cancelada.', 409);
        }

        $pdo->prepare("UPDATE inscricoes SET estado = 'cancelada' WHERE id = ?")->execute([$inscricao_id]);

        $promovidos = $inscricao['estado'] === 'confirmada'
            ? inscr_promover_fila($pdo, $sessao_id, (int) $sessao['vagas'])
            : [];

        return ['inscricao_id' => $inscricao_id, 'sessao_id' => $sessao_id, 'promovidos' => count($promovidos)];
    });

    json_ok($resultado);
}
