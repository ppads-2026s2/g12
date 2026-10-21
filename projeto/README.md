# Sistema de Gestão de Eventos e Auditórios — Sprint 2

**Grupo G12 — PPADS-2026s2**
Giovanni Suppo (10438719) · Henrique Durão (10438068)

Cadastro de **espaços**, **eventos** e **sessões**, com **gestão de conflito de uso
do espaço físico**. Decisões de arquitetura em [`docs/arquitetura.md`](../docs/arquitetura.md).

## Como rodar

Precisa apenas de PHP 7.4 ou superior — nenhuma extensão adicional, nenhum
servidor de banco de dados e **nenhuma conexão com a internet**.

No Windows, dê um duplo clique em **`INICIAR.bat`**: ele sobe o servidor e abre o
navegador. Deixe a janela preta aberta enquanto usar o sistema.

Pela linha de comando, em qualquer sistema:

```bash
cd projeto/src
php -S localhost:8000
```

Abra **http://localhost:8000/frontend/index.html**

Os dados ficam num banco **MySQL**, configurado em `src/backend/config.local.php`.
O schema e os dados de teste estão em `migrations/` (veja abaixo).

> Rode a partir de `src/`, não de `src/backend/`. Assim o PHP serve o frontend e a
> API na mesma origem e não há problema de CORS.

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
│   ├── config.php            # conexão PDO com o MySQL + helpers de resposta
│   ├── config.local.php      # credenciais do banco — não versionar
│   ├── repositorio.php       # carrega a persistência
│   ├── repositorio_mysql.php # acesso às tabelas (PDO)
│   └── api.php               # roteador de endpoints e regras de negócio
└── frontend/
    ├── index.html       # visão geral: eventos com suas sessões
    ├── pages/
    │   ├── locais.html  # cadastro de espaços
    │   ├── eventos.html # cadastro de eventos
    │   └── sessoes.html # cadastro de sessões + aviso de conflito
    ├── js/
    │   ├── api.js       # wrapper único de fetch
    │   ├── app.js       # lógica das telas
    │   └── validate.js  # validação de formulários
    └── css/style.css
```

### Banco de dados e migrations

O banco é **MySQL** (InfinityFree, via PDO). Os scripts ficam em `migrations/` e
rodam em ordem, pelo phpMyAdmin (selecione o banco e use *Importar*):

| Arquivo | O que faz |
|---|---|
| `000_criar_database.sql` | Cria o banco. No InfinityFree ele já vem criado pelo painel — pule. |
| `001_criar_tabelas.sql` | Tabelas `locais`, `eventos`, `sessoes`, chaves e índices. |
| `002_dados_ficticios.sql` | Dados de teste (inclui casos de conflito e de cancelamento). |

O MySQL do InfinityFree só aceita conexões de dentro da hospedagem; para rodar
no computador, aponte `config.local.php` para um MySQL local. A regra de conflito
é validada em PHP (`buscar_conflito()`, com a consulta SQL equivalente
documentada junto do código).
