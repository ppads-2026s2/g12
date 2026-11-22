<?php
/**
 * api.php — ponto de entrada único da API REST.
 *
 * Grupo G12 — PPADS-2026s2
 * Sprint 3: cadastro de espaços, eventos e sessões, conflito de uso do espaço
 * físico, login por papel e inscrições com fila de espera.
 * Sprint 4: presença (inscritos, não inscritos e EaD), materiais, certificados
 * e relatórios — em presencas.php, materiais.php, certificados.php e relatorios.php.
 *
 * Contrato de resposta:
 *   { "sucesso": true,  "dados": ... }
 *   { "sucesso": false, "erro": "mensagem legível" }
 *
 * Códigos: 200 ok · 400 dados inválidos · 401 sem login · 403 sem permissão
 *          404 não encontrado · 405 método incorreto · 409 conflito com o estado
 *          atual (espaço ocupado, presença já registrada...) · 413 arquivo grande
 *          demais · 500 erro interno
 *
 * Os dados vêm de repositorio.php (MySQL via PDO) — ver config.php.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/repositorio.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/inscricoes.php';
require_once __DIR__ . '/usuarios.php';
require_once __DIR__ . '/travas.php';
require_once __DIR__ . '/presencas.php';
require_once __DIR__ . '/materiais.php';
require_once __DIR__ . '/certificados.php';
require_once __DIR__ . '/relatorios.php';

const LIMITE_TITULO    = 120;
const LIMITE_ENDERECO  = 255;
const LIMITE_DESCRICAO = 2000;
const MAXIMO_INTEIRO   = 4294967295;   // INT UNSIGNED, o tipo das colunas numéricas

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

/**
 * Lê um campo como texto, recusando o que não é valor simples. O JSON do
 * navegador pode trazer lista, objeto ou booleano; converter isso com (string)
 * geraria "Array" (e um aviso do PHP que estragaria o JSON da resposta).
 * Campo ausente ou null vira "".
 */
function valor_escalar(array $dados, string $campo, string $rotulo): string
{
    $bruto = $dados[$campo] ?? null;

    if ($bruto === null) {
        return '';
    }
    if (is_bool($bruto) || !is_scalar($bruto)) {
        json_erro("O campo \"$rotulo\" tem um formato inválido.");
    }

    return (string) $bruto;
}

/** Filtro de texto vindo da URL (?estado=, ?q=): vazio quando não informado. */
function ler_filtro(string $campo, string $rotulo, int $max = LIMITE_TITULO): string
{
    $valor = trim(valor_escalar($_GET, $campo, $rotulo));
    if (tamanho_texto($valor) > $max) {
        json_erro("O filtro \"$rotulo\" aceita no máximo $max caracteres.");
    }

    return $valor;
}

function ler_texto(array $dados, string $campo, string $rotulo, int $min, int $max): string
{
    $valor   = trim(valor_escalar($dados, $campo, $rotulo));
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
    $valor = trim(valor_escalar($dados, $campo, $rotulo));
    if (tamanho_texto($valor) > $max) {
        json_erro("O campo \"$rotulo\" aceita no máximo $max caracteres.");
    }

    return $valor === '' ? null : $valor;
}

function ler_inteiro_positivo(array $dados, string $campo, string $rotulo): int
{
    $texto = valor_escalar($dados, $campo, $rotulo);

    if ($texto === '' || !preg_match('/^\d+$/', $texto)) {
        json_erro("O campo \"$rotulo\" precisa ser um número inteiro maior que zero.");
    }
    // Número gigante estouraria o INT UNSIGNED da coluna (erro 500 em vez de 400).
    if (strlen(ltrim($texto, '0')) > 10 || (int) $texto > MAXIMO_INTEIRO) {
        json_erro("O campo \"$rotulo\" tem um valor grande demais.");
    }
    $valor = (int) $texto;
    if ($valor <= 0) {
        json_erro("O campo \"$rotulo\" precisa ser um número inteiro maior que zero.");
    }

    return $valor;
}

