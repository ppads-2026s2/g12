# Manual de uso

**Sistema de Gestão de Eventos e Auditórios — Grupo G12 (PPADS-2026s2)**
Giovanni Suppo (10438719) · Henrique Durão (10438068)

Como usar cada tela, por perfil. A instalação está no
[Documento de implantação](implantacao.md).

---

## 1. Conceitos

| Termo | O que é |
|---|---|
| **Espaço** | Local físico (Auditório Central, Sala 301), com capacidade. |
| **Evento** | Agrupador com período de datas (Semana da FCI). Não ocupa espaço sozinho. |
| **Sessão** | Atividade de um evento num espaço, data e horário (uma palestra). É na sessão que acontecem inscrição, presença, materiais e certificado. |
| **Inscrição** | Vaga do participante numa sessão: *confirmada* ou *na fila de espera*. |
| **Presença** | Registro de que a pessoa participou da sessão: como **inscrito**, como **não inscrito** (entrou no dia) ou por **EaD** (assistiu pela TV Mackenzie). |
| **Certificado** | Um por sessão, para quem teve presença, para palestrantes e para voluntários. Tem um código de verificação. |

## 2. Acesso

Abra a tela de login e entre com usuário e senha. Cada perfil vê o próprio menu:

| Perfil | Menu |
|---|---|
| **Administrador** | Usuários |
| **Organizador** | Visão geral · Espaços · Eventos · Sessões · Inscrições · **Presença** · **Materiais** · **Certificados** · **Relatórios** |
| **Participante** | Catálogo · Minhas inscrições · **EaD** · **Materiais** · **Meus certificados** |

Em negrito, as telas da Sprint 4. As permissões são conferidas pelo servidor em
toda ação: esconder um botão não é a proteção.

Contas de teste (senha `1234`): `admin`, `organizador`, `aluno`, `ana`, `bruno`, `carla`.

---

## 3. Participante

### 3.1 Inscrever-se (Catálogo)
Filtre por texto, data ou "só com vagas" e clique em **Inscrever-se**. Se a sessão
estiver cheia, você entra na **fila de espera** e é promovido automaticamente quando
abrir uma vaga. O sistema recusa inscrição duplicada e sessões com horários que se
sobrepõem.

### 3.2 Minhas inscrições e o código de check-in
Cada inscrição **confirmada** mostra um **código de check-in** (ex.: `K7P-2QX`).
Mostre esse código na entrada da sessão: o organizador digita e a sua presença é
registrada. Depois disso o cartão mostra **"Presença registrada"**.

O código é pessoal e diferente para cada sessão. Se você cancelar e se inscrever
de novo, recebe um código novo.

### 3.3 EaD — assistiu pela TV Mackenzie
1. Abra **EaD**. Aparecem as sessões com transmissão no YouTube.
2. Clique em **Assistir na TV Mackenzie** para abrir a transmissão.
3. Durante a transmissão é mostrado um **código** (ex.: `MACK26`). Digite-o no
   cartão da sessão e clique em **Enviar código**.
4. O envio fica **"aguardando validação"** até a organização aprovar. Aprovado, a
   sessão conta para o seu certificado.

O código vale do início da sessão até o prazo definido pela organização (por
padrão, 24 horas depois do fim, para quem assiste à gravação). Não é preciso estar
inscrito para participar por EaD.

### 3.4 Materiais
Slides, fotos, documentos e links publicados pela organização. Filtre por evento ou
tipo; **Abrir** mostra no navegador (fotos e PDF) e **Baixar** salva o arquivo.

