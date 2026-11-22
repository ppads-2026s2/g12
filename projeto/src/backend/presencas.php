<?php
/**
 * presencas.php — controle de presença nas sessões e participação EaD.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * ---------------------------------------------------------------------------
 * TRÊS FORMAS DE PRESENÇA (todas na tabela `presencas`, migrations/006)
 *
 *   inscrito — participante com inscrição CONFIRMADA. O organizador marca na
 *              lista da sessão ou digita o código de check-in que o participante
 *              mostra na entrada (ele vê o código em "Minhas inscrições").
 *   avulso   — quem não tinha inscrição e entrou no dia. Com conta no sistema
 *              (busca pelo login) ou sem conta (nome + RA ou e-mail). Só entra
 *              se couber no espaço, guardando o lugar dos inscritos confirmados
 *              que ainda não chegaram.
 *   ead      — aluno que assistiu pela TV Mackenzie no YouTube. Ele digita o
 *              código mostrado durante a transmissão; a presença fica PENDENTE
 *              até o organizador validar (aprovar ou recusar).
 *
 * REGRAS
 *   - uma presença por pessoa e sessão (UNIQUE no banco). Desfazer não apaga a
 *     linha: muda o estado para 'removida', e registrar de novo a reaproveita;
 *   - sessão e evento precisam estar ativos;
 *   - presença presencial só a partir do dia da sessão;
 *   - o código EaD vale do início da sessão até o prazo configurado depois do fim;
 *   - fila de espera não dá presença de inscrito (RN07): quem está na fila e
 *     aparece entra como não inscrito, se houver lugar.
 *
 * LOCKS: toda operação trava primeiro a linha da SESSÃO (mesma ordem global de
 * travas.php: sessão -> usuário -> inscrições/presenças). Duas pessoas
 * registrando presença na mesma sessão são atendidas uma de cada vez, e a
 * contagem de lugares no espaço nunca é feita sobre dados que estão mudando.
 * ---------------------------------------------------------------------------
 */

/** Sem I, O, 0 e 1 — letras e números que se confundem quando lidos em voz alta. */
const PRES_ALFABETO        = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const PRES_TAMANHO_CODIGO  = 6;
const PRES_PRAZO_EAD       = 24;    // horas depois do fim da sessão (padrão)
const PRES_PRAZO_EAD_MAX   = 168;   // uma semana
const LIMITE_DOCUMENTO     = 120;
const LIMITE_LINK          = 255;

const PRES_ROTULO_ORIGEM = [
    'inscrito' => 'inscrito',
    'avulso'   => 'não inscrito',
    'ead'      => 'EaD',
];

/* -------------------------------------------------------------------------
 * Códigos
 * ---------------------------------------------------------------------- */

/** Código aleatório (random_int usa o gerador seguro do sistema). */
function pres_gerar_codigo(): string
{
    $codigo = '';
    $ultimo = strlen(PRES_ALFABETO) - 1;
    for ($i = 0; $i < PRES_TAMANHO_CODIGO; $i++) {
        $codigo .= PRES_ALFABETO[random_int(0, $ultimo)];
    }

    return $codigo;
}

/** "K7P2QX" vira "K7P-2QX", mais fácil de ler e ditar. */
function pres_formatar_codigo(string $codigo): string
{
    return substr($codigo, 0, 3) . '-' . substr($codigo, 3);
}

/** O que foi digitado: maiúsculas, sem espaço nem hífen ("k7p 2qx" = "K7P2QX"). */
function pres_normalizar_codigo(string $texto): string
{
    return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $texto));
}

function pres_ler_codigo(array $dados, string $rotulo): string
{
    $codigo = pres_normalizar_codigo(ler_texto($dados, 'codigo', $rotulo, 1, 20));
    if (strlen($codigo) !== PRES_TAMANHO_CODIGO) {
        json_erro("O $rotulo tem " . PRES_TAMANHO_CODIGO . ' caracteres (ex.: K7P-2QX).');
    }

    return $codigo;
}

/**
 * Código de check-in de uma inscrição confirmada. Não é guardado: é calculado a
 * partir de dados que só o servidor conhece (inclusive o instante exato, em
 * microssegundos, em que a inscrição entrou), então um participante não deduz o
 * código de outro. Reinscrever-se muda entrou_em e, com ele, o código.
 *
 * @param array $inscricao inscricao_id, usuario_id, sessao_id, entrou_em
 */
function pres_codigo_checkin(array $inscricao): string
{
    $hash = hash('sha256', implode('|', [
        'g12-checkin',
        (int) $inscricao['inscricao_id'],
        (int) $inscricao['usuario_id'],
        (int) $inscricao['sessao_id'],
        (string) $inscricao['entrou_em'],
    ]), true);

    $codigo = '';
    for ($i = 0; $i < PRES_TAMANHO_CODIGO; $i++) {
        $codigo .= PRES_ALFABETO[ord($hash[$i]) % 32];   // 32 símbolos: distribuição uniforme
    }

    return $codigo;
}

