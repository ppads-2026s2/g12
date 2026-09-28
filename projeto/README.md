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

Os dados de demonstração são criados no primeiro acesso. Para voltar ao estado
original, use **`RESTAURAR-DADOS.bat`** ou apague `src/backend/dados.json`.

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
│   ├── config.php       # helpers de resposta + camada SQLite/PDO (INATIVA)
│   ├── repositorio.php  # persistência ativa: registros em dados.json
│   ├── api.php          # roteador de endpoints e regras de negócio
│   └── dados.json       # gerado na 1ª execução — não versionado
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

### Sobre a persistência

A camada de dados ativa é `repositorio.php`, que guarda os registros num arquivo
JSON local. A implementação em **SQLite via PDO** descrita no `arquitetura.md`
está preservada e completa em `config.php` (conexão, schema das três tabelas,
índices e seed), apenas **desativada** pela constante `USAR_SQLITE = false`,
para a aplicação rodar em qualquer instalação de PHP enquanto o ambiente de
hospedagem não está definido.

Os nomes de tabela e de campo são os mesmos nas duas camadas, e nenhuma regra de
negócio depende dessa escolha: a validação de conflito é a mesma condição de
sobreposição, e a consulta SQL equivalente está documentada junto do código em
`buscar_conflito()`.

## API

Todas as respostas seguem `{"sucesso": true, "dados": ...}` ou
`{"sucesso": false, "erro": "mensagem"}`.
Códigos: `200` ok · `400` dados inválidos · `404` não encontrado ·
`405` método incorreto · `409` conflito de espaço · `500` erro interno.

| Ação | Método | Parâmetros |
|---|---|---|
| `listar_locais` | GET | — |
| `criar_local` | POST | `nome`, `endereco`, `capacidade` |
| `atualizar_local` | POST | `id` + campos |
| `deletar_local` | POST | `id` (marca `ativo = 0`) |
| `listar_eventos` | GET | `estado?` — retorna com a contagem de sessões |
| `criar_evento` | POST | `nome`, `descricao?`, `data_inicio`, `data_fim` |
| `atualizar_evento` | POST | `id` + campos |
| `deletar_evento` | POST | `id` — cancela as sessões em cascata |
| `listar_sessoes` | GET | `evento_id?`, `local_id?`, `estado?` |
| `criar_sessao` | POST | `evento_id`, `local_id`, `titulo`, `descricao?`, `data`, `hora_inicio`, `hora_fim`, `vagas` |
| `atualizar_sessao` | POST | `id` + campos |
| `deletar_sessao` | POST | `id` |
| `verificar_conflito` | GET | `local_id`, `data`, `hora_inicio`, `hora_fim`, `sessao_id?` |
