<?php
/**
 * repositorio.php — camada de persistência ATIVA nesta entrega.
 *
 * Grupo G12 — PPADS-2026s2
 *
 * Guarda os registros num arquivo JSON local (dados.json) em vez de um banco de
 * dados, para a aplicação rodar em qualquer instalação de PHP — sem extensão de
 * banco, sem servidor de SGBD, sem configuração. A implementação em SQLite/PDO
 * continua no projeto, em config.php, apenas desativada.
 *
 * Os nomes de tabela e de campo são os mesmos do schema SQL. Assim o resto do
 * código não sabe qual das duas camadas está no ar, e voltar para o SQLite não
 * exige reescrever regra nenhuma.
 *
 * Tabelas: locais · eventos · sessoes
 */

const ARQUIVO_DADOS = __DIR__ . '/dados.json';

/**
 * Registros de demonstração, gravados quando o arquivo ainda não existe.
 *
 * As sessões 1 e 3 ocupam o mesmo horário em espaços diferentes (aceito).
 * As sessões 1 e 2 ocupam o mesmo espaço em horários encostados (aceito).
 */
function repo_estado_inicial(): array
{
    $agora = date('Y-m-d H:i:s');

    return [
        'sequencias' => ['locais' => 2, 'eventos' => 2, 'sessoes' => 4],
        'locais' => [
            ['id' => 1, 'nome' => 'Auditório Central', 'endereco' => 'Rua da Consolação, 930 — Prédio 1', 'capacidade' => 120, 'ativo' => 1, 'criado_em' => $agora],
            ['id' => 2, 'nome' => 'Sala 301',          'endereco' => 'Rua da Consolação, 930 — Prédio 2', 'capacidade' => 40,  'ativo' => 1, 'criado_em' => $agora],
        ],
        'eventos' => [
            ['id' => 1, 'nome' => 'Semana da FCI',      'descricao' => 'Semana acadêmica da Faculdade de Computação e Informática.', 'data_inicio' => '2026-10-13', 'data_fim' => '2026-10-17', 'estado' => 'ativo', 'criado_em' => $agora],
            ['id' => 2, 'nome' => 'Ciclo de Segurança', 'descricao' => 'Encontros sobre segurança da informação.',                   'data_inicio' => '2026-11-03', 'data_fim' => '2026-11-05', 'estado' => 'ativo', 'criado_em' => $agora],
        ],
        'sessoes' => [
            ['id' => 1, 'evento_id' => 1, 'local_id' => 1, 'titulo' => 'Palestra de Segurança',    'descricao' => 'Boas práticas de segurança da informação.', 'data' => '2026-10-15', 'hora_inicio' => '14:00', 'hora_fim' => '16:00', 'vagas' => 50, 'estado' => 'ativa', 'criado_em' => $agora],
            ['id' => 2, 'evento_id' => 1, 'local_id' => 1, 'titulo' => 'Workshop de IA',           'descricao' => 'Prática com modelos de linguagem.',         'data' => '2026-10-15', 'hora_inicio' => '16:30', 'hora_fim' => '18:00', 'vagas' => 50, 'estado' => 'ativa', 'criado_em' => $agora],
            ['id' => 3, 'evento_id' => 1, 'local_id' => 2, 'titulo' => 'Mesa-redonda de Carreira', 'descricao' => 'Conversa com profissionais da área.',       'data' => '2026-10-15', 'hora_inicio' => '14:00', 'hora_fim' => '16:00', 'vagas' => 30, 'estado' => 'ativa', 'criado_em' => $agora],
            ['id' => 4, 'evento_id' => 2, 'local_id' => 1, 'titulo' => 'Panorama de Ameaças',     'descricao' => 'Abertura do ciclo, com casos recentes.',    'data' => '2026-11-03', 'hora_inicio' => '19:00', 'hora_fim' => '21:00', 'vagas' => 80, 'estado' => 'ativa', 'criado_em' => $agora],
        ],
    ];
}