/* -------------------------------------------------------------------------
 * Datas e horários
 * ---------------------------------------------------------------------- */

function pres_momento(string $data, string $hora): DateTime
{
    return DateTime::createFromFormat('!Y-m-d H:i', $data . ' ' . substr($hora, 0, 5));
}

/** "2026-10-15 14:05:33" vira "15/10/2026 às 14:05". */
function pres_quando(?string $data_hora): string
{
    if (!$data_hora) {
        return '';
    }

    return formatar_br(substr($data_hora, 0, 10)) . ' às ' . substr($data_hora, 11, 5);
}

/**
 * Janela em que o código EaD é aceito: do início da sessão até prazo_horas
 * depois do fim.
 *
 * @return array{0: DateTime, 1: DateTime}
 */
function pres_janela_ead(array $sessao, array $transmissao): array
{
    $abre  = pres_momento($sessao['data'], $sessao['hora_inicio']);
    $fecha = pres_momento($sessao['data'], $sessao['hora_fim']);
    $fecha->modify('+' . (int) $transmissao['prazo_horas'] . ' hours');

    return [$abre, $fecha];
}

/* -------------------------------------------------------------------------
 * Regras e leituras (dentro da transação, com a sessão já travada)
 * ---------------------------------------------------------------------- */

/** Sessão cancelada, ou de evento cancelado, não registra presença. */
function pres_exigir_sessao_aberta(array $sessao): void
{
    if ($sessao['estado'] !== 'ativa') {
        throw new ErroNegocio('Esta sessão foi cancelada; não registra presença.', 409);
    }
    $evento = repo_buscar('eventos', (int) $sessao['evento_id']);
    if (!$evento || $evento['estado'] !== 'ativo') {
        throw new ErroNegocio('O evento desta sessão foi cancelado; não registra presença.', 409);
    }
}

/** Presença presencial só a partir do dia da sessão. */
function pres_exigir_dia_da_sessao(array $sessao): void
{
    if (date('Y-m-d') < $sessao['data']) {
        throw new ErroNegocio(sprintf(
            'A presença só pode ser registrada a partir do dia da sessão (%s).',
            formatar_br($sessao['data'])
        ), 409);
    }
}