function ler_data(array $dados, string $campo, string $rotulo): string
{
    $valor = trim(valor_escalar($dados, $campo, $rotulo));
    $data  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? DateTime::createFromFormat('!Y-m-d', $valor) : false;

    if (!$data || $data->format('Y-m-d') !== $valor || (int) $data->format('Y') < 1900) {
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
    $valor = trim(valor_escalar($dados, $campo, $rotulo));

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

/** Busca sem diferenciar maiúsculas de minúsculas nem acentos ("auditorio" acha "Auditório"). */
function normalizar_busca(string $texto): string
{
    $sem_acento = strtr($texto, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'ç' => 'c', 'Ç' => 'c', 'ñ' => 'n', 'Ñ' => 'n',
    ]);

    return strtolower(preg_replace('/[^A-Za-z0-9 ]+/', '', $sem_acento));
}

function filtro_texto_contem(string $busca, array $campos): bool
{
    $agulha = normalizar_busca($busca);

    foreach ($campos as $campo) {
        if (strpos(normalizar_busca($campo), $agulha) !== false) {
            return true;
        }
    }

    return false;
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

    $vagas       = (int) $linha['vagas'];
    $ocupacao    = inscr_ocupacao_por_sessao()[(int) $linha['id']] ?? ['confirmadas' => 0, 'espera' => 0];
    $usuario     = usuario_atual();
    $minha       = $usuario ? (inscr_situacao_do_usuario($usuario['id'])[(int) $linha['id']] ?? null) : null;

    return [
        'id'          => (int) $linha['id'],
        'titulo'      => $linha['titulo'],
        'descricao'   => $linha['descricao'],
        'data'        => $linha['data'],
        'hora_inicio' => $linha['hora_inicio'],
        'hora_fim'    => $linha['hora_fim'],
        'vagas'       => $vagas,
        'estado'      => $linha['estado'],
        'confirmadas'     => $ocupacao['confirmadas'],
        'em_espera'       => $ocupacao['espera'],
        'vagas_livres'    => max(0, $vagas - $ocupacao['confirmadas']),
        'minha_inscricao' => $minha,   // null, ou {estado: confirmada|espera, posicao}
        'ja_comecou'      => inscr_sessao_ja_comecou($linha),   // inscrição e cancelamento já encerrados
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
        'endereco'   => ler_texto($corpo, 'endereco', 'Endereço', 5, LIMITE_ENDERECO),
        'capacidade' => ler_inteiro_positivo($corpo, 'capacidade', 'Capacidade'),
        'ativo'      => 1,
    ]);

    json_ok(montar_local($local));
}

/**
 * Editar o espaço trava a linha dele: criar/editar sessões nesse espaço também a
 * travam, então a capacidade nunca é conferida contra um conjunto de sessões que
 * outra requisição está mudando ao mesmo tempo.
 */
function acao_atualizar_local(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_local_ou_falhar($id, false);   // 404 rápido, antes de abrir transação

    // Só a entrada é validada aqui; os valores "atuais" vêm da linha travada.
    $novo_nome       = informado($corpo, 'nome')       ? ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO)                : null;
    $novo_endereco   = informado($corpo, 'endereco')   ? ler_texto($corpo, 'endereco', 'Endereço', 5, LIMITE_ENDERECO)      : null;
    $nova_capacidade = informado($corpo, 'capacidade') ? ler_inteiro_positivo($corpo, 'capacidade', 'Capacidade')           : null;

    transacao(function (PDO $pdo) use ($id, $novo_nome, $novo_endereco, $nova_capacidade): void {
        $local = trv_travar_local($pdo, $id);

        $nome       = $novo_nome ?? $local['nome'];
        $endereco   = $novo_endereco ?? $local['endereco'];
        $capacidade = $nova_capacidade ?? (int) $local['capacidade'];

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
                throw new ErroNegocio(sprintf(
                    'A capacidade não pode cair para %d: %s já ocupa este espaço com mais vagas que isso. Ajuste a sessão antes.',
                    $capacidade,
                    implode('; ', $descricoes)
                ));
            }
        }

        repo_atualizar('locais', $id, [
            'nome'       => $nome,
            'endereco'   => $endereco,
            'capacidade' => $capacidade,
        ]);
    });

    json_ok(montar_local(repo_buscar('locais', $id)));
}

/**
 * Exclusão lógica: sessões antigas continuam apontando para um espaço válido.
 * Recusada se ainda há sessão ativa futura no espaço. A checagem roda com a linha
 * do espaço travada — quem cria ou move uma sessão para cá trava a mesma linha,
 * então não dá para "desativar" no mesmo instante em que uma sessão entra.
 */
function acao_deletar_local(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_local_ou_falhar($id, false);

    transacao(function (PDO $pdo) use ($id): void {
        $local = trv_travar_local($pdo, $id);

        $futuras = repo_filtrar(
            'sessoes',
            fn(array $s): bool => (int) $s['local_id'] === $id
                && $s['estado'] === 'ativa'
                && !inscr_sessao_ja_comecou($s)
        );

        if ($futuras) {
            $descricoes = array_map(
                fn(array $s): string => sprintf('"%s" (%s)', $s['titulo'], formatar_br($s['data'])),
                repo_ordenar($futuras, ['data', 'hora_inicio'])
            );
            throw new ErroNegocio(sprintf(
                'O espaço "%s" não pode ser desativado: ainda tem sessões ativas pela frente: %s. Cancele-as ou mude-as de espaço antes.',
                $local['nome'],
                implode('; ', $descricoes)
            ), 409);
        }

        repo_atualizar('locais', $id, ['ativo' => 0]);
    });

    json_ok(['id' => $id]);
}

