# G12 — Sistema de Gestão de Eventos e Auditórios

**Grupo G12 — PPADS-2026s2**
Giovanni Suppo (10438719) · Henrique Durão (10438068)

Cadastro de espaços, eventos e sessões, com controle de conflito de uso do espaço
físico, login por papel, catálogo com filtros e inscrição com fila de espera.

## Estrutura do repositório

```
.
├── docs/                    documentação (visão, arquitetura, casos de uso,
│                            modelo de domínio e user stories)
└── projeto/
    ├── README.md            como rodar, logins de teste e regras do sistema
    ├── migrations/          scripts SQL do banco, para rodar em ordem (000 a 005)
    └── src/
        ├── backend/         API em PHP (api.php) e acesso ao MySQL
        └── frontend/        telas em HTML, CSS e JavaScript
```

- **Como rodar e testar:** [`projeto/README.md`](projeto/README.md)
- **Decisões de arquitetura:** [`docs/arquitetura.md`](docs/arquitetura.md)

## Entregas (tags)

| Tag | Conteúdo |
|---|---|
| `SPRINT1` | Modelo de domínio |
| `SPRINT2` | Cadastro de espaços, eventos e sessões, com conflito de espaço |
| `SPRINT3` | Banco MySQL, login, catálogo, inscrições e fila de espera |
