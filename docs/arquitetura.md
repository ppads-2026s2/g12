# Arquitetura e Desenvolvimento — Sistema de Gestão de Eventos e Auditórios

**Versão:** 1.0  
**Data:** Setembro de 2026  
**Grupo:** G12  
**Disciplina:** PPADS-2026s2

**Integrantes:**
- Giovanni Suppo — 10438719
- Henrique Durão — 10438068

---

## 1. Decisões Arquiteturais Estratégicas

### 1.1 Filosofia de Design

A arquitetura foi projetada com foco em **simplicidade, praticidade e rapidez de desenvolvimento**, priorizando:

- **Zero dependências externas** (frontend)
- **Portabilidade total** (funciona em qualquer hosting compartilhado)
- **Curva de aprendizado mínima** para novos desenvolvedores
- **Prototipagem ágil** sem overhead de build tools ou compilação

### 1.2 Padrão Arquitetural

**Arquitetura em 3 camadas (3-Tier Architecture):**

1. **Camada de Apresentação:** HTML + CSS + JavaScript puro (frontend)
2. **Camada de Lógica de Negócio:** PHP (backend leve)
3. **Camada de Persistência:** SQLite (banco de dados embarcado)

### 1.3 Padrão de Comunicação

**REST API simples (via AJAX)**

- Frontend faz requisições HTTP GET/POST para endpoints PHP
- Respostas em JSON
- Sem autenticação complexa (fase inicial)
- CORS habilitado para localhost

---

## 2. Stack Tecnológico

### 2.1 Frontend

| Componente | Tecnologia | Versão | Justificativa |
|-----------|-----------|--------|---------------|
| **Linguagem** | HTML 5 | Atual | Padrão web, suportado universalmente |
| **Estilo** | CSS 3 | Atual | Responsivo, sem dependências |
| **Interatividade** | JavaScript ES6 | Puro | Sem frameworks (React, Vue), execução nativa no browser |
| **HTTP Client** | Fetch API | Nativa | Integrada ao navegador, sem jQuery |

**Estrutura de arquivos:**
```
frontend/
├── index.html           (página principal)
├── pages/
│   ├── locais.html     (gestão de espaços)
│   ├── eventos.html    (gestão de eventos)
│   └── consulta.html   (consulta disponibilidade)
├── js/
│   ├── app.js          (lógica principal, AJAX)
│   ├── utils.js        (funções auxiliares)
│   └── validate.js     (validações de formulário)
└── css/
    ├── style.css       (estilos globais)
    └── responsive.css  (mobile-first)
```

### 2.2 Backend

| Componente | Tecnologia | Versão | Justificativa |
|-----------|-----------|--------|---------------|
| **Runtime** | PHP | 7.4+ | Padrão em hospedagem compartilhada, sem setup |
| **Padrão** | REST API | Simples | Endpoints retornam JSON |
| **Banco de Dados** | SQLite 3 | Embarcado | Zero instalação, arquivo local, transações ACID |
| **Driver BD** | PDO (PHP Data Objects) | Nativo | Integrado ao PHP, seguro contra SQL injection |

**Estrutura de arquivos:**
```
backend/
├── config.php          (conexão BD, funções CRUD)
├── api.php             (endpoints REST)
├── database.db         (arquivo SQLite, gerado automático)
└── logs/
    └── debug.log       (erros e auditoría)
```

### 2.3 Banco de Dados

**SQLite 3**

- **Tipo:** Relacional, transacional
- **Arquivo:** `database.db` (no diretório raiz)
- **Backup:** Copiar arquivo `database.db`
- **Ferramentas:** SQLite Browser (GUI), ou comando `sqlite3` (CLI)

**Tabelas principais:**
```sql
usuarios   (id, nome, email, senha_hash, perfil, ativo, criado_em)
locais     (id, nome, endereco, capacidade, foto, ativo, criado_em)
eventos    (id, nome, descricao, data_inicio, data_fim, estado, criado_por, criado_em)
sessoes    (id, evento_id, local_id, titulo, descricao, data, hora_inicio, hora_fim,
            vagas_totais, estado, criado_em)
inscricoes (id, sessao_id, usuario_id, estado, data_inscricao)
reacoes    (id, sessao_id, usuario_id, tipo, criado_em)
```