/* =========================================================================
 * EVENTOS
 * ====================================================================== */

function acao_listar_eventos(): void
{
    $eventos = repo_tabela('eventos');

    $estado = ler_filtro('estado', 'Estado');
    if ($estado !== '') {
        if (!in_array($estado, ['ativo', 'cancelado'], true)) {
            json_erro('Estado de evento inválido. Use "ativo" ou "cancelado".');
        }
        $eventos = array_values(array_filter($eventos, fn(array $e): bool => $e['estado'] === $estado));
    }

    // Participante só enxerga eventos ativos.
    if ((usuario_atual()['papel'] ?? '') === PAPEL_PARTICIPANTE) {
        $eventos = array_values(array_filter($eventos, fn(array $e): bool => $e['estado'] === 'ativo'));
    }

    // Busca por texto (nome ou descrição) e por período: o evento entra se o seu
    // intervalo de datas cruza o intervalo pedido.
    $q = ler_filtro('q', 'Busca');
    if ($q !== '') {
        $eventos = array_values(array_filter($eventos, fn(array $e): bool =>
            filtro_texto_contem($q, [$e['nome'], (string) $e['descricao']])));
    }
    if (isset($_GET['data_de']) && $_GET['data_de'] !== '') {
        $de = ler_data($_GET, 'data_de', 'Data inicial');
        $eventos = array_values(array_filter($eventos, fn(array $e): bool => $e['data_fim'] >= $de));
    }
    if (isset($_GET['data_ate']) && $_GET['data_ate'] !== '') {
        $ate = ler_data($_GET, 'data_ate', 'Data final');
        $eventos = array_values(array_filter($eventos, fn(array $e): bool => $e['data_inicio'] <= $ate));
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
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_evento_ou_falhar($id);   // 404 rápido, antes de abrir transação

    // Só a entrada é validada aqui; os valores "atuais" vêm da linha travada.
    $novo_nome   = informado($corpo, 'nome')        ? ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO)   : null;
    $novo_inicio = informado($corpo, 'data_inicio') ? ler_data($corpo, 'data_inicio', 'Data de início')     : null;
    $novo_fim    = informado($corpo, 'data_fim')    ? ler_data($corpo, 'data_fim', 'Data de término')       : null;
    $muda_descr  = array_key_exists('descricao', $corpo);
    $nova_descr  = $muda_descr ? ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO) : null;

    // A linha do evento fica travada até o fim: criar/mover sessão dentro do evento
    // trava a mesma linha, então a janela é conferida contra sessões que não
    // mudam enquanto isso.
    transacao(function (PDO $pdo) use ($id, $novo_nome, $novo_inicio, $novo_fim, $muda_descr, $nova_descr): void {
        $evento = trv_travar_evento($pdo, $id);

        $nome        = $novo_nome ?? $evento['nome'];
        $data_inicio = $novo_inicio ?? $evento['data_inicio'];
        $data_fim    = $novo_fim ?? $evento['data_fim'];
        $descricao   = $muda_descr ? $nova_descr : $evento['descricao'];

        if ($data_fim < $data_inicio) {
            throw new ErroNegocio('A data de término não pode ser anterior à data de início.');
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
            throw new ErroNegocio(sprintf(
                'O novo período (%s a %s) deixaria estas sessões fora da janela do evento: %s. Ajuste as sessões antes.',
                formatar_br($data_inicio),
                formatar_br($data_fim),
                implode('; ', $descricoes)
            ));
        }

        repo_atualizar('eventos', $id, [
            'nome'        => $nome,
            'descricao'   => $descricao,
            'data_inicio' => $data_inicio,
            'data_fim'    => $data_fim,
        ]);
    });

    json_ok(montar_evento(repo_buscar('eventos', $id)));
}

/**
 * Cancela o evento e, em cascata, suas sessões e as inscrições delas. Nunca apaga
 * o registro: sessões canceladas deixam de reservar o espaço mas continuam no
 * histórico. Tudo numa transação só — ou o evento inteiro cancela, ou nada.
 *
 * Ordem dos locks: evento, depois as sessões em ordem crescente de id (ver
 * travas.php). Inscrever-se trava uma sessão por vez, então não forma ciclo.
 */
