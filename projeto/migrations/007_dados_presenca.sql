-- 007 — Dados de demonstração da presença (Sprint 4).
--
-- Importe depois do 006. Precisa dos logins de teste do 004 (organizador, aluno,
-- ana, bruno, carla). Importe PERTO DA APRESENTAÇÃO: as datas são calculadas a
-- partir do dia da importação (CURDATE()).
--
-- Cria o evento "Jornada de Engenharia de Software", da semana passada até amanhã:
--
--   Sessão A — há 7 dias, já realizada (Auditório Central, 50 vagas)
--       aluno e ana presentes (inscritos), bruno ausente,
--       Marina Costa entrou sem inscrição e sem conta (RA 10411111),
--       carla assistiu pela TV Mackenzie (EaD validado).
--   Sessão B — há 6 dias, já realizada (Laboratório 5, 20 vagas)
--       aluno e carla presentes (inscritos), bruno entrou sem inscrição (com conta),
--       ana enviou o código EaD e aguarda validação.
--   Sessão C — HOJE, 08:00–10:00 (Anfiteatro Norte, 3 vagas), para a demonstração:
--       aluno, ana e bruno confirmados, carla na fila de espera, nenhuma presença.
--       Transmissão com o código MACK26, aceito por 7 dias depois do fim.
--
-- Cenários para a apresentação (login organizador, tela Presença, sessão C):
--   * check-in por código: entre como "aluno", copie o código em "Minhas
--     inscrições" e digite-o na tela Presença;
--   * lista: marque ana como presente;
--   * não inscrito: registre alguém sem conta (nome + RA) ou o login "bruno"
--     (que tem inscrição confirmada e por isso entra como inscrito);
--   * EaD: entre como "carla" (está na fila, sem vaga presencial), abra a tela
--     EaD e envie o código MACK26; depois aprove o envio na tela Presença.
--
-- Pode ser importado de novo: nada é duplicado (WHERE NOT EXISTS e INSERT IGNORE
-- sobre as chaves UNIQUE). Não usa ids fixos, para não colidir com dados reais.
--
-- Para RECRIAR a demonstração em outro dia (as datas não se movem sozinhas),
-- renomeie o evento antigo e importe o 007 e o 009 de novo:
--     UPDATE eventos SET nome = CONCAT(nome, ' (', id, ')')
--     WHERE nome = 'Jornada de Engenharia de Software';

SET NAMES utf8mb4;

SET @org   := (SELECT id FROM usuarios WHERE usuario = 'organizador');
SET @aluno := (SELECT id FROM usuarios WHERE usuario = 'aluno');
SET @ana   := (SELECT id FROM usuarios WHERE usuario = 'ana');
SET @bruno := (SELECT id FROM usuarios WHERE usuario = 'bruno');
SET @carla := (SELECT id FROM usuarios WHERE usuario = 'carla');

-- Evento --------------------------------------------------------------------

INSERT INTO eventos (nome, descricao, data_inicio, data_fim, estado)
SELECT 'Jornada de Engenharia de Software',
       'Palestras e oficinas com presença, EaD pela TV Mackenzie e certificados.',
       DATE_SUB(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'ativo'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM eventos WHERE nome = 'Jornada de Engenharia de Software');

SET @ev := (SELECT id FROM eventos WHERE nome = 'Jornada de Engenharia de Software' ORDER BY id LIMIT 1);

-- Sessões -------------------------------------------------------------------

INSERT INTO sessoes (evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim, vagas, estado)
SELECT @ev, 1, 'Abertura: Engenharia de Requisitos', 'Como levantar e validar requisitos.',
       DATE_SUB(CURDATE(), INTERVAL 7 DAY), '14:00', '16:00', 50, 'ativa'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM sessoes WHERE evento_id = @ev AND titulo = 'Abertura: Engenharia de Requisitos');

INSERT INTO sessoes (evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim, vagas, estado)
SELECT @ev, 3, 'Oficina de Testes Automatizados', 'Testes unitários e de integração na prática.',
       DATE_SUB(CURDATE(), INTERVAL 6 DAY), '09:00', '12:00', 20, 'ativa'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM sessoes WHERE evento_id = @ev AND titulo = 'Oficina de Testes Automatizados');

