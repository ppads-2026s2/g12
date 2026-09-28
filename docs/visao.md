# Visão e Escopo — Sistema de Gestão de Eventos e Auditórios

**Versão:** 2.0  
**Data:** Setembro de 2026  
**Projeto:** Gestão de Eventos e Auditórios Acadêmicos  
**Grupo:** G12  
**Repositório:** `ppads-2026s2/g12`

**Integrantes:**
- Giovanni Suppo — 10438719
- Henrique Durão — 10438068

---

## 1. Visão do Produto

### 1.1 Contexto e Problema

Instituições de ensino realizam palestras, seminários, semanas acadêmicas e outros eventos que exigem coordenação de espaços, horários, vagas, inscrições, presença e certificação. Quando essas atividades são tratadas por ferramentas desconectadas ou procedimentos manuais, a organização tende a enfrentar:

- **Conflitos de agenda:** Dupla alocação de espaços para horários sobrepostos
- **Controle de lotação inadequado:** Overbooking ou subutilização de capacidade
- **Registro de presença pouco confiável:** Listas manuais, duplicações, falsificações
- **Emissão de certificados manual:** Processo lento, propenso a erros, dificuldade de rastreabilidade

O projeto propõe uma solução integrada para apoiar o ciclo operacional de eventos acadêmicos, desde o planejamento do evento e a reserva do auditório até a inscrição dos participantes, o controle de presença e a disponibilização de certificados.

### 1.2 Declaração de Visão

Para **organizadores e participantes de eventos acadêmicos** que precisam administrar espaços, vagas e participação de forma coordenada, o **Sistema de Gestão de Eventos e Auditórios** é uma plataforma que centraliza a criação de eventos, a alocação de auditórios, as inscrições, o controle de presença e a certificação.

Diferentemente de um conjunto de controles manuais ou ferramentas isoladas, a solução mantém essas atividades relacionadas em um fluxo único e consistente, reduzindo erros operacionais e melhorando a experiência do participante.

### 1.3 Objetivos Principais

- **Reduzir o esforço operacional** necessário para organizar eventos acadêmicos
- **Evitar conflitos de uso** de auditórios e apoiar a escolha de espaços compatíveis com a quantidade esperada de participantes
- **Controlar automaticamente** a quantidade de vagas disponíveis e o tratamento de eventos lotados
- **Dar visibilidade ao participante** sobre suas inscrições e situação em cada evento (confirmado, fila de espera, cancelado)
- **Registrar presença** de forma rápida, auditável e resistente a fraudes
- **Automatizar a emissão** de certificados para participantes que efetivamente compareceram
- **Permitir acompanhamento administrativo** básico sobre eventos, inscrições, presença e certificação
- **Rastrear histórico completo** de eventos e participações para fins de auditoria

### 1.4 Perfis de Usuário

| Perfil | Responsabilidades e Necessidades Principais |
|--------|---------------------------------------------|
| **Administrador / Organizador** | Cadastra e administra auditórios; cria e gerencia eventos; consulta disponibilidade de espaços; acompanha vagas e inscrições; realiza o check-in; acompanha presenças e certificados; gera relatórios básicos de eventos. |
| **Participante** | Consulta eventos disponíveis; realiza e cancela inscrições; acompanha inscrição confirmada ou posição em fila de espera; apresenta sua identificação de check-in; consulta e obtém seus certificados. |
| **Desenvolvedor / Integrador** | Mantém e estende a plataforma; integra com sistemas acadêmicos (se necessário em fases futuras); garante conformidade com dados e regulamentações. |

### 1.5 Perspectiva do Produto

A solução deve ser entendida como um **sistema de apoio à gestão do ciclo de eventos**. A forma de implementação é deliberadamente aberta: a equipe poderá decidir como estruturar a aplicação e em quais plataformas disponibilizá-la, desde que:

- Os fluxos funcionais descritos neste documento sejam preservados
- As regras de negócio essenciais sejam implementadas
- A integridade dos dados de participantes e certificados seja garantida

A solução **não é** um sistema de financeiro/vendas de ingressos, nem sistema acadêmico completo. É um módulo especializado em gestão de eventos.

---

## 2. Escopo Funcional

### 2.1 Funcionalidades Incluídas no Escopo

