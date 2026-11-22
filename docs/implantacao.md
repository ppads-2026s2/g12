# Documento de implantação

**Sistema de Gestão de Eventos e Auditórios — Grupo G12 (PPADS-2026s2)**
Giovanni Suppo (10438719) · Henrique Durão (10438068)

Este documento explica como colocar o sistema no ar (hospedagem ou computador
local), como preparar o banco de dados e como proteger as credenciais. O uso das
telas está no [Manual de uso](manual-de-uso.md).

---

## 1. Visão geral

| Camada | Tecnologia | Onde fica |
|---|---|---|
| Interface | HTML, CSS e JavaScript puro (sem build, sem framework) | `projeto/src/frontend/` |
| API | PHP 7.4 ou superior, ponto de entrada único `api.php` | `projeto/src/backend/` |
| Banco | MySQL ou MariaDB, acessado por PDO | scripts em `projeto/migrations/` |
| Arquivos enviados | fotos, slides e documentos dos eventos | `projeto/src/backend/uploads/` |

O navegador só conversa com `backend/api.php`. As pastas `frontend/` e `backend/`
precisam ficar **lado a lado** no servidor (a interface chama `../backend/api.php`).

## 2. Requisitos

- **PHP 7.4 ou superior** com a extensão `pdo_mysql`. A extensão `mbstring` é
  recomendada (há alternativa quando ela falta).
- **MySQL 8 ou MariaDB 10.3+**.
- Na hospedagem: **Apache** (ou compatível) lendo arquivos `.htaccess`. É o caso do
  InfinityFree, usado pelo grupo.
- Upload de até **10 MB** por arquivo (`upload_max_filesize` e `post_max_size` de
  pelo menos 10M — o padrão do InfinityFree já atende).

## 3. Banco de dados

### 3.1 Criar o banco

- **InfinityFree:** o banco é criado no painel (*MySQL Databases*). O nome, o
  usuário, a senha e o servidor aparecem nessa mesma tela.
- **Local:** rode `000_criar_database.sql` ou crie um banco vazio com
  `utf8mb4_unicode_ci`.

### 3.2 Importar os scripts (migrations), em ordem

No phpMyAdmin: selecione o banco → aba **Importar** → escolha o arquivo → **Executar**.
Um arquivo por vez, na ordem da tabela.

| Arquivo | Conteúdo | Produção? |
|---|---|---|
| `000_criar_database.sql` | Cria o banco. No InfinityFree ele já existe: **pule**. | — |
| `001_criar_tabelas.sql` | Espaços, eventos e sessões | obrigatório |
| `002_dados_ficticios.sql` | Dados de teste das sprints 2 e 3 | opcional |
| `003_usuarios_e_inscricoes.sql` | Usuários e inscrições | obrigatório |
| `004_dados_inscricoes.sql` | Logins de teste (`organizador`, `aluno`, `ana`, `bruno`, `carla`) e inscrições | opcional* |
| `005_admin_usuarios.sql` | Papel e login `admin` | obrigatório |
| `006_presencas.sql` | **Sprint 4:** presenças e transmissões EaD | obrigatório |
| `007_dados_presenca.sql` | **Sprint 4:** evento de demonstração com presenças | opcional* |
| `008_materiais_certificados.sql` | **Sprint 4:** materiais, palestrantes/voluntários e certificados | obrigatório |
| `009_dados_certificados.sql` | **Sprint 4:** palestrantes e materiais de demonstração | opcional* |

\* Os arquivos de demonstração dependem uns dos outros: o 007 usa os logins do 004,
e o 009 usa o evento do 007. **Importe o 007 perto da apresentação**: as datas do
evento de demonstração são calculadas a partir do dia da importação (há uma sessão
"hoje" para mostrar a presença ao vivo).

Todos os scripts podem ser importados de novo sem duplicar dados. Os scripts da
Sprint 4 só **criam tabelas novas** — não alteram as tabelas das sprints anteriores.

### 3.3 Atualizar uma instalação da Sprint 3

Já tem o sistema da Sprint 3 no ar? Basta:

1. Enviar os arquivos novos e alterados (seção 4).
2. Importar `006`, `008` e, se quiser os dados de demonstração, `007` e `009`.

> As telas da Sprint 3 passam a consultar a tabela de presenças. Sem o `006`
> importado, "Minhas inscrições" deixa de funcionar.

## 4. Publicar os arquivos

### 4.1 Hospedagem (InfinityFree)

1. Abra o gerenciador de arquivos (ou um cliente FTP) e entre em `htdocs/`.
2. Envie as pastas **`projeto/src/frontend`** e **`projeto/src/backend`**, de modo
   que fiquem `htdocs/frontend/` e `htdocs/backend/`.
3. Confira que foram junto os arquivos ocultos **`backend/.htaccess`** e
   **`backend/uploads/.htaccess`** (alguns clientes FTP escondem arquivos que
   começam com ponto).
4. Crie o arquivo de credenciais (seção 5). Ele **não** está no repositório.
5. Acesse `https://SEU-DOMINIO/frontend/pages/login.html`.

**Não envie** para a hospedagem a pasta `migrations/` nem os arquivos de
documentação: eles não são necessários para o sistema rodar.

### 4.2 No computador (desenvolvimento)

```bash
cd projeto/src
php -S localhost:8000
```

Abra **http://localhost:8000/frontend/pages/login.html**.

Rode o comando a partir de `projeto/src/`, não de `backend/`: assim o PHP serve a
interface e a API na mesma origem. O servidor embutido do PHP **não lê `.htaccess`**
— use-o só no seu computador, nunca exposto na internet.

O MySQL do InfinityFree só aceita conexões vindas da própria hospedagem. Para rodar
localmente, use um MySQL/MariaDB instalado no computador (XAMPP, por exemplo).

