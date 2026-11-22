<?php
/**
 * certificados.php — emissão e conferência de certificados.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * ---------------------------------------------------------------------------
 * UM CERTIFICADO POR SESSÃO, para três públicos:
 *   participante — quem teve presença na sessão (inscrito, não inscrito ou EaD
 *                  validado). Carga horária = duração da sessão;
 *   palestrante  — cadastrado pelo organizador na sessão;
 *   voluntário   — idem, com a carga horária informada.
 *
 * REGRAS
 *   - só depois que a sessão termina, e só de sessão e evento ativos;
 *   - certificado exige presença registrada (RN09);
 *   - código de verificação único, aleatório, de 16 caracteres (80 bits): não
 *     dá para adivinhar nem montar um código válido (RN10);
 *   - emitir de novo não duplica: reaproveita a linha e mantém o código
 *     (atualiza nome e carga, se mudaram);
 *   - se a presença for desfeita ou o colaborador removido, o certificado deixa
 *     de valer — a conferência sempre olha a origem, então isso vale na hora,
 *     mesmo antes de uma nova emissão.
 *
 * A conferência (validar_certificado) é PÚBLICA: quem recebe o certificado
 * (uma empresa, outra faculdade) confere pelo código, sem login.
 * ---------------------------------------------------------------------------
 */

const CERT_TAMANHO_CODIGO = 16;
const CERT_CARGA_MAXIMA   = 24 * 60;   // minutos

/** Joins e condição que dizem se um certificado (alias c) continua valendo. */
const CERT_JOIN_ORIGEM = 'LEFT JOIN presencas p ON p.id = c.presenca_id
                          LEFT JOIN colaboradores k ON k.id = c.colaborador_id';
const CERT_VALIDO = "(c.ativo = 1 AND (
                        (c.presenca_id IS NOT NULL AND p.estado = 'presente')
                     OR (c.colaborador_id IS NOT NULL AND k.ativo = 1)))";

/* -------------------------------------------------------------------------
 * Auxiliares
 * ---------------------------------------------------------------------- */

function cert_gerar_codigo(): string
{
    $codigo = '';
    $ultimo = strlen(PRES_ALFABETO) - 1;
    for ($i = 0; $i < CERT_TAMANHO_CODIGO; $i++) {
        $codigo .= PRES_ALFABETO[random_int(0, $ultimo)];
    }

    return $codigo;
}

/** "ABCD2345EFGH6789" vira "ABCD-2345-EFGH-6789". */
function cert_formatar_codigo(string $codigo): string
{
    return implode('-', str_split($codigo, 4));
}

/** Duração da sessão em minutos. */
function cert_duracao_min(array $sessao): int
{
    $inicio = pres_momento($sessao['data'], $sessao['hora_inicio']);
    $fim    = pres_momento($sessao['data'], $sessao['hora_fim']);

    return max(1, (int) (($fim->getTimestamp() - $inicio->getTimestamp()) / 60));
}

/** "1,5" ou "1.5" horas viram 90 minutos. */
function cert_ler_carga(array $dados): int
{
    $texto = str_replace(',', '.', trim(valor_escalar($dados, 'carga_horas', 'Carga horária')));
    if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $texto)) {
        json_erro('Carga horária inválida. Informe em horas, por exemplo 2 ou 1,5.');
    }
    $minutos = (int) round(((float) $texto) * 60);
    if ($minutos < 1 || $minutos > CERT_CARGA_MAXIMA) {
        json_erro('A carga horária vai de alguns minutos até 24 horas.');
    }

    return $minutos;
}