#### **F01 — Acesso e Perfis de Usuário**
- Permitir que usuários acessem o sistema de forma identificada (login com credenciais)
- Distinguir, no mínimo, os perfis **Administrador/Organizador** e **Participante**
- Restringir operações administrativas aos usuários autorizados
- Manter histórico de login para auditoria

#### **F02 — Cadastro e Gestão de Auditórios ou Locais**
- Permitir ao administrador cadastrar, consultar, alterar e desativar locais utilizados em eventos
- Registrar, no mínimo:
  - Nome/identificação do local
  - Capacidade máxima
  - Localização (prédio, andar, número da sala)
  - Recursos disponíveis (projetor, microfone, assentos, etc.)
- Permitir registrar indisponibilidades ou bloqueios de agenda (manutenção, evento externo)
- Validar que não haja duplicação de nomes de locais

#### **F03 — Consulta de Disponibilidade de Locais**
- Permitir consultar locais disponíveis para uma data e intervalo de horário
- Permitir considerar a capacidade necessária para o público esperado
- Retornar somente locais compatíveis com o horário e, quando informado, com a capacidade requerida
- Informar claramente quando não houver local disponível que atenda aos critérios

#### **F04 — Cadastro e Gestão de Eventos**
- Permitir criar, consultar, alterar e encerrar eventos
- Registrar:
  - Título e descrição do evento
  - Data, horário de início e término
  - Local (auditório) associado
  - Quantidade de vagas disponíveis
  - Organizador responsável
  - Fila de espera habilitada (sim/não)
- Permitir organizar um evento principal com subeventos (ex: Semana da FCI com palestras individuais)
- Apresentar estado do evento: **aberto** (inscrições ativas), **lotado**, **encerrado** (inscrições fechadas), **realizado** (evento passou)
- Impedir a associação de eventos ao mesmo local em horários conflitantes
- Permitir alteração de vagas enquanto o evento estiver aberto

#### **F05 — Catálogo e Consulta de Eventos**
- Apresentar aos participantes os eventos disponíveis (estado = aberto ou realizado)
- Exibir informações suficientes para decisão de inscrição:
  - Título e descrição
  - Data, horário e duração
  - Local
  - Número de vagas disponíveis / vagas totais
  - Estado da fila de espera (se ativa)
  - Organizador
- Permitir acessar os detalhes completos do evento
- Quando existirem subeventos, exibir a hierarquia e permitir navegação

#### **F06 — Inscrição em Eventos**
- Permitir que um participante se inscreva em um evento aberto (requer autenticação)
- Confirmar imediatamente a inscrição enquanto houver vagas disponíveis
- Impedir inscrições duplicadas do mesmo participante no mesmo evento
- Impedir novas inscrições em eventos encerrados, fechados ou já realizados
- Permitir cancelamento de inscrição enquanto o evento estiver aberto
- Registrar timestamp de inscrição e cancelamento para auditoria

#### **F07 — Fila de Espera**
- Quando as vagas estiverem esgotadas, permitir que o participante ingresse em uma fila de espera (se habilitada)
- Preservar a ordem de entrada na fila (FIFO)
- Promover automaticamente participantes da fila quando novas vagas forem liberadas (por cancelamento ou aumento de vagas)
- Atualizar a situação do participante de **'em espera'** para **'confirmado'** após a promoção
- Notificar o participante promovido (implementação futura)

#### **F08 — Área do Participante**
- Permitir que o participante consulte suas inscrições (dashboard pessoal)
- Exibir o estado de cada participação: **confirmado**, **em fila de espera**, **cancelado** ou **concluído**
- Disponibilizar o identificador de check-in (quando inscrição confirmada)
- Disponibilizar o acesso aos certificados (quando presença registrada)
- Mostrar histórico de eventos anteriores do participante

#### **F09 — Controle de Presença / Check-in**
- Disponibilizar para cada inscrição confirmada um identificador individual de check-in, apresentado como:
  - **QR Code** (padrão)
  - Ou mecanismo equivalente (código numérico, NFC, etc.)
- Quando disponível, usar o chip identificador do crachá do aluno como forma principal de check-in
- Permitir ao administrador validar esse identificador no momento do evento (via aplicação mobile ou web)
- Aceitar o check-in somente para participante inscrito no evento correspondente
- Impedir que o mesmo identificador seja utilizado mais de uma vez no mesmo evento
- Registrar a presença e o horário exato em que o check-in foi efetuado
- Informar claramente se o check-in foi aceito ou rejeitado (com motivo)
- Permitir check-in offline com sincronização posterior

