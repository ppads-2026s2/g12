<?php
/**
 * relatorios.php — relatórios de inscrições, presenças e participação.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * Três níveis, do geral para o detalhe:
 *   relatorio_geral   — um resumo por evento;
 *   relatorio_evento  — uma linha por sessão do evento, com os totais;
 *   relatorio_sessao  — lista nominal: inscritos com a situação de presença,
 *                       não inscritos, EaD, palestrantes/voluntários e o código
 *                       do certificado de cada um.
 *
 * TAXA DE PRESENÇA = inscritos confirmados que compareceram / inscritos
 * confirmados, só nas sessões que já terminaram (sessão futura ainda não teve
 * chance de ter presença e puxaria a taxa para baixo). Sessões canceladas
 * aparecem na lista, mas não entram nos totais.
 *
 * Só leitura: nada aqui altera dados. A exportação para CSV é feita na tela.
 */

/** Uma consulta com todos os números de cada sessão (de um evento, ou de todos). */
function rel_estatisticas_sessoes(?int $evento_id): array
{
    $sql = "SELECT s.id, s.evento_id, s.titulo, s.data, s.hora_inicio, s.hora_fim, s.vagas, s.estado,
                   l.nome AS local_nome,
                   (SELECT COUNT(*) FROM inscricoes i WHERE i.sessao_id = s.id AND i.estado = 'confirmada') AS confirmadas,
                   (SELECT COUNT(*) FROM inscricoes i WHERE i.sessao_id = s.id AND i.estado = 'espera')     AS espera,
                   (SELECT COUNT(*) FROM inscricoes i WHERE i.sessao_id = s.id AND i.estado = 'cancelada')  AS canceladas,
                   (SELECT COUNT(*) FROM inscricoes i
                     WHERE i.sessao_id = s.id AND i.estado = 'confirmada'
                       AND EXISTS (SELECT 1 FROM presencas p
                                   WHERE p.sessao_id = i.sessao_id AND p.usuario_id = i.usuario_id
                                     AND p.estado = 'presente'))                                       AS inscritos_presentes,
                   (SELECT COUNT(*) FROM presencas p WHERE p.sessao_id = s.id AND p.estado = 'presente' AND p.origem = 'avulso') AS avulsos,
                   (SELECT COUNT(*) FROM presencas p WHERE p.sessao_id = s.id AND p.estado = 'presente' AND p.origem = 'ead')    AS ead_validados,
                   (SELECT COUNT(*) FROM presencas p WHERE p.sessao_id = s.id AND p.estado = 'pendente' AND p.origem = 'ead')    AS ead_pendentes,
                   (SELECT COUNT(*) FROM presencas p WHERE p.sessao_id = s.id AND p.estado = 'presente')                         AS total_presentes,
                   (SELECT COUNT(*) FROM certificados c " . CERT_JOIN_ORIGEM . "
                     WHERE c.sessao_id = s.id AND " . CERT_VALIDO . ")                                  AS certificados
            FROM sessoes s
            JOIN locais l ON l.id = s.local_id";
    $parametros = [];
    if ($evento_id !== null) {
        $sql .= ' WHERE s.evento_id = ?';
        $parametros[] = $evento_id;
    }
    $sql .= ' ORDER BY s.data, s.hora_inicio, s.id';

    $consulta = db()->prepare($sql);
    $consulta->execute($parametros);

    $agora = new DateTime('now');

    return array_map(function (array $l) use ($agora): array {
        $numeros = ['vagas', 'confirmadas', 'espera', 'canceladas', 'inscritos_presentes', 'avulsos',
                    'ead_validados', 'ead_pendentes', 'total_presentes', 'certificados'];
        $linha = [
            'id'          => (int) $l['id'],
            'evento_id'   => (int) $l['evento_id'],
            'titulo'      => $l['titulo'],
            'data'        => $l['data'],
            'hora_inicio' => substr($l['hora_inicio'], 0, 5),
            'hora_fim'    => substr($l['hora_fim'], 0, 5),
            'estado'      => $l['estado'],
            'local'       => $l['local_nome'],
            'realizada'   => $l['estado'] === 'ativa' && pres_momento($l['data'], $l['hora_fim']) <= $agora,
        ];
        foreach ($numeros as $campo) {
            $linha[$campo] = (int) $l[$campo];
        }
        $linha['ausentes'] = $linha['realizada'] ? $linha['confirmadas'] - $linha['inscritos_presentes'] : null;
        $linha['taxa_presenca'] = $linha['realizada'] && $linha['confirmadas'] > 0
            ? round(100 * $linha['inscritos_presentes'] / $linha['confirmadas'], 1)
            : null;

        return $linha;
    }, $consulta->fetchAll());
}