/**
 * Estado em memória, carregado do arquivo no primeiro acesso da requisição.
 * Devolvido por referência para as funções de escrita alterarem o mesmo array.
 */
function &repo_estado(): array
{
    static $dados = null;

    if ($dados === null) {
        $dados = null;
        if (is_file(ARQUIVO_DADOS)) {
            $lido = json_decode((string) file_get_contents(ARQUIVO_DADOS), true);
            if (is_array($lido) && isset($lido['locais'], $lido['eventos'], $lido['sessoes'], $lido['sequencias'])) {
                $dados = $lido;
            }
        }
        if ($dados === null) {
            $dados = repo_estado_inicial();
            repo_gravar($dados);
        }
    }

    return $dados;
}

/** Grava o arquivo inteiro. LOCK_EX evita duas requisições escrevendo ao mesmo tempo. */
function repo_gravar(array $dados): void
{
    $json = json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents(ARQUIVO_DADOS, $json, LOCK_EX) === false) {
        throw new RuntimeException('Não foi possível gravar ' . ARQUIVO_DADOS);
    }
}

/** Todos os registros de uma tabela. */
function repo_tabela(string $tabela): array
{
    $dados = &repo_estado();

    return $dados[$tabela];
}

/** Um registro por id, ou null. */
function repo_buscar(string $tabela, int $id): ?array
{
    foreach (repo_tabela($tabela) as $registro) {
        if ((int) $registro['id'] === $id) {
            return $registro;
        }
    }

    return null;
}

/** Registros que atendem ao critério, preservando a ordem de inserção. */
function repo_filtrar(string $tabela, callable $criterio): array
{
    return array_values(array_filter(repo_tabela($tabela), $criterio));
}

/** Insere gerando o próximo id da tabela. Devolve o registro gravado. */
function repo_inserir(string $tabela, array $campos): array
{
    $dados = &repo_estado();

    $id = ++$dados['sequencias'][$tabela];
    $registro = array_merge(['id' => $id], $campos, ['criado_em' => date('Y-m-d H:i:s')]);

    $dados[$tabela][] = $registro;
    repo_gravar($dados);

    return $registro;
}

/** Altera os campos informados de um registro. Devolve o registro atualizado. */
function repo_atualizar(string $tabela, int $id, array $campos): ?array
{
    $dados = &repo_estado();

    foreach ($dados[$tabela] as $posicao => $registro) {
        if ((int) $registro['id'] === $id) {
            $dados[$tabela][$posicao] = array_merge($registro, $campos);
            repo_gravar($dados);

            return $dados[$tabela][$posicao];
        }
    }

    return null;
}

/**
 * Altera todos os registros que atendem ao critério. Devolve quantos mudaram.
 * Usado no cancelamento em cascata das sessões de um evento.
 */
function repo_atualizar_muitos(string $tabela, callable $criterio, array $campos): int
{
    $dados = &repo_estado();
    $alterados = 0;

    foreach ($dados[$tabela] as $posicao => $registro) {
        if ($criterio($registro)) {
            $dados[$tabela][$posicao] = array_merge($registro, $campos);
            $alterados++;
        }
    }

    if ($alterados > 0) {
        repo_gravar($dados);
    }

    return $alterados;
}

/**
 * Ordena uma lista de registros por um ou mais campos, como o ORDER BY do SQL.
 *
 * @param string[] $campos nomes de campo, na ordem de precedência
 */
function repo_ordenar(array $registros, array $campos): array
{
    usort($registros, function (array $a, array $b) use ($campos): int {
        foreach ($campos as $campo) {
            $comparacao = is_numeric($a[$campo]) && is_numeric($b[$campo])
                ? $a[$campo] <=> $b[$campo]
                : strcasecmp((string) $a[$campo], (string) $b[$campo]);
            if ($comparacao !== 0) {
                return $comparacao;
            }
        }

        return 0;
    });

    return $registros;
}