#### **F10 — Certificados**
- Gerar certificado de participação apenas para quem tiver presença registrada
- Incluir no certificado informações essenciais:
  - Nome completo do participante
  - Título do evento
  - Data do evento
  - Carga horária (em horas)
- Associar ao certificado um código único de verificação (hash ou UUID)
- Permitir ao participante acessar ou baixar seu certificado (PDF)
- Permitir que a organização confira a validade de um certificado a partir de seu código de verificação
- Armazenar o certificado no sistema com timestamp de emissão

#### **F11 — Acompanhamento Administrativo Básico**
- Permitir ao administrador consultar:
  - Lista de eventos (com filtros por data, local, estado)
  - Lista de inscritos e participantes presentes em cada evento
  - Fila de espera para eventos lotados
- Apresentar contagens básicas:
  - Vagas totais vs. inscritos confirmados vs. em fila de espera
  - Taxa de presença (comparecimento vs. inscritos confirmados)
  - Certificados emitidos
- Permitir ajustes administrativos necessários, como:
  - Alterar quantidade de vagas
  - Promover/remover participantes manualmente da fila
  - Registrar/remover presença manualmente
  - Reemitir certificado

---

### 2.2 Regras de Negócio Essenciais

| ID | Regra | Descrição |
|----|-------|-----------|
| **RN01** | Sem conflito de agenda | Um local não pode receber dois eventos com horários sobrepostos. |
| **RN02** | Respeitar capacidade | A capacidade de um local deve ser considerada na escolha do espaço para o evento. Uma tentativa de alocar mais vagas que a capacidade deve ser rejeitada. |
| **RN03** | Limite de inscrições | O número de inscrições confirmadas não deve ultrapassar a quantidade de vagas definida para o evento. |
| **RN04** | Fila de espera obrigatória | Quando não houver vagas e a fila estiver habilitada, novas solicitações devem ser encaminhadas para a fila de espera. Se a fila estiver desabilitada, a inscrição é rejeitada. |
| **RN05** | Ordem de fila | A promoção da fila de espera deve respeitar a ordem de entrada (FIFO). |
| **RN06** | Uma inscrição por evento | Um participante não pode possuir mais de uma inscrição ativa (confirmada ou em fila) no mesmo evento. |
| **RN07** | Check-in requer confirmação | Somente inscrições confirmadas podem resultar em check-in válido. Inscrições em fila de espera não geram check-in. |
| **RN08** | Check-in único | Um check-in já registrado não pode ser contabilizado novamente no mesmo evento. |
| **RN09** | Certificado requer presença | Somente participantes com presença registrada podem receber certificado. |
| **RN10** | Certificado único rastreável | Cada certificado deve possuir um identificador único que permita sua conferência posterior. |
| **RN11** | Cancelamento libera vaga | Quando um participante confirmado cancela sua inscrição, a vaga volta a ficar disponível e pode ser ocupada por alguém da fila de espera. |
| **RN12** | Evento encerrado é imutável | Uma vez que um evento é marcado como "realizado", não é permitido alterar inscrições, presença ou certificados sem intervenção do administrador. |

---

### 2.3 Fora do Escopo Obrigatório (Extensões)

Os itens abaixo **podem ser tratados como extensões** em sprints futuras, mas **não são necessários** para reproduzir o núcleo funcional:

- **Notificações automáticas:** E-mail, SMS ou push para confirmação de inscrição, promoção da fila, liberação de certificado
- **Relatórios analíticos avançados:** Dashboards históricos, gráficos de participação, exportação em múltiplos formatos (CSV, Excel, PDF)
- **Portal público de validação:** Interface web aberta para terceiros validarem certificados; por enquanto, basta um mecanismo de conferência interna do código
- **Integrações com sistemas acadêmicos:** Sincronização de dados de alunos, turmas, disciplinas
- **Recursos financeiros:** Venda de ingressos, pagamentos, cobrança de inscrições
- **Suporte a múltiplos idiomas:** Interface em português, inglês, etc.
- **Acessibilidade avançada:** WCAG 2.1 AA completo (fase inicial pode ser WCAG 2.1 A)
- **Agendamento automático de eventos:** Integração com calendários institucionais
- **Sincronização de presença com rede:** Verificação de IP, Wi-Fi da instituição

