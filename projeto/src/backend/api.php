<?php
/**
 * api.php — ponto de entrada único da API REST.
 *
 * Grupo G12 — PPADS-2026s2
 * Sprint 2: cadastro de espaços, eventos e sessões + gestão de conflito de uso
 * do espaço físico.
 *
 * Contrato de resposta:
 *   { "sucesso": true,  "dados": ... }
 *   { "sucesso": false, "erro": "mensagem legível" }
 *
 * Códigos: 200 ok · 400 dados inválidos · 404 não encontrado
 *          405 método incorreto · 409 conflito de espaço · 500 erro interno
 *
 * Os dados vêm de repositorio.php (arquivo JSON). A camada SQLite/PDO está em
 * config.php, preservada e desativada — ver o comentário no topo daquele arquivo.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/repositorio.php';

const LIMITE_TITULO    = 120;
const LIMITE_DESCRICAO = 2000;

/* -------------------------------------------------------------------------
 * Validação de entrada
 *
 * Toda função aqui devolve o valor já normalizado ou encerra a requisição
 * com 400. Nada que veio do navegador é gravado sem passar por uma delas.
 * ---------------------------------------------------------------------- */

function informado(array $dados, string $campo): bool
{
    return array_key_exists($campo, $dados) && $dados[$campo] !== null && $dados[$campo] !== '';
}

/**
 * Conta caracteres, não bytes — "Auditório" tem 9 caracteres e 10 bytes em UTF-8.
 * A extensão mbstring não vem habilitada em toda instalação de PHP, por isso o
 * caminho alternativo com expressão regular.
 */
function tamanho_texto(string $valor): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($valor, 'UTF-8')
        : (int) preg_match_all('/./us', $valor);
}

function ler_texto(array $dados, string $campo, string $rotulo, int $min, int $max): string
{
    $valor   = trim((string) ($dados[$campo] ?? ''));
    $tamanho = tamanho_texto($valor);

    if ($tamanho < $min) {
        json_erro($min === 1
            ? "O campo \"$rotulo\" é obrigatório."
            : "O campo \"$rotulo\" precisa de pelo menos $min caracteres.");
    }
    if ($tamanho > $max) {
        json_erro("O campo \"$rotulo\" aceita no máximo $max caracteres.");
    }

    return $valor;
}

function ler_texto_opcional(array $dados, string $campo, string $rotulo, int $max): ?string
{
    if (!informado($dados, $campo)) {
        return null;
    }
    $valor = trim((string) $dados[$campo]);
    if (tamanho_texto($valor) > $max) {
        json_erro("O campo \"$rotulo\" aceita no máximo $max caracteres.");
    }

    return $valor === '' ? null : $valor;
}

function ler_inteiro_positivo(array $dados, string $campo, string $rotulo): int
{
    $bruto = $dados[$campo] ?? null;

    if ($bruto === null || $bruto === '' || !preg_match('/^\d+$/', (string) $bruto)) {
        json_erro("O campo \"$rotulo\" precisa ser um número inteiro maior que zero.");
    }
    $valor = (int) $bruto;
    if ($valor <= 0) {
        json_erro("O campo \"$rotulo\" precisa ser um número inteiro maior que zero.");
    }

    return $valor;
}

function ler_data(array $dados, string $campo, string $rotulo): string
{
    $valor = trim((string) ($dados[$campo] ?? ''));
    $data  = DateTime::createFromFormat('!Y-m-d', $valor);

    if (!$data || $data->format('Y-m-d') !== $valor) {
        json_erro("O campo \"$rotulo\" precisa ser uma data válida no formato AAAA-MM-DD.");
    }

    return $valor;
}

/**
 * Normaliza a hora para HH:MM. Aceita "9:00" e "09:00:00" — o <input type="time">
 * do navegador manda os dois formatos dependendo do caso.
 */
