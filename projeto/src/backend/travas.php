<?php
/**
 * travas.php — travas de linha (SELECT ... FOR UPDATE) usadas na gestão do organizador.
 *
 * Grupo G12 — PPADS-2026s2
 *
 * ---------------------------------------------------------------------------
 * ORDEM GLOBAL DOS LOCKS (sempre esta, em toda transação, para não haver deadlock):
 *
 *     evento  ->  espaço  ->  sessão  ->  usuário  ->  linhas de inscricoes
 *
 * inscricoes.php (participante) só usa  sessão -> usuário -> inscrições, que é
 * um sufixo desta ordem; por isso a gestão e a inscrição nunca formam um ciclo.
 * Quando uma operação precisa de mais de uma linha do mesmo nível (dois eventos,
 * dois espaços, várias sessões), as linhas são travadas em ordem CRESCENTE de id.
 *
 * Regra de ouro: só decida com dados lidos DEPOIS do lock. Por isso estas funções
 * devolvem a linha já travada, e o chamador usa essa linha — nunca uma leitura
 * feita antes da transação.
 *
 * Atenção ao nível de isolamento (REPEATABLE READ no InnoDB): um SELECT comum
 * dentro da transação enxerga a "foto" tirada na PRIMEIRA leitura comum. Leituras
 * com FOR UPDATE não tiram foto (leem o dado mais recente). Então a transação
 * deve conseguir todos os locks primeiro; só depois vêm as leituras comuns
 * (buscar_conflito, contagens), que assim já enxergam tudo o que foi confirmado
 * por quem segurava o lock antes.
 * ---------------------------------------------------------------------------
 */

/** Trava um evento. Lança 404 se não existir. */
function trv_travar_evento(PDO $pdo, int $id): array
{
    $consulta = $pdo->prepare('SELECT * FROM eventos WHERE id = ? FOR UPDATE');
    $consulta->execute([$id]);
    $linha = $consulta->fetch();

    if (!$linha) {
        throw new ErroNegocio('Evento não encontrado.', 404);
    }

    return repo_normalizar($linha);
}

/**
 * Trava vários eventos em ordem crescente de id (ver o topo do arquivo).
 *
 * @param int[] $ids
 * @return array<int, array> linhas travadas, indexadas pelo id
 */
function trv_travar_eventos(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);

    $linhas = [];
    foreach ($ids as $id) {
        $linhas[$id] = trv_travar_evento($pdo, $id);
    }

    return $linhas;
}

/** Trava um espaço. Lança 404 se não existir. */
function trv_travar_local(PDO $pdo, int $id): array
{
    $consulta = $pdo->prepare('SELECT * FROM locais WHERE id = ? FOR UPDATE');
    $consulta->execute([$id]);
    $linha = $consulta->fetch();

    if (!$linha) {
        throw new ErroNegocio('Espaço não encontrado.', 404);
    }

    return repo_normalizar($linha);
}

/**
 * Trava vários espaços em ordem crescente de id (ex.: a edição troca a sessão
 * de espaço e precisa dos dois). Duas edições cruzadas (A->B e B->A) pegam os
 * locks na mesma ordem e não se travam uma à outra.
 *
 * @param int[] $ids
 * @return array<int, array> linhas travadas, indexadas pelo id
 */
function trv_travar_locais(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);

    $linhas = [];
    foreach ($ids as $id) {
        $linhas[$id] = trv_travar_local($pdo, $id);
    }

    return $linhas;
}

/** Trava uma sessão (mesmo lock de inscricoes.php) e devolve a linha normalizada. */
function trv_travar_sessao(PDO $pdo, int $id): array
{
    return repo_normalizar(inscr_travar_sessao($pdo, $id));
}

/**
 * Trava todas as sessões de um evento, em ordem crescente de id.
 *
 * @return array[] linhas travadas, na ordem do lock
 */
function trv_travar_sessoes_do_evento(PDO $pdo, int $evento_id): array
{
    $consulta = $pdo->prepare('SELECT * FROM sessoes WHERE evento_id = ? ORDER BY id FOR UPDATE');
    $consulta->execute([$evento_id]);

    return array_map('repo_normalizar', $consulta->fetchAll());
}