/** Inscrição confirmada do usuário na sessão (travada), ou null. */
function pres_inscricao_confirmada(PDO $pdo, int $sessao_id, int $usuario_id): ?array
{
    $consulta = $pdo->prepare(
        "SELECT i.id AS inscricao_id, i.usuario_id, i.sessao_id, i.entrou_em, u.nome
         FROM inscricoes i
         JOIN usuarios u ON u.id = i.usuario_id
         WHERE i.sessao_id = ? AND i.usuario_id = ? AND i.estado = 'confirmada'
         FOR UPDATE"
    );
    $consulta->execute([$sessao_id, $usuario_id]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

/** Linha de presença de quem tem conta (travada), em qualquer estado, ou null. */
function pres_buscar_do_usuario(PDO $pdo, int $sessao_id, int $usuario_id): ?array
{
    $consulta = $pdo->prepare('SELECT * FROM presencas WHERE sessao_id = ? AND usuario_id = ? FOR UPDATE');
    $consulta->execute([$sessao_id, $usuario_id]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

/** Linha de presença de quem não tem conta, pelo RA/e-mail (travada), ou null. */
function pres_buscar_do_documento(PDO $pdo, int $sessao_id, string $documento): ?array
{
    $consulta = $pdo->prepare(
        'SELECT * FROM presencas WHERE sessao_id = ? AND usuario_id IS NULL AND documento = ? FOR UPDATE'
    );
    $consulta->execute([$sessao_id, $documento]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

/**
 * Presença em dobro é recusada (RN08). Linha 'removida' ou 'recusada' pode ser
 * registrada de novo pelo organizador.
 */
function pres_recusar_se_ja_registrada(?array $existente): void
{
    if (!$existente) {
        return;
    }
    if ($existente['estado'] === 'presente') {
        throw new ErroNegocio(sprintf(
            'A presença de %s já foi registrada em %s (%s).',
            $existente['nome'],
            pres_quando($existente['registrado_em']),
            PRES_ROTULO_ORIGEM[$existente['origem']]
        ), 409);
    }
    if ($existente['estado'] === 'pendente') {
        throw new ErroNegocio(
            $existente['nome'] . ' enviou presença EaD que aguarda validação. Aprove ou recuse na seção EaD.',
            409
        );
    }
}

/**
 * Lugar no espaço para quem não estava inscrito. Os inscritos confirmados têm o
 * lugar garantido, então contam mesmo antes de chegar:
 *     presentes no local + inscritos que ainda não chegaram  <  capacidade
 * (quem assistiu por EaD não ocupa lugar).
 */
function pres_exigir_lugar_no_espaco(PDO $pdo, array $sessao): void
{
    $local = repo_buscar('locais', (int) $sessao['local_id']);
    $capacidade = (int) ($local['capacidade'] ?? 0);

    $consulta = $pdo->prepare(
        "SELECT COUNT(*) FROM presencas
         WHERE sessao_id = ? AND estado = 'presente' AND origem IN ('inscrito', 'avulso')"
    );
    $consulta->execute([(int) $sessao['id']]);
    $presentes = (int) $consulta->fetchColumn();

    $consulta = $pdo->prepare(
        "SELECT COUNT(*) FROM inscricoes i
         WHERE i.sessao_id = ? AND i.estado = 'confirmada'
           AND NOT EXISTS (
               SELECT 1 FROM presencas p
               WHERE p.sessao_id = i.sessao_id AND p.usuario_id = i.usuario_id AND p.estado = 'presente'
           )"
    );
    $consulta->execute([(int) $sessao['id']]);
    $aguardados = (int) $consulta->fetchColumn();

    if ($presentes + $aguardados >= $capacidade) {
        throw new ErroNegocio(sprintf(
            'Não há lugar no %s (capacidade %d): %d pessoa(s) presente(s) e %d inscrito(s) confirmado(s) que ainda não chegaram.',
            $local['nome'] ?? 'espaço',
            $capacidade,
            $presentes,
            $aguardados
        ), 409);
    }
}

/**
 * Grava a presença. Reaproveita a linha existente (removida ou recusada), porque
 * a UNIQUE só permite uma por pessoa e sessão.
 *
 * @param array $campos usuario_id, nome, documento, origem, estado, registrado_por, validado
 */
function pres_gravar(PDO $pdo, int $sessao_id, ?array $existente, array $campos): int
{
    $validado_em = $campos['validado'] ? date('Y-m-d H:i:s') : null;

    if ($existente) {
        $pdo->prepare(
            'UPDATE presencas
             SET nome = ?, documento = ?, origem = ?, estado = ?,
                 registrado_em = CURRENT_TIMESTAMP, registrado_por = ?, validado_em = ?
             WHERE id = ?'
        )->execute([
            $campos['nome'], $campos['documento'], $campos['origem'], $campos['estado'],
            $campos['registrado_por'], $validado_em, (int) $existente['id'],
        ]);

        return (int) $existente['id'];
    }

    $pdo->prepare(
        'INSERT INTO presencas (sessao_id, usuario_id, nome, documento, origem, estado, registrado_por, validado_em)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $sessao_id, $campos['usuario_id'], $campos['nome'], $campos['documento'],
        $campos['origem'], $campos['estado'], $campos['registrado_por'], $validado_em,
    ]);

    return (int) $pdo->lastInsertId();
}

/** Marca presente um inscrito confirmado. A sessão já está travada e conferida. */
function pres_registrar_inscrito(PDO $pdo, array $inscricao, array $organizador): array
{
    $sessao_id = (int) $inscricao['sessao_id'];
    $usuario_id = (int) $inscricao['usuario_id'];

    $existente = pres_buscar_do_usuario($pdo, $sessao_id, $usuario_id);
    pres_recusar_se_ja_registrada($existente);

    $id = pres_gravar($pdo, $sessao_id, $existente, [
        'usuario_id'     => $usuario_id,
        'nome'           => $inscricao['nome'],
        'documento'      => null,
        'origem'         => 'inscrito',
        'estado'         => 'presente',
        'registrado_por' => $organizador['id'],
        'validado'       => true,
    ]);

    return ['presenca_id' => $id, 'nome' => $inscricao['nome'], 'origem' => 'inscrito'];
}

/** Sessão com evento e espaço, para as telas. */
function pres_buscar_sessao_completa(int $sessao_id): array
{
    $consulta = db()->prepare(
        "SELECT s.*, e.nome AS evento_nome, e.estado AS evento_estado,
                l.nome AS local_nome, l.capacidade AS local_capacidade
         FROM sessoes s
         JOIN eventos e ON e.id = s.evento_id
         JOIN locais  l ON l.id = s.local_id
         WHERE s.id = ?"
    );
    $consulta->execute([$sessao_id]);
    $sessao = $consulta->fetch();

    if (!$sessao) {
        json_erro('Sessão não encontrada.', 404);
    }

    return $sessao;
}

function pres_ler_booleano(array $dados, string $campo, string $rotulo): bool
{
    $valor = $dados[$campo] ?? false;
    if (is_bool($valor)) {
        return $valor;
    }
    if (in_array($valor, [0, 1, '0', '1'], true)) {
        return (int) $valor === 1;
    }
    json_erro("O campo \"$rotulo\" precisa ser verdadeiro ou falso.");

    return false;
}

/* =========================================================================
 * ORGANIZADOR — lista de presença da sessão
 * ====================================================================== */

/**
 * GET listar_presencas?sessao_id=N — tudo o que a tela de presença precisa:
 * inscritos confirmados com a situação de cada um, não inscritos, envios EaD,
 * a transmissão (com o código, que só o organizador vê) e os totais.
 */
function acao_listar_presencas(): void
{
    $sessao_id = ler_inteiro_positivo($_GET, 'sessao_id', 'Sessão');
    $sessao = pres_buscar_sessao_completa($sessao_id);

    // Inscritos confirmados, cada um com a sua presença (se houver).
    $consulta = db()->prepare(
        "SELECT i.id AS inscricao_id, u.id AS usuario_id, u.usuario, u.nome,
                p.id AS presenca_id, p.estado AS presenca_estado, p.origem AS presenca_origem,
                p.registrado_em
         FROM inscricoes i
         JOIN usuarios u ON u.id = i.usuario_id
         LEFT JOIN presencas p
                ON p.sessao_id = i.sessao_id AND p.usuario_id = i.usuario_id AND p.estado <> 'removida'
         WHERE i.sessao_id = ? AND i.estado = 'confirmada'
         ORDER BY u.nome, u.id"
    );
    $consulta->execute([$sessao_id]);

    $inscritos = array_map(fn(array $l): array => [
        'inscricao_id' => (int) $l['inscricao_id'],
        'usuario'      => ['id' => (int) $l['usuario_id'], 'usuario' => $l['usuario'], 'nome' => $l['nome']],
        'presenca'     => $l['presenca_id'] === null ? null : [
            'id'            => (int) $l['presenca_id'],
            'estado'        => $l['presenca_estado'],
            'origem'        => $l['presenca_origem'],
            'registrado_em' => $l['registrado_em'],
        ],
    ], $consulta->fetchAll());

    // Não inscritos e envios EaD.
    $consulta = db()->prepare(
        "SELECT p.*, u.usuario
         FROM presencas p
         LEFT JOIN usuarios u ON u.id = p.usuario_id
         WHERE p.sessao_id = ? AND p.estado <> 'removida' AND p.origem IN ('avulso', 'ead')
         ORDER BY p.registrado_em, p.id"
    );
    $consulta->execute([$sessao_id]);

    $avulsos = [];
    $ead = [];
    foreach ($consulta->fetchAll() as $l) {
        $item = [
            'id'            => (int) $l['id'],
            'nome'          => $l['nome'],
            'usuario'       => $l['usuario'],      // null para quem não tem conta
            'documento'     => $l['documento'],
            'estado'        => $l['estado'],
            'registrado_em' => $l['registrado_em'],
            'validado_em'   => $l['validado_em'],
        ];
        if ($l['origem'] === 'avulso') {
            $avulsos[] = $item;
        } else {
            $ead[] = $item;
        }
    }

    // Transmissão EaD (o código só aparece aqui, para o organizador).
    $consulta = db()->prepare('SELECT * FROM transmissoes WHERE sessao_id = ? AND ativa = 1');
    $consulta->execute([$sessao_id]);
    $transmissao = $consulta->fetch() ?: null;
    if ($transmissao) {
        [$abre, $fecha] = pres_janela_ead($sessao, $transmissao);
        $transmissao = [
            'link'        => $transmissao['link'],
            'codigo'      => pres_formatar_codigo($transmissao['codigo']),
            'prazo_horas' => (int) $transmissao['prazo_horas'],
            'abre_em'     => $abre->format('Y-m-d H:i'),
            'fecha_em'    => $fecha->format('Y-m-d H:i'),
        ];
    }

    $presente = fn(array $i): bool => ($i['presenca']['estado'] ?? '') === 'presente';
    $presentes_inscritos = count(array_filter($inscritos, fn(array $i): bool =>
        $presente($i) && $i['presenca']['origem'] === 'inscrito'));
    $inscritos_presentes_qualquer = count(array_filter($inscritos, $presente));
    $avulsos_presentes = count(array_filter($avulsos, fn(array $a): bool => $a['estado'] === 'presente'));
    $ead_validados = count(array_filter($ead, fn(array $e): bool => $e['estado'] === 'presente'));
    $ead_pendentes = count(array_filter($ead, fn(array $e): bool => $e['estado'] === 'pendente'));

    $aberta = $sessao['estado'] === 'ativa' && $sessao['evento_estado'] === 'ativo';

    json_ok([
        'sessao' => [
            'id'          => (int) $sessao['id'],
            'titulo'      => $sessao['titulo'],
            'data'        => $sessao['data'],
            'hora_inicio' => substr($sessao['hora_inicio'], 0, 5),
            'hora_fim'    => substr($sessao['hora_fim'], 0, 5),
            'estado'      => $sessao['estado'],
            'vagas'       => (int) $sessao['vagas'],
            'evento'      => ['id' => (int) $sessao['evento_id'], 'nome' => $sessao['evento_nome'], 'estado' => $sessao['evento_estado']],
            'local'       => ['id' => (int) $sessao['local_id'], 'nome' => $sessao['local_nome'], 'capacidade' => (int) $sessao['local_capacidade']],
        ],
        // Presencial só a partir do dia da sessão; a tela usa isto para habilitar os botões.
        'pode_registrar' => $aberta && date('Y-m-d') >= $sessao['data'],
        'aberta'         => $aberta,
        'inscritos'      => $inscritos,
        'avulsos'        => $avulsos,
        'ead'            => $ead,
        'transmissao'    => $transmissao,
        'resumo'         => [
            'confirmados'         => count($inscritos),
            'presentes_inscritos' => $presentes_inscritos,
            'ausentes'            => count($inscritos) - $inscritos_presentes_qualquer,
            'avulsos'             => $avulsos_presentes,
            'ead_validados'       => $ead_validados,
            'ead_pendentes'       => $ead_pendentes,
            'no_local'            => $presentes_inscritos + $avulsos_presentes,
            'capacidade_local'    => (int) $sessao['local_capacidade'],
            'total_presentes'     => $presentes_inscritos + $avulsos_presentes + $ead_validados,
        ],
    ]);
}

/** POST registrar_presenca { sessao_id, usuario_id } — marca um inscrito confirmado. */
function acao_registrar_presenca(array $corpo, array $organizador): void
{
    $sessao_id  = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
    $usuario_id = ler_inteiro_positivo($corpo, 'usuario_id', 'Participante');

    $resultado = transacao(function (PDO $pdo) use ($sessao_id, $usuario_id, $organizador): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);
        pres_exigir_sessao_aberta($sessao);
        pres_exigir_dia_da_sessao($sessao);

        $inscricao = pres_inscricao_confirmada($pdo, $sessao_id, $usuario_id);
        if (!$inscricao) {
            throw new ErroNegocio(
                'Só quem tem inscrição confirmada nesta sessão entra na lista de presença. '
                . 'Para quem não está inscrito, use "Registrar não inscrito".',
                409
            );
        }

        return pres_registrar_inscrito($pdo, $inscricao, $organizador);
    });

    json_ok($resultado);
}

/**
 * POST checkin_codigo { sessao_id, codigo } — o participante mostra o código de
 * "Minhas inscrições" e o organizador digita. Só vale para inscrição confirmada
 * NESTA sessão.
 */
function acao_checkin_codigo(array $corpo, array $organizador): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
    $codigo    = pres_ler_codigo($corpo, 'código de check-in');

    $resultado = transacao(function (PDO $pdo) use ($sessao_id, $codigo, $organizador): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);
        pres_exigir_sessao_aberta($sessao);
        pres_exigir_dia_da_sessao($sessao);

        $consulta = $pdo->prepare(
            "SELECT i.id AS inscricao_id, i.usuario_id, i.sessao_id, i.entrou_em, u.nome
             FROM inscricoes i
             JOIN usuarios u ON u.id = i.usuario_id
             WHERE i.sessao_id = ? AND i.estado = 'confirmada'
             FOR UPDATE"
        );
        $consulta->execute([$sessao_id]);

        foreach ($consulta->fetchAll() as $inscricao) {
            if (hash_equals(pres_codigo_checkin($inscricao), $codigo)) {
                return pres_registrar_inscrito($pdo, $inscricao, $organizador);
            }
        }

        throw new ErroNegocio(
            'Código não encontrado entre as inscrições confirmadas desta sessão. '
            . 'Confira se o participante está na sessão certa e se a inscrição dele está confirmada.',
            404
        );
    });

    json_ok($resultado);
}

