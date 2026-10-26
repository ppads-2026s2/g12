-- 005 — Perfil de administrador (cria organizadores e participantes).
--
-- O admin só gerencia contas: não cadastra espaços/eventos nem se inscreve.
-- Login de teste:  admin / 1234   (troque a senha depois, na tela Usuários).
--
-- No phpMyAdmin: selecione o banco if0_43036818_ppads, aba "Importar".
-- Pode ser importado de novo sem duplicar o admin.

SET NAMES utf8mb4;

ALTER TABLE usuarios
    MODIFY papel ENUM('admin','organizador','participante') NOT NULL;

INSERT INTO usuarios (usuario, nome, papel, senha_hash)
SELECT 'admin', 'Administrador', 'admin',
       '$2y$10$L99ZK9aS6JP0TDonHYmvZ.1Y.7GOF8CHg4sPP7y5dFpYOGf/3YlkO'
WHERE NOT EXISTS (SELECT 1 FROM usuarios WHERE usuario = 'admin');
