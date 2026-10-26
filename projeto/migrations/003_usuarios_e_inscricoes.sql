-- 003 — Usuários (organizador / participante) e inscrições em sessões.
--
-- No phpMyAdmin: selecione o banco if0_43036818_ppads, aba "Importar".

SET NAMES utf8mb4;

-- Quem acessa o sistema. O papel decide o que cada um pode fazer na API.
CREATE TABLE IF NOT EXISTS usuarios (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario     VARCHAR(40)  NOT NULL,
    nome        VARCHAR(120) NOT NULL,
    papel       ENUM('organizador','participante') NOT NULL,
    senha_hash  VARCHAR(255) NOT NULL,
    ativo       TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuarios_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inscrição de um participante em uma sessão.
--
-- Há UMA linha por par (sessão, usuário): a restrição UNIQUE é a trava, no próprio
-- banco, contra inscrição duplicada. Cancelar não apaga a linha — muda o estado
-- para 'cancelada'; reinscrever-se reaproveita a mesma linha e renova entrou_em
-- (quem volta entra no fim da fila).
--
-- A ordem da fila de espera é (entrou_em, id).
CREATE TABLE IF NOT EXISTS inscricoes (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sessao_id      INT UNSIGNED NOT NULL,
    usuario_id     INT UNSIGNED NOT NULL,
    estado         ENUM('confirmada','espera','cancelada') NOT NULL,
    entrou_em      DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    atualizado_em  DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
                   ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uq_inscricao_sessao_usuario (sessao_id, usuario_id),
    KEY idx_inscricao_fila    (sessao_id, estado, entrou_em),
    KEY idx_inscricao_usuario (usuario_id, estado),
    CONSTRAINT fk_inscricao_sessao  FOREIGN KEY (sessao_id)  REFERENCES sessoes (id),
    CONSTRAINT fk_inscricao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
