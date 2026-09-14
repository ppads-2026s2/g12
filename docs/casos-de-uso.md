# Casos de Uso — Sistema de Inscrição em Palestras

**Integrantes**
- Giovanni Suppo — 10438719
- Henrique Durão — 10438068

## 1. Visão geral

Casos de uso descrevem os passos realizados por um ator para alcançar um objetivo no sistema. Cada caso apresenta um fluxo normal, que representa a execução bem-sucedida, e extensões para situações alternativas, erros ou cancelamentos.

Os casos abaixo foram elaborados a partir das funcionalidades presentes no protótipo do sistema de inscrição em palestras.

## UC01 — Visualizar palestra

**Ator:** Participante

**Objetivo:** Consultar as informações de uma palestra antes de decidir realizar uma inscrição.

### Pré-condições
- A palestra está cadastrada no evento.

### Fluxo normal
1. O participante solicita a visualização de uma palestra.
2. O sistema apresenta o título da palestra.
3. O sistema apresenta a data e o horário da palestra.
4. O sistema apresenta o local da palestra.
5. O sistema apresenta a quantidade de vagas disponíveis.
6. O sistema apresenta a descrição da palestra.

### Extensões
**2a — Palestra não encontrada**
1. O sistema informa que a palestra não está disponível.
2. O caso de uso é encerrado.

### Pós-condições
- As informações da palestra ficam disponíveis para consulta do participante.

---

## UC02 — Inscrever-se em uma palestra

**Ator:** Participante

**Objetivo:** Reservar uma vaga em uma palestra do evento.

### Pré-condições
- O participante está identificado no sistema.
- A palestra está disponível para inscrição.

### Fluxo normal
1. O participante solicita a inscrição na palestra.
2. O sistema verifica a disponibilidade de vagas.
3. O sistema verifica se o participante ainda não possui uma inscrição para a palestra.
4. O participante confirma a inscrição.
5. O sistema registra a inscrição do participante.
6. O sistema reduz a quantidade de vagas disponíveis.
7. O sistema informa que a inscrição foi realizada com sucesso.

### Extensões
**2a — Não há vagas disponíveis**
1. O sistema informa que não há vagas disponíveis.
2. O sistema não realiza a inscrição.
3. O caso de uso é encerrado.

**3a — Participante já inscrito**
1. O sistema informa que o participante já possui uma inscrição para a palestra.
2. O sistema não cria uma nova inscrição.
3. O caso de uso é encerrado.

**4a — Participante cancela a ação**
1. O participante cancela a operação antes da confirmação.
2. O sistema não registra a inscrição.
3. O caso de uso é encerrado.

**4b — Dados necessários não estão disponíveis**
1. O sistema informa que os dados necessários para a inscrição estão ausentes.
2. O sistema não registra a inscrição.
3. O caso de uso é encerrado.

### Pós-condições
- Uma nova inscrição é registrada para o participante.
- A quantidade de vagas disponíveis é atualizada.

---

## UC03 — Cancelar inscrição

**Ator:** Participante

**Objetivo:** Cancelar uma inscrição realizada anteriormente em uma palestra.

### Pré-condições
- O participante possui uma inscrição na palestra.

### Fluxo normal
1. O participante solicita o cancelamento de sua inscrição.
2. O sistema localiza a inscrição do participante.
3. O sistema solicita a confirmação do cancelamento.
4. O participante confirma o cancelamento.
5. O sistema cancela a inscrição.
6. O sistema atualiza a quantidade de vagas disponíveis.
7. O sistema informa que o cancelamento foi realizado.

### Extensões
**4a — Participante não confirma o cancelamento**
1. O participante cancela a operação.
2. O sistema mantém a inscrição existente.
3. O caso de uso é encerrado.

**2a — Inscrição não encontrada**
1. O sistema informa que não existe inscrição para o participante naquela palestra.
2. O caso de uso é encerrado.

### Pós-condições
- A inscrição deixa de estar ativa.
- A vaga anteriormente ocupada volta a ficar disponível.

---

## 2. Relação entre os casos de uso

```text
                    +--------------------------------------+
                    | Sistema de Inscrição em Palestras   |
                    |                                      |
Participante ------>| (UC01) Visualizar palestra           |
                    |                                      |
Participante ------>| (UC02) Inscrever-se em uma palestra |
                    |                                      |
Participante ------>| (UC03) Cancelar inscrição            |
                    +--------------------------------------+
```

## 3. Resumo

| ID | Caso de uso | Ator principal | Objetivo |
|---|---|---|---|
| UC01 | Visualizar palestra | Participante | Consultar informações da palestra |
| UC02 | Inscrever-se em uma palestra | Participante | Reservar uma vaga |
| UC03 | Cancelar inscrição | Participante | Liberar uma vaga anteriormente reservada |

## 4. Observação sobre o fluxo

Os casos de uso foram escritos em linguagem de requisitos, mantendo o foco no comportamento esperado do sistema e evitando detalhes de implementação ou de interface. As situações de erro e alternativas foram colocadas como extensões do fluxo normal.