function ler_hora(array $dados, string $campo, string $rotulo): string
{
    $valor = trim((string) ($dados[$campo] ?? ''));

    if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $valor, $partes)) {
        json_erro("O campo \"$rotulo\" precisa ser um horário válido no formato HH:MM.");
    }
    $hora   = (int) $partes[1];
    $minuto = (int) $partes[2];
    if ($hora > 23 || $minuto > 59) {
        json_erro("O campo \"$rotulo\" precisa ser um horário válido no formato HH:MM.");
    }

    return sprintf('%02d:%02d', $hora, $minuto);
}

/* -------------------------------------------------------------------------
 * Consultas auxiliares
 * ---------------------------------------------------------------------- */

function obter_local_ou_falhar(int $id, bool $exigir_ativo = true): array
{
    $local = repo_buscar('locais', $id);

    if (!$local) {
        json_erro('Espaço não encontrado.', 404);
    }
    if ($exigir_ativo && (int) $local['ativo'] !== 1) {
        json_erro('Este espaço está desativado e não pode receber sessões.');
    }

    return $local;
}

function obter_evento_ou_falhar(int $id): array
{
    $evento = repo_buscar('eventos', $id);

    if (!$evento) {
        json_erro('Evento não encontrado.', 404);
    }

    return $evento;
}

function obter_sessao_ou_falhar(int $id): array
{
    $sessao = repo_buscar('sessoes', $id);

    if (!$sessao) {
        json_erro('Sessão não encontrada.', 404);
    }

    return $sessao;
}

function formatar_br(string $data): string
{
    return implode('/', array_reverse(explode('-', $data)));
}

/* -------------------------------------------------------------------------
 * REGRA CENTRAL DA SPRINT — conflito de uso do espaço físico
 *
 * Dois intervalos [inicio_a, fim_a) e [inicio_b, fim_b) se sobrepõem quando
 * inicio_a < fim_b E fim_a > inicio_b. Horários encostados (16:00 / 16:30)
 * não conflitam, porque a comparação é estrita.
 * ---------------------------------------------------------------------- */

/**
 * Devolve a primeira sessão que disputa o espaço, ou null se o horário está livre.
 *
 * O filtro abaixo é a tradução linha a linha da consulta do projeto, mantida
 * aqui como referência da versão em SQL (config.php, camada desativada):
 *
 *   SELECT s.id, s.titulo, s.hora_inicio, s.hora_fim,
 *          e.nome AS evento, l.nome AS local
 *   FROM sessoes s
 *   JOIN eventos e ON e.id = s.evento_id
 *   JOIN locais  l ON l.id = s.local_id
 *   WHERE s.local_id = :local_id
 *     AND s.data     = :data
 *     AND s.estado  <> 'cancelada'
 *     AND s.id      <> :id_atual
 *     AND :hora_inicio < s.hora_fim
 *     AND :hora_fim    > s.hora_inicio
 *   ORDER BY s.hora_inicio
 *   LIMIT 1;
 *
 * As duas cláusulas que merecem atenção:
 *   - s.id <> :id_atual  — sem isso, editar uma sessão sem mudar o horário a
 *     faria conflitar consigo mesma;
 *   - s.estado <> 'cancelada' — sessão cancelada não reserva espaço.
 *
 * @param int $id_atual 0 na criação; o próprio id na edição.
 */
function buscar_conflito(int $local_id, string $data, string $hora_inicio, string $hora_fim, int $id_atual = 0): ?array
{
    $candidatas = repo_filtrar(
        'sessoes',
        fn(array $s): bool =>
            (int) $s['local_id'] === $local_id
            && $s['data'] === $data
            && $s['estado'] !== 'cancelada'
            && (int) $s['id'] !== $id_atual
            && $hora_inicio < $s['hora_fim']
            && $hora_fim > $s['hora_inicio']
    );

    if (!$candidatas) {
        return null;
    }

    $conflito = repo_ordenar($candidatas, ['hora_inicio'])[0];
    $evento   = repo_buscar('eventos', (int) $conflito['evento_id']);
    $local    = repo_buscar('locais', (int) $conflito['local_id']);

    return [
        'id'          => (int) $conflito['id'],
        'titulo'      => $conflito['titulo'],
        'hora_inicio' => $conflito['hora_inicio'],
        'hora_fim'    => $conflito['hora_fim'],
        'evento'      => $evento['nome'] ?? '',
        'local'       => $local['nome'] ?? '',
    ];
}