/**
 * POST registrar_avulso — quem não tinha inscrição e entrou no dia.
 *   { sessao_id, usuario }              pessoa com conta (login de participante)
 *   { sessao_id, nome, documento }      pessoa sem conta (RA ou e-mail)
 * Quem tem conta e inscrição confirmada é registrado como inscrito.
 */
function acao_registrar_avulso(array $corpo, array $organizador): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');

    $login = informado($corpo, 'usuario') ? strtolower(trim(valor_escalar($corpo, 'usuario', 'Usuário'))) : '';
    $nome = null;
    $documento = null;
    if ($login === '') {
        $nome      = ler_texto($corpo, 'nome', 'Nome completo', 3, LIMITE_TITULO);
        $documento = strtolower(ler_texto($corpo, 'documento', 'RA ou e-mail', 3, LIMITE_DOCUMENTO));
    }

    $resultado = transacao(function (PDO $pdo) use ($sessao_id, $login, $nome, $documento, $organizador): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);
        pres_exigir_sessao_aberta($sessao);
        pres_exigir_dia_da_sessao($sessao);

        if ($login !== '') {
            $consulta = $pdo->prepare('SELECT id, nome, papel, ativo FROM usuarios WHERE usuario = ? FOR UPDATE');
            $consulta->execute([$login]);
            $usuario = $consulta->fetch();

            if (!$usuario || (int) $usuario['ativo'] !== 1) {
                throw new ErroNegocio('Usuário "' . $login . '" não encontrado ou desativado. Para quem não tem conta, informe nome e RA/e-mail.', 404);
            }
            if ($usuario['papel'] !== PAPEL_PARTICIPANTE) {
                throw new ErroNegocio('Só contas de participante recebem presença.');
            }

            // Tinha inscrição confirmada: o lugar é dele, entra como inscrito.
            $inscricao = pres_inscricao_confirmada($pdo, $sessao_id, (int) $usuario['id']);
            if ($inscricao) {
                $saida = pres_registrar_inscrito($pdo, $inscricao, $organizador);
                $saida['observacao'] = $usuario['nome'] . ' tinha inscrição confirmada e foi registrado(a) como inscrito(a).';

                return $saida;
            }

            $existente = pres_buscar_do_usuario($pdo, $sessao_id, (int) $usuario['id']);
            $campos = ['usuario_id' => (int) $usuario['id'], 'nome' => $usuario['nome'], 'documento' => null];
        } else {
            $existente = pres_buscar_do_documento($pdo, $sessao_id, $documento);
            $campos = ['usuario_id' => null, 'nome' => $nome, 'documento' => $documento];
        }

        pres_recusar_se_ja_registrada($existente);
        pres_exigir_lugar_no_espaco($pdo, $sessao);

        $id = pres_gravar($pdo, $sessao_id, $existente, $campos + [
            'origem'         => 'avulso',
            'estado'         => 'presente',
            'registrado_por' => $organizador['id'],
            'validado'       => true,
        ]);

        return ['presenca_id' => $id, 'nome' => $campos['nome'], 'origem' => 'avulso'];
    });

    json_ok($resultado);
}