**Hierarquia de três níveis:**

```
LOCAL  (Auditório Central, Sala 301)
   ▲
   │ ocupado por
   │
EVENTO (Semana da FCI)
   │
   │ contém 1..*
   ▼
SESSÃO (Palestra de Segurança, Workshop de IA)
   │
   │ recebe 0..*
   ▼
INSCRIÇÃO ← PARTICIPANTE
```

- **Local** é o espaço físico. Existe independentemente de qualquer evento.
- **Evento** é o guarda-chuva temático, com uma janela de datas. Não ocupa espaço por si só.
- **Sessão** é a atividade concreta: acontece em um local, em uma data e faixa de horário, e tem vagas. É aqui que o participante se inscreve.

**Consequência para o conflito de espaço:** a verificação de sobreposição é feita sobre `sessoes`, nunca sobre `eventos`. Dois eventos podem ocorrer na mesma semana sem problema; duas sessões é que não podem ocupar o mesmo local no mesmo horário. Esta é a decisão de modelagem que sustenta a RN01.

---

## 3. Justificativas de Escolha

### 3.1 Por que HTML + CSS + JavaScript puro (sem frameworks)?

✓ **Sem dependências npm/webpack** — funciona direto no browser  
✓ **Portabilidade máxima** — roda em qualquer navegador, qualquer versão  
✓ **Tempo de desenvolvimento reduzido** — sem curva de aprendizado de frameworks  
✓ **Performance** — zero overhead de biblioteca grande  
✓ **Fácil debug** — código legível, sem "magic" do framework  

### 3.2 Por que PHP?

✓ **Suporte universal** — disponível em 99% dos hostings  
✓ **Zero setup** — não precisa instalar Node.js, Python, etc.  
✓ **Sintaxe simples** — curva de aprendizado baixa  
✓ **Integrado com web servers** — Apache, Nginx já executam PHP  
✓ **PDO nativo** — segurança contra SQL injection sem dependências  

### 3.3 Por que SQLite?

✓ **Zero instalação** — arquivo único, sem servidor de BD rodando  
✓ **Perfeito para MVP** — escalabilidade garantida até ~1GB de dados  
✓ **Transações ACID** — integridade de dados garantida  
✓ **Backup trivial** — copiar o arquivo `database.db`  
✓ **Migração futura** — código PDO funciona com PostgreSQL/MySQL depois  
✓ **Hosting compartilhado** — suportado universalmente  

### 3.4 Por que REST API simples (AJAX)?

✓ **Comunica entre frontend e backend** sem refresh de página  
✓ **JSON simples** — fácil de parsear em JavaScript  
✓ **Escalável** — mesma API pode servir web e mobile futuros  
✓ **Padrão de facto** — estrutura que qualquer dev conhece  

---

## 4. Fluxo de Requisição (Exemplo)

**Admin clica "Criar Sessão"** — o caminho mais completo do sistema, porque é onde o conflito de espaço é verificado:

```
 1. HTML (formulário) → JavaScript (app.js)
      ↓
 2. validate.js confere os campos (data, horário, vagas)
      ↓
 3. api.js faz POST → api.php?action=criar_sessao
      ↓
 4. api.php recebe e chama exigir_admin()
      ↓
 5. Valida vagas ≤ capacidade do local              (RN02)
      ↓
 6. Consulta sobreposição de horário no mesmo local (RN01)
      ↓
    ├── há conflito  → HTTP 409 + título da sessão conflitante
    └── sem conflito → segue
      ↓
 7. PDO executa INSERT na tabela sessoes
      ↓
 8. Retorna {"sucesso": true, "dados": {...}}
      ↓
 9. api.js resolve a promise
      ↓
10. app.js exibe a mensagem e recarrega a lista
```

A validação de conflito acontece no passo 6, **no servidor**. O frontend também consulta a disponibilidade enquanto o admin preenche o formulário, mas isso é conveniência: a decisão que vale é a do PHP.

---