---

### 2.4 Fluxos Mínimos que a Solução Deve Demonstrar

#### **Fluxo A — Planejamento de Evento**
1. O administrador acessa a funcionalidade de cadastro de locais
2. O administrador cadastra um local com nome, capacidade e localização
3. O administrador consulta disponibilidade de locais para uma data/horário específico
4. O sistema retorna locais compatíveis (sem conflito, capacidade adequada)
5. O administrador cria um evento associando o local escolhido
6. O sistema valida que não há conflito de agenda
7. O evento está criado e visível no catálogo

#### **Fluxo B — Inscrição com Vaga Disponível**
1. Um participante acessa o catálogo de eventos
2. O participante localiza e abre um evento (estado = aberto)
3. O participante realiza a inscrição
4. O sistema verifica se há vagas disponíveis
5. O sistema registra a inscrição e reduz a contagem de vagas
6. O sistema exibe mensagem de sucesso com o QR Code de check-in
7. O participante visualiza o evento em sua área pessoal como "confirmado"

#### **Fluxo C — Evento Lotado e Fila de Espera**
1. Um evento tem 2 vagas e já tem 2 inscritos confirmados
2. Um novo participante tenta se inscrever
3. O sistema informa que não há vagas, mas oferece fila de espera
4. O participante confirma entrada na fila
5. O participante visualiza seu status como "em fila de espera" (posição 1)
6. Um dos inscritos confirmados cancela sua inscrição
7. O sistema automaticamente promove o primeiro da fila para "confirmado"
8. O participante promovido recebe notificação e visualiza seu novo status

#### **Fluxo D — Presença e Check-in**
1. Um evento está em andamento
2. Um participante confirmado apresenta seu QR Code (smartphone ou impresso)
3. O administrador escaneia o código via aplicação web/mobile
4. O sistema valida que o código é válido para aquele evento
5. O sistema registra a presença com timestamp
6. O sistema exibe "check-in aceito"
7. Se o mesmo código for apresentado novamente, o sistema rejeita com mensagem "já realizado check-in"

#### **Fluxo E — Certificação**
1. Após o evento (realizado), um participante com presença registrada acessa sua área pessoal
2. O sistema gera e disponibiliza o certificado em PDF
3. O certificado contém: nome, evento, data, carga horária, código de verificação
4. O participante baixa o certificado
5. Um terceiro (ex: RH) insere o código de verificação em um portal (ou solicita ao admin)
6. O sistema confirma a validade do certificado

---

## 3. Requisitos Não-Funcionais

### 3.1 Desempenho
- **Tempo de resposta:** Páginas devem carregar em no máximo 3 segundos (95º percentil)
- **Throughput de check-in:** Sistema deve suportar 50 check-ins simultâneos sem degradação
- **Escalabilidade:** Deve suportar até 1.000 eventos simultâneos, cada um com até 500 participantes

### 3.2 Confiabilidade e Disponibilidade
- **Uptime:** 99% de disponibilidade durante horários acadêmicos (08:00–22:00)
- **Recuperação de falhas:** RTO (Recovery Time Objective) = 1 hora; RPO (Recovery Point Objective) = 15 minutos
- **Backup:** Backup diário de dados, retenção de 30 dias
- **Monitoramento:** Alertas automáticos para falhas críticas (banco de dados, autenticação)

### 3.3 Segurança e Auditoria
- **Autenticação:** Senhas com hash (bcrypt ou equivalente), suporte a 2FA (fase futura)
- **Autorização:** Controle de acesso baseado em perfil (RBAC)
- **Criptografia:** Dados sensíveis (senhas, tokens) devem estar criptografados em repouso e em trânsito (HTTPS)
- **Auditoria:** Todas as ações críticas (criação de evento, inscrição, check-in, emissão de certificado) devem ser registradas com usuário, timestamp e IP
- **Integridade de certificados:** Código de verificação deve ser único e resistente a falsificação (HMAC-SHA256 ou similar)
- **Conformidade:** Seguir LGPD (Lei Geral de Proteção de Dados) no tratamento de dados pessoais

### 3.4 Usabilidade
- **Interface responsiva:** Funcionar em desktop, tablet e mobile (viewport mínimo 320px)
- **Acessibilidade:** Conformidade com WCAG 2.1 nível A (mínimo)
- **Idioma:** Português brasileiro
- **Documentação:** Guia do usuário (administrador e participante) em formato web

