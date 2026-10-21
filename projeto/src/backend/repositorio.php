<?php
/**
 * repositorio.php — carrega a persistência (MySQL) e o que é comum a ela.
 *
 * Grupo G12 — PPADS-2026s2
 *
 * Tabelas: locais · eventos · sessoes
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/repositorio_mysql.php';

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