## 5. Estrutura de Diretórios do Projeto

```
g12-main/
├── README.md
├── docs/
│   ├── visao.md                    (Visão e Escopo v2)
│   ├── arquitetura.md              (este arquivo)
│   ├── casos-de-uso.md
│   ├── modelo-dominio.md
│   └── user-story/
│       ├── user-story.md
│       ├── index.html
│       └── styles.css
├── src/                            (código da aplicação)
│   ├── backend/
│   │   ├── config.php              (conexão PDO, schema, seed)
│   │   ├── auth.php                (sessão, login, permissões)
│   │   ├── api.php                 (roteador de endpoints REST)
│   │   ├── database.db             (SQLite, gerado na 1ª execução)
│   │   ├── uploads/                (fotos dos espaços)
│   │   └── logs/
│   │       └── debug.log
│   └── frontend/
│       ├── index.html              (login + catálogo de sessões)
│       ├── pages/
│       │   ├── locais.html         (cadastro de espaços)
│       │   ├── eventos.html        (cadastro de eventos)
│       │   ├── sessoes.html        (cadastro de sessões)
│       │   ├── consulta.html       (consulta disponibilidade)
│       │   └── minhas.html         (área do cliente)
│       ├── js/
│       │   ├── app.js              (bootstrap, troca de perfil)
│       │   ├── api.js              (wrapper único de fetch)
│       │   ├── utils.js            (formatação, helpers de DOM)
│       │   └── validate.js         (validação de formulários)
│       └── css/
│           ├── style.css
│           └── responsive.css
└── .gitignore
```

---

## 6. Fluxo de Desenvolvimento (Workflow)

### 6.1 Ambiente Local

**Pré-requisitos:**
- PHP 7.4+ instalado
- Editor de código (VS Code, Sublime, etc.)
- Git

**Setup:**
```bash
# Clonar repositório
git clone https://github.com/ppads-2026s2/g12.git
cd g12/src/backend

# Rodar servidor PHP embutido
php -S localhost:8000

# Abrir no navegador
http://localhost:8000/../frontend/index.html
```

### 6.2 Desenvolvimento em Branches

```
main (branch de produção)
  └── develop (branch de desenvolvimento)
      ├── feature/cadastro-locais
      ├── feature/cadastro-eventos
      ├── feature/consulta-disponibilidade
      └── bugfix/conflito-horarios
```

### 6.3 Commits e Atribuição

- **Todos os membros devem ter commits com seu nome** (`git config user.name "Nome"`)
- Cada feature tem um branch separado
- PR (Pull Request) para merge em develop
- Merge em main apenas após testes aprovados

---

## 7. Funcionalidades Implementadas e Planejadas

A numeração F0x segue o documento de Visão e Escopo (`docs/visao.md`).

### 7.1 F02 — Cadastro e Gestão de Espaços (Locais)

**Endpoints:**
- `GET  api.php?action=listar_locais` — Lista espaços ativos (cliente + admin)
- `GET  api.php?action=obter_local&id=1` — Detalhes de um espaço
- `POST api.php?action=criar_local` — Cadastra espaço (admin)
- `POST api.php?action=atualizar_local` — Altera espaço (admin)
- `POST api.php?action=deletar_local` — Desativa espaço (admin)
- `POST api.php?action=upload_foto_local` — Envia foto do espaço (admin)

**Campos:** nome, endereço, capacidade, foto (opcional), ativo

**Regras:**
- Exclusão é lógica (`ativo = 0`), para não quebrar sessões históricas que apontam para o espaço
- Capacidade deve ser inteiro maior que zero

### 7.2 F04a — Cadastro e Gestão de Eventos

Evento é o agrupador temático: "Semana da FCI", "Ciclo de Palestras de Outubro".

**Endpoints:**
- `GET  api.php?action=listar_eventos` — Lista eventos (cliente + admin)
- `GET  api.php?action=obter_evento&id=1` — Evento + suas sessões
- `POST api.php?action=criar_evento` — Cadastra evento (admin)
- `POST api.php?action=atualizar_evento` — Altera evento (admin)
- `POST api.php?action=deletar_evento` — Cancela evento (admin)