INSERT INTO sessoes (evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim, vagas, estado)
SELECT @ev, 4, 'Palestra: Arquitetura de Software', 'Sessão de hoje, para demonstrar a presença ao vivo.',
       CURDATE(), '08:00', '10:00', 3, 'ativa'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM sessoes WHERE evento_id = @ev AND titulo = 'Palestra: Arquitetura de Software');

SET @sa := (SELECT id FROM sessoes WHERE evento_id = @ev AND titulo = 'Abertura: Engenharia de Requisitos' LIMIT 1);
SET @sb := (SELECT id FROM sessoes WHERE evento_id = @ev AND titulo = 'Oficina de Testes Automatizados' LIMIT 1);
SET @sc := (SELECT id FROM sessoes WHERE evento_id = @ev AND titulo = 'Palestra: Arquitetura de Software' LIMIT 1);

-- Inscrições ----------------------------------------------------------------

INSERT IGNORE INTO inscricoes (sessao_id, usuario_id, estado, entrou_em) VALUES
    (@sa, @aluno, 'confirmada', DATE_SUB(NOW(6), INTERVAL 12 DAY)),
    (@sa, @ana,   'confirmada', DATE_SUB(NOW(6), INTERVAL 11 DAY)),
    (@sa, @bruno, 'confirmada', DATE_SUB(NOW(6), INTERVAL 10 DAY)),
    (@sb, @aluno, 'confirmada', DATE_SUB(NOW(6), INTERVAL 12 DAY)),
    (@sb, @carla, 'confirmada', DATE_SUB(NOW(6), INTERVAL 9 DAY)),
    (@sc, @aluno, 'confirmada', DATE_SUB(NOW(6), INTERVAL 5 DAY)),
    (@sc, @ana,   'confirmada', DATE_SUB(NOW(6), INTERVAL 4 DAY)),
    (@sc, @bruno, 'confirmada', DATE_SUB(NOW(6), INTERVAL 3 DAY)),
    (@sc, @carla, 'espera',     DATE_SUB(NOW(6), INTERVAL 2 DAY));

-- Transmissões EaD (TV Mackenzie) -------------------------------------------

INSERT IGNORE INTO transmissoes (sessao_id, link, codigo, prazo_horas) VALUES
    (@sa, 'https://www.youtube.com/results?search_query=TV+Mackenzie', 'REQ234', 24),
    (@sb, 'https://www.youtube.com/results?search_query=TV+Mackenzie', 'TST789', 24),
    (@sc, 'https://www.youtube.com/results?search_query=TV+Mackenzie', 'MACK26', 168);

-- Presenças -----------------------------------------------------------------

INSERT IGNORE INTO presencas
    (sessao_id, usuario_id, nome, documento, origem, estado, registrado_em, registrado_por, validado_em) VALUES
    -- Sessão A
    (@sa, @aluno, 'Aluno Teste',  NULL,       'inscrito', 'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '13:52:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '13:52:00')),
    (@sa, @ana,   'Ana Souza',    NULL,       'inscrito', 'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '13:58:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '13:58:00')),
    (@sa, NULL,   'Marina Costa', '10411111', 'avulso',   'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '14:06:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '14:06:00')),
    (@sa, @carla, 'Carla Mendes', NULL,       'ead',      'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '15:31:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '18:00:00')),
    -- Sessão B
    (@sb, @aluno, 'Aluno Teste',  NULL,       'inscrito', 'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '08:55:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '08:55:00')),
    (@sb, @carla, 'Carla Mendes', NULL,       'inscrito', 'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '09:02:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '09:02:00')),
    (@sb, @bruno, 'Bruno Lima',   NULL,       'avulso',   'presente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '09:10:00'), @org, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '09:10:00')),
    (@sb, @ana,   'Ana Souza',    NULL,       'ead',      'pendente',
        TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 6 DAY), '11:40:00'), NULL, NULL);