/** POST remover_presenca { presenca_id } — desfaz uma presença (exclusão lógica). */
function acao_remover_presenca(array $corpo, array $organizador): void
{
    $presenca_id = ler_inteiro_positivo($corpo, 'presenca_id', 'Presença');

    $consulta = db()->prepare('SELECT sessao_id FROM presencas WHERE id = ?');
    $consulta->execute([$presenca_id]);
    $sessao_id = $consulta->fetchColumn();
    if ($sessao_id === false) {
        json_erro('Presença não encontrada.', 404);
    }

    $resultado = transacao(function (PDO $pdo) use ($presenca_id, $sessao_id, $organizador): array {
        inscr_travar_sessao($pdo, (int) $sessao_id);

        $consulta = $pdo->prepare('SELECT id, nome, estado FROM presencas WHERE id = ? FOR UPDATE');
        $consulta->execute([$presenca_id]);
        $presenca = $consulta->fetch();

        if (!$presenca || $presenca['estado'] === 'removida') {
            throw new ErroNegocio('Esta presença já tinha sido removida.', 409);
        }

        $pdo->prepare("UPDATE presencas SET estado = 'removida', registrado_por = ? WHERE id = ?")
            ->execute([$organizador['id'], $presenca_id]);

        return ['presenca_id' => $presenca_id, 'nome' => $presenca['nome']];
    });

    json_ok($resultado);
}

