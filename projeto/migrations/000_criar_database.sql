-- 000 — Criação do banco de dados.
--
-- No InfinityFree o banco já foi criado pelo painel (MySQL Databases), com o
-- nome if0_43036818_ppads, e o usuário da hospedagem NÃO tem permissão para
-- CREATE DATABASE. Lá, PULE este arquivo e comece pelo 001.
--
-- Serve para quem for rodar o projeto num MySQL/MariaDB próprio.

CREATE DATABASE IF NOT EXISTS `if0_43036818_ppads`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `if0_43036818_ppads`;