**Campos:** nome, descrição, data início, data fim, estado, criado por

**Regras:**
- `data_fim` não pode ser anterior a `data_inicio`
- Evento não reserva espaço físico; quem ocupa local é a sessão
- Cancelar um evento cancela suas sessões em cascata

### 7.3 F04b — Cadastro e Gestão de Sessões

Sessão é a atividade concreta dentro de um evento: "Palestra de Segurança", "Workshop de IA".

**Endpoints:**
- `GET  api.php?action=listar_sessoes` — Lista sessões, com filtro por evento/estado/local
- `GET  api.php?action=obter_sessao&id=1` — Detalhes da sessão
- `POST api.php?action=criar_sessao` — Cadastra sessão (admin)
- `POST api.php?action=atualizar_sessao` — Altera sessão (admin)
- `POST api.php?action=deletar_sessao` — Cancela sessão (admin)

**Campos:** evento, local, título, descrição, data, hora início, hora fim, vagas totais, estado

**Validações:**
- RN01 — rejeita sessão com horário sobreposto a outra sessão no mesmo local e data
- RN02 — `vagas_totais` não pode exceder a capacidade do local
- Data da sessão deve estar dentro da janela do evento
- `hora_fim` deve ser posterior a `hora_inicio`

### 7.4 F03 — Consulta de Disponibilidade de Espaços

**Endpoint:**
- `GET api.php?action=consultar_disponibilidade&data=2026-10-15&hora_inicio=14:00&hora_fim=16:00&capacidade=50`

**Retorna:** espaços livres na janela informada, com capacidade suficiente. Usado pelo formulário de sessão para avisar do conflito antes de o admin tentar salvar.

### 7.5 F01 — Autenticação e Perfis

**Endpoints:**
- `POST api.php?action=login` — Autentica (e-mail + senha)
- `POST api.php?action=logout` — Encerra sessão
- `GET  api.php?action=verificar_sessao` — Retorna o usuário logado ou nulo

**Perfis:**
- **CLIENTE** — consulta, inscreve-se, cancela inscrição, reage, vê participantes e histórico
- **ADMIN** — gerencia espaços, eventos e sessões, e administra participantes

O botão de troca de perfil na interface controla apenas o que é exibido. A permissão efetiva é verificada no PHP a partir da sessão.

### 7.6 F06 — Inscrição em Sessões

O participante se inscreve na **sessão**, não no evento.

**Endpoints:**
- `POST api.php?action=inscrever` — Inscreve na sessão (cliente)
- `POST api.php?action=desinscrever` — Cancela inscrição (cliente)
- `GET  api.php?action=minhas_inscricoes` — Sessões futuras confirmadas (cliente)
- `GET  api.php?action=meu_historico` — Sessões já realizadas (cliente)
- `GET  api.php?action=listar_participantes&sessao_id=1` — Participantes da sessão
- `POST api.php?action=remover_participante` — Remove participante (admin)

**Regras:**
- RN03 — inscrições confirmadas nunca excedem `vagas_totais`
- RN06 — um participante não tem duas inscrições ativas na mesma sessão
- Cliente vê apenas o nome dos demais participantes; admin vê nome, e-mail e data

### 7.7 F07 — Reações (like/dislike)

**Endpoints:**
- `POST api.php?action=reagir` — Registra ou troca a reação (cliente)
- `POST api.php?action=remover_reacao` — Remove a reação (cliente)

**Tabela:** `reacoes (id, sessao_id, usuario_id, tipo, criado_em)` com índice único em `(sessao_id, usuario_id)`.

Reagir com o mesmo tipo duas vezes desfaz a reação; reagir com tipo diferente troca.

### 7.8 Sistema de Permissões