## 5. Credenciais do banco — segurança

As credenciais **nunca** entram no Git. O sistema lê de um destes dois lugares:

1. **Arquivo `backend/config.local.php`** (hospedagem): copie
   `config.local.example.php` para `config.local.php` e preencha:

   ```php
   <?php
   const DB_HOST    = 'servidor-do-painel';
   const DB_PORT    = 3306;
   const DB_NOME    = 'nome-do-banco';
   const DB_USUARIO = 'usuario-do-banco';
   const DB_SENHA   = 'sua-senha-aqui';
   ```

2. **Variáveis de ambiente** `G12_DB_HOST`, `G12_DB_PORT`, `G12_DB_NOME`,
   `G12_DB_USUARIO` e `G12_DB_SENHA` (computador local e testes). Quando
   `G12_DB_NOME` existe, o arquivo é ignorado.

### Proteções em vigor

| Risco | Proteção |
|---|---|
| Alguém abrir `config.local.php` ou outro PHP interno pelo navegador | `backend/.htaccess` só libera o `api.php`; o resto responde *403* |
| Erro de conexão mostrar host/usuário do banco na tela | `display_errors` desligado no `config.php`; o detalhe vai só para o log do servidor, e o usuário vê "Erro interno" |
| Credenciais irem para o GitHub por engano | `.gitignore` cobre `config.local.php`, `*.local.php` e `.env`; e a trava de commit (abaixo) recusa o commit |
| Arquivo enviado ser executado ou aberto direto | `uploads/.htaccess` bloqueia o acesso; arquivos têm nome aleatório e passam pelo `api.php` (seção 6) |
| Scripts SQL serem baixados | `migrations/.htaccess` bloqueia (e a pasta nem precisa ir para a hospedagem) |

**Trava de commit.** O repositório tem `.githooks/pre-commit`, que recusa commits com
o arquivo de credenciais, com uma senha de banco escrita no código ou com o
endereço real do servidor MySQL. Ative uma vez em cada clone:

```bash
git config core.hooksPath .githooks
```

**Se uma senha vazar** (commit, print, mensagem): troque a senha no painel da
hospedagem imediatamente e atualize o `config.local.php`. Apagar o commit não basta
— o histórico pode já ter sido copiado.

## 6. Pasta de arquivos enviados (`backend/uploads/`)

- Precisa existir e permitir escrita pelo PHP (permissão `755` na hospedagem; o
  sistema tenta criá-la se faltar).
- O conteúdo **não** vai para o Git (`.gitignore`); só o `.htaccess` dela vai.
- Cada arquivo é gravado com nome aleatório (`m` + 32 caracteres hexadecimais). O
  nome original fica no banco e só aparece no download.
- Só são aceitas as extensões da lista (fotos: jpg, png, gif, webp; slides: pdf,
  ppt, pptx, odp; documentos: pdf, doc, docx, xls, xlsx, odt), e o conteúdo é
  conferido (uma imagem precisa ser imagem de verdade, um PDF precisa começar como
  PDF). Vídeos são cadastrados só por link.
- **Backup:** copie esta pasta junto com o backup do banco; sem ela, os materiais
  ficam no banco mas os arquivos somem.

## 7. Primeiro acesso

1. Entre com **`admin` / `1234`** e **troque a senha** na tela Usuários.
2. Crie as contas de organizador e de participantes.
3. Em produção, não importe os scripts de demonstração (`002`, `004`, `007`, `009`)
   — eles criam contas com a senha `1234`.

## 8. Conferência depois de implantar

| # | Teste | Esperado |
|---|---|---|
| 1 | Abrir `/backend/config.local.php` no navegador | 403 (bloqueado) |
| 2 | Abrir `/backend/uploads/` no navegador | 403 (bloqueado) |
| 3 | Abrir `/backend/api.php?action=sessao_atual` | `{"sucesso":true,"dados":null}` |
| 4 | Entrar como `organizador` | tela Visão geral com o menu completo |
| 5 | Presença → evento de demonstração → sessão de hoje | lista de inscritos e o código da transmissão |
| 6 | Materiais → enviar um PDF pequeno e publicar | aparece em Materiais para o `aluno` |
| 7 | Certificados → "Emitir para todas as sessões realizadas" | certificados com código; "Abrir" mostra o certificado |
| 8 | Abrir `frontend/pages/certificado.html` sem login e digitar um código | "Certificado válido" |
| 9 | Relatórios → Exportar CSV | arquivo abre no Excel com acentos corretos |

## 9. Problemas comuns

| Sintoma | Causa provável | O que fazer |
|---|---|---|
| "Erro interno ao processar a requisição" em tudo | credenciais erradas ou banco sem as tabelas | confira o `config.local.php` e se todas as migrations obrigatórias foram importadas; veja o log de erros do painel |
| "Minhas inscrições" ou "Presença" com erro interno | `006` não importado | importe `006_presencas.sql` |
| Materiais/Certificados/Relatórios com erro interno | `008` não importado | importe `008_materiais_certificados.sql` |
| "O servidor não conseguiu guardar o arquivo" | pasta `uploads/` ausente ou sem permissão | crie `backend/uploads/` com permissão 755 |
| "O arquivo passa do limite de 10 MB" | arquivo grande | comprima ou cadastre como link (Google Drive, YouTube) |
| Sessão de hoje não aparece na demonstração | `007` importado em outro dia | as datas são relativas à importação; rode o `UPDATE` do cabeçalho do `007` e importe `007` e `009` de novo |
| Página sem estilo ou "Não foi possível falar com o servidor" | `frontend/` e `backend/` não estão lado a lado | publique as duas pastas no mesmo nível |
