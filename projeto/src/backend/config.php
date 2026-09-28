<?php
/**
 * config.php — helpers de resposta e a camada de banco de dados do projeto.
 *
 * Grupo G12 — PPADS-2026s2
 * Sprint 2: cadastro de espaços, eventos e sessões.
 *
 * ---------------------------------------------------------------------------
 * A camada SQLite/PDO deste arquivo está INATIVA nesta entrega.
 *
 * Ela é a persistência descrita em docs/arquitetura.md e fica preservada aqui,
 * completa (conexão PDO, schema das três tabelas, índices e seed), para ser
 * religada quando o ambiente de hospedagem estiver definido: basta trocar
 * USAR_SQLITE para true.
 *
 * Enquanto isso, quem responde pelos dados é repositorio.php, que guarda os
 * mesmos registros, com os mesmos campos, num arquivo JSON local — assim a
 * aplicação roda em qualquer instalação de PHP, sem extensão de banco.
 * Nenhuma regra de negócio depende dessa escolha: a validação de conflito de
 * uso do espaço físico continua no PHP, com a mesma condição de sobreposição.
 * ---------------------------------------------------------------------------
 */

const USAR_SQLITE = false;

/**
 * Conexão única com o banco. Cria o schema e o seed no primeiro acesso.
 *
 * Inativa nesta entrega — ver o comentário no topo do arquivo.
 */
function db(): PDO
{
    static $pdo = null;

    if (!USAR_SQLITE) {
        throw new RuntimeException(
            'A camada SQLite está desativada nesta entrega (USAR_SQLITE = false). ' .
            'Os dados são atendidos por repositorio.php.'
        );
    }

    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . __DIR__ . '/database.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');   // SQLite vem com FK desligada
        inicializar_banco($pdo);
    }

    return $pdo;
}

/**
 * Cria as tabelas dos três níveis (local -> evento -> sessão) e os índices.
 */
function inicializar_banco(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
-- NÍVEL 1: espaço físico. Existe independente de qualquer evento.
CREATE TABLE IF NOT EXISTS locais (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    nome        TEXT NOT NULL,
    endereco    TEXT NOT NULL,
    capacidade  INTEGER NOT NULL CHECK (capacidade > 0),
    ativo       INTEGER NOT NULL DEFAULT 1,
    criado_em   DATETIME DEFAULT CURRENT_TIMESTAMP
);
SQL);

    $pdo->exec(<<<'SQL'
-- NÍVEL 2: evento guarda-chuva (ex.: Semana da FCI). Não ocupa espaço.
CREATE TABLE IF NOT EXISTS eventos (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    nome         TEXT NOT NULL,
    descricao    TEXT,
    data_inicio  DATE NOT NULL,
    data_fim     DATE NOT NULL,
    estado       TEXT NOT NULL DEFAULT 'ativo'
                 CHECK (estado IN ('ativo','cancelado')),
    criado_em    DATETIME DEFAULT CURRENT_TIMESTAMP,
    CHECK (data_fim >= data_inicio)
);
SQL);

    $pdo->exec(<<<'SQL'
-- NÍVEL 3: sessão (ex.: palestra de segurança). Ocupa espaço, data e horário.
CREATE TABLE IF NOT EXISTS sessoes (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    evento_id    INTEGER NOT NULL,
    local_id     INTEGER NOT NULL,
    titulo       TEXT NOT NULL,
    descricao    TEXT,
    data         DATE NOT NULL,
    hora_inicio  TIME NOT NULL,
    hora_fim     TIME NOT NULL,
    vagas        INTEGER NOT NULL CHECK (vagas > 0),
    estado       TEXT NOT NULL DEFAULT 'ativa'
                 CHECK (estado IN ('ativa','cancelada')),
    criado_em    DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (evento_id) REFERENCES eventos(id),
    FOREIGN KEY (local_id)  REFERENCES locais(id),
    CHECK (hora_fim > hora_inicio)
);
SQL);

    // Acelera a query de conflito, que é a mais crítica do sistema.
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sessao_local_data ON sessoes (local_id, data)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sessao_evento     ON sessoes (evento_id)');

    semear_banco($pdo);
}

/**
 * Dados de demonstração, inseridos só quando o banco está vazio.
 *
 * As sessões 1 e 3 ocupam o mesmo horário em espaços diferentes (aceito).
 * As sessões 1 e 2 ocupam o mesmo espaço em horários encostados (aceito).
 */
function semear_banco(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM locais')->fetchColumn() > 0) {
        return;
    }

    $locais = [
        ['Auditório Central', 'Rua da Consolação, 930 — Prédio 1', 120],
        ['Sala 301',          'Rua da Consolação, 930 — Prédio 2',  40],
    ];
    $inserir_local = $pdo->prepare('INSERT INTO locais (nome, endereco, capacidade) VALUES (?, ?, ?)');
    foreach ($locais as $local) {
        $inserir_local->execute($local);
    }

    $eventos = [
        ['Semana da FCI',      'Semana acadêmica da Faculdade de Computação e Informática.', '2026-10-13', '2026-10-17'],
        ['Ciclo de Segurança', 'Encontros sobre segurança da informação.',                   '2026-11-03', '2026-11-05'],
    ];
    $inserir_evento = $pdo->prepare(
        'INSERT INTO eventos (nome, descricao, data_inicio, data_fim) VALUES (?, ?, ?, ?)'
    );
    foreach ($eventos as $evento) {
        $inserir_evento->execute($evento);
    }

    $sessoes = [
        [1, 1, 'Palestra de Segurança',    'Boas práticas de segurança da informação.', '2026-10-15', '14:00', '16:00', 50],
        [1, 1, 'Workshop de IA',           'Prática com modelos de linguagem.',         '2026-10-15', '16:30', '18:00', 50],
        [1, 2, 'Mesa-redonda de Carreira', 'Conversa com profissionais da área.',       '2026-10-15', '14:00', '16:00', 30],
    ];
    $inserir_sessao = $pdo->prepare(
        'INSERT INTO sessoes (evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim, vagas)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($sessoes as $sessao) {
        $inserir_sessao->execute($sessao);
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