/**
 * Mensagem de conflito. Diz com o quê conflitou — só avisar que houve conflito
 * não ajuda quem está cadastrando a resolver o problema.
 */
function mensagem_conflito(array $conflito): string
{
    return sprintf(
        'O %s já está ocupado das %s às %s pela sessão "%s" (%s). Escolha outro horário ou outro espaço.',
        $conflito['local'],
        $conflito['hora_inicio'],
        $conflito['hora_fim'],
        $conflito['titulo'],
        $conflito['evento']
    );
}

/* -------------------------------------------------------------------------
 * Serialização
 * ---------------------------------------------------------------------- */

function montar_local(array $linha): array
{
    return [
        'id'         => (int) $linha['id'],
        'nome'       => $linha['nome'],
        'endereco'   => $linha['endereco'],
        'capacidade' => (int) $linha['capacidade'],
        'ativo'      => (int) $linha['ativo'] === 1,
    ];
}

function montar_evento(array $linha): array
{
    return [
        'id'            => (int) $linha['id'],
        'nome'          => $linha['nome'],
        'descricao'     => $linha['descricao'],
        'data_inicio'   => $linha['data_inicio'],
        'data_fim'      => $linha['data_fim'],
        'estado'        => $linha['estado'],
        'total_sessoes' => contar_sessoes_do_evento((int) $linha['id']),
    ];
}

function contar_sessoes_do_evento(int $evento_id): int
{
    return count(repo_filtrar(
        'sessoes',
        fn(array $s): bool => (int) $s['evento_id'] === $evento_id && $s['estado'] !== 'cancelada'
    ));
}

/**
 * Mesmo objeto de sessão em todos os endpoints, para o frontend não montar nada.
 * O evento e o espaço vêm embutidos — é o equivalente ao JOIN da versão em SQL.
 */
function montar_sessao(array $linha): array
{
    $evento = repo_buscar('eventos', (int) $linha['evento_id']);
    $local  = repo_buscar('locais', (int) $linha['local_id']);

    return [
        'id'          => (int) $linha['id'],
        'titulo'      => $linha['titulo'],
        'descricao'   => $linha['descricao'],
        'data'        => $linha['data'],
        'hora_inicio' => $linha['hora_inicio'],
        'hora_fim'    => $linha['hora_fim'],
        'vagas'       => (int) $linha['vagas'],
        'estado'      => $linha['estado'],
        'evento'      => [
            'id'   => (int) $linha['evento_id'],
            'nome' => $evento['nome'] ?? '',
        ],
        'local'       => [
            'id'         => (int) $linha['local_id'],
            'nome'       => $local['nome'] ?? '',
            'capacidade' => (int) ($local['capacidade'] ?? 0),
        ],
    ];
}

/* =========================================================================
 * ESPAÇOS
 * ====================================================================== */

function acao_listar_locais(): void
{
    $ativos = repo_filtrar('locais', fn(array $l): bool => (int) $l['ativo'] === 1);
    json_ok(array_map('montar_local', repo_ordenar($ativos, ['nome'])));
}

function acao_criar_local(array $corpo): void
{
    $local = repo_inserir('locais', [
        'nome'       => ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO),
        'endereco'   => ler_texto($corpo, 'endereco', 'Endereço', 5, 255),
        'capacidade' => ler_inteiro_positivo($corpo, 'capacidade', 'Capacidade'),
        'ativo'      => 1,
    ]);

    json_ok(montar_local($local));
}

