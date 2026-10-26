<?php
/**
 * auth.php — login, sessão e permissões por papel.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * Autenticação simples, de propósito: usuário e senha conferidos contra a tabela
 * `usuarios` (senha com bcrypt) e o resultado guardado numa sessão PHP. A API
 * confere o papel em TODA ação protegida — esconder botões na tela não basta.
 *
 * Papéis:
 *   admin        — cria e gerencia contas de organizadores e participantes
 *   organizador  — cadastra espaços, eventos e sessões e gerencia inscrições
 *   participante — navega no catálogo, se inscreve e cancela as próprias inscrições
 */

const PAPEL_ADMIN        = 'admin';
const PAPEL_ORGANIZADOR  = 'organizador';
const PAPEL_PARTICIPANTE = 'participante';

function sessao_iniciar(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('g12sid');
    session_set_cookie_params([
        'lifetime' => 0,          // morre ao fechar o navegador
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,       // o JavaScript da página não lê o cookie
        'samesite' => 'Lax',      // não acompanha POST vindo de outro site
    ]);
    session_start();
}

/** Usuário logado, relido do banco a cada requisição (desativar vale na hora). */
function usuario_atual(): ?array
{
    static $cache = false;

    if ($cache !== false) {
        return $cache;
    }

    sessao_iniciar();
    $id = (int) ($_SESSION['usuario_id'] ?? 0);
    $cache = null;

    if ($id > 0) {
        $consulta = db()->prepare(
            'SELECT id, usuario, nome, papel FROM usuarios WHERE id = ? AND ativo = 1'
        );
        $consulta->execute([$id]);
        $linha = $consulta->fetch();
        if ($linha) {
            $linha['id'] = (int) $linha['id'];
            $cache = $linha;
        }
    }

    return $cache;
}

/** Encerra com 401 se não houver login. Devolve o usuário. */
function exigir_login(): array
{
    $usuario = usuario_atual();
    if ($usuario === null) {
        json_erro('Faça login para continuar.', 401);
    }

    return $usuario;
}

/** Encerra com 401/403 se o usuário não tiver o papel pedido. Devolve o usuário. */
function exigir_papel(string $papel): array
{
    $usuario = exigir_login();
    if ($usuario['papel'] !== $papel) {
        json_erro(
            [
                PAPEL_ADMIN        => 'Apenas o administrador pode fazer isso.',
                PAPEL_ORGANIZADOR  => 'Apenas o organizador pode fazer isso.',
                PAPEL_PARTICIPANTE => 'Apenas participantes podem fazer isso.',
            ][$papel],
            403
        );
    }

    return $usuario;
}

function acao_login(array $corpo): void
{
    $login = trim((string) ($corpo['usuario'] ?? ''));
    $senha = (string) ($corpo['senha'] ?? '');

    if ($login === '' || $senha === '') {
        json_erro('Informe usuário e senha.', 400);
    }

    $consulta = db()->prepare(
        'SELECT id, usuario, nome, papel, senha_hash FROM usuarios WHERE usuario = ? AND ativo = 1'
    );
    $consulta->execute([$login]);
    $linha = $consulta->fetch();

    // Mesmo com usuário inexistente, roda um password_verify: o tempo de resposta
    // não revela se o usuário existe. A mensagem de erro também é única.
    $hash_falso = '$2y$10$oQ0j0mftCnPYzxR9gVe7KOk3Uzg5aBhvsfZn/z.2by5ZmtZMmb7Gy';
    $confere = password_verify($senha, $linha['senha_hash'] ?? $hash_falso);

    if (!$linha || !$confere) {
        usleep(400000);   // freia tentativa em massa de senhas
        json_erro('Usuário ou senha inválidos.', 401);
    }

    sessao_iniciar();
    session_regenerate_id(true);   // novo id após o login, contra fixação de sessão
    $_SESSION['usuario_id'] = (int) $linha['id'];

    json_ok([
        'id'      => (int) $linha['id'],
        'usuario' => $linha['usuario'],
        'nome'    => $linha['nome'],
        'papel'   => $linha['papel'],
    ]);
}

function acao_logout(): void
{
    sessao_iniciar();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();

    json_ok(null);
}

/** Quem está logado, ou null — a tela usa isso para decidir o que mostrar. */
function acao_sessao_atual(): void
{
    json_ok(usuario_atual());
}
