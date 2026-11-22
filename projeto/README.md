# Sistema de Gestão de Eventos e Auditórios — versão final (Sprint 4)

**Grupo G12 — PPADS-2026s2**
Giovanni Suppo (10438719) · Henrique Durão (10438068)

Cadastro de **espaços**, **eventos** e **sessões**, com **gestão de conflito de uso
do espaço físico**; na Sprint 3, **login por papel, catálogo com filtros, inscrição
com controle de capacidade, fila de espera com promoção automática e a área "Minhas
inscrições"**; e, na Sprint 4, **controle de presença** (inscritos, não inscritos e
alunos EaD da TV Mackenzie), **materiais**, **certificados** e **relatórios**.

- Implantação (hospedagem, banco, credenciais): [`docs/implantacao.md`](../docs/implantacao.md)
- Uso das telas e roteiro de demonstração: [`docs/manual-de-uso.md`](../docs/manual-de-uso.md)
- Decisões de arquitetura: [`docs/arquitetura.md`](../docs/arquitetura.md)

## Como rodar

Precisa de PHP 7.4 ou superior com a extensão `pdo_mysql` e de um banco MySQL/MariaDB.
O banco do projeto fica na hospedagem (InfinityFree) e só aceita conexões vindas
de lá; para rodar no computador, use um MySQL local e aponte para ele (abaixo).

1. **Banco:** importe, em ordem, os arquivos de `migrations/` (veja a seção
   *Banco de dados e migrations*).
2. **Credenciais:** copie `src/backend/config.local.example.php` para
   `src/backend/config.local.php` e preencha. (Para testes, as variáveis de
   ambiente `G12_DB_HOST`, `G12_DB_PORT`, `G12_DB_NOME`, `G12_DB_USUARIO` e
   `G12_DB_SENHA` têm prioridade sobre esse arquivo.)
3. **Servidor:**

   ```bash
   cd projeto/src
   php -S localhost:8000
   ```

Abra **http://localhost:8000/frontend/pages/login.html**

> Rode a partir de `src/`, não de `src/backend/`. Assim o PHP serve o frontend e a
> API na mesma origem e não há problema de CORS.

## Acesso e permissões

| Usuário | Senha | Papel | O que pode |
|---|---|---|---|
| `admin` | `1234` | administrador | Criar organizadores e participantes, redefinir senhas, ativar/desativar contas (tela Usuários) |
| `organizador` | `1234` | organizador | Cadastrar espaços, eventos e sessões; ver e remover inscrições; registrar presença e validar EaD; publicar materiais; emitir certificados; relatórios |
| `aluno` | `1234` | participante | Ver o catálogo, inscrever-se, cancelar, ver "Minhas inscrições" (com o código de check-in); presença EaD; materiais; "Meus certificados" |

(`ana`, `bruno` e `carla`, também com senha `1234`, são participantes de apoio
para testar a fila de espera.) As permissões são conferidas **na API**, em toda
ação — esconder botões na tela não é a proteção.

## Inscrições

- **Capacidade:** a sessão tem N vagas. Cheia, quem se inscreve entra na **fila de
  espera**, por ordem de chegada.
- **Promoção automática:** ao liberar uma vaga (cancelamento, remoção pelo
  organizador ou aumento de vagas), o primeiro da fila é confirmado na mesma
  operação.
- **Sem duplicidade:** uma inscrição ativa por participante e sessão (trava também
  no banco, por `UNIQUE`).
- **Sem sobreposição:** o mesmo participante não se inscreve em duas sessões com
  horários que se cruzam (horários encostados, como 14:00–16:00 e 16:00–18:00, são
  aceitos).
- **Concorrência:** cada operação roda em transação, travando a sessão
  (`SELECT … FOR UPDATE`); duas pessoas disputando a última vaga são atendidas
  uma de cada vez.

## Sprint 4 — presença, materiais, certificados e relatórios

