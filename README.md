# G12 — Sistema de Gestão de Eventos e Auditórios

**Grupo G12 — PPADS-2026s2**
Giovanni Suppo (10438719) · Henrique Durão (10438068)

Cadastro de espaços, eventos e sessões, com controle de conflito de uso do espaço
físico, login por papel, catálogo com filtros e inscrição com fila de espera. Na
versão final (Sprint 4): controle de presença nas sessões (inscritos, não inscritos
e alunos EaD da TV Mackenzie), compartilhamento de materiais, emissão e validação
de certificados e relatórios de participação.

## Documentação

- **Documento de implantação:** [`docs/implantacao.md`](docs/implantacao.md) — como
  publicar, preparar o banco e proteger as credenciais
- **Manual de uso:** [`docs/manual-de-uso.md`](docs/manual-de-uso.md) — cada tela, por
  perfil, e o roteiro de demonstração
- **Como rodar e regras do sistema:** [`projeto/README.md`](projeto/README.md)
- **Decisões de arquitetura:** [`docs/arquitetura.md`](docs/arquitetura.md)

## Estrutura do repositório

```
.
├── docs/                    documentação (visão, arquitetura, casos de uso,
│                            modelo de domínio, user stories, implantação e uso)
├── .githooks/               trava que recusa commit com credenciais do banco
└── projeto/
    ├── README.md            como rodar, logins de teste e regras do sistema
    ├── migrations/          scripts SQL do banco, para rodar em ordem (000 a 009)
    └── src/
        ├── backend/         API em PHP (api.php) e acesso ao MySQL
        └── frontend/        telas em HTML, CSS e JavaScript
```

## Entregas (tags)

| Tag | Conteúdo |
|---|---|
| `SPRINT1` | Modelo de domínio |
| `SPRINT2` | Cadastro de espaços, eventos e sessões, com conflito de espaço |
| `SPRINT3` | Banco MySQL, login, catálogo, inscrições e fila de espera |
| `SPRINT4` | Versão final: presença (inscritos, não inscritos, EaD), materiais, certificados e relatórios |