### 3.5 Mantibilidade
- **Código:** Seguir padrões de nomenclatura, comentários em áreas críticas, testes unitários (mínimo 60% de cobertura)
- **Logs:** Sistema de logging estruturado (JSON) para facilitar debugging e auditoria
- **Documentação técnica:** Arquitetura, modelos de dados, fluxos de integração

---

## 4. Contexto Arquitetural

### 4.1 Decisões Arquiteturais Estratégicas

#### **Arquitetura em Camadas**
A solução segue uma arquitetura em camadas:

1. **Camada de Apresentação:** Interface web (frontend)
2. **Camada de Negócio:** Lógica de inscrição, fila, check-in, certificação (backend)
3. **Camada de Persistência:** Base de dados relacional (PostgreSQL, MySQL)

#### **Padrão MVC / REST API**
- Backend expõe **REST API** para operações CRUD e fluxos de negócio
- Frontend consome a API via AJAX/Fetch
- Separação clara entre apresentação e lógica

#### **Modelagem de Dados**
Entidades principais:
- **Usuário:** ID, nome, e-mail, senha (hash), perfil (admin/participante), data_criacao, ativo
- **Local/Auditório:** ID, nome, capacidade, localização, recursos, ativo
- **Evento:** ID, título, descrição, data_inicio, data_fim, local_id, vagas_totais, vagas_disponiveis, estado, fila_habilitada, criado_por, data_criacao
- **Inscrição:** ID, evento_id, participante_id, estado (confirmado/fila), data_inscricao, posicao_fila
- **Presença/Check-in:** ID, inscricao_id, timestamp_checkin, validado
- **Certificado:** ID, participante_id, evento_id, codigo_verificacao, data_emissao, carga_horaria, ativo

### 4.2 Tecnologias de Referência

**Backend (sugestão, aberto a alternativas):**
- **Linguagem:** Java (Spring Boot), Python (Django/FastAPI), Node.js (Express) ou equivalente
- **Banco de dados:** PostgreSQL (preferência) ou MySQL
- **Autenticação:** JWT ou Session-based
- **Logging:** SLF4J (Java) ou Python logging

**Frontend (sugestão, aberto a alternativas):**
- **Framework:** React, Vue.js ou vanilla JavaScript
- **Responsividade:** Bootstrap ou TailwindCSS
- **QR Code generation:** bibliotecas nativas (qrcode.js, qrcode.react, etc.)

**Infraestrutura:**
- **Hospedagem:** Cloud (AWS, Azure, GCP) ou servidor dedicado
- **Web server:** Nginx ou Apache
- **CI/CD:** GitHub Actions, GitLab CI ou Jenkins

### 4.3 Restrições Técnicas Conhecidas

- **Não usar:** Banco de dados NoSQL como banco primário (requisitos de integridade transacional)
- **Limitação de QR Code:** Geração no lado do servidor para garantir unicidade
- **Check-in offline:** Se necessário, requere sincronização com conflito resolution
- **Certificados:** Devem ser gerados sob demanda (sem pré-geração em lote)

---

## 5. Matriz de Rastreabilidade Requisitos × Fluxos

| Requisito | Fluxo A | Fluxo B | Fluxo C | Fluxo D | Fluxo E |
|-----------|---------|---------|---------|---------|---------|
| F01 (Acesso) | ✓ | ✓ | ✓ | ✓ | ✓ |
| F02 (Gestão de Locais) | ✓ | | | | |
| F03 (Consulta Disponibilidade) | ✓ | | | | |
| F04 (Gestão de Eventos) | ✓ | ✓ | ✓ | ✓ | ✓ |
| F05 (Catálogo) | | ✓ | ✓ | | |
| F06 (Inscrição) | | ✓ | ✓ | | |
| F07 (Fila) | | | ✓ | | |
| F08 (Área do Participante) | | ✓ | ✓ | ✓ | ✓ |
| F09 (Check-in) | | | | ✓ | |
| F10 (Certificados) | | | | | ✓ |
| F11 (Admin) | ✓ | ✓ | ✓ | ✓ | ✓ |

---

## 6. Riscos e Mitigação