function acao_deletar_evento(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_evento_ou_falhar($id);

    $resultado = transacao(function (PDO $pdo) use ($id): array {
        trv_travar_evento($pdo, $id);
        $sessoes = trv_travar_sessoes_do_evento($pdo, $id);

        $cancelar = $pdo->prepare("UPDATE sessoes SET estado = 'cancelada' WHERE id = ?");
        $canceladas   = 0;
        $inscricoes   = 0;
        foreach ($sessoes as $sessao) {
            if ($sessao['estado'] === 'cancelada') {
                continue;   // já cancelada: suas inscrições foram canceladas na ocasião
            }
            $cancelar->execute([(int) $sessao['id']]);
            $inscricoes += inscr_cancelar_todas_da_sessao($pdo, (int) $sessao['id']);
            $canceladas++;
        }

        $pdo->prepare("UPDATE eventos SET estado = 'cancelado' WHERE id = ?")->execute([$id]);

        return ['id' => $id, 'sessoes_canceladas' => $canceladas, 'inscricoes_canceladas' => $inscricoes];
    });

    json_ok($resultado);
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
    $estado = ler_filtro('estado', 'Estado');
    if ($estado !== '') {
        if (!in_array($estado, ['ativa', 'cancelada'], true)) {
            json_erro('Estado de sessão inválido. Use "ativa" ou "cancelada".');
        }
        $sessoes = array_filter($sessoes, fn(array $s): bool => $s['estado'] === $estado);
    }

    // Participante só enxerga sessões ativas de eventos ativos.
    if ((usuario_atual()['papel'] ?? '') === PAPEL_PARTICIPANTE) {
        $eventos_ativos = array_column(
            repo_filtrar('eventos', fn(array $e): bool => $e['estado'] === 'ativo'),
            'id'
        );
        $sessoes = array_filter($sessoes, fn(array $s): bool =>
            $s['estado'] === 'ativa' && in_array((int) $s['evento_id'], array_map('intval', $eventos_ativos), true));
    }

    // Filtros do catálogo.
    if (isset($_GET['data']) && $_GET['data'] !== '') {
        $dia = ler_data($_GET, 'data', 'Data');
        $sessoes = array_filter($sessoes, fn(array $s): bool => $s['data'] === $dia);
    }
    if (isset($_GET['data_de']) && $_GET['data_de'] !== '') {
        $de = ler_data($_GET, 'data_de', 'Data inicial');
        $sessoes = array_filter($sessoes, fn(array $s): bool => $s['data'] >= $de);
    }
    if (isset($_GET['data_ate']) && $_GET['data_ate'] !== '') {
        $ate = ler_data($_GET, 'data_ate', 'Data final');
        $sessoes = array_filter($sessoes, fn(array $s): bool => $s['data'] <= $ate);
    }
    $q = ler_filtro('q', 'Busca');
    if ($q !== '') {
        // A busca vale para título, descrição e nome do evento da sessão.
        $nomes_eventos = array_column(repo_tabela('eventos'), 'nome', 'id');
        $sessoes = array_filter($sessoes, fn(array $s): bool =>
            filtro_texto_contem($q, [
                $s['titulo'],
                (string) $s['descricao'],
                (string) ($nomes_eventos[(int) $s['evento_id']] ?? ''),
            ]));
    }
    if (($_GET['com_vagas'] ?? '') === '1') {
        $ocupacao = inscr_ocupacao_por_sessao();
        $sessoes = array_filter($sessoes, fn(array $s): bool =>
            (int) $s['vagas'] > ($ocupacao[(int) $s['id']]['confirmadas'] ?? 0));
    }
    if (($_GET['futuras'] ?? '') === '1') {
        $sessoes = array_filter($sessoes, fn(array $s): bool => !inscr_sessao_ja_comecou($s));
    }

    $ordenadas = repo_ordenar(array_values($sessoes), ['data', 'hora_inicio', 'titulo']);

    json_ok(array_map('montar_sessao', $ordenadas));
}

/**
 * Regras de uma sessão, aplicadas DENTRO da transação, com evento, espaço(s) e
 * sessão já travados (ordem em travas.php). Usada na criação e na edição, para as
 * duas seguirem as mesmas regras. Lança ErroNegocio (a transação é desfeita).
 *
 * Tudo aqui decide com as linhas travadas ($atual, $evento, $local), nunca com
 * leituras feitas antes do lock. As leituras comuns (buscar_conflito, contagem de
 * inscrições) acontecem depois dos locks, então enxergam o que já foi confirmado.
 *
 * @param array      $campos valores finais que serão gravados
 * @param array|null $atual  linha travada da sessão (null na criação)
 * @param array      $evento linha travada do evento de destino
 * @param array      $local  linha travada do espaço de destino
 */
