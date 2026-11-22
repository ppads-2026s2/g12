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

// Erros do PHP nunca vão para a tela: uma falha de conexão poderia mostrar host
// e usuário do banco. O detalhe fica só no log do servidor.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

// Credenciais: variáveis de ambiente G12_DB_* (testes e MySQL local) têm
// prioridade; sem elas, vale o config.local.php.
if (getenv('G12_DB_NOME') !== false) {
    define('DB_HOST', getenv('G12_DB_HOST') ?: '127.0.0.1');
    define('DB_PORT', (int) (getenv('G12_DB_PORT') ?: 3306));
    define('DB_NOME', getenv('G12_DB_NOME'));
    define('DB_USUARIO', getenv('G12_DB_USUARIO') ?: 'root');
    define('DB_SENHA', getenv('G12_DB_SENHA') !== false ? getenv('G12_DB_SENHA') : '');
} else {
    require_once __DIR__ . '/config.local.php';
}

// "Sessão já começou" e horários de inscrição são comparados no horário local.
date_default_timezone_set('America/Sao_Paulo');

/**
 * Violação de regra de negócio. Lançada dentro de transações (que precisam de
 * rollback) em vez de chamar json_erro() direto; o roteador converte em resposta.
 */
class ErroNegocio extends RuntimeException
{
    public function __construct(string $mensagem, int $codigo = 400)
    {
        parent::__construct($mensagem, $codigo);
    }
}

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
 * Executa $fn dentro de uma transação. Qualquer exceção desfaz tudo (rollback) e
 * é relançada. Deadlock e timeout de lock (erros 1213/1205 do MySQL) repetem a
 * transação inteira até $tentativas vezes — com os locks adquiridos sempre na
 * mesma ordem eles são raros, mas acontecem sob concorrência.
 *
 * Dentro de $fn use "SELECT ... FOR UPDATE" para travar a linha que protege a
 * regra (a sessão, o usuário, o espaço): é isso que faz duas requisições
 * simultâneas serem atendidas uma de cada vez.
 *
 * @template T
 * @param callable(PDO): T $fn
 * @return T
 */
function transacao(callable $fn, int $tentativas = 3)
{
    $pdo = db();

    for ($tentativa = 1; ; $tentativa++) {
        $pdo->beginTransaction();
        try {
            $resultado = $fn($pdo);
            $pdo->commit();

            return $resultado;
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $codigo_mysql = $erro instanceof PDOException ? (int) ($erro->errorInfo[1] ?? 0) : 0;
            if (in_array($codigo_mysql, [1213, 1205], true) && $tentativa < $tentativas) {
                usleep(random_int(20, 120) * 1000);
                continue;
            }
            throw $erro;
        }
    }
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
