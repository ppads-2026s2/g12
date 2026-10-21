-- 001 — Tabelas, colunas, chaves e índices.
--
-- Os três níveis do sistema: local (espaço físico) -> evento -> sessão.
-- No phpMyAdmin: selecione o banco if0_43036818_ppads, aba "Importar".

SET NAMES utf8mb4;

-- NÍVEL 1: espaço físico. Existe independente de qualquer evento.
CREATE TABLE IF NOT EXISTS locais (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome        VARCHAR(120) NOT NULL,
    endereco    VARCHAR(255) NOT NULL,
    capacidade  INT UNSIGNED NOT NULL,
    ativo       TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT ck_locais_capacidade CHECK (capacidade > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NÍVEL 2: evento guarda-chuva (ex.: Semana da FCI). Não ocupa espaço.
CREATE TABLE IF NOT EXISTS eventos (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome         VARCHAR(120) NOT NULL,
    descricao    TEXT NULL,
    data_inicio  DATE NOT NULL,
    data_fim     DATE NOT NULL,
    estado       ENUM('ativo','cancelado') NOT NULL DEFAULT 'ativo',
    criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT ck_eventos_periodo CHECK (data_fim >= data_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NÍVEL 3: sessão (ex.: palestra de segurança). Ocupa espaço, data e horário.
CREATE TABLE IF NOT EXISTS sessoes (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evento_id    INT UNSIGNED NOT NULL,
    local_id     INT UNSIGNED NOT NULL,
    titulo       VARCHAR(120) NOT NULL,
    descricao    TEXT NULL,
    data         DATE NOT NULL,
    hora_inicio  TIME NOT NULL,
    hora_fim     TIME NOT NULL,
    vagas        INT UNSIGNED NOT NULL,
    estado       ENUM('ativa','cancelada') NOT NULL DEFAULT 'ativa',
    criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    -- Acelera a consulta de conflito, a mais crítica do sistema.
    KEY idx_sessao_local_data (local_id, data),
    KEY idx_sessao_evento (evento_id),
    CONSTRAINT fk_sessao_evento FOREIGN KEY (evento_id) REFERENCES eventos (id),
    CONSTRAINT fk_sessao_local  FOREIGN KEY (local_id)  REFERENCES locais (id),
    CONSTRAINT ck_sessao_horario CHECK (hora_fim > hora_inicio),
    CONSTRAINT ck_sessao_vagas   CHECK (vagas > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
