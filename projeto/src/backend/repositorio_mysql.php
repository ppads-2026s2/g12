<?php
/**
 * repositorio_mysql.php — persistência em MySQL (PDO).
 *
 * Grupo G12 — PPADS-2026s2
 *
 * Os nomes de tabela e de campo são os
 * do schema em projeto/migrations/001_criar_tabelas.sql. Filtros com função
 * (repo_filtrar) são aplicados em PHP depois do SELECT: o volume do sistema é
 * pequeno, e assim a regra de conflito continua escrita num lugar só (api.php).
 *
 * Tabelas e colunas aceitas ficam na lista abaixo — nada que vem de fora entra
 * num nome de coluna sem passar por ela.
 */

const REPO_COLUNAS = [
    'locais'  => ['nome', 'endereco', 'capacidade', 'ativo'],
    'eventos' => ['nome', 'descricao', 'data_inicio', 'data_fim', 'estado'],
    'sessoes' => ['evento_id', 'local_id', 'titulo', 'descricao', 'data',
                  'hora_inicio', 'hora_fim', 'vagas', 'estado'],
];

const REPO_INTEIROS = ['id', 'capacidade', 'ativo', 'evento_id', 'local_id', 'vagas'];

function repo_validar(string $tabela, array $campos = []): void
{
    if (!isset(REPO_COLUNAS[$tabela])) {
        throw new InvalidArgumentException("Tabela desconhecida: $tabela");
    }
    foreach (array_keys($campos) as $campo) {
        if (!in_array($campo, REPO_COLUNAS[$tabela], true)) {
            throw new InvalidArgumentException("Coluna desconhecida em $tabela: $campo");
        }
    }
}

/**
 * Deixa a linha do MySQL no formato que a api.php espera: inteiros como int e
 * horário como HH:MM (o TIME do MySQL devolve HH:MM:SS).
 */
function repo_normalizar(array $linha): array
{
    foreach (REPO_INTEIROS as $campo) {
        if (array_key_exists($campo, $linha)) {
            $linha[$campo] = (int) $linha[$campo];
        }
    }
    foreach (['hora_inicio', 'hora_fim'] as $campo) {
        if (isset($linha[$campo])) {
            $linha[$campo] = substr((string) $linha[$campo], 0, 5);
        }
    }

    return $linha;
}

/** Todos os registros de uma tabela, na ordem de inserção. */
function repo_tabela(string $tabela): array
{
    repo_validar($tabela);
    $linhas = db()->query("SELECT * FROM `$tabela` ORDER BY id")->fetchAll();

    return array_map('repo_normalizar', $linhas);
}

/** Um registro por id, ou null. */
function repo_buscar(string $tabela, int $id): ?array
{
    repo_validar($tabela);
    $consulta = db()->prepare("SELECT * FROM `$tabela` WHERE id = ?");
    $consulta->execute([$id]);
    $linha = $consulta->fetch();

    return $linha ? repo_normalizar($linha) : null;
}

/** Registros que atendem ao critério, preservando a ordem de inserção. */
function repo_filtrar(string $tabela, callable $criterio): array
{
    return array_values(array_filter(repo_tabela($tabela), $criterio));
}

/** Insere e devolve o registro gravado, já com id e criado_em. */
function repo_inserir(string $tabela, array $campos): array
{
    repo_validar($tabela, $campos);

    $colunas = implode(', ', array_map(fn(string $c): string => "`$c`", array_keys($campos)));
    $marcas  = implode(', ', array_fill(0, count($campos), '?'));

    $pdo = db();
    $pdo->prepare("INSERT INTO `$tabela` ($colunas) VALUES ($marcas)")
        ->execute(array_values($campos));

    return repo_buscar($tabela, (int) $pdo->lastInsertId());
}

/** Altera os campos informados de um registro. Devolve o registro atualizado. */
function repo_atualizar(string $tabela, int $id, array $campos): ?array
{
    repo_validar($tabela, $campos);

    if (repo_buscar($tabela, $id) === null) {
        return null;
    }

    if ($campos) {
        $atribuicoes = implode(', ', array_map(fn(string $c): string => "`$c` = ?", array_keys($campos)));
        db()->prepare("UPDATE `$tabela` SET $atribuicoes WHERE id = ?")
            ->execute([...array_values($campos), $id]);
    }

    return repo_buscar($tabela, $id);
}

/**
 * Altera todos os registros que atendem ao critério. Devolve quantos mudaram.
 * Usado no cancelamento em cascata das sessões de um evento.
 */
function repo_atualizar_muitos(string $tabela, callable $criterio, array $campos): int
{
    repo_validar($tabela, $campos);

    $ids = array_column(repo_filtrar($tabela, $criterio), 'id');
    if (!$ids || !$campos) {
        return 0;
    }

    $atribuicoes = implode(', ', array_map(fn(string $c): string => "`$c` = ?", array_keys($campos)));
    $marcas      = implode(', ', array_fill(0, count($ids), '?'));
    db()->prepare("UPDATE `$tabela` SET $atribuicoes WHERE id IN ($marcas)")
        ->execute([...array_values($campos), ...$ids]);

    return count($ids);
}