function validar_sessao(PDO $pdo, array $campos, ?array $atual, array $evento, array $local): void
{
    $id_atual = $atual ? (int) $atual['id'] : 0;
    $ativa    = $campos['estado'] === 'ativa';

    if ($campos['hora_fim'] <= $campos['hora_inicio']) {
        throw new ErroNegocio('O horário de término precisa ser posterior ao horário de início.');
    }

    // Cancelar sempre é permitido: não exige evento ativo, espaço ativo nem janela.
    if ($ativa) {
        // Cobre também a reativação: sessão cancelada não volta em evento cancelado.
        if ($evento['estado'] === 'cancelado') {
            throw new ErroNegocio('O evento "' . $evento['nome'] . '" está cancelado e não aceita sessões ativas.');
        }
        if ((int) $local['ativo'] !== 1) {
            throw new ErroNegocio('Este espaço está desativado e não pode receber sessões.');
        }
        if ($campos['data'] < $evento['data_inicio'] || $campos['data'] > $evento['data_fim']) {
            throw new ErroNegocio(sprintf(
                'A data %s está fora do período do evento "%s" (%s a %s).',
                formatar_br($campos['data']),
                $evento['nome'],
                formatar_br($evento['data_inicio']),
                formatar_br($evento['data_fim'])
            ));
        }
        if ($campos['vagas'] > (int) $local['capacidade']) {
            throw new ErroNegocio(sprintf(
                'O %s tem capacidade para %d pessoas; a sessão pede %d vagas.',
                $local['nome'],
                (int) $local['capacidade'],
                $campos['vagas']
            ));
        }
    }

    // Sessões no passado e remarcação.
    $mudou_horario = !$atual
        || $campos['data'] !== $atual['data']
        || $campos['hora_inicio'] !== $atual['hora_inicio']
        || $campos['hora_fim'] !== $atual['hora_fim'];

    if ($mudou_horario) {
        if ($atual && inscr_sessao_ja_comecou($atual)) {
            throw new ErroNegocio('Esta sessão já começou; não é possível mudar data ou horário. Cancele-a, se for o caso.', 409);
        }
        if ($ativa && inscr_sessao_ja_comecou($campos)) {
            throw new ErroNegocio('A data e o horário de início já passaram; escolha um horário futuro.');
        }
        // Remarcar com gente inscrita deixaria cada participante com um horário
        // que ele não escolheu (e sem checagem de sobreposição). Cancela-se a
        // sessão e cria-se outra: quem quiser, se inscreve de novo.
        if ($atual && $ativa && inscr_contar_ativas($pdo, $id_atual) > 0) {
            throw new ErroNegocio(
                'Esta sessão já tem inscritos (ou fila de espera), então data e horário não podem mudar. '
                . 'Cancele a sessão e crie outra no novo horário.',
                409
            );
        }
    }

    // Vagas: nunca abaixo de quem já está confirmado.
    if ($atual && $ativa && $campos['vagas'] < (int) $atual['vagas']) {
        $confirmadas = inscr_contar_confirmadas($pdo, $id_atual);
        if ($campos['vagas'] < $confirmadas) {
            throw new ErroNegocio(sprintf(
                'Não é possível reduzir as vagas para %d: já há %d inscrições confirmadas nesta sessão.',
                $campos['vagas'],
                $confirmadas
            ), 409);
        }
    }

    // Sessão cancelada não reserva espaço, então não precisa da checagem. A
    // reativação passa por ela: o horário pode ter sido ocupado nesse meio tempo.
    // O espaço está travado, então ninguém grava um conflito entre esta leitura
    // e o INSERT/UPDATE que vem a seguir.
    if ($ativa) {
        $conflito = buscar_conflito(
            $campos['local_id'],
            $campos['data'],
            $campos['hora_inicio'],
            $campos['hora_fim'],
            $id_atual
        );
        if ($conflito) {
            throw new ErroNegocio(mensagem_conflito($conflito), 409);
        }
    }
}

/** Só as colunas graváveis de uma linha de sessão (sem id nem criado_em). */
function campos_gravaveis_da_sessao(array $linha): array
{
    return array_intersect_key($linha, array_flip(REPO_COLUNAS['sessoes']));
}