| Funcionalidade | Regras principais | Código |
|---|---|---|
| **Presença dos inscritos** | Só inscrição confirmada; uma presença por pessoa e sessão (`UNIQUE` no banco); a partir do dia da sessão; check-in pela lista ou pelo código pessoal que o participante vê em "Minhas inscrições" | `backend/presencas.php` · tela `presenca.html` |
| **Não inscritos que entraram no dia** | Com conta (login) ou sem conta (nome + RA/e-mail); só se couber no espaço, guardando o lugar dos inscritos confirmados que ainda não chegaram | `backend/presencas.php` · tela `presenca.html` |
| **EaD — TV Mackenzie (YouTube)** | Organizador cadastra o link e mostra um código na transmissão; o aluno envia o código na tela EaD dentro do prazo; a presença fica pendente até o organizador aprovar | `backend/presencas.php` · telas `presenca.html` e `ead.html` |
| **Materiais** | Arquivo de até 10 MB (lista fechada de extensões e conteúdo conferido) ou link; rascunho/publicado; download só pela API | `backend/materiais.php` · telas `gerenciar-materiais.html` e `materiais.html` |
| **Certificados** | Um por sessão, para presentes (inscritos, não inscritos, EaD aprovados), palestrantes e voluntários; só depois do fim da sessão; código de verificação único; presença desfeita invalida o certificado; validação pública | `backend/certificados.php` · telas `certificados.html`, `meus-certificados.html` e `certificado.html` |
| **Relatórios** | Todos os eventos → sessões → lista nominal; taxa de presença só das sessões realizadas; CSV e impressão | `backend/relatorios.php` · tela `relatorios.html` |

Como as demais operações, presença e emissão de certificados rodam em transação com
a linha da sessão travada (`SELECT … FOR UPDATE`).

## Os três níveis

```
ESPAÇO   Auditório Central, Sala 301
         O local físico. Existe independente de qualquer evento.
              ▲
              │ é ocupado por
              │
EVENTO   Semana da FCI
         Agrupador temático, com janela de datas. NÃO ocupa espaço por si só.
              │
              │ contém 1..*
              ▼
SESSÃO   Palestra de Segurança
         Acontece em um espaço, numa data, num horário.
         É AQUI que o conflito de espaço é verificado.
```

Quem ocupa uma sala num horário é a **sessão** — por isso `local_id` fica em
`sessoes`, não em `eventos`. Dois eventos convivem na mesma semana; duas sessões
no mesmo espaço e horário, não.

## Conflito de uso do espaço físico

Dois intervalos se sobrepõem quando `inicio_a < fim_b E fim_a > inicio_b`.
A verificação roda **antes de todo INSERT e UPDATE** em sessões
(`buscar_conflito()` em `src/backend/api.php`) e a recusa vem com **HTTP 409**
dizendo com o quê conflitou:

> O Auditório Central já está ocupado das 14:00 às 16:00 pela sessão
> "Palestra de Segurança" (Semana da FCI). Escolha outro horário ou outro espaço.

O formulário de sessão também consulta `verificar_conflito` enquanto o usuário
preenche, para o aviso aparecer antes de salvar. Esse aviso é conveniência: a
validação que vale é a do PHP, e forçar o POST ignorando o aviso recebe 409.

| Situação | Resultado |
|---|---|
| 14:00–16:00 e 15:00–17:00, mesmo espaço e data | rejeitado |
| 14:00–16:00 e 16:00–18:00, mesmo espaço | aceito — fim de uma é início da outra |
| 13:00–17:00 sobre uma sessão de 14:00–16:00 | rejeitado — engloba a existente |
| 14:00–16:00 em espaços diferentes | aceito |
| Mesmo espaço e horário, datas diferentes | aceito |
| Editar sessão sem mudar o horário | aceito |
| Nova sessão sobre o horário de uma cancelada | aceito |
| Sessões de **eventos diferentes** no mesmo espaço e horário | rejeitado |

A última linha é a que prova a modelagem: o conflito é do espaço, não do evento.

## Outras regras

- Data da sessão dentro da janela do evento (na criação e na edição)
- Vagas ≤ capacidade do espaço, inclusive ao reduzir a capacidade de um espaço
  que já tem sessões marcadas
- Encurtar a janela de um evento com sessões fora do novo período é recusado
- Cancelar um evento cancela suas sessões em cascata
- Exclusão é sempre lógica (`ativo = 0`, `estado = 'cancelado'`), nunca DELETE

## Estrutura

