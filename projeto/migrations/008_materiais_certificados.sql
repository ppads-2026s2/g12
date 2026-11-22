-- 008 — Materiais, palestrantes/voluntários e certificados (Sprint 4).
--
-- No phpMyAdmin: selecione o banco do projeto, aba "Importar". Importe depois do 006.
-- Só cria tabelas novas (CREATE TABLE IF NOT EXISTS): pode ser importado de novo.

SET NAMES utf8mb4;

-- Material de um evento ou de uma sessão: fotos, slides, documentos (arquivo
-- enviado) ou link externo (Google Slides, YouTube...). Só o que está publicado
-- aparece para os participantes. O arquivo fica em backend/uploads/ com um nome
-- gerado pelo sistema; o nome original é guardado só para o download.
CREATE TABLE IF NOT EXISTS materiais (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    evento_id      INT UNSIGNED NOT NULL,
    sessao_id      INT UNSIGNED NULL,           -- NULL: material do evento todo
    titulo         VARCHAR(120) NOT NULL,
    descricao      TEXT         NULL,
    tipo           ENUM('foto','slides','documento','video') NOT NULL,
    arquivo        VARCHAR(80)  NULL,           -- nome no disco (gerado, nunca o do usuário)
    nome_original  VARCHAR(255) NULL,
    extensao       VARCHAR(10)  NULL,
    tamanho        INT UNSIGNED NULL,           -- bytes
    url            VARCHAR(500) NULL,           -- link externo, quando não há arquivo
    publicado      TINYINT(1)   NOT NULL DEFAULT 0,
    ativo          TINYINT(1)   NOT NULL DEFAULT 1,
    enviado_por    INT UNSIGNED NULL,
    criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    publicado_em   DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_material_evento (evento_id, ativo, publicado),
    KEY idx_material_sessao (sessao_id),
    CONSTRAINT fk_material_evento  FOREIGN KEY (evento_id)   REFERENCES eventos (id),
    CONSTRAINT fk_material_sessao  FOREIGN KEY (sessao_id)   REFERENCES sessoes (id),
    CONSTRAINT fk_material_usuario FOREIGN KEY (enviado_por) REFERENCES usuarios (id),
    CONSTRAINT ck_material_conteudo CHECK (arquivo IS NOT NULL OR url IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Palestrantes e voluntários de uma sessão (recebem certificado próprio).
-- Com conta no sistema (usuario_id) ou só com nome e RA/e-mail.
CREATE TABLE IF NOT EXISTS colaboradores (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sessao_id          INT UNSIGNED NOT NULL,
    usuario_id         INT UNSIGNED NULL,
    nome               VARCHAR(120) NOT NULL,
    documento          VARCHAR(120) NULL,
    funcao             ENUM('palestrante','voluntario') NOT NULL,
    carga_horaria_min  SMALLINT UNSIGNED NOT NULL,
    ativo              TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_colaborador_sessao (sessao_id, ativo),
    CONSTRAINT fk_colaborador_sessao  FOREIGN KEY (sessao_id)  REFERENCES sessoes (id),
    CONSTRAINT fk_colaborador_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT ck_colaborador_carga CHECK (carga_horaria_min > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Certificado de UMA sessão: participante (quem teve presença — inscrito, não
-- inscrito ou EaD validado), palestrante ou voluntário.
--
-- Travas no banco: um certificado por presença e um por colaborador (UNIQUE) e
-- código de verificação único. Reemitir reaproveita a linha e mantém o código.
-- Se a presença for desfeita ou o colaborador removido, o certificado deixa de
-- ser válido (a conferência sempre olha a presença/colaborador de origem).
CREATE TABLE IF NOT EXISTS certificados (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo             CHAR(16)     NOT NULL,
    tipo               ENUM('participante','palestrante','voluntario') NOT NULL,
    sessao_id          INT UNSIGNED NOT NULL,
    presenca_id        INT UNSIGNED NULL,
    colaborador_id     INT UNSIGNED NULL,
    usuario_id         INT UNSIGNED NULL,
    nome               VARCHAR(120) NOT NULL,
    modalidade         ENUM('presencial','ead') NULL,   -- só para participante
    carga_horaria_min  SMALLINT UNSIGNED NOT NULL,
    emitido_em         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    emitido_por        INT UNSIGNED NULL,
    ativo              TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_certificado_codigo      (codigo),
    UNIQUE KEY uq_certificado_presenca    (presenca_id),
    UNIQUE KEY uq_certificado_colaborador (colaborador_id),
    KEY idx_certificado_usuario (usuario_id, ativo),
    KEY idx_certificado_sessao  (sessao_id, ativo),
    CONSTRAINT fk_certificado_sessao      FOREIGN KEY (sessao_id)      REFERENCES sessoes (id),
    CONSTRAINT fk_certificado_presenca    FOREIGN KEY (presenca_id)    REFERENCES presencas (id),
    CONSTRAINT fk_certificado_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores (id),
    CONSTRAINT fk_certificado_usuario     FOREIGN KEY (usuario_id)     REFERENCES usuarios (id),
    CONSTRAINT fk_certificado_emissor     FOREIGN KEY (emitido_por)    REFERENCES usuarios (id),
    CONSTRAINT ck_certificado_origem CHECK (presenca_id IS NOT NULL OR colaborador_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