/* =========================================================================
 * ORGANIZADOR — transmissão EaD (TV Mackenzie no YouTube)
 * ====================================================================== */

/**
 * POST configurar_transmissao { sessao_id, link, prazo_horas?, novo_codigo? }
 * Link vazio desativa a transmissão. O código é gerado na primeira vez e só
 * muda quando o organizador pede (novo_codigo = true).
 */
function acao_configurar_transmissao(array $corpo): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
    $link = ler_texto_opcional($corpo, 'link', 'Link da transmissão', LIMITE_LINK);

    if ($link !== null) {
        if (!filter_var($link, FILTER_VALIDATE_URL) || stripos($link, 'https://') !== 0) {
            json_erro('Informe o link completo da transmissão, começando com https:// (ex.: https://www.youtube.com/watch?v=...).');
        }
    }

    $prazo = informado($corpo, 'prazo_horas')
        ? ler_inteiro_positivo($corpo, 'prazo_horas', 'Prazo')
        : PRES_PRAZO_EAD;
    if ($prazo > PRES_PRAZO_EAD_MAX) {
        json_erro('O prazo para o código EaD vai de 1 a ' . PRES_PRAZO_EAD_MAX . ' horas depois do fim da sessão.');
    }
    $novo_codigo = pres_ler_booleano($corpo, 'novo_codigo', 'Novo código');

    transacao(function (PDO $pdo) use ($sessao_id, $link, $prazo, $novo_codigo): void {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);

        $consulta = $pdo->prepare('SELECT * FROM transmissoes WHERE sessao_id = ? FOR UPDATE');
        $consulta->execute([$sessao_id]);
        $atual = $consulta->fetch();

        if ($link === null) {
            if ($atual) {
                $pdo->prepare('UPDATE transmissoes SET ativa = 0 WHERE sessao_id = ?')->execute([$sessao_id]);
            }
            return;
        }
        if ($sessao['estado'] !== 'ativa') {
            throw new ErroNegocio('Esta sessão foi cancelada; não recebe transmissão.', 409);
        }

        $codigo = ($atual && !$novo_codigo) ? $atual['codigo'] : pres_gerar_codigo();

        if ($atual) {
            $pdo->prepare('UPDATE transmissoes SET link = ?, codigo = ?, prazo_horas = ?, ativa = 1 WHERE sessao_id = ?')
                ->execute([$link, $codigo, $prazo, $sessao_id]);
        } else {
            $pdo->prepare('INSERT INTO transmissoes (sessao_id, link, codigo, prazo_horas) VALUES (?, ?, ?, ?)')
                ->execute([$sessao_id, $link, $codigo, $prazo]);
        }
    });

    json_ok(['sessao_id' => $sessao_id, 'ativa' => $link !== null]);
}

