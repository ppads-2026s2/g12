-- 006 — Presença nas sessões e transmissão EaD (Sprint 4).
--
-- No phpMyAdmin: selecione o banco do projeto, aba "Importar". Importe depois do 005.
-- Só cria tabelas novas (CREATE TABLE IF NOT EXISTS): pode ser importado de novo
-- e não altera nenhuma tabela das sprints anteriores.

SET NAMES utf8mb4;

-- Presença de uma pessoa numa sessão. Três origens:
--   inscrito — tinha inscrição confirmada e foi marcado pelo organizador (lista
--              ou código de check-in);
--   avulso   — não estava inscrito e entrou no dia. Pode ter conta no sistema
--              (usuario_id) ou não (nome + documento, que é o RA ou o e-mail);
--   ead      — assistiu pela TV Mackenzie no YouTube e digitou o código mostrado
--              na transmissão; fica 'pendente' até o organizador validar.
--
-- Uma linha por pessoa e sessão: as duas UNIQUE são a trava, no próprio banco,
-- contra presença em dobro (o MySQL aceita vários NULL numa UNIQUE, então quem
-- tem conta é travado por usuario_id e quem não tem, por documento). Desfazer a
-- presença não apaga a linha: muda o estado para 'removida'; marcar de novo
-- reaproveita a mesma linha.
CREATE TABLE IF NOT EXISTS presencas (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sessao_id       INT UNSIGNED NOT NULL,
    usuario_id      INT UNSIGNED NULL,
    nome            VARCHAR(120) NOT NULL,      -- nome que sai no certificado
    documento       VARCHAR(120) NULL,          -- RA ou e-mail de quem não tem conta
    origem          ENUM('inscrito','avulso','ead') NOT NULL,
    estado          ENUM('presente','pendente','recusada','removida') NOT NULL,
    registrado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    registrado_por  INT UNSIGNED NULL,          -- organizador que registrou ou validou
    validado_em     DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_presenca_sessao_usuario   (sessao_id, usuario_id),
    UNIQUE KEY uq_presenca_sessao_documento (sessao_id, documento),
    KEY idx_presenca_sessao_estado (sessao_id, estado),
    KEY idx_presenca_usuario       (usuario_id, estado),
    CONSTRAINT fk_presenca_sessao      FOREIGN KEY (sessao_id)      REFERENCES sessoes (id),
    CONSTRAINT fk_presenca_usuario     FOREIGN KEY (usuario_id)     REFERENCES usuarios (id),
    CONSTRAINT fk_presenca_registrador FOREIGN KEY (registrado_por) REFERENCES usuarios (id),
    CONSTRAINT ck_presenca_identificada CHECK (usuario_id IS NOT NULL OR documento IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Transmissão da sessão pela TV Mackenzie (YouTube). O código é mostrado na tela
-- durante a transmissão e é a prova de que o aluno EaD assistiu. Ele vale do
-- início da sessão até prazo_horas depois do fim (quem assiste à gravação).
CREATE TABLE IF NOT EXISTS transmissoes (
    sessao_id      INT UNSIGNED NOT NULL,
    link           VARCHAR(255) NOT NULL,
    codigo         VARCHAR(12)  NOT NULL,
    prazo_horas    TINYINT UNSIGNED NOT NULL DEFAULT 24,
    ativa          TINYINT(1)   NOT NULL DEFAULT 1,
    atualizado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (sessao_id),
    CONSTRAINT fk_transmissao_sessao FOREIGN KEY (sessao_id) REFERENCES sessoes (id),
    CONSTRAINT ck_transmissao_prazo  CHECK (prazo_horas BETWEEN 1 AND 168)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
