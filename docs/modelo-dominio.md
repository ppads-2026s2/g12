# Modelo de Domínio — Sistema de Inscrição em Palestras

**Integrantes**
- Giovanni Suppo — 10438719
- Henrique Durão — 10438068

## 1. Visão geral

O sistema tem como objetivo permitir que participantes consultem informações de palestras e realizem inscrições em eventos, respeitando a quantidade de vagas disponíveis e evitando inscrições duplicadas.

O modelo de domínio representa os principais conceitos do problema e os relacionamentos entre eles, sem considerar detalhes de implementação, banco de dados ou interface.

## 2. Classes conceituais

### Participante
Representa a pessoa que utiliza o sistema para consultar palestras e realizar inscrições.

**Principais atributos:**
- id
- nome
- dados de identificação

**Relacionamentos:**
- Um participante pode possuir várias inscrições.
- Cada inscrição pertence a um único participante.

### Evento
Representa o evento no qual as palestras são oferecidas.

**Principais atributos:**
- id
- nome
- descrição
- data

**Relacionamentos:**
- Um evento possui uma ou mais palestras.
- Cada palestra pertence a um evento.

### Palestra
Representa uma atividade do evento que pode receber participantes.

**Principais atributos:**
- id
- título
- descrição
- data
- horário
- local
- capacidade

**Relacionamentos:**
- Uma palestra pertence a um evento.
- Uma palestra pode possuir várias inscrições.
- A quantidade de inscrições não pode ultrapassar sua capacidade.

### Inscrição
Representa o vínculo entre um participante e uma palestra.

**Principais atributos:**
- id
- data da inscrição
- status

**Relacionamentos:**
- Cada inscrição pertence a um participante.
- Cada inscrição pertence a uma palestra.
- Um participante pode ter várias inscrições, desde que não exista mais de uma inscrição para a mesma palestra.

### Local
Representa o espaço onde uma palestra acontece.

**Principais atributos:**
- id
- nome
- capacidade

**Relacionamentos:**
- Um local pode receber uma ou mais palestras em datas/horários diferentes.
- Uma palestra ocorre em um único local.

## 3. Relacionamentos principais

```text
EVENTO
  │
  │ possui 1..*
  ▼
PALESTRA
  │
  │ possui 0..*
  ▼
INSCRIÇÃO
  ▲
  │ pertence a
  │
PARTICIPANTE

PALESTRA
  │
  │ ocorre em
  ▼
LOCAL
```

### Multiplicidades

| Relacionamento | Multiplicidade |
|---|---|
| Evento → Palestra | 1 : 1..* |
| Palestra → Evento | 1 : 1 |
| Participante → Inscrição | 1 : 0..* |
| Inscrição → Participante | 1 : 1 |
| Palestra → Inscrição | 1 : 0..* |
| Inscrição → Palestra | 1 : 1 |
| Local → Palestra | 1 : 0..* |
| Palestra → Local | 1 : 1 |

## 4. Regras de domínio

1. Uma palestra deve possuir uma capacidade máxima de participantes.
2. Uma nova inscrição somente pode ser realizada quando houver vaga disponível.
3. Um participante não pode possuir duas inscrições para a mesma palestra.
4. Uma inscrição deve estar associada a exatamente um participante e uma palestra.
5. Os dados da palestra, como título, data, horário, local e quantidade de vagas, devem estar disponíveis para consulta.
6. O cancelamento de uma ação de inscrição não deve criar uma inscrição no sistema.
7. Ao realizar uma inscrição com sucesso, a quantidade de vagas disponíveis deve ser reduzida.

## 5. Diagrama conceitual em Mermaid

```mermaid
classDiagram
    class Evento {
        id
        nome
        descricao
        data
    }

    class Palestra {
        id
        titulo
        descricao
        data
        horario
        capacidade
    }

    class Participante {
        id
        nome
        dadosIdentificacao
    }

    class Inscricao {
        id
        dataInscricao
        status
    }

    class Local {
        id
        nome
        capacidade
    }

    Evento "1" --> "1..*" Palestra : possui
    Palestra "1" --> "0..*" Inscricao : recebe
    Participante "1" --> "0..*" Inscricao : realiza
    Palestra "1" --> "1" Local : ocorre em
```

## 6. Observação

O modelo concentra-se nos conceitos do domínio do sistema de eventos e inscrições. Elementos de interface, como botões, telas e mensagens, não fazem parte do modelo de domínio, pois representam detalhes da solução e não conceitos essenciais do problema.