| ID | Risco | Impacto | Probabilidade | Mitigação |
|----|-------|--------|--------------|-----------|
| **R01** | Conflito de agenda não detectado | Alto | Média | Validação rigorosa de horários no banco (constraints, índices). Testes automatizados de sobreposição. |
| **R02** | Falsificação de QR Code | Alto | Baixa | Código de verificação único com hash. Validação no backend. Considerar 2D barcode com checksum. |
| **R03** | Fila de espera com bugs de ordem | Médio | Média | Testes unitários e de integração específicos. Usar lock de banco para garantir FIFO. |
| **R04** | Indisponibilidade durante grande evento | Alto | Média | Teste de carga. Cache (Redis) para consultas frequentes. Load balancing. |
| **R05** | Perda de dados de certificados | Alto | Baixa | Backup automatizado. Replicação de banco. Armazenamento de certificado em blob storage (S3/similar). |
| **R06** | Participante inscreve-se 2x (race condition) | Médio | Média | Índice único (participante_id, evento_id). Tratamento de exceção de constraint violation. |
| **R07** | Check-in offline com conflito | Médio | Média | Timestamp local + servidor. Sincronização com detecção de duplicatas. Auditoria manual de conflitos. |

---

## 7. Critérios de Aceitação e Teste

### 7.1 Critérios de Aceitação por Funcionalidade

**F01 (Acesso):**
- ✓ Usuário consegue fazer login com credenciais válidas
- ✓ Usuário é redirecionado para tela apropriada conforme perfil
- ✓ Logout limpa a sessão

**F02 (Gestão de Locais):**
- ✓ Admin consegue cadastrar local com nome, capacidade, localização
- ✓ Admin consegue consultar lista de locais
- ✓ Admin consegue alterar dados de um local
- ✓ Admin consegue desativar um local
- ✓ Não permite 2 locais com o mesmo nome

**F03 (Consulta Disponibilidade):**
- ✓ Sistema retorna locais sem conflito para data/hora consultada
- ✓ Sistema filtra por capacidade quando informado
- ✓ Sistema informa "nenhum local disponível" quando apropriado

**F04 (Gestão de Eventos):**
- ✓ Admin consegue criar evento com título, data, horário, local, vagas
- ✓ Admin consegue consultar eventos
- ✓ Admin consegue alterar vagas de evento aberto
- ✓ Admin consegue encerrar inscrições e marcar como realizado
- ✓ Sistema rejeita eventos com horários conflitantes no mesmo local

**F05 (Catálogo):**
- ✓ Participante consegue listar eventos abertos
- ✓ Participante consegue visualizar detalhes de um evento
- ✓ Catálogo mostra corretamente vagas e status

**F06 (Inscrição):**
- ✓ Participante consegue se inscrever em evento aberto com vagas
- ✓ Sistema impede inscrição duplicada
- ✓ Sistema rejeita inscrição em evento sem vagas (se fila desabilitada)
- ✓ Participante consegue cancelar inscrição
- ✓ Cancelamento libera vaga e promove fila (se aplicável)

**F07 (Fila):**
- ✓ Participante entra em fila quando não há vagas
- ✓ Fila respeita ordem FIFO
- ✓ Participante é promovido automaticamente quando vaga é liberada
- ✓ Participante recebe notificação de promoção (se implementado)

**F08 (Área do Participante):**
- ✓ Participante consegue listar suas inscrições
- ✓ Participante visualiza estado correto (confirmado, fila, cancelado, concluído)
- ✓ Participante acessa QR Code de check-in
- ✓ Participante acessa certificado após presença

**F09 (Check-in):**
- ✓ Admin consegue validar QR Code de participante confirmado
- ✓ Sistema rejeita QR Code inválido
- ✓ Sistema rejeita check-in duplicado
- ✓ Sistema registra timestamp de check-in

**F10 (Certificado):**
- ✓ Certificado é gerado apenas para participantes com presença
- ✓ Certificado contém informações corretas (nome, evento, data, carga horária)
- ✓ Certificado possui código de verificação único
- ✓ Certificado é verificável via código

**F11 (Admin):**
- ✓ Admin consegue consultar eventos com filtros
- ✓ Admin consegue listar inscritos e presentes
- ✓ Admin visualiza contagens de vagas, inscritos, fila, presenças
- ✓ Admin consegue registrar presença manualmente

### 7.2 Testes Sugeridos