/**
 * Criar sessão: trava evento -> espaço e só então confere conflito e grava.
 *
 * A linha do evento é travada com FOR UPDATE (e não FOR SHARE) por duas razões:
 * o MariaDB do hospedeiro não aceita FOR SHARE, e FOR UPDATE também serializa
 * com a edição do período e o cancelamento do evento — que travam a mesma linha
 * —, de modo que não nasce sessão ativa dentro de um evento que está sendo
 * cancelado ou encurtado.
 */
function acao_criar_sessao(array $corpo): void
{
    $campos = [
        'evento_id'   => ler_inteiro_positivo($corpo, 'evento_id', 'Evento'),
        'local_id'    => ler_inteiro_positivo($corpo, 'local_id', 'Espaço'),
        'titulo'      => ler_texto($corpo, 'titulo', 'Título', 1, LIMITE_TITULO),
        'descricao'   => ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO),
        'data'        => ler_data($corpo, 'data', 'Data'),
        'hora_inicio' => ler_hora($corpo, 'hora_inicio', 'Hora de início'),
        'hora_fim'    => ler_hora($corpo, 'hora_fim', 'Hora de término'),
        'vagas'       => ler_inteiro_positivo($corpo, 'vagas', 'Vagas'),
        'estado'      => 'ativa',
    ];

    $id = transacao(function (PDO $pdo) use ($campos): int {
        $evento = trv_travar_evento($pdo, $campos['evento_id']);
        $local  = trv_travar_local($pdo, $campos['local_id']);

        validar_sessao($pdo, $campos, null, $evento, $local);

        return (int) repo_inserir('sessoes', $campos)['id'];
    });

    json_ok(montar_sessao(repo_buscar('sessoes', $id)));
}

/**
 * Editar sessão. Ordem dos locks: evento(s) -> espaço(s) -> sessão (cada grupo em
 * ordem crescente de id), depois inscrições. Como o espaço e o evento da sessão
 * só são conhecidos lendo a sessão, uma leitura prévia (sem lock, fora da
 * transação) diz o que travar; depois de travar a sessão confere-se que ela
 * continua apontando para linhas já travadas — se outra requisição a moveu nesse
 * intervalo, recusa-se com 409 em vez de decidir com lock insuficiente.
 */
function acao_atualizar_sessao(array $corpo): void
{
    $id     = ler_inteiro_positivo($corpo, 'id', 'id');
    $previa = obter_sessao_ou_falhar($id);

    // Só o que veio no corpo é validado e entra em $mudancas; o resto vem da
    // linha travada, dentro da transação.
    $mudancas = [];
    if (informado($corpo, 'evento_id')) {
        $mudancas['evento_id'] = ler_inteiro_positivo($corpo, 'evento_id', 'Evento');
    }
    if (informado($corpo, 'local_id')) {
        $mudancas['local_id'] = ler_inteiro_positivo($corpo, 'local_id', 'Espaço');
    }
    if (informado($corpo, 'titulo')) {
        $mudancas['titulo'] = ler_texto($corpo, 'titulo', 'Título', 1, LIMITE_TITULO);
    }
    if (array_key_exists('descricao', $corpo)) {
        $mudancas['descricao'] = ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO);
    }
    if (informado($corpo, 'data')) {
        $mudancas['data'] = ler_data($corpo, 'data', 'Data');
    }
    if (informado($corpo, 'hora_inicio')) {
        $mudancas['hora_inicio'] = ler_hora($corpo, 'hora_inicio', 'Hora de início');
    }
    if (informado($corpo, 'hora_fim')) {
        $mudancas['hora_fim'] = ler_hora($corpo, 'hora_fim', 'Hora de término');
    }
    if (informado($corpo, 'vagas')) {
        $mudancas['vagas'] = ler_inteiro_positivo($corpo, 'vagas', 'Vagas');
    }
    if (informado($corpo, 'estado')) {
        $estado = valor_escalar($corpo, 'estado', 'Estado');
        if (!in_array($estado, ['ativa', 'cancelada'], true)) {
            json_erro('Estado de sessão inválido. Use "ativa" ou "cancelada".');
        }
        $mudancas['estado'] = $estado;
    }

    $eventos_a_travar = [(int) $previa['evento_id'], $mudancas['evento_id'] ?? (int) $previa['evento_id']];
    $locais_a_travar  = [(int) $previa['local_id'],  $mudancas['local_id']  ?? (int) $previa['local_id']];

    transacao(function (PDO $pdo) use ($id, $mudancas, $eventos_a_travar, $locais_a_travar): void {
        $eventos = trv_travar_eventos($pdo, $eventos_a_travar);
        $locais  = trv_travar_locais($pdo, $locais_a_travar);
        $atual   = trv_travar_sessao($pdo, $id);   // relida já com tudo travado

        if (!isset($eventos[(int) $atual['evento_id']]) || !isset($locais[(int) $atual['local_id']])) {
            throw new ErroNegocio('A sessão foi alterada por outra requisição enquanto você editava. Recarregue e tente de novo.', 409);
        }

        $campos = array_merge(campos_gravaveis_da_sessao($atual), $mudancas);

        // Cancelar leva as inscrições junto, na mesma transação: não sobra
        // inscrição ativa em sessão cancelada.
        if ($campos['estado'] === 'cancelada' && $atual['estado'] !== 'cancelada') {
            inscr_cancelar_todas_da_sessao($pdo, $id);
        }

        validar_sessao($pdo, $campos, $atual, $eventos[$campos['evento_id']], $locais[$campos['local_id']]);

        repo_atualizar('sessoes', $id, $campos);

        // Mais vagas liberam a fila de espera, na mesma transação.
        if ($campos['estado'] === 'ativa' && $campos['vagas'] > (int) $atual['vagas']) {
            inscr_promover_fila($pdo, $id, $campos['vagas']);
        }
    });

    json_ok(montar_sessao(repo_buscar('sessoes', $id)));
}