function acao_atualizar_local(array $corpo): void
{
    $id    = ler_inteiro_positivo($corpo, 'id', 'id');
    $local = obter_local_ou_falhar($id, false);

    $nome       = informado($corpo, 'nome')       ? ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO)      : $local['nome'];
    $endereco   = informado($corpo, 'endereco')   ? ler_texto($corpo, 'endereco', 'Endereço', 5, 255)        : $local['endereco'];
    $capacidade = informado($corpo, 'capacidade') ? ler_inteiro_positivo($corpo, 'capacidade', 'Capacidade') : (int) $local['capacidade'];

    // Reduzir a capacidade não pode deixar sessões marcadas com mais vagas do
    // que o espaço passa a suportar.
    if ($capacidade < (int) $local['capacidade']) {
        $impedidas = repo_filtrar(
            'sessoes',
            fn(array $s): bool => (int) $s['local_id'] === $id
                && $s['estado'] !== 'cancelada'
                && (int) $s['vagas'] > $capacidade
        );

        if ($impedidas) {
            $descricoes = array_map(
                fn(array $s): string => sprintf('"%s" (%s, %d vagas)', $s['titulo'], formatar_br($s['data']), $s['vagas']),
                repo_ordenar($impedidas, ['data', 'hora_inicio'])
            );
            json_erro(sprintf(
                'A capacidade não pode cair para %d: %s já ocupa este espaço com mais vagas que isso. Ajuste a sessão antes.',
                $capacidade,
                implode('; ', $descricoes)
            ));
        }
    }

    $atualizado = repo_atualizar('locais', $id, [
        'nome'       => $nome,
        'endereco'   => $endereco,
        'capacidade' => $capacidade,
    ]);

    json_ok(montar_local($atualizado));
}

/** Exclusão lógica: sessões antigas continuam apontando para um espaço válido. */
function acao_deletar_local(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_local_ou_falhar($id, false);

    repo_atualizar('locais', $id, ['ativo' => 0]);

    json_ok(['id' => $id]);
}

/* =========================================================================
 * EVENTOS
 * ====================================================================== */

function acao_listar_eventos(): void
{
    $eventos = repo_tabela('eventos');

    if (isset($_GET['estado']) && $_GET['estado'] !== '') {
        if (!in_array($_GET['estado'], ['ativo', 'cancelado'], true)) {
            json_erro('Estado de evento inválido. Use "ativo" ou "cancelado".');
        }
        $estado  = $_GET['estado'];
        $eventos = array_values(array_filter($eventos, fn(array $e): bool => $e['estado'] === $estado));
    }

    json_ok(array_map('montar_evento', repo_ordenar($eventos, ['data_inicio', 'nome'])));
}

function acao_criar_evento(array $corpo): void
{
    $nome        = ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO);
    $descricao   = ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO);
    $data_inicio = ler_data($corpo, 'data_inicio', 'Data de início');
    $data_fim    = ler_data($corpo, 'data_fim', 'Data de término');

    if ($data_fim < $data_inicio) {
        json_erro('A data de término não pode ser anterior à data de início.');
    }

    $evento = repo_inserir('eventos', [
        'nome'        => $nome,
        'descricao'   => $descricao,
        'data_inicio' => $data_inicio,
        'data_fim'    => $data_fim,
        'estado'      => 'ativo',
    ]);

    json_ok(montar_evento($evento));
}