/** Objeto de certificado usado em todas as respostas. */
function cert_montar(array $l, bool $valido): array
{
    return [
        'id'                => (int) $l['id'],
        'codigo'            => cert_formatar_codigo($l['codigo']),
        'tipo'              => $l['tipo'],
        'nome'              => $l['nome'],
        'modalidade'        => $l['modalidade'],
        'carga_horaria_min' => (int) $l['carga_horaria_min'],
        'emitido_em'        => $l['emitido_em'],
        'valido'            => $valido,
        'sessao'            => [
            'id'          => (int) $l['sessao_id'],
            'titulo'      => $l['sessao_titulo'],
            'data'        => $l['sessao_data'],
            'hora_inicio' => substr($l['sessao_hora_inicio'], 0, 5),
            'hora_fim'    => substr($l['sessao_hora_fim'], 0, 5),
        ],
        'evento'            => ['nome' => $l['evento_nome']],
        'local'             => ['nome' => $l['local_nome']],
    ];
}

const CERT_SELECT = "SELECT c.*, " . CERT_VALIDO . " AS valido,
                            s.titulo AS sessao_titulo, s.data AS sessao_data,
                            s.hora_inicio AS sessao_hora_inicio, s.hora_fim AS sessao_hora_fim,
                            e.nome AS evento_nome, l.nome AS local_nome
                     FROM certificados c
                     JOIN sessoes s ON s.id = c.sessao_id
                     JOIN eventos e ON e.id = s.evento_id
                     JOIN locais  l ON l.id = s.local_id
                     " . CERT_JOIN_ORIGEM;

/**
 * Cria o certificado (código novo) ou reativa/atualiza o existente, mantendo o
 * código. Devolve 'novo', 'atualizado' ou 'igual'.
 *
 * @param array      $dados tipo, sessao_id, presenca_id|colaborador_id, usuario_id, nome, modalidade, carga
 * @param array|null $atual certificado já existente desta origem
 */