/**
 * Cancelamento (exclusão lógica) da sessão e de todas as inscrições dela, numa
 * transação só. Só trava a sessão: não precisa de evento nem espaço, e um único
 * lock não forma ciclo com nenhuma outra operação.
 */
function acao_deletar_sessao(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    obter_sessao_ou_falhar($id);

    $inscricoes = transacao(function (PDO $pdo) use ($id): int {
        $sessao = trv_travar_sessao($pdo, $id);
        if ($sessao['estado'] === 'cancelada') {
            return 0;   // já cancelada: nada a fazer
        }

        $pdo->prepare("UPDATE sessoes SET estado = 'cancelada' WHERE id = ?")->execute([$id]);

        return inscr_cancelar_todas_da_sessao($pdo, $id);
    });

    json_ok(['id' => $id, 'inscricoes_canceladas' => $inscricoes]);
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
if (!is_string($acao)) {   // ?action[]=x chegaria como lista
    $acao = '';
}
$corpo = json_decode(file_get_contents('php://input'), true);
if (!is_array($corpo)) {
    $corpo = [];
}

// Ações que alteram dados só aceitam POST.
$somente_post = [
    'login', 'logout',
    'criar_local', 'atualizar_local', 'deletar_local',
    'criar_evento', 'atualizar_evento', 'deletar_evento',
    'criar_sessao', 'atualizar_sessao', 'deletar_sessao',
    'inscrever', 'cancelar_inscricao', 'remover_inscricao',
    'criar_usuario', 'atualizar_usuario',
    'registrar_presenca', 'checkin_codigo', 'registrar_avulso', 'remover_presenca',
    'configurar_transmissao', 'validar_ead', 'registrar_ead',
    'enviar_material', 'atualizar_material', 'remover_material',
    'adicionar_colaborador', 'remover_colaborador', 'emitir_certificados',
];
if (in_array($acao, $somente_post, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_erro('A ação "' . $acao . '" exige o método POST.', 405);
    }
    // Trava contra CSRF: um formulário de outro site não consegue mandar este
    // cabeçalho (exigiria autorização CORS, que esta API não concede).
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
        json_erro('Requisição recusada.', 403);
    }
}

// Quem pode fazer o quê. Ação que não está em nenhuma lista é negada.
const ACOES_PUBLICAS      = ['login', 'logout', 'sessao_atual', 'validar_certificado'];
const ACOES_LOGADO        = ['listar_locais', 'listar_eventos', 'listar_sessoes', 'baixar_material'];
const ACOES_ORGANIZADOR   = [
    'criar_local', 'atualizar_local', 'deletar_local',
    'criar_evento', 'atualizar_evento', 'deletar_evento',
    'criar_sessao', 'atualizar_sessao', 'deletar_sessao',
    'verificar_conflito', 'listar_inscricoes', 'remover_inscricao',
    // Sprint 4 — presença
    'listar_presencas', 'registrar_presenca', 'checkin_codigo', 'registrar_avulso',
    'remover_presenca', 'configurar_transmissao', 'validar_ead',
    // Sprint 4 — materiais, certificados e relatórios
    'listar_materiais', 'enviar_material', 'atualizar_material', 'remover_material',
    'listar_certificados', 'adicionar_colaborador', 'remover_colaborador', 'emitir_certificados',
    'relatorio_geral', 'relatorio_evento', 'relatorio_sessao',
];
const ACOES_PARTICIPANTE  = [
    'inscrever', 'cancelar_inscricao', 'minhas_inscricoes',
    'minhas_transmissoes', 'registrar_ead',   // Sprint 4 — EaD
    'materiais_publicados', 'meus_certificados',
];
const ACOES_ADMIN         = ['listar_usuarios', 'criar_usuario', 'atualizar_usuario'];

