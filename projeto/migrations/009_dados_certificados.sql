-- 009 — Dados de demonstração de materiais e certificados (Sprint 4).
--
-- Importe depois do 007 e do 008. Usa o evento "Jornada de Engenharia de
-- Software" criado no 007.
--
-- Cria:
--   * palestrante e voluntário nas duas sessões já realizadas;
--   * um material publicado (link da gravação na TV Mackenzie) e um rascunho.
--
-- Os certificados NÃO são criados aqui: na apresentação, entre como organizador,
-- abra Certificados, escolha o evento e clique em "Emitir para todas as sessões
-- realizadas". Depois entre como "aluno" em Meus certificados.
--
-- Pode ser importado de novo sem duplicar (WHERE NOT EXISTS).

SET NAMES utf8mb4;

SET @org := (SELECT id FROM usuarios WHERE usuario = 'organizador');
SET @ev  := (SELECT id FROM eventos WHERE nome = 'Jornada de Engenharia de Software' ORDER BY id LIMIT 1);
SET @sa  := (SELECT id FROM sessoes WHERE evento_id = @ev AND titulo = 'Abertura: Engenharia de Requisitos' LIMIT 1);
SET @sb  := (SELECT id FROM sessoes WHERE evento_id = @ev AND titulo = 'Oficina de Testes Automatizados' LIMIT 1);

-- Palestrantes e voluntários -------------------------------------------------

INSERT INTO colaboradores (sessao_id, nome, documento, funcao, carga_horaria_min)
SELECT @sa, 'Prof. Ricardo Alves', '10430001', 'palestrante', 120 FROM DUAL
WHERE @sa IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM colaboradores WHERE sessao_id = @sa AND nome = 'Prof. Ricardo Alves');

INSERT INTO colaboradores (sessao_id, nome, documento, funcao, carga_horaria_min)
SELECT @sa, 'Lucas Ferreira', '10422222', 'voluntario', 240 FROM DUAL
WHERE @sa IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM colaboradores WHERE sessao_id = @sa AND nome = 'Lucas Ferreira');

INSERT INTO colaboradores (sessao_id, nome, documento, funcao, carga_horaria_min)
SELECT @sb, 'Profa. Juliana Ramos', '10430002', 'palestrante', 180 FROM DUAL
WHERE @sb IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM colaboradores WHERE sessao_id = @sb AND nome = 'Profa. Juliana Ramos');

-- Materiais -----------------------------------------------------------------

INSERT INTO materiais (evento_id, sessao_id, titulo, descricao, tipo, url, publicado, enviado_por, publicado_em)
SELECT @ev, @sa, 'Gravação da abertura (TV Mackenzie)', 'Transmissão completa da sessão de abertura.',
       'video', 'https://www.youtube.com/results?search_query=TV+Mackenzie', 1, @org, NOW()
FROM DUAL
WHERE @ev IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM materiais WHERE evento_id = @ev AND titulo = 'Gravação da abertura (TV Mackenzie)');

INSERT INTO materiais (evento_id, sessao_id, titulo, descricao, tipo, url, publicado, enviado_por, publicado_em)
SELECT @ev, NULL, 'Programação completa da Jornada', 'Rascunho: ainda não aparece para os participantes.',
       'documento', 'https://www.mackenzie.br/', 0, @org, NULL
FROM DUAL
WHERE @ev IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM materiais WHERE evento_id = @ev AND titulo = 'Programação completa da Jornada');
