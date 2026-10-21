-- 002 — Dados fictícios para testar o sistema.
--
-- INSERT IGNORE com ids fixos: pode ser importado de novo sem duplicar nada.
-- Para recomeçar do zero: apague as linhas (sessoes, depois eventos e locais).
--
-- Cenários cobertos:
--   * sessões 1 e 3: mesmo horário, espaços diferentes          -> permitido
--   * sessões 1 e 2: mesmo espaço, horários encostados (16:00/16:00) -> permitido
--   * sessão 6 (cancelada) ocupava o mesmo horário da 5          -> não reserva espaço
--   * para ver conflito: crie uma sessão no Auditório Central, 2026-10-15, 15:00–17:00
--   * local 5 inativo e evento 3 cancelado                       -> testam os filtros

SET NAMES utf8mb4;

INSERT IGNORE INTO locais (id, nome, endereco, capacidade, ativo) VALUES
    (1, 'Auditório Central', 'Rua da Consolação, 930 — Prédio 1', 120, 1),
    (2, 'Sala 301',          'Rua da Consolação, 930 — Prédio 2',  40, 1),
    (3, 'Laboratório 5',     'Rua da Consolação, 930 — Prédio 3',  30, 1),
    (4, 'Anfiteatro Norte',  'Av. Higienópolis, 120 — Bloco B',   200, 1),
    (5, 'Sala 102 (reformas)', 'Rua da Consolação, 930 — Prédio 2', 25, 0);

INSERT IGNORE INTO eventos (id, nome, descricao, data_inicio, data_fim, estado) VALUES
    (1, 'Semana da FCI',      'Semana acadêmica da Faculdade de Computação e Informática.', '2026-10-13', '2026-10-17', 'ativo'),
    (2, 'Ciclo de Segurança', 'Encontros sobre segurança da informação.',                   '2026-11-03', '2026-11-05', 'ativo'),
    (3, 'Hackathon Verão',    'Maratona de programação (evento cancelado).',                '2026-12-05', '2026-12-06', 'cancelado');

INSERT IGNORE INTO sessoes
    (id, evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim, vagas, estado) VALUES
    (1, 1, 1, 'Palestra de Segurança',    'Boas práticas de segurança da informação.', '2026-10-15', '14:00', '16:00', 50,  'ativa'),
    (2, 1, 1, 'Workshop de IA',           'Prática com modelos de linguagem.',         '2026-10-15', '16:00', '18:00', 50,  'ativa'),
    (3, 1, 2, 'Mesa-redonda de Carreira', 'Conversa com profissionais da área.',       '2026-10-15', '14:00', '16:00', 30,  'ativa'),
    (4, 1, 3, 'Oficina de Git',           'Controle de versão na prática.',            '2026-10-16', '09:00', '12:00', 25,  'ativa'),
    (5, 1, 4, 'Painel de Inovação',       'Startups e mercado de tecnologia.',         '2026-10-16', '19:00', '21:00', 150, 'ativa'),
    (6, 1, 4, 'Painel de Inovação (antigo)', 'Versão cancelada, mesmo horário da 5.',  '2026-10-16', '19:00', '21:00', 150, 'cancelada'),
    (7, 2, 1, 'Panorama de Ameaças',      'Abertura do ciclo, com casos recentes.',    '2026-11-03', '19:00', '21:00', 80,  'ativa'),
    (8, 2, 2, 'Introdução a Pentest',     'Conceitos e ferramentas básicas.',          '2026-11-04', '18:30', '20:30', 35,  'ativa');