try {
    if (in_array($acao, ACOES_ADMIN, true)) {
        exigir_papel(PAPEL_ADMIN);
    } elseif (in_array($acao, ACOES_ORGANIZADOR, true)) {
        $organizador = exigir_papel(PAPEL_ORGANIZADOR);
    } elseif (in_array($acao, ACOES_PARTICIPANTE, true)) {
        $participante = exigir_papel(PAPEL_PARTICIPANTE);
    } elseif (in_array($acao, ACOES_LOGADO, true)) {
        exigir_login();
    } elseif (!in_array($acao, ACOES_PUBLICAS, true)) {
        json_erro('Ação desconhecida: ' . $acao, 404);
    }

    switch ($acao) {
        case 'login':              acao_login($corpo);            break;
        case 'logout':             acao_logout();                 break;
        case 'sessao_atual':       acao_sessao_atual();           break;

        case 'inscrever':          acao_inscrever($corpo, $participante);           break;
        case 'cancelar_inscricao': acao_cancelar_inscricao($corpo, $participante);  break;
        case 'minhas_inscricoes':  acao_minhas_inscricoes($participante);           break;
        case 'listar_inscricoes':  acao_listar_inscricoes();                        break;
        case 'remover_inscricao':  acao_remover_inscricao($corpo);                  break;

        case 'listar_usuarios':    acao_listar_usuarios();                          break;
        case 'criar_usuario':      acao_criar_usuario($corpo);                      break;
        case 'atualizar_usuario':  acao_atualizar_usuario($corpo);                  break;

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

        // Sprint 4 — presença (presencas.php)
        case 'listar_presencas':       acao_listar_presencas();                          break;
        case 'registrar_presenca':     acao_registrar_presenca($corpo, $organizador);    break;
        case 'checkin_codigo':         acao_checkin_codigo($corpo, $organizador);        break;
        case 'registrar_avulso':       acao_registrar_avulso($corpo, $organizador);      break;
        case 'remover_presenca':       acao_remover_presenca($corpo, $organizador);      break;
        case 'configurar_transmissao': acao_configurar_transmissao($corpo);              break;
        case 'validar_ead':            acao_validar_ead($corpo, $organizador);           break;
        case 'minhas_transmissoes':    acao_minhas_transmissoes($participante);          break;
        case 'registrar_ead':          acao_registrar_ead($corpo, $participante);        break;

        // Sprint 4 — materiais (materiais.php)
        case 'listar_materiais':       acao_listar_materiais();                          break;
        case 'enviar_material':        acao_enviar_material($organizador);               break;
        case 'atualizar_material':     acao_atualizar_material($corpo);                  break;
        case 'remover_material':       acao_remover_material($corpo);                    break;
        case 'materiais_publicados':   acao_materiais_publicados();                      break;
        case 'baixar_material':        acao_baixar_material(usuario_atual());            break;

        // Sprint 4 — certificados (certificados.php)
        case 'listar_certificados':    acao_listar_certificados();                       break;
        case 'adicionar_colaborador':  acao_adicionar_colaborador($corpo);               break;
        case 'remover_colaborador':    acao_remover_colaborador($corpo);                 break;
        case 'emitir_certificados':    acao_emitir_certificados($corpo, $organizador);   break;
        case 'meus_certificados':      acao_meus_certificados($participante);            break;
        case 'validar_certificado':    acao_validar_certificado();                       break;

        // Sprint 4 — relatórios (relatorios.php)
        case 'relatorio_geral':        acao_relatorio_geral();                           break;
        case 'relatorio_evento':       acao_relatorio_evento();                          break;
        case 'relatorio_sessao':       acao_relatorio_sessao();                          break;

        default:
            json_erro('Ação desconhecida: ' . $acao, 404);
    }
} catch (ErroNegocio $erro) {
    // Regra violada dentro de uma transação (já desfeita pelo rollback).
    json_erro($erro->getMessage(), $erro->getCode() ?: 400);
} catch (Throwable $erro) {
    // O detalhe técnico fica no log do servidor; o usuário recebe algo legível.
    error_log('[api] ' . $erro->getMessage());
    json_erro('Erro interno ao processar a requisição.', 500);
}
