<?php
/**
 * usuarios.php — gestão de contas pelo administrador.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * O admin cria organizadores e participantes, redefine senhas e ativa/desativa
 * contas. Limites deliberados:
 *   - o admin NÃO cria outro admin pela API (sem escalada de privilégio);
 *   - contas de admin não são alteradas por aqui (ninguém se tranca para fora);
 *   - desativar um participante cancela as inscrições dele e promove a fila,
 *     na mesma transação, para ele não segurar vaga.
 */

const PAPEIS_CRIAVEIS = [PAPEL_ORGANIZADOR, PAPEL_PARTICIPANTE];

const LIMITE_LOGIN     = 40;
const LIMITE_SENHA_MIN = 4;
const LIMITE_SENHA_MAX = 72;   // o bcrypt ignora o que passa de 72 bytes

const USR_COLUNAS = 'id, usuario, nome, papel, ativo, criado_em';

function usr_montar(array $linha): array
{
    return [
        'id'        => (int) $linha['id'],
        'usuario'   => $linha['usuario'],
        'nome'      => $linha['nome'],
        'papel'     => $linha['papel'],
        'ativo'     => (int) $linha['ativo'] === 1,
        'criado_em' => $linha['criado_em'],
    ];
}

function usr_buscar(int $id): ?array
{
    $consulta = db()->prepare('SELECT ' . USR_COLUNAS . ' FROM usuarios WHERE id = ?');
    $consulta->execute([$id]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

/** Login em minúsculas: letras, números, ponto, hífen e sublinhado (3 a 40). */
function usr_ler_login(array $corpo): string
{
    $login = strtolower(trim((string) valor_escalar($corpo, 'usuario', 'Usuário')));

    if (!preg_match('/^[a-z0-9._-]{3,' . LIMITE_LOGIN . '}$/', $login)) {
        json_erro('O usuário precisa ter de 3 a ' . LIMITE_LOGIN . ' caracteres: letras minúsculas, números, ponto, hífen ou sublinhado.');
    }

    return $login;
}

function usr_ler_senha(array $corpo): string
{
    $senha = (string) valor_escalar($corpo, 'senha', 'Senha');

    if (strlen($senha) < LIMITE_SENHA_MIN || strlen($senha) > LIMITE_SENHA_MAX) {
        json_erro('A senha precisa ter de ' . LIMITE_SENHA_MIN . ' a ' . LIMITE_SENHA_MAX . ' caracteres.');
    }

    return $senha;
}

/** GET listar_usuarios */
function acao_listar_usuarios(): void
{
    $linhas = db()->query('SELECT ' . USR_COLUNAS . ' FROM usuarios ORDER BY papel, nome, id')->fetchAll();

    json_ok(array_map('usr_montar', $linhas));
}

/** POST criar_usuario { usuario, nome, papel, senha } */
function acao_criar_usuario(array $corpo): void
{
    $login = usr_ler_login($corpo);
    $nome  = ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO);
    $senha = usr_ler_senha($corpo);
    $papel = (string) valor_escalar($corpo, 'papel', 'Papel');

    if (!in_array($papel, PAPEIS_CRIAVEIS, true)) {
        json_erro('Papel inválido. Use "organizador" ou "participante".');
    }

    try {
        $pdo = db();
        $pdo->prepare('INSERT INTO usuarios (usuario, nome, papel, senha_hash) VALUES (?, ?, ?, ?)')
            ->execute([$login, $nome, $papel, password_hash($senha, PASSWORD_BCRYPT)]);
        $id = (int) $pdo->lastInsertId();
    } catch (PDOException $erro) {
        // A UNIQUE (usuario) é a trava de verdade; a mensagem é só para quem cadastra.
        if ((int) ($erro->errorInfo[1] ?? 0) === 1062) {
            json_erro('Já existe um usuário com o login "' . $login . '".', 409);
        }
        throw $erro;
    }

    json_ok(usr_montar(usr_buscar($id)));
}

/**
 * Cancela todas as inscrições ativas de um usuário, promovendo a fila de cada
 * sessão. Chamar DEPOIS de a conta estar inativa e confirmada. Trava as sessões
 * em ids crescentes.
 */
function usr_cancelar_inscricoes(PDO $pdo, int $usuario_id): int
{
    $consulta = $pdo->prepare(
        "SELECT DISTINCT sessao_id FROM inscricoes
         WHERE usuario_id = ? AND estado IN ('confirmada', 'espera') ORDER BY sessao_id"
    );
    $consulta->execute([$usuario_id]);
    $canceladas = 0;

    foreach ($consulta->fetchAll(PDO::FETCH_COLUMN) as $sessao_id) {
        $sessao_id = (int) $sessao_id;
        $sessao = inscr_travar_sessao($pdo, $sessao_id);

        $linha = $pdo->prepare(
            "SELECT id, estado FROM inscricoes
             WHERE sessao_id = ? AND usuario_id = ? AND estado IN ('confirmada', 'espera') FOR UPDATE"
        );
        $linha->execute([$sessao_id, $usuario_id]);
        $inscricao = $linha->fetch();
        if (!$inscricao) {
            continue;   // outra requisição cancelou antes de travarmos
        }

        $pdo->prepare("UPDATE inscricoes SET estado = 'cancelada' WHERE id = ?")->execute([(int) $inscricao['id']]);
        $canceladas++;
        if ($inscricao['estado'] === 'confirmada') {
            inscr_promover_fila($pdo, $sessao_id, (int) $sessao['vagas']);
        }
    }

    return $canceladas;
}

/** POST atualizar_usuario { id, nome?, senha?, ativo? } */
function acao_atualizar_usuario(array $corpo): void
{
    $id   = ler_inteiro_positivo($corpo, 'id', 'id');
    $alvo = usr_buscar($id);

    if (!$alvo) {
        json_erro('Usuário não encontrado.', 404);
    }
    if ($alvo['papel'] === PAPEL_ADMIN) {
        json_erro('Contas de administrador não podem ser alteradas por aqui.', 403);
    }

    $sets    = [];
    $valores = [];
    if (informado($corpo, 'nome')) {
        $sets[]    = 'nome = ?';
        $valores[] = ler_texto($corpo, 'nome', 'Nome', 1, LIMITE_TITULO);
    }
    if (informado($corpo, 'senha')) {
        $sets[]    = 'senha_hash = ?';
        $valores[] = password_hash(usr_ler_senha($corpo), PASSWORD_BCRYPT);
    }
    $desativando = false;
    if (array_key_exists('ativo', $corpo)) {
        if (!is_bool($corpo['ativo']) && !in_array($corpo['ativo'], [0, 1, '0', '1'], true)) {
            json_erro('O campo "ativo" precisa ser verdadeiro ou falso.');
        }
        $ativo       = filter_var($corpo['ativo'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $sets[]      = 'ativo = ?';
        $valores[]   = $ativo;
        $desativando = $ativo === 0 && (int) $alvo['ativo'] === 1;
    }
    if (!$sets) {
        json_erro('Nada para alterar: informe nome, senha ou ativo.');
    }

    // 1) Grava a alteração (e já desativa a conta) e confirma. A partir daqui,
    //    inscr_travar_usuario() recusa qualquer nova inscrição desta conta.
    transacao(function (PDO $pdo) use ($id, $sets, $valores): void {
        $pdo->prepare('UPDATE usuarios SET ' . implode(', ', $sets) . ' WHERE id = ?')
            ->execute([...$valores, $id]);
    });

    // 2) Só então cancela o que a conta já tinha. Fazer na ordem inversa deixava
    //    uma brecha: uma inscrição confirmada entre a leitura das inscrições e a
    //    desativação ficava ativa numa conta inativa. Duas transações também
    //    mantêm a ordem de locks do sistema (sessões; o usuário nunca por último).
    $canceladas = $desativando
        ? transacao(fn(PDO $pdo): int => usr_cancelar_inscricoes($pdo, $id))
        : 0;

    $saida = usr_montar(usr_buscar($id));
    $saida['inscricoes_canceladas'] = $canceladas;

    json_ok($saida);
}
