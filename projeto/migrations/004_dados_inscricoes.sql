-- 004 — Usuários de teste, um evento com datas relativas a HOJE e inscrições.
--
-- Logins (senha 1234 em todos):
--     organizador  -> papel organizador
--     aluno        -> papel participante (o login pedido para o teste)
--     ana, bruno, carla -> participantes que povoam sessões e fila de espera
--
-- As sessões do 002 têm datas fixas e já passaram; por isso este arquivo cria o
-- evento "Semana de Tecnologia" com datas calculadas a partir de CURDATE(), para
-- sempre haver sessões futuras que aceitam inscrição.
--
-- Cenários para testar com o login "aluno":
--   * duplicada:    ele já está na sessão 9; inscrever-se de novo é recusado;
--   * sobreposição: a sessão 10 (15:00-17:00) bate com a 9 (14:00-16:00); recusado;
--   * encostado:    a sessão 11 começa às 16:00, quando a 9 termina; permitido;
--   * fila:         a sessão 12 tem 2 vagas, já ocupadas por ana e bruno; o aluno
--                   entra em espera (posição 1), e carla, depois, na posição 2;
--   * promoção:     cancelar a vaga de ana (ou removê-la como organizador) promove
--                   o aluno automaticamente.
--
-- INSERT IGNORE com ids fixos: pode ser importado de novo sem duplicar nada.
-- (Importado outra data, as datas do evento 4 não se movem; para recalcular,
-- apague as linhas dos ids 9 a 12 de sessoes, o evento 4 e suas inscrições.)

SET NAMES utf8mb4;

INSERT IGNORE INTO usuarios (id, usuario, nome, papel, senha_hash) VALUES
    (1, 'organizador', 'Organizador do Evento', 'organizador',  '$2y$10$L99ZK9aS6JP0TDonHYmvZ.1Y.7GOF8CHg4sPP7y5dFpYOGf/3YlkO'),
    (2, 'aluno',       'Aluno Teste',           'participante', '$2y$10$L99ZK9aS6JP0TDonHYmvZ.1Y.7GOF8CHg4sPP7y5dFpYOGf/3YlkO'),
    (3, 'ana',         'Ana Souza',             'participante', '$2y$10$L99ZK9aS6JP0TDonHYmvZ.1Y.7GOF8CHg4sPP7y5dFpYOGf/3YlkO'),
    (4, 'bruno',       'Bruno Lima',            'participante', '$2y$10$L99ZK9aS6JP0TDonHYmvZ.1Y.7GOF8CHg4sPP7y5dFpYOGf/3YlkO'),
    (5, 'carla',       'Carla Mendes',          'participante', '$2y$10$L99ZK9aS6JP0TDonHYmvZ.1Y.7GOF8CHg4sPP7y5dFpYOGf/3YlkO');

INSERT IGNORE INTO eventos (id, nome, descricao, data_inicio, data_fim, estado) VALUES
    (4, 'Semana de Tecnologia', 'Palestras e oficinas para testar as inscrições.',
        DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), 'ativo');

INSERT IGNORE INTO sessoes
    (id, evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim, vagas, estado) VALUES
    (9,  4, 1, 'Palestra de Cloud',     'Arquiteturas na nuvem.',              DATE_ADD(CURDATE(), INTERVAL 8 DAY), '14:00', '16:00', 50, 'ativa'),
    (10, 4, 2, 'Roda de Carreira',      'Bate-papo, sobrepõe a Palestra.',     DATE_ADD(CURDATE(), INTERVAL 8 DAY), '15:00', '17:00', 30, 'ativa'),
    (11, 4, 1, 'Painel de Mercado',     'Começa quando a Palestra termina.',   DATE_ADD(CURDATE(), INTERVAL 8 DAY), '16:00', '18:00', 50, 'ativa'),
    (12, 4, 3, 'Hands-on de APIs',      'Turma pequena, 2 vagas, para a fila.', DATE_ADD(CURDATE(), INTERVAL 9 DAY), '09:00', '11:00',  2, 'ativa');

INSERT IGNORE INTO inscricoes (id, sessao_id, usuario_id, estado, entrou_em) VALUES
    (1, 9,  2, 'confirmada', '2026-10-01 09:00:00.000000'),   -- aluno na Palestra de Cloud
    (2, 12, 3, 'confirmada', '2026-10-01 09:05:00.000000'),   -- ana no Hands-on (1ª vaga)
    (3, 12, 4, 'confirmada', '2026-10-01 09:10:00.000000'),   -- bruno no Hands-on (2ª vaga)
    (4, 7,  5, 'confirmada', '2026-10-03 11:00:00.000000');   -- carla no Panorama de Ameaças