/** Soma as sessões ativas. A taxa de presença considera só as realizadas. */
function rel_totais(array $sessoes): array
{
    $ativas = array_filter($sessoes, fn(array $s): bool => $s['estado'] === 'ativa');
    $realizadas = array_filter($ativas, fn(array $s): bool => $s['realizada']);
    $soma = fn(array $lista, string $campo): int => array_sum(array_column($lista, $campo));

    $confirmadas_realizadas = $soma($realizadas, 'confirmadas');
    $presentes_realizadas = $soma($realizadas, 'inscritos_presentes');

    return [
        'sessoes'             => count($ativas),
        'sessoes_realizadas'  => count($realizadas),
        'vagas'               => $soma($ativas, 'vagas'),
        'confirmadas'         => $soma($ativas, 'confirmadas'),
        'espera'              => $soma($ativas, 'espera'),
        'canceladas'          => $soma($ativas, 'canceladas'),
        'inscritos_presentes' => $soma($ativas, 'inscritos_presentes'),
        'ausentes'            => $confirmadas_realizadas - $presentes_realizadas,
        'avulsos'             => $soma($ativas, 'avulsos'),
        'ead_validados'       => $soma($ativas, 'ead_validados'),
        'ead_pendentes'       => $soma($ativas, 'ead_pendentes'),
        'total_presentes'     => $soma($ativas, 'total_presentes'),
        'certificados'        => $soma($ativas, 'certificados'),
        'taxa_presenca'       => $confirmadas_realizadas > 0
            ? round(100 * $presentes_realizadas / $confirmadas_realizadas, 1)
            : null,
    ];
}

function rel_montar_evento(array $e): array
{
    return [
        'id'          => (int) $e['id'],
        'nome'        => $e['nome'],
        'data_inicio' => $e['data_inicio'],
        'data_fim'    => $e['data_fim'],
        'estado'      => $e['estado'],
    ];
}

/** GET relatorio_geral — um resumo por evento, do mais recente para o mais antigo. */
function acao_relatorio_geral(): void
{
    $por_evento = [];
    foreach (rel_estatisticas_sessoes(null) as $sessao) {
        $por_evento[$sessao['evento_id']][] = $sessao;
    }

    $eventos = db()->query('SELECT * FROM eventos ORDER BY data_inicio DESC, id DESC')->fetchAll();
    $saida = array_map(fn(array $e): array => [
        'evento' => rel_montar_evento($e),
        'totais' => rel_totais($por_evento[(int) $e['id']] ?? []),
    ], $eventos);

    $ativos = array_filter($saida, fn(array $item): bool => $item['evento']['estado'] === 'ativo');
    $geral = rel_totais(array_merge([], ...array_map(
        fn(array $item): array => $por_evento[$item['evento']['id']] ?? [],
        array_values($ativos)
    )));

    json_ok(['eventos' => $saida, 'totais' => $geral]);
}

/** GET relatorio_evento?evento_id=N — uma linha por sessão e os totais do evento. */
function acao_relatorio_evento(): void
{
    $evento_id = ler_inteiro_positivo($_GET, 'evento_id', 'Evento');
    $evento = obter_evento_ou_falhar($evento_id);
    $sessoes = rel_estatisticas_sessoes($evento_id);

    json_ok([
        'evento'  => rel_montar_evento($evento),
        'sessoes' => $sessoes,
        'totais'  => rel_totais($sessoes),
    ]);
}