| Ação | CLIENTE | ADMIN |
|---|---|---|
| listar_locais / obter_local | ✓ | ✓ |
| criar_local / atualizar_local / deletar_local | ✗ | ✓ |
| upload_foto_local | ✗ | ✓ |
| listar_eventos / obter_evento | ✓ | ✓ |
| criar_evento / atualizar_evento / deletar_evento | ✗ | ✓ |
| listar_sessoes / obter_sessao | ✓ | ✓ |
| criar_sessao / atualizar_sessao / deletar_sessao | ✗ | ✓ |
| consultar_disponibilidade | ✗ | ✓ |
| inscrever / desinscrever | ✓ | ✗ |
| minhas_inscricoes / meu_historico | ✓ | ✗ |
| listar_participantes | ✓ (só nomes) | ✓ (dados completos) |
| remover_participante | ✗ | ✓ |
| reagir / remover_reacao | ✓ | ✗ |

## 8. Segurança

### 8.1 Proteções Implementadas

| Proteção | Método |
|----------|--------|
| **SQL Injection** | PDO prepared statements |
| **XSS** | htmlspecialchars() no output |
| **CSRF** | Validação de referrer (fase 2) |
| **Autenticação** | Session-based com hash bcrypt (fase 2) |

### 8.2 Boas Práticas

- Nenhuma senha armazenada em plain text
- Erros não exibem detalhes técnicos ao usuário
- Logs registram todas as ações críticas
- Inputs validados tanto frontend quanto backend

---

## 9. Testes

### 9.1 Testes Manuais (Sprint 2)

- [ ] Criar local e validar se aparece na lista
- [ ] Tentar criar evento com conflito de horário → deve rejeitar
- [ ] Criar evento e validar se capacidade é respeitada
- [ ] Consultar disponibilidade com vários critérios
- [ ] Deletar local e validar se desativa (não remove)
- [ ] Atualizar evento e validar mudanças

### 9.2 Testes Automatizados (Futuro)

- PHPUnit para testes unitários
- Postman/Thunder Client para testes de API
- Selenium para testes de interface

---

## 10. Deploy e Hospedagem

### 10.1 Hosting Recomendado

- **Hostinger, GoDaddy, Locaweb, 000webhost** (compartilhado com PHP)
- **Requisitos mínimos:** PHP 7.4+, suporte a upload de arquivos

### 10.2 Passos de Deploy

1. Fazer upload de todos os arquivos (via FTP/SFTP)
2. Alterar permissões da pasta backend para 755
3. Alterar permissões de database.db para 666 (escrita)
4. Testar acesso ao index.html no navegador

### 10.3 Monitoramento

- Verificar logs em `backend/logs/debug.log`
- Monitorar tamanho de `database.db` (crescimento)
- Testar backup automático do arquivo database.db

---

## 11. Roadmap Técnico

**Sprint 2 (atual):**
- Autenticação e perfis cliente/admin (F01)
- Cadastro de espaços, com foto opcional (F02)
- Cadastro de eventos (F04a)
- Cadastro de sessões (F04b)
- **Gestão de conflito de uso do espaço físico (RN01)**
- Consulta de disponibilidade (F03)
- Inscrição e cancelamento em sessões (F06)
- Lista de participantes e remoção pelo admin
- Reações like/dislike (F07)
- Área do cliente: sessões futuras e histórico

**Sprint 3:**
- Fila de espera quando a sessão lota (F07 da visão)
- Notificação de promoção da fila

**Sprint 4:**
- Check-in e registro de presença (F09)
- Geração de QR Code por inscrição

**Sprint 5:**
- Emissão e verificação de certificados (F10)
- Painel administrativo com contagens (F11)

**Sprint 6:**
- Testes de aceitação de todos os fluxos
- Documentação final
- Deploy em produção

---

## 12. Referências e Documentação

- **PDO PHP:** https://www.php.net/manual/pt_BR/class.pdo.php
- **SQLite:** https://www.sqlite.org/
- **Fetch API:** https://developer.mozilla.org/en-US/docs/Web/API/Fetch_API
- **REST API Design:** https://restfulapi.net/

---

## 13. Histórico de Versões

| Versão | Data | Alterações |
|--------|------|-----------|
| 1.0 | Setembro 2026 | Documento inicial: decisões arquiteturais, stack, estrutura |

---

**Documento preparado por:** Grupo G12  
**Data:** Setembro de 2026  
**Próxima revisão:** Após Sprint 2 (implementação)

---

**Fim do documento.**