function acao_atualizar_evento(array $corpo): void
{
    $id     = ler_inteiro_positivo($corpo, 'id', 'id');
    $evento = obter_evento_ou_falhar($id);

    $nome        = informado($corpo, 'nome')        ? ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO) : $evento['nome'];
    $data_inicio = informado($corpo, 'data_inicio') ? ler_data($corpo, 'data_inicio', 'Data de início')   : $evento['data_inicio'];
    $data_fim    = informado($corpo, 'data_fim')    ? ler_data($corpo, 'data_fim', 'Data de término')     : $evento['data_fim'];
    $descricao   = array_key_exists('descricao', $corpo)
        ? ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO)
        : $evento['descricao'];

    if ($data_fim < $data_inicio) {
        json_erro('A data de término não pode ser anterior à data de início.');
    }

    // Encurtar a janela não pode deixar sessões já marcadas fora dela.
    $fora = repo_filtrar(
        'sessoes',
        fn(array $s): bool => (int) $s['evento_id'] === $id
            && $s['estado'] !== 'cancelada'
            && ($s['data'] < $data_inicio || $s['data'] > $data_fim)
    );

    if ($fora) {
        $descricoes = array_map(
            fn(array $s): string => sprintf('"%s" (%s)', $s['titulo'], formatar_br($s['data'])),
            repo_ordenar($fora, ['data', 'hora_inicio'])
        );
        json_erro(sprintf(
            'O novo período (%s a %s) deixaria estas sessões fora da janela do evento: %s. Ajuste as sessões antes.',
            formatar_br($data_inicio),
            formatar_br($data_fim),
            implode('; ', $descricoes)
        ));
    }

    $atualizado = repo_atualizar('eventos', $id, [
        'nome'        => $nome,
        'descricao'   => $descricao,
        'data_inicio' => $data_inicio,
        'data_fim'    => $data_fim,
    ]);

    json_ok(montar_evento($atualizado));
}

/**
 * Cancela o evento e, em cascata, suas sessões. Nunca apaga o registro: sessões
 * canceladas deixam de reservar o espaço mas continuam no histórico.
 */
function acao_deletar_evento(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_evento_ou_falhar($id);

    $canceladas = repo_atualizar_muitos(
        'sessoes',
        fn(array $s): bool => (int) $s['evento_id'] === $id && $s['estado'] !== 'cancelada',
        ['estado' => 'cancelada']
    );
    repo_atualizar('eventos', $id, ['estado' => 'cancelado']);

    json_ok(['id' => $id, 'sessoes_canceladas' => $canceladas]);
}

/* =========================================================================
 * SESSÕES
 * ====================================================================== */

function acao_listar_sessoes(): void
{
    $sessoes = repo_tabela('sessoes');

    if (isset($_GET['evento_id']) && $_GET['evento_id'] !== '') {
        $evento_id = ler_inteiro_positivo($_GET, 'evento_id', 'evento_id');
        $sessoes = array_filter($sessoes, fn(array $s): bool => (int) $s['evento_id'] === $evento_id);
    }
    if (isset($_GET['local_id']) && $_GET['local_id'] !== '') {
        $local_id = ler_inteiro_positivo($_GET, 'local_id', 'local_id');
        $sessoes = array_filter($sessoes, fn(array $s): bool => (int) $s['local_id'] === $local_id);
    }
    if (isset($_GET['estado']) && $_GET['estado'] !== '') {
        if (!in_array($_GET['estado'], ['ativa', 'cancelada'], true)) {
            json_erro('Estado de sessão inválido. Use "ativa" ou "cancelada".');
        }
        $estado = $_GET['estado'];
        $sessoes = array_filter($sessoes, fn(array $s): bool => $s['estado'] === $estado);
    }

    $ordenadas = repo_ordenar(array_values($sessoes), ['data', 'hora_inicio', 'titulo']);

    json_ok(array_map('montar_sessao', $ordenadas));
}

/**
 * Valida tudo o que uma sessão precisa respeitar e devolve os campos prontos
 * para gravar. Usada na criação e na edição, para as duas seguirem as mesmas
 * regras.
 *
 * @param int $id_atual 0 na criação; o id da sessão na edição.
 */