/**
 * POST validar_ead
 *   { presenca_id, aprovar }   aprova (presente) ou recusa um envio EaD;
 *   { sessao_id }              aprova todos os pendentes da sessão.
 * Uma decisão pode ser revista (recusada -> presente e vice-versa).
 */
function acao_validar_ead(array $corpo, array $organizador): void
{
    if (informado($corpo, 'presenca_id')) {
        $presenca_id = ler_inteiro_positivo($corpo, 'presenca_id', 'Presença');
        $aprovar     = pres_ler_booleano($corpo, 'aprovar', 'Aprovar');
        $novo_estado = $aprovar ? 'presente' : 'recusada';

        $consulta = db()->prepare('SELECT sessao_id FROM presencas WHERE id = ?');
        $consulta->execute([$presenca_id]);
        $sessao_id = $consulta->fetchColumn();
        if ($sessao_id === false) {
            json_erro('Presença não encontrada.', 404);
        }

        $resultado = transacao(function (PDO $pdo) use ($presenca_id, $sessao_id, $novo_estado, $organizador): array {
            inscr_travar_sessao($pdo, (int) $sessao_id);

            $consulta = $pdo->prepare('SELECT id, nome, origem, estado FROM presencas WHERE id = ? FOR UPDATE');
            $consulta->execute([$presenca_id]);
            $presenca = $consulta->fetch();

            if (!$presenca || $presenca['origem'] !== 'ead' || $presenca['estado'] === 'removida') {
                throw new ErroNegocio('Envio EaD não encontrado.', 404);
            }
            if ($presenca['estado'] === $novo_estado) {
                throw new ErroNegocio(
                    $novo_estado === 'presente' ? 'Esta presença EaD já está aprovada.' : 'Esta presença EaD já está recusada.',
                    409
                );
            }

            $pdo->prepare('UPDATE presencas SET estado = ?, registrado_por = ?, validado_em = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$novo_estado, $organizador['id'], $presenca_id]);

            return ['presenca_id' => $presenca_id, 'nome' => $presenca['nome'], 'estado' => $novo_estado];
        });

        json_ok($resultado);
    }

    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
    $aprovadas = transacao(function (PDO $pdo) use ($sessao_id, $organizador): int {
        inscr_travar_sessao($pdo, $sessao_id);
        $consulta = $pdo->prepare(
            "UPDATE presencas SET estado = 'presente', registrado_por = ?, validado_em = CURRENT_TIMESTAMP
             WHERE sessao_id = ? AND origem = 'ead' AND estado = 'pendente'"
        );
        $consulta->execute([$organizador['id'], $sessao_id]);

        return $consulta->rowCount();
    });

    json_ok(['sessao_id' => $sessao_id, 'aprovadas' => $aprovadas]);
}

/* =========================================================================
 * PARTICIPANTE — EaD
 * ====================================================================== */

/**
 * GET minhas_transmissoes — sessões com transmissão cuja janela do código ainda
 * não fechou, mais as que o participante já enviou (histórico). O CÓDIGO NUNCA
 * é devolvido aqui: ele só aparece na transmissão.
 */
function acao_minhas_transmissoes(array $usuario): void
{
    $consulta = db()->prepare(
        "SELECT s.id, s.titulo, s.data, s.hora_inicio, s.hora_fim,
                e.nome AS evento_nome, l.nome AS local_nome,
                t.link, t.prazo_horas,
                p.estado AS presenca_estado, p.origem AS presenca_origem
         FROM transmissoes t
         JOIN sessoes s ON s.id = t.sessao_id
         JOIN eventos e ON e.id = s.evento_id
         JOIN locais  l ON l.id = s.local_id
         LEFT JOIN presencas p
                ON p.sessao_id = s.id AND p.usuario_id = ? AND p.estado <> 'removida'
         WHERE t.ativa = 1 AND s.estado = 'ativa' AND e.estado = 'ativo'
         ORDER BY s.data, s.hora_inicio, s.id"
    );
    $consulta->execute([$usuario['id']]);

    $agora = new DateTime('now');
    $saida = [];
    foreach ($consulta->fetchAll() as $l) {
        [$abre, $fecha] = pres_janela_ead($l, $l);
        $minha = $l['presenca_estado'] === null ? null : ['estado' => $l['presenca_estado'], 'origem' => $l['presenca_origem']];

        // Janela fechada e nada enviado: não interessa mais ao participante.
        if ($agora > $fecha && $minha === null) {
            continue;
        }

        $saida[] = [
            'sessao'   => [
                'id'          => (int) $l['id'],
                'titulo'      => $l['titulo'],
                'data'        => $l['data'],
                'hora_inicio' => substr($l['hora_inicio'], 0, 5),
                'hora_fim'    => substr($l['hora_fim'], 0, 5),
            ],
            'evento'   => ['nome' => $l['evento_nome']],
            'local'    => ['nome' => $l['local_nome']],
            'link'     => $l['link'],
            'abre_em'  => $abre->format('Y-m-d H:i'),
            'fecha_em' => $fecha->format('Y-m-d H:i'),
            'situacao' => $agora < $abre ? 'em_breve' : ($agora > $fecha ? 'encerrada' : 'aberta'),
            'minha_presenca' => $minha,
        ];
    }

    json_ok($saida);
}

/**
 * POST registrar_ead { sessao_id, codigo } — o aluno EaD informa o código
 * mostrado na transmissão. A presença fica pendente até o organizador validar.
 */
function acao_registrar_ead(array $corpo, array $usuario): void
{
    $sessao_id = ler_inteiro_positivo($corpo, 'sessao_id', 'Sessão');
    $codigo    = pres_ler_codigo($corpo, 'código da transmissão');

    // O código é conferido ANTES de abrir a transação: a espera de quem erra não
    // segura o lock da sessão, e ela freia quem tenta adivinhar o código.
    $consulta = db()->prepare('SELECT codigo FROM transmissoes WHERE sessao_id = ? AND ativa = 1');
    $consulta->execute([$sessao_id]);
    $codigo_certo = $consulta->fetchColumn();
    if ($codigo_certo === false) {
        json_erro('Esta sessão não tem transmissão EaD.', 404);
    }
    if (!hash_equals((string) $codigo_certo, $codigo)) {
        usleep(400000);
        json_erro('Código incorreto. Confira o código mostrado na transmissão.');
    }

    $resultado = transacao(function (PDO $pdo) use ($sessao_id, $codigo, $usuario): array {
        $sessao = inscr_travar_sessao($pdo, $sessao_id);
        pres_exigir_sessao_aberta($sessao);

        // Relido com a sessão travada: o organizador pode ter trocado o código.
        $consulta = $pdo->prepare('SELECT * FROM transmissoes WHERE sessao_id = ? AND ativa = 1');
        $consulta->execute([$sessao_id]);
        $transmissao = $consulta->fetch();
        if (!$transmissao || !hash_equals((string) $transmissao['codigo'], $codigo)) {
            throw new ErroNegocio('Código incorreto. Confira o código mostrado na transmissão.');
        }

        [$abre, $fecha] = pres_janela_ead($sessao, $transmissao);
        $agora = new DateTime('now');
        if ($agora < $abre) {
            throw new ErroNegocio('A transmissão ainda não começou. O código vale a partir de ' . $abre->format('d/m/Y') . ' às ' . $abre->format('H:i') . '.', 409);
        }
        if ($agora > $fecha) {
            throw new ErroNegocio('O prazo para registrar a presença EaD desta sessão terminou em ' . $fecha->format('d/m/Y') . ' às ' . $fecha->format('H:i') . '.', 409);
        }

        inscr_travar_usuario($pdo, $usuario['id']);   // também recusa conta desativada
        $existente = pres_buscar_do_usuario($pdo, $sessao_id, $usuario['id']);

        if ($existente && $existente['estado'] === 'presente') {
            throw new ErroNegocio('Sua presença nesta sessão já está registrada (' . PRES_ROTULO_ORIGEM[$existente['origem']] . ').', 409);
        }
        if ($existente && $existente['estado'] === 'pendente') {
            throw new ErroNegocio('Você já enviou o código desta sessão. Aguarde a validação da organização.', 409);
        }
        if ($existente && $existente['estado'] === 'recusada') {
            throw new ErroNegocio('Sua presença EaD nesta sessão foi recusada pela organização. Procure a organização do evento.', 409);
        }

        $id = pres_gravar($pdo, $sessao_id, $existente, [
            'usuario_id'     => $usuario['id'],
            'nome'           => $usuario['nome'],
            'documento'      => null,
            'origem'         => 'ead',
            'estado'         => 'pendente',
            'registrado_por' => null,
            'validado'       => false,
        ]);

        return ['presenca_id' => $id, 'sessao_id' => $sessao_id, 'estado' => 'pendente'];
    });

    json_ok($resultado);
}