/** GET relatorio_sessao?sessao_id=N — lista nominal da sessão. */
function acao_relatorio_sessao(): void
{
    $sessao_id = ler_inteiro_positivo($_GET, 'sessao_id', 'Sessão');
    $sessao = pres_buscar_sessao_completa($sessao_id);

    // Inscritos (confirmados e fila), cada um com a presença e o certificado.
    $consulta = db()->prepare(
        "SELECT i.estado, i.entrou_em, u.nome, u.usuario,
                p.estado AS presenca_estado, p.origem AS presenca_origem, p.registrado_em,
                c.codigo AS certificado
         FROM inscricoes i
         JOIN usuarios u ON u.id = i.usuario_id
         LEFT JOIN presencas p
                ON p.sessao_id = i.sessao_id AND p.usuario_id = i.usuario_id AND p.estado <> 'removida'
         LEFT JOIN certificados c ON c.presenca_id = p.id AND c.ativo = 1 AND p.estado = 'presente'
         WHERE i.sessao_id = ? AND i.estado IN ('confirmada', 'espera')
         ORDER BY FIELD(i.estado, 'confirmada', 'espera'), u.nome, u.id"
    );
    $consulta->execute([$sessao_id]);
    $inscritos = array_map(fn(array $l): array => [
        'nome'          => $l['nome'],
        'usuario'       => $l['usuario'],
        'inscricao'     => $l['estado'],
        'presenca'      => $l['presenca_estado'],
        'origem'        => $l['presenca_origem'],
        'registrado_em' => $l['registrado_em'],
        'certificado'   => $l['certificado'] ? cert_formatar_codigo($l['certificado']) : null,
    ], $consulta->fetchAll());

    // Quem não tinha inscrição ativa: não inscritos e EaD.
    $consulta = db()->prepare(
        "SELECT p.nome, p.documento, p.origem, p.estado, p.registrado_em, u.usuario,
                c.codigo AS certificado
         FROM presencas p
         LEFT JOIN usuarios u ON u.id = p.usuario_id
         LEFT JOIN certificados c ON c.presenca_id = p.id AND c.ativo = 1 AND p.estado = 'presente'
         WHERE p.sessao_id = ? AND p.estado <> 'removida' AND p.origem IN ('avulso', 'ead')
           AND NOT EXISTS (SELECT 1 FROM inscricoes i
                           WHERE i.sessao_id = p.sessao_id AND i.usuario_id = p.usuario_id
                             AND i.estado IN ('confirmada', 'espera'))
         ORDER BY p.origem, p.nome, p.id"
    );
    $consulta->execute([$sessao_id]);
    $outros = array_map(fn(array $l): array => [
        'nome'          => $l['nome'],
        'usuario'       => $l['usuario'],
        'documento'     => $l['documento'],
        'origem'        => $l['origem'],
        'presenca'      => $l['estado'],
        'registrado_em' => $l['registrado_em'],
        'certificado'   => $l['certificado'] ? cert_formatar_codigo($l['certificado']) : null,
    ], $consulta->fetchAll());

    $consulta = db()->prepare(
        "SELECT k.nome, k.funcao, k.carga_horaria_min, u.usuario, c.codigo AS certificado
         FROM colaboradores k
         LEFT JOIN usuarios u ON u.id = k.usuario_id
         LEFT JOIN certificados c ON c.colaborador_id = k.id AND c.ativo = 1
         WHERE k.sessao_id = ? AND k.ativo = 1
         ORDER BY k.funcao, k.nome"
    );
    $consulta->execute([$sessao_id]);
    $colaboradores = array_map(fn(array $l): array => [
        'nome'              => $l['nome'],
        'funcao'            => $l['funcao'],
        'usuario'           => $l['usuario'],
        'carga_horaria_min' => (int) $l['carga_horaria_min'],
        'certificado'       => $l['certificado'] ? cert_formatar_codigo($l['certificado']) : null,
    ], $consulta->fetchAll());

    json_ok([
        'sessao' => [
            'id'          => (int) $sessao['id'],
            'titulo'      => $sessao['titulo'],
            'data'        => $sessao['data'],
            'hora_inicio' => substr($sessao['hora_inicio'], 0, 5),
            'hora_fim'    => substr($sessao['hora_fim'], 0, 5),
            'estado'      => $sessao['estado'],
            'vagas'       => (int) $sessao['vagas'],
            'evento'      => ['id' => (int) $sessao['evento_id'], 'nome' => $sessao['evento_nome']],
            'local'       => ['nome' => $sessao['local_nome'], 'capacidade' => (int) $sessao['local_capacidade']],
        ],
        'inscritos'     => $inscritos,
        'outros'        => $outros,
        'colaboradores' => $colaboradores,
    ]);
}