function validar_sessao(array $campos, int $id_atual): array
{
    $evento = obter_evento_ou_falhar($campos['evento_id']);
    if ($evento['estado'] === 'cancelado') {
        json_erro('O evento "' . $evento['nome'] . '" está cancelado e não aceita novas sessões.');
    }

    $local = obter_local_ou_falhar($campos['local_id']);

    if ($campos['data'] < $evento['data_inicio'] || $campos['data'] > $evento['data_fim']) {
        json_erro(sprintf(
            'A data %s está fora do período do evento "%s" (%s a %s).',
            formatar_br($campos['data']),
            $evento['nome'],
            formatar_br($evento['data_inicio']),
            formatar_br($evento['data_fim'])
        ));
    }

    if ($campos['hora_fim'] <= $campos['hora_inicio']) {
        json_erro('O horário de término precisa ser posterior ao horário de início.');
    }

    if ($campos['vagas'] > (int) $local['capacidade']) {
        json_erro(sprintf(
            'O %s tem capacidade para %d pessoas; a sessão pede %d vagas.',
            $local['nome'],
            (int) $local['capacidade'],
            $campos['vagas']
        ));
    }

    // Sessão cancelada não reserva espaço, então não precisa da checagem.
    if ($campos['estado'] !== 'cancelada') {
        $conflito = buscar_conflito(
            $campos['local_id'],
            $campos['data'],
            $campos['hora_inicio'],
            $campos['hora_fim'],
            $id_atual
        );
        if ($conflito) {
            json_erro(mensagem_conflito($conflito), 409);
        }
    }

    return $campos;
}

function acao_criar_sessao(array $corpo): void
{
    $campos = validar_sessao([
        'evento_id'   => ler_inteiro_positivo($corpo, 'evento_id', 'Evento'),
        'local_id'    => ler_inteiro_positivo($corpo, 'local_id', 'Espaço'),
        'titulo'      => ler_texto($corpo, 'titulo', 'Título', 1, LIMITE_TITULO),
        'descricao'   => ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO),
        'data'        => ler_data($corpo, 'data', 'Data'),
        'hora_inicio' => ler_hora($corpo, 'hora_inicio', 'Hora de início'),
        'hora_fim'    => ler_hora($corpo, 'hora_fim', 'Hora de término'),
        'vagas'       => ler_inteiro_positivo($corpo, 'vagas', 'Vagas'),
        'estado'      => 'ativa',
    ], 0);

    json_ok(montar_sessao(repo_inserir('sessoes', $campos)));
}

function acao_atualizar_sessao(array $corpo): void
{
    $id     = ler_inteiro_positivo($corpo, 'id', 'id');
    $sessao = obter_sessao_ou_falhar($id);

    $estado = $sessao['estado'];
    if (informado($corpo, 'estado')) {
        $estado = (string) $corpo['estado'];
        if (!in_array($estado, ['ativa', 'cancelada'], true)) {
            json_erro('Estado de sessão inválido. Use "ativa" ou "cancelada".');
        }
    }

    $campos = validar_sessao([
        'evento_id'   => informado($corpo, 'evento_id')   ? ler_inteiro_positivo($corpo, 'evento_id', 'Evento')     : (int) $sessao['evento_id'],
        'local_id'    => informado($corpo, 'local_id')    ? ler_inteiro_positivo($corpo, 'local_id', 'Espaço')      : (int) $sessao['local_id'],
        'titulo'      => informado($corpo, 'titulo')      ? ler_texto($corpo, 'titulo', 'Título', 1, LIMITE_TITULO) : $sessao['titulo'],
        'descricao'   => array_key_exists('descricao', $corpo)
            ? ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO)
            : $sessao['descricao'],
        'data'        => informado($corpo, 'data')        ? ler_data($corpo, 'data', 'Data')                    : $sessao['data'],
        'hora_inicio' => informado($corpo, 'hora_inicio') ? ler_hora($corpo, 'hora_inicio', 'Hora de início')   : $sessao['hora_inicio'],
        'hora_fim'    => informado($corpo, 'hora_fim')    ? ler_hora($corpo, 'hora_fim', 'Hora de término')     : $sessao['hora_fim'],
        'vagas'       => informado($corpo, 'vagas')       ? ler_inteiro_positivo($corpo, 'vagas', 'Vagas')      : (int) $sessao['vagas'],
        'estado'      => $estado,
    ], $id);

    json_ok(montar_sessao(repo_atualizar('sessoes', $id, $campos)));
}