function cert_garantir(PDO $pdo, array $dados, ?array $atual, int $emissor): string
{
    if ($atual) {
        $igual = (int) $atual['ativo'] === 1
            && $atual['nome'] === $dados['nome']
            && (int) $atual['carga_horaria_min'] === $dados['carga']
            && $atual['modalidade'] === $dados['modalidade'];
        if ($igual) {
            return 'igual';
        }
        $pdo->prepare(
            'UPDATE certificados
             SET nome = ?, carga_horaria_min = ?, modalidade = ?, usuario_id = ?, ativo = 1,
                 emitido_em = CURRENT_TIMESTAMP, emitido_por = ?
             WHERE id = ?'
        )->execute([$dados['nome'], $dados['carga'], $dados['modalidade'], $dados['usuario_id'], $emissor, (int) $atual['id']]);

        return 'atualizado';
    }

    $inserir = $pdo->prepare(
        'INSERT INTO certificados
            (codigo, tipo, sessao_id, presenca_id, colaborador_id, usuario_id, nome, modalidade, carga_horaria_min, emitido_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    // Colisão de código é praticamente impossível (80 bits), mas a UNIQUE é a
    // garantia: se acontecer, tenta outro código.
    for ($tentativa = 1; ; $tentativa++) {
        try {
            $inserir->execute([
                cert_gerar_codigo(), $dados['tipo'], $dados['sessao_id'],
                $dados['presenca_id'] ?? null, $dados['colaborador_id'] ?? null,
                $dados['usuario_id'], $dados['nome'], $dados['modalidade'], $dados['carga'], $emissor,
            ]);

            return 'novo';
        } catch (PDOException $erro) {
            $duplicado = (int) ($erro->errorInfo[1] ?? 0) === 1062
                && strpos((string) $erro->getMessage(), 'uq_certificado_codigo') !== false;
            if (!$duplicado || $tentativa >= 3) {
                throw $erro;
            }
        }
    }
}

/**
 * Emite os certificados de uma sessão já terminada, numa transação com a sessão
 * travada (ninguém registra ou desfaz presença no meio da emissão).
 */
function cert_emitir_da_sessao(PDO $pdo, int $sessao_id, int $emissor): array
{
    $sessao = inscr_travar_sessao($pdo, $sessao_id);
    if ($sessao['estado'] !== 'ativa') {
        throw new ErroNegocio('A sessão "' . $sessao['titulo'] . '" foi cancelada; não emite certificados.', 409);
    }
    $evento = repo_buscar('eventos', (int) $sessao['evento_id']);
    if (!$evento || $evento['estado'] !== 'ativo') {
        throw new ErroNegocio('O evento desta sessão foi cancelado; não emite certificados.', 409);
    }
    $fim = pres_momento($sessao['data'], $sessao['hora_fim']);
    if ($fim > new DateTime('now')) {
        throw new ErroNegocio(sprintf(
            'A sessão "%s" ainda não terminou (termina em %s às %s). Os certificados são emitidos depois do fim.',
            $sessao['titulo'],
            formatar_br($sessao['data']),
            $fim->format('H:i')
        ), 409);
    }

    $duracao = cert_duracao_min($sessao);
    $contagem = ['novo' => 0, 'atualizado' => 0, 'igual' => 0, 'revogado' => 0];
    $revogar = $pdo->prepare('UPDATE certificados SET ativo = 0 WHERE id = ?');

    // Participantes: uma linha por presença (em qualquer estado).
    $consulta = $pdo->prepare(
        'SELECT p.id, p.usuario_id, p.nome, p.origem, p.estado,
                c.id AS cert_id, c.nome AS cert_nome, c.ativo AS cert_ativo,
                c.carga_horaria_min AS cert_carga, c.modalidade AS cert_modalidade
         FROM presencas p
         LEFT JOIN certificados c ON c.presenca_id = p.id
         WHERE p.sessao_id = ?
         ORDER BY p.id
         FOR UPDATE'
    );
    $consulta->execute([$sessao_id]);
    foreach ($consulta->fetchAll() as $l) {
        $atual = $l['cert_id'] === null ? null : [
            'id' => $l['cert_id'], 'nome' => $l['cert_nome'], 'ativo' => $l['cert_ativo'],
            'carga_horaria_min' => $l['cert_carga'], 'modalidade' => $l['cert_modalidade'],
        ];
        if ($l['estado'] !== 'presente') {
            if ($atual && (int) $atual['ativo'] === 1) {
                $revogar->execute([(int) $atual['id']]);
                $contagem['revogado']++;
            }
            continue;
        }
        $resultado = cert_garantir($pdo, [
            'tipo'        => 'participante',
            'sessao_id'   => $sessao_id,
            'presenca_id' => (int) $l['id'],
            'usuario_id'  => $l['usuario_id'] === null ? null : (int) $l['usuario_id'],
            'nome'        => $l['nome'],
            'modalidade'  => $l['origem'] === 'ead' ? 'ead' : 'presencial',
            'carga'       => $duracao,
        ], $atual, $emissor);
        $contagem[$resultado]++;
    }

    // Palestrantes e voluntários.
    $consulta = $pdo->prepare(
        'SELECT k.id, k.usuario_id, k.nome, k.funcao, k.carga_horaria_min, k.ativo,
                c.id AS cert_id, c.nome AS cert_nome, c.ativo AS cert_ativo,
                c.carga_horaria_min AS cert_carga, c.modalidade AS cert_modalidade
         FROM colaboradores k
         LEFT JOIN certificados c ON c.colaborador_id = k.id
         WHERE k.sessao_id = ?
         ORDER BY k.id
         FOR UPDATE'
    );
    $consulta->execute([$sessao_id]);
    foreach ($consulta->fetchAll() as $l) {
        $atual = $l['cert_id'] === null ? null : [
            'id' => $l['cert_id'], 'nome' => $l['cert_nome'], 'ativo' => $l['cert_ativo'],
            'carga_horaria_min' => $l['cert_carga'], 'modalidade' => $l['cert_modalidade'],
        ];
        if ((int) $l['ativo'] !== 1) {
            if ($atual && (int) $atual['ativo'] === 1) {
                $revogar->execute([(int) $atual['id']]);
                $contagem['revogado']++;
            }
            continue;
        }
        $resultado = cert_garantir($pdo, [
            'tipo'           => $l['funcao'],
            'sessao_id'      => $sessao_id,
            'colaborador_id' => (int) $l['id'],
            'usuario_id'     => $l['usuario_id'] === null ? null : (int) $l['usuario_id'],
            'nome'           => $l['nome'],
            'modalidade'     => null,
            'carga'          => (int) $l['carga_horaria_min'],
        ], $atual, $emissor);
        $contagem[$resultado]++;
    }

    return [
        'sessao_id'   => $sessao_id,
        'titulo'      => $sessao['titulo'],
        'novos'       => $contagem['novo'],
        'atualizados' => $contagem['atualizado'],
        'revogados'   => $contagem['revogado'],
        'validos'     => $contagem['novo'] + $contagem['atualizado'] + $contagem['igual'],
    ];
}

/* =========================================================================
 * ORGANIZADOR
 * ====================================================================== */

/**
 * GET listar_certificados?evento_id=N — para cada sessão do evento: se já
 * terminou, quantos presentes, palestrantes/voluntários e certificados.
 */
function acao_listar_certificados(): void
{
    $evento_id = ler_inteiro_positivo($_GET, 'evento_id', 'Evento');
    $evento = obter_evento_ou_falhar($evento_id);

    $consulta = db()->prepare(
        "SELECT s.*, l.nome AS local_nome,
                (SELECT COUNT(*) FROM presencas p WHERE p.sessao_id = s.id AND p.estado = 'presente') AS presentes
         FROM sessoes s
         JOIN locais l ON l.id = s.local_id
         WHERE s.evento_id = ? AND s.estado = 'ativa'
         ORDER BY s.data, s.hora_inicio, s.id"
    );
    $consulta->execute([$evento_id]);
    $sessoes = $consulta->fetchAll();

    $colaboradores = [];
    $certificados  = [];
    if ($sessoes) {
        $ids = array_map(fn(array $s): int => (int) $s['id'], $sessoes);
        $marcas = implode(', ', array_fill(0, count($ids), '?'));

        $consulta = db()->prepare(
            "SELECT k.*, u.usuario FROM colaboradores k LEFT JOIN usuarios u ON u.id = k.usuario_id
             WHERE k.ativo = 1 AND k.sessao_id IN ($marcas) ORDER BY k.funcao, k.nome, k.id"
        );
        $consulta->execute($ids);
        foreach ($consulta->fetchAll() as $k) {
            $colaboradores[(int) $k['sessao_id']][] = [
                'id'                => (int) $k['id'],
                'nome'              => $k['nome'],
                'funcao'            => $k['funcao'],
                'usuario'           => $k['usuario'],
                'documento'         => $k['documento'],
                'carga_horaria_min' => (int) $k['carga_horaria_min'],
            ];
        }

        $consulta = db()->prepare(CERT_SELECT . " WHERE c.sessao_id IN ($marcas) ORDER BY c.tipo, c.nome, c.id");
        $consulta->execute($ids);
        foreach ($consulta->fetchAll() as $c) {
            $certificados[(int) $c['sessao_id']][] = cert_montar($c, (int) $c['valido'] === 1);
        }
    }

    $agora = new DateTime('now');
    json_ok([
        'evento'  => ['id' => (int) $evento['id'], 'nome' => $evento['nome'], 'estado' => $evento['estado']],
        'sessoes' => array_map(function (array $s) use ($colaboradores, $certificados, $agora): array {
            $id = (int) $s['id'];
            $certs = $certificados[$id] ?? [];
            return [
                'sessao' => [
                    'id'          => $id,
                    'titulo'      => $s['titulo'],
                    'data'        => $s['data'],
                    'hora_inicio' => substr($s['hora_inicio'], 0, 5),
                    'hora_fim'    => substr($s['hora_fim'], 0, 5),
                    'local'       => ['nome' => $s['local_nome']],
                ],
                'terminou'      => pres_momento($s['data'], $s['hora_fim']) <= $agora,
                'duracao_min'   => cert_duracao_min($s),
                'presentes'     => (int) $s['presentes'],
                'colaboradores' => $colaboradores[$id] ?? [],
                'certificados'  => $certs,
                'validos'       => count(array_filter($certs, fn(array $c): bool => $c['valido'])),
            ];
        }, $sessoes),
    ]);
}

/**
 * POST adicionar_colaborador { sessao_id, funcao, usuario? | nome + documento?, carga_horas? }
 * Carga horária padrão: a duração da sessão.
 */
function acao_adicionar_colaborador(array $corpo): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
    $funcao = valor_escalar($corpo, 'funcao', 'Função');
    if (!in_array($funcao, ['palestrante', 'voluntario'], true)) {
        json_erro('Função inválida. Use palestrante ou voluntário.');
    }

    $sessao = obter_sessao_ou_falhar($sessao_id);
    if ($sessao['estado'] !== 'ativa') {
        json_erro('Esta sessão foi cancelada.', 409);
    }
    $carga = informado($corpo, 'carga_horas') ? cert_ler_carga($corpo) : cert_duracao_min($sessao);

    $usuario_id = null;
    $documento = null;
    $login = informado($corpo, 'usuario') ? strtolower(trim(valor_escalar($corpo, 'usuario', 'Usuário'))) : '';
    if ($login !== '') {
        $consulta = db()->prepare("SELECT id, nome FROM usuarios WHERE usuario = ? AND ativo = 1 AND papel <> 'admin'");
        $consulta->execute([$login]);
        $usuario = $consulta->fetch();
        if (!$usuario) {
            json_erro('Usuário "' . $login . '" não encontrado. Para quem não tem conta, informe o nome.', 404);
        }
        $usuario_id = (int) $usuario['id'];
        $nome = $usuario['nome'];
    } else {
        $nome = ler_texto($corpo, 'nome', 'Nome completo', 3, LIMITE_TITULO);
        $documento = ler_texto_opcional($corpo, 'documento', 'RA ou e-mail', LIMITE_DOCUMENTO);
    }

    // A mesma pessoa não entra duas vezes na mesma função da sessão.
    $consulta = db()->prepare(
        'SELECT 1 FROM colaboradores
         WHERE sessao_id = ? AND funcao = ? AND ativo = 1
           AND ((? IS NOT NULL AND usuario_id = ?) OR (? IS NULL AND LOWER(nome) = LOWER(?)))'
    );
    $consulta->execute([$sessao_id, $funcao, $usuario_id, $usuario_id, $usuario_id, $nome]);
    if ($consulta->fetchColumn()) {
        json_erro($nome . ' já está cadastrado(a) como ' . ($funcao === 'palestrante' ? 'palestrante' : 'voluntário(a)') . ' nesta sessão.', 409);
    }

    $pdo = db();
    $pdo->prepare(
        'INSERT INTO colaboradores (sessao_id, usuario_id, nome, documento, funcao, carga_horaria_min) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$sessao_id, $usuario_id, $nome, $documento, $funcao, $carga]);

    json_ok(['id' => (int) $pdo->lastInsertId(), 'nome' => $nome, 'funcao' => $funcao, 'carga_horaria_min' => $carga]);
}

/** POST remover_colaborador { colaborador_id } — o certificado dele deixa de valer. */
function acao_remover_colaborador(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'colaborador_id', 'Colaborador');

    $resultado = transacao(function (PDO $pdo) use ($id): array {
        $consulta = $pdo->prepare('SELECT id, nome, ativo FROM colaboradores WHERE id = ? FOR UPDATE');
        $consulta->execute([$id]);
        $colaborador = $consulta->fetch();
        if (!$colaborador || (int) $colaborador['ativo'] !== 1) {
            throw new ErroNegocio('Palestrante/voluntário não encontrado.', 404);
        }
        $pdo->prepare('UPDATE colaboradores SET ativo = 0 WHERE id = ?')->execute([$id]);
        $pdo->prepare('UPDATE certificados SET ativo = 0 WHERE colaborador_id = ?')->execute([$id]);

        return ['colaborador_id' => $id, 'nome' => $colaborador['nome']];
    });

    json_ok($resultado);
}

/**
 * POST emitir_certificados { sessao_id } ou { evento_id }
 * Com evento_id, emite para todas as sessões ativas que já terminaram (uma
 * transação por sessão) e informa as que ainda não terminaram.
 */
function acao_emitir_certificados(array $corpo, array $organizador): void
{
    if (informado($corpo, 'sessao_id')) {
        $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
        obter_sessao_ou_falhar($sessao_id);
        $resultado = transacao(fn(PDO $pdo): array => cert_emitir_da_sessao($pdo, $sessao_id, $organizador['id']));
        json_ok(['sessoes' => [$resultado], 'ignoradas' => 0]);
    }

    $evento_id = ler_inteiro_positivo($corpo, 'evento_id', 'Evento');
    $evento = obter_evento_ou_falhar($evento_id);
    if ($evento['estado'] !== 'ativo') {
        json_erro('Este evento foi cancelado; não emite certificados.', 409);
    }

    $agora = new DateTime('now');
    $sessoes = repo_ordenar(repo_filtrar('sessoes', fn(array $s): bool =>
        (int) $s['evento_id'] === $evento_id && $s['estado'] === 'ativa'), ['id']);
    $terminadas = array_filter($sessoes, fn(array $s): bool => pres_momento($s['data'], $s['hora_fim']) <= $agora);

    if (!$terminadas) {
        json_erro('Nenhuma sessão deste evento terminou ainda. Os certificados são emitidos depois do fim de cada sessão.', 409);
    }

    $resultados = [];
    foreach ($terminadas as $s) {
        $resultados[] = transacao(fn(PDO $pdo): array => cert_emitir_da_sessao($pdo, (int) $s['id'], $organizador['id']));
    }

    json_ok(['sessoes' => $resultados, 'ignoradas' => count($sessoes) - count($terminadas)]);
}

/* =========================================================================
 * PARTICIPANTE
 * ====================================================================== */

/** GET meus_certificados — os certificados válidos do participante logado. */
function acao_meus_certificados(array $usuario): void
{
    $consulta = db()->prepare(CERT_SELECT . ' WHERE c.usuario_id = ? AND ' . CERT_VALIDO . ' ORDER BY s.data DESC, s.hora_inicio DESC, c.id');
    $consulta->execute([$usuario['id']]);

    json_ok(array_map(fn(array $c): array => cert_montar($c, true), $consulta->fetchAll()));
}

/* =========================================================================
 * PÚBLICO — conferência pelo código
 * ====================================================================== */

/** GET validar_certificado?codigo=XXXX-XXXX-XXXX-XXXX */
function acao_validar_certificado(): void
{
    $codigo = pres_normalizar_codigo(ler_filtro('codigo', 'Código', 40));
    if (strlen($codigo) !== CERT_TAMANHO_CODIGO) {
        json_erro('O código de verificação tem 16 caracteres (ex.: ABCD-EFGH-JKLM-NPQR).');
    }

    $consulta = db()->prepare(CERT_SELECT . ' WHERE c.codigo = ?');
    $consulta->execute([$codigo]);
    $linha = $consulta->fetch();

    if (!$linha) {
        usleep(200000);   // freia quem tenta varrer códigos
        json_erro('Nenhum certificado com este código. Confira se foi digitado corretamente.', 404);
    }

    json_ok(cert_montar($linha, (int) $linha['valido'] === 1));
}
