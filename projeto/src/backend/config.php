<?php
/**
 * config.php — conexão com o banco de dados e helpers de resposta.
 *
 * Grupo G12 — PPADS-2026s2
 * Sprint 2: cadastro de espaços, eventos e sessões.
 *
 * ---------------------------------------------------------------------------
 * Banco de dados: MySQL (InfinityFree), acessado via PDO.
 *
 * As credenciais ficam em config.local.php, que NÃO deve ser versionado nem
 * compartilhado. O schema está em projeto/migrations/.
 *
 * O MySQL do InfinityFree só aceita conexões de dentro da própria hospedagem.
 * Para rodar no computador, aponte o config.local.php para um MySQL local.
 * ---------------------------------------------------------------------------
 */

require_once __DIR__ . '/config.local.php';

/**
 * Conexão única com o banco. O schema é criado pelos arquivos de migrations.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            DB_HOST,
            defined('DB_PORT') ? DB_PORT : 3306,
            DB_NOME
        );
        $pdo = new PDO($dsn, DB_USUARIO, DB_SENHA, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // prepared statements de verdade
        ]);
    }

    return $pdo;
}

/**
 * Resposta de sucesso. Encerra a requisição.
 */
function json_ok($dados = null): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['sucesso' => true, 'dados' => $dados], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Resposta de erro com mensagem legível para o usuário. Encerra a requisição.
 */
function json_erro(string $mensagem, int $codigo = 400): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['sucesso' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE);
    exit;
}