function acao_deletar_sessao(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_sessao_ou_falhar($id);

    repo_atualizar('sessoes', $id, ['estado' => 'cancelada']);

    json_ok(['id' => $id]);
}

/**
 * Consulta de apoio ao formulário: avisa do conflito antes de o usuário salvar.
 * O aviso é conveniência; quem decide é a validação do POST.
 */
function acao_verificar_conflito(): void
{
    $local_id    = ler_inteiro_positivo($_GET, 'local_id', 'Espaço');
    $data        = ler_data($_GET, 'data', 'Data');
    $hora_inicio = ler_hora($_GET, 'hora_inicio', 'Hora de início');
    $hora_fim    = ler_hora($_GET, 'hora_fim', 'Hora de término');
    $sessao_id   = isset($_GET['sessao_id']) && $_GET['sessao_id'] !== ''
        ? ler_inteiro_positivo($_GET, 'sessao_id', 'sessao_id')
        : 0;

    obter_local_ou_falhar($local_id);

    if ($hora_fim <= $hora_inicio) {
        json_erro('O horário de término precisa ser posterior ao horário de início.');
    }

    $conflito = buscar_conflito($local_id, $data, $hora_inicio, $hora_fim, $sessao_id);

    json_ok([
        'conflito' => $conflito !== null,
        'sessao'   => $conflito,
        'mensagem' => $conflito ? mensagem_conflito($conflito) : null,
    ]);
}

/* =========================================================================
 * ROTEADOR
 * ====================================================================== */

$acao  = $_GET['action'] ?? '';
$corpo = json_decode(file_get_contents('php://input'), true);
if (!is_array($corpo)) {
    $corpo = [];
}

// Ações que alteram dados só aceitam POST.
$somente_post = [
    'criar_local', 'atualizar_local', 'deletar_local',
    'criar_evento', 'atualizar_evento', 'deletar_evento',
    'criar_sessao', 'atualizar_sessao', 'deletar_sessao',
];
if (in_array($acao, $somente_post, true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_erro('A ação "' . $acao . '" exige o método POST.', 405);
}

try {
    switch ($acao) {
        case 'listar_locais':      acao_listar_locais();          break;
        case 'criar_local':        acao_criar_local($corpo);      break;
        case 'atualizar_local':    acao_atualizar_local($corpo);  break;
        case 'deletar_local':      acao_deletar_local($corpo);    break;

        case 'listar_eventos':     acao_listar_eventos();         break;
        case 'criar_evento':       acao_criar_evento($corpo);     break;
        case 'atualizar_evento':   acao_atualizar_evento($corpo); break;
        case 'deletar_evento':     acao_deletar_evento($corpo);   break;

        case 'listar_sessoes':     acao_listar_sessoes();         break;
        case 'criar_sessao':       acao_criar_sessao($corpo);     break;
        case 'atualizar_sessao':   acao_atualizar_sessao($corpo); break;
        case 'deletar_sessao':     acao_deletar_sessao($corpo);   break;

        case 'verificar_conflito': acao_verificar_conflito();     break;

        default:
            json_erro('Ação desconhecida: ' . $acao, 404);
    }
} catch (Throwable $erro) {
    // O detalhe técnico fica no log do servidor; o usuário recebe algo legível.
    error_log('[api] ' . $erro->getMessage());
    json_erro('Erro interno ao processar a requisição.', 500);
}