```
projeto/src/
├── backend/
│   ├── .htaccess             # só o api.php é acessível pelo navegador
│   ├── config.php            # conexão PDO com o MySQL + helpers de resposta
│   ├── config.local.php      # credenciais do banco — não versionar
│   ├── repositorio.php       # carrega a persistência
│   ├── repositorio_mysql.php # acesso às tabelas (PDO)
│   ├── api.php               # roteador: permissões e endpoints
│   ├── auth.php              # login e papéis
│   ├── travas.php            # ordem dos locks (SELECT … FOR UPDATE)
│   ├── inscricoes.php        # inscrição e fila de espera
│   ├── usuarios.php          # contas (administrador)
│   ├── presencas.php         # Sprint 4: presença, não inscritos e EaD
│   ├── materiais.php         # Sprint 4: materiais (upload e links)
│   ├── certificados.php      # Sprint 4: emissão e validação de certificados
│   ├── relatorios.php        # Sprint 4: relatórios
│   └── uploads/              # arquivos enviados (bloqueado ao acesso direto)
└── frontend/
    ├── index.html                    # visão geral: eventos com suas sessões
    ├── pages/
    │   ├── login.html
    │   ├── locais.html, eventos.html, sessoes.html   # cadastros
    │   ├── catalogo.html, minhas-inscricoes.html     # participante
    │   ├── gerenciar-inscricoes.html, usuarios.html
    │   ├── presenca.html             # Sprint 4: presença (organizador)
    │   ├── ead.html                  # Sprint 4: presença EaD (participante)
    │   ├── gerenciar-materiais.html  # Sprint 4: materiais (organizador)
    │   ├── materiais.html            # Sprint 4: materiais (participante)
    │   ├── certificados.html         # Sprint 4: emissão (organizador)
    │   ├── meus-certificados.html    # Sprint 4: participante
    │   ├── certificado.html          # Sprint 4: certificado e validação (público)
    │   └── relatorios.html           # Sprint 4: relatórios (organizador)
    ├── js/                   # api.js (único ponto de fetch), auth.js, app.js e um
    │                         # arquivo por tela (presenca.js, ead.js, materiais.js,
    │                         # certificados.js, relatorios.js…)
    └── css/                  # style.css, inscricoes.css, presenca.css, conteudo.css
```

### Banco de dados e migrations

O banco é **MySQL** (InfinityFree, via PDO). Os scripts ficam em `migrations/` e
rodam em ordem, pelo phpMyAdmin (selecione o banco e use *Importar*):

| Arquivo | O que faz |
|---|---|
| `000_criar_database.sql` | Cria o banco. No InfinityFree ele já vem criado pelo painel — pule. |
| `001_criar_tabelas.sql` | Tabelas `locais`, `eventos`, `sessoes`, chaves e índices. |
| `002_dados_ficticios.sql` | Dados de teste (inclui casos de conflito e de cancelamento). |
| `003_usuarios_e_inscricoes.sql` | Tabelas `usuarios` e `inscricoes` (com `UNIQUE (sessao_id, usuario_id)`). |
| `004_dados_inscricoes.sql` | Logins de teste (senha `1234`), um evento com datas relativas a hoje e inscrições de exemplo; o cabeçalho do arquivo lista cenários de teste. |
| `005_admin_usuarios.sql` | Papel `admin` e o login `admin` (senha `1234`; troque depois). Importe depois do 003. |
| `006_presencas.sql` | Sprint 4: tabelas `presencas` e `transmissoes` (EaD). |
| `007_dados_presenca.sql` | Sprint 4: evento de demonstração com sessões realizadas e uma sessão **hoje**, inscrições, presenças e EaD. Importe no dia da apresentação. |
| `008_materiais_certificados.sql` | Sprint 4: tabelas `materiais`, `colaboradores` (palestrantes/voluntários) e `certificados`. |
| `009_dados_certificados.sql` | Sprint 4: palestrantes, voluntário e materiais de demonstração. |

O MySQL do InfinityFree só aceita conexões de dentro da hospedagem; para rodar
no computador, aponte `config.local.php` para um MySQL local. A regra de conflito
é validada em PHP (`buscar_conflito()`, com a consulta SQL equivalente
documentada junto do código).