- **Testes unitários:** Lógica de fila, validação de horários, geração de código de certificado
- **Testes de integração:** Fluxo de inscrição → fila → presença → certificado
- **Testes de carga:** 50 check-ins simultâneos, 1.000 inscrições simultâneas
- **Testes de segurança:** Injeção SQL, XSS, autenticação, validação de tokens
- **Testes de aceite:** Todos os 5 fluxos mínimos executados com sucesso

---

## 8. Plano de Implementação e Sprints

### 8.1 Fases Recomendadas

**Fase 1 — MVP (Sprints 1–2):**
- F01 (Autenticação básica)
- F02 (Gestão de locais)
- F04 (Gestão de eventos, sem subeventos)
- F05 (Catálogo de eventos)
- F06 (Inscrição simples, sem fila)

**Fase 2 — Funcionalidades de Participação (Sprints 3–4):**
- F07 (Fila de espera)
- F08 (Área do participante)
- F09 (Check-in com QR Code)
- F03 (Consulta de disponibilidade)

**Fase 3 — Certificação e Administrativo (Sprints 5–6):**
- F10 (Geração de certificados)
- F11 (Dashboards administrativos)
- Testes de aceitação
- Documentação de usuário

**Fase 4 — Extensões (Futuras):**
- Notificações por e-mail
- Subeventos
- Integrações acadêmicas
- Relatórios avançados

### 8.2 Entregáveis por Sprint (Referência)

**Sprint 1:**
- Arquitetura do projeto e setup (backend + frontend)
- Autenticação de usuário
- Gestão de locais (CRUD)
- Modelo de dados inicial

**Sprint 2:**
- Gestão de eventos (CRUD)
- Catálogo de eventos (listagem)
- Inscrição em evento (fluxo básico)
- Testes unitários para lógica de negócio

**Sprint 3:**
- Fila de espera (implementação e testes)
- Área do participante (dashboard)
- Modelagem de presença/check-in

**Sprint 4:**
- Funcionalidade de check-in (QR Code)
- Validação de check-in (backend)
- Testes de carga

**Sprint 5:**
- Geração de certificados
- Verificação de certificados
- Dashboards administrativos

**Sprint 6:**
- Testes de aceitação de todos os fluxos
- Documentação (usuário e técnica)
- Deploy em ambiente de produção
- Treinamento de usuários

---

## 9. Casos de Uso Relacionados

Este documento Visão e Escopo estabelece o contexto para os seguintes artefatos já documentados no repositório:

- **Casos de Uso (casos-de-uso.md):** UC01 (Visualizar palestra), UC02 (Inscrever-se), UC03 (Cancelar inscrição)
- **Modelo de Domínio (modelo-dominio.md):** Entidades e relacionamentos
- **User Stories (user-story/):** Quebra funcional em stories de desenvolvimento

---

## 10. Glossário

| Termo | Definição |
|-------|-----------|
| **Auditório** | Espaço físico (sala, anfiteatro) disponível para eventos |
| **Evento** | Atividade acadêmica (palestra, seminário, semana acadêmica) com data, horário e local definidos |
| **Sessão** | Subeventos dentro de um evento maior (ex: palestras dentro de Semana da FCI) |
| **Inscrição** | Registro de participação de um usuário em um evento (ativo ou não) |
| **Vagas** | Número de lugares disponíveis em um evento |
| **Fila de espera** | Lista de participantes aguardando uma vaga se liberada |
| **Check-in** | Registro de presença de um participante em um evento (via QR Code ou similar) |
| **Certificado** | Documento digital comprovando participação em um evento |
| **Código de verificação** | Identificador único do certificado para conferência posterior |
| **FIFO** | First In, First Out (primeira entrada, primeira saída — ordem de fila) |

---

## 11. Histórico de Versões

| Versão | Data | Autor | Alterações |
|--------|------|-------|-----------|
| 1.0 | Agosto 2026 | Prof. Alcides (Mackenzie) | Documento original (PDF) |
| 2.0 | Setembro 2026 | G12 | Expansão em Markdown: requisitos não-funcionais, arquitetura, riscos, plano de sprints, critérios de teste |

---

## 12. Aprovação

**Documento preparado por:** Grupo G12 (PPADS-2026s2)  
**Versão:** 2.0  
**Data de criação:** Setembro 2026  
**Próxima revisão:** Após Fase 1 (Sprint 2)

---

**Fim do documento.**