### 3.5 Meus certificados
Um certificado por sessão em que a sua presença foi registrada (presencial ou EaD)
— ou em que você foi palestrante ou voluntário. Clique em **Abrir certificado** e
depois em **Imprimir / salvar em PDF** (no destino da impressão, escolha "Salvar
como PDF").

Os certificados aparecem depois que a organização os emite, o que é feito após o
fim da sessão.

---

## 4. Organizador

### 4.1 Cadastros (Espaços, Eventos, Sessões)
Cadastre os espaços com capacidade, os eventos com período e as sessões (evento,
espaço, data, horário, vagas). O sistema impede duas sessões no mesmo espaço em
horários que se sobrepõem e avisa enquanto você preenche.

### 4.2 Inscrições
Escolha o evento e veja, por sessão, os confirmados e a fila. **Remover** um
confirmado promove automaticamente o primeiro da fila.

### 4.3 Presença
Escolha o **evento** e a **sessão**. O topo mostra os números da sessão: presentes,
ausentes, não inscritos, EaD e ocupação do espaço.

**Inscritos — check-in por código.** O participante mostra o código de "Minhas
inscrições"; digite em **Check-in por código** e clique em **Registrar presença**.
O campo volta vazio e com o cursor, pronto para o próximo da fila.

**Inscritos — pela lista.** Em **Inscritos confirmados**, clique em **Marcar
presença** ao lado do nome. **Desfazer** corrige um engano.

**Não inscritos que entraram no dia.** Em **Registrar não inscrito**:
- *Tem conta no sistema:* digite o login (ex.: `carla`). Se a pessoa tiver inscrição
  confirmada, ela é registrada como inscrita.
- *Não tem conta:* informe nome completo (vai no certificado) e RA ou e-mail.

Só entra quem couber no espaço: o sistema guarda o lugar dos inscritos confirmados
que ainda não chegaram. Quem está na **fila de espera** e aparece entra por aqui.

**Regras.** Presença só para sessão e evento ativos, a partir do dia da sessão; uma
por pessoa e sessão (registrar de novo é recusado, com a hora do registro anterior).

**EaD — TV Mackenzie.**
1. Cole o **link da transmissão** (YouTube) e defina o **prazo** (horas depois do
   fim em que o código ainda vale). Clique em **Salvar transmissão**.
2. Aparece o **código** em letras grandes: mostre-o na transmissão.
3. Os envios dos alunos aparecem em **Envios dos alunos EaD**. Clique em
   **Aprovar** ou **Recusar** — ou em **Aprovar todos os pendentes**. Uma decisão
   pode ser revista.
4. **Gerar novo código** invalida o anterior (útil se o código vazar fora da
   transmissão). **Desativar** encerra a transmissão.

### 4.4 Materiais
1. Escolha o **evento** e, se quiser, a **sessão** (sem sessão = material do evento todo).
2. Dê um **título**, escolha o **tipo** e envie o **arquivo** (até 10 MB) ou informe
   um **link** (Google Slides, YouTube). Vídeo é sempre por link.
3. Marque **Publicar agora** para os participantes verem já, ou deixe como rascunho.

Na lista ao lado: **Publicar / Voltar a rascunho** e **Remover**. Rascunhos
aparecem com borda tracejada.

| Tipo | Arquivos aceitos |
|---|---|
| Slides | PDF, PPT, PPTX, ODP |
| Foto | JPG, PNG, GIF, WEBP |
| Documento | PDF, DOC, DOCX, XLS, XLSX, ODT |
| Vídeo | só link |

### 4.5 Certificados
Escolha o **evento**. Cada sessão mostra se já foi realizada, quantos presentes tem,
os palestrantes/voluntários e os certificados.

1. **Palestrantes e voluntários:** escolha a função, digite o login (se a pessoa
   tem conta) ou o nome completo, e a carga horária em horas (ex.: `1,5`). Sem
   carga, vale a duração da sessão. **Adicionar**.
2. **Emitir:** depois do fim da sessão, clique em **Emitir certificados desta
   sessão** — ou, no topo, **Emitir para todas as sessões realizadas**.
3. A tabela mostra cada certificado com o **código**; **Abrir** mostra o certificado
   pronto para imprimir.

Pode emitir de novo à vontade: não duplica, mantém os códigos e inclui quem teve a
presença registrada depois. Se uma presença for desfeita ou um colaborador
removido, o certificado dele **deixa de ser válido** na hora.

**Quem recebe certificado:** todos com presença na sessão (inscritos, não inscritos
e EaD aprovados), palestrantes e voluntários. Quem não tem conta não vê "Meus
certificados": abra o certificado pela tabela e entregue impresso ou em PDF.

### 4.6 Relatórios
Três níveis na mesma tela:

1. **Todos os eventos:** sessões realizadas/total, inscrições confirmadas, fila,
   presentes, taxa de presença e certificados. Clique num evento.
2. **Sessões do evento:** vagas, confirmados, fila, presentes inscritos, ausentes,
   não inscritos, EaD, total e taxa por sessão. Clique numa sessão.
3. **Lista nominal da sessão:** cada inscrito com a situação (presente, ausente,
   fila), os não inscritos e EaD, os palestrantes/voluntários e o código do
   certificado de cada um.

**Taxa de presença** = inscritos confirmados que compareceram ÷ inscritos
confirmados, só nas sessões que já terminaram.

Cada nível tem **Exportar CSV** (abre no Excel) e a página tem **Imprimir**.

---

## 5. Administrador

Na tela **Usuários**: criar organizadores e participantes, redefinir senhas e
ativar/desativar contas. Desativar um participante cancela as inscrições dele e
promove a fila de espera. Troque a senha do `admin` no primeiro acesso.

## 6. Validar um certificado (público, sem login)

Qualquer pessoa — uma empresa, outra faculdade — confere um certificado em
**Validar certificado** (link na tela de login): digite o código de 16 caracteres
impresso no certificado. A página responde se é **válido**, para quem e de qual
sessão, e mostra o certificado. Certificado de presença desfeita aparece como
**não mais válido**.

---

## 7. Roteiro de demonstração (apresentação final)

Pré-requisito: scripts `004`, `007` e `009` importados **no dia da apresentação**.
Eles criam o evento **"Jornada de Engenharia de Software"** com duas sessões já
realizadas e uma sessão **hoje** (Palestra: Arquitetura de Software, 3 vagas,
`aluno`/`ana`/`bruno` confirmados e `carla` na fila).

**1. Controle de presença nas sessões** — *organizador*
1. Em outra aba (anônima), entre como `aluno` → Minhas inscrições → copie o código
   de check-in da *Palestra: Arquitetura de Software*.
2. Como `organizador` → **Presença** → Jornada → Palestra de hoje → digite o código
   → "Check-in aceito: Aluno Teste".
3. Digite o mesmo código outra vez → recusado, com a hora do primeiro registro
   (presença única). Marque `ana` pela lista.
4. Registrar não inscrito → *Não tem conta* → um nome e um RA → entra (há lugar).
5. EaD: mostre o código `MACK26`. Como `carla` (na fila, sem vaga) → **EaD** → envie
   `MACK26`. De volta como organizador → **Aprovar**.
6. Mostre a sessão realizada *Oficina de Testes Automatizados*: há um envio EaD
   pendente (`ana`) para aprovar.

**2. Compartilhamento de slides** — *organizador e participante*
1. **Materiais** → Jornada → sessão de abertura → tipo Slides → envie um PDF →
   Publicar agora.
2. Como `aluno` → **Materiais** → o PDF aparece; **Abrir**.

**3. Emissão de certificados**
1. Como organizador → **Certificados** → Jornada → **Emitir para todas as sessões
   realizadas** → certificados para presentes, EaD aprovados, palestrantes e
   voluntário.
2. Como `aluno` → **Meus certificados** → **Abrir certificado** → Imprimir / salvar
   em PDF.
3. Copie o código e, sem login, abra **Validar certificado** → "Certificado válido".
4. Opcional: em Presença, desfaça a presença de alguém de uma sessão realizada e
   valide o código dele de novo → "não é mais válido".

**4. Geração de relatórios**
1. **Relatórios** → todos os eventos → clique na Jornada → sessões com taxa de
   presença → clique numa sessão → lista nominal com os códigos dos certificados.
2. **Exportar CSV** e abra no Excel; **Imprimir**.
