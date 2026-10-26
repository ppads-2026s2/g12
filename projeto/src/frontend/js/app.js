/**
 * app.js — lógica das telas.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * Todo texto vindo do servidor entra no DOM por textContent, nunca por
 * concatenação de HTML.
 */

/* =========================================================================
 * Helpers de DOM e de mensagem
 * ====================================================================== */

function porId(id) {
  return document.getElementById(id);
}

/** Área fixa no topo da página. Substitui o alert(). */
function mostrarMensagem(texto, tipo = 'sucesso') {
  const area = porId('mensagens');
  if (!area) return;

  area.textContent = '';
  const caixa = document.createElement('div');
  caixa.className = `mensagem ${tipo}`;
  caixa.textContent = texto;
  area.appendChild(caixa);

  if (tipo === 'sucesso') {
    window.setTimeout(() => {
      if (area.firstChild === caixa) area.textContent = '';
    }, 5000);
  }
}

function limparMensagens() {
  const area = porId('mensagens');
  if (area) area.textContent = '';
}

/** Desabilita o botão e troca o rótulo enquanto a requisição está em voo. */
async function comBotaoOcupado(botao, rotuloOcupado, acao) {
  const rotuloOriginal = botao.textContent;
  botao.disabled = true;
  botao.textContent = rotuloOcupado;
  try {
    return await acao();
  } finally {
    botao.disabled = false;
    botao.textContent = rotuloOriginal;
  }
}

function formatarData(iso) {
  return iso.split('-').reverse().join('/');
}

function formatarPeriodo(inicio, fim) {
  return inicio === fim
    ? formatarData(inicio)
    : `${formatarData(inicio)} a ${formatarData(fim)}`;
}

function elemento(tag, classe, texto) {
  const no = document.createElement(tag);
  if (classe) no.className = classe;
  if (texto !== undefined) no.textContent = texto;
  return no;
}

function celula(conteudo, classe) {
  const td = elemento('td', classe);
  if (typeof conteudo === 'string') {
    td.textContent = conteudo;
  } else if (Array.isArray(conteudo)) {
    conteudo.forEach((no) => td.appendChild(no));
  } else if (conteudo) {
    td.appendChild(conteudo);
  }
  return td;
}

function badgeEstado(estado) {
  const ativo = estado === 'ativo' || estado === 'ativa';
  return elemento('span', `badge ${ativo ? 'ativo' : 'cancelado'}`, estado);
}

function botaoMini(texto, aoClicar, perigo = false) {
  const botao = elemento('button', `btn-mini${perigo ? ' perigo' : ''}`, texto);
  botao.type = 'button';
  botao.addEventListener('click', () => aoClicar(botao));
  return botao;
}

/** Substitui o conteúdo de um container por uma frase explicativa. */
function mostrarVazio(container, texto) {
  container.textContent = '';
  container.appendChild(elemento('div', 'vazio', texto));
}

function preencherSelect(select, itens, rotulo, montarTexto) {
  select.textContent = '';
  const vazio = elemento('option', null, rotulo);
  vazio.value = '';
  select.appendChild(vazio);

  itens.forEach((item) => {
    const opcao = elemento('option', null, montarTexto(item));
    opcao.value = item.id;
    select.appendChild(opcao);
  });
}

/* =========================================================================
 * TELA 1 — Visão geral: eventos com suas sessões dentro
 * ====================================================================== */

async function iniciarVisaoGeral() {
  await Auth.iniciar('organizador');
  const container = porId('lista-eventos');
  container.textContent = '';
  container.appendChild(elemento('p', 'carregando', 'Carregando eventos…'));

  try {
    const [eventos, sessoes] = await Promise.all([
      API.listarEventos({ estado: 'ativo' }),
      API.listarSessoes({ estado: 'ativa' }),
    ]);

    if (eventos.length === 0) {
      mostrarVazio(container, 'Nenhum evento cadastrado ainda. Comece pela tela de Eventos.');
      return;
    }

    container.textContent = '';
    eventos.forEach((evento) => {
      container.appendChild(
        montarBlocoEvento(evento, sessoes.filter((s) => s.evento.id === evento.id))
      );
    });
  } catch (erro) {
    mostrarVazio(container, 'Não foi possível carregar os eventos.');
    mostrarMensagem(erro.message, 'erro');
  }
}

function montarBlocoEvento(evento, sessoesDoEvento) {
  const bloco = elemento('article', 'evento-bloco');

  const cabecalho = elemento('header');
  cabecalho.appendChild(elemento('h2', null, evento.nome));
  cabecalho.appendChild(
    elemento('span', 'periodo', formatarPeriodo(evento.data_inicio, evento.data_fim))
  );
  bloco.appendChild(cabecalho);

  if (evento.descricao) {
    bloco.appendChild(elemento('p', 'descricao', evento.descricao));
  }

  const lista = elemento('div', 'sessoes');
  if (sessoesDoEvento.length === 0) {
    lista.appendChild(
      elemento('div', 'vazio', 'Este evento ainda não tem sessões. Cadastre a primeira na tela de Sessões.')
    );
  } else {
    sessoesDoEvento.forEach((sessao) => lista.appendChild(montarCardSessao(sessao)));
  }
  bloco.appendChild(lista);

  return bloco;
}

function montarCardSessao(sessao) {
  const card = elemento('article', 'sessao-card');
  card.appendChild(elemento('h3', null, sessao.titulo));

  const meta = elemento('p', 'meta');
  meta.appendChild(elemento('b', null, formatarData(sessao.data)));
  meta.appendChild(document.createTextNode(` · ${sessao.hora_inicio}–${sessao.hora_fim} · `));
  meta.appendChild(elemento('b', null, sessao.local.nome));
  meta.appendChild(document.createTextNode(` · ${sessao.vagas} vagas`));
  card.appendChild(meta);

  if (sessao.descricao) {
    card.appendChild(elemento('p', 'meta', sessao.descricao));
  }

  return card;
}

/* =========================================================================
 * TELA 2 — Espaços
 * ====================================================================== */

async function iniciarLocais() {
  await Auth.iniciar('organizador');
  const formulario = porId('form-local');
  formulario.addEventListener('submit', salvarLocal);
  porId('cancelar-edicao-local').addEventListener('click', () => sairDaEdicaoLocal());

  await carregarLocais();
}

async function carregarLocais() {
  const corpo = porId('tbody-locais');
  const wrap = porId('tabela-locais');
  const vazio = porId('vazio-locais');

  try {
    const locais = await API.listarLocais();

    corpo.textContent = '';
    wrap.hidden = locais.length === 0;
    vazio.hidden = locais.length > 0;

    locais.forEach((local) => {
      const linha = document.createElement('tr');
      linha.appendChild(celula([
        elemento('span', 'nome-forte', local.nome),
        elemento('span', 'sub', local.endereco),
      ]));
      linha.appendChild(celula(`${local.capacidade} pessoas`));

      const acoes = celula(null, 'acoes');
      acoes.appendChild(botaoMini('Editar', () => entrarNaEdicaoLocal(local)));
      acoes.appendChild(botaoMini('Excluir', (botao) => excluirLocal(local, botao), true));
      linha.appendChild(acoes);

      corpo.appendChild(linha);
    });
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function lerFormularioLocal() {
  return {
    nome: porId('local-nome').value,
    endereco: porId('local-endereco').value,
    capacidade: porId('local-capacidade').value,
  };
}

async function salvarLocal(evento) {
  evento.preventDefault();
  limparMensagens();

  const dados = lerFormularioLocal();
  const problema = validarLocal(dados);
  if (problema) {
    mostrarMensagem(problema, 'erro');
    return;
  }

  const id = porId('local-id').value;
  const botao = porId('salvar-local');

  try {
    await comBotaoOcupado(botao, 'Salvando…', () =>
      id ? API.atualizarLocal({ id: Number(id), ...dados }) : API.criarLocal(dados)
    );
    mostrarMensagem(id ? 'Espaço atualizado.' : 'Espaço cadastrado.', 'sucesso');
    sairDaEdicaoLocal();
    await carregarLocais();
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function entrarNaEdicaoLocal(local) {
  porId('local-id').value = local.id;
  porId('local-nome').value = local.nome;
  porId('local-endereco').value = local.endereco;
  porId('local-capacidade').value = local.capacidade;
  porId('titulo-form-local').textContent = 'Editar espaço';
  porId('cancelar-edicao-local').hidden = false;
  porId('local-nome').focus();
}

function sairDaEdicaoLocal() {
  porId('form-local').reset();
  porId('local-id').value = '';
  porId('titulo-form-local').textContent = 'Novo espaço';
  porId('cancelar-edicao-local').hidden = true;
}

async function excluirLocal(local, botao) {
  const confirmado = window.confirm(
    `Excluir o espaço "${local.nome}"?\n\n` +
    'Ele sai da lista e deixa de aceitar novas sessões. As sessões já cadastradas continuam no sistema.'
  );
  if (!confirmado) return;

  limparMensagens();
  try {
    await comBotaoOcupado(botao, 'Excluindo…', () => API.deletarLocal(local.id));
    mostrarMensagem(`Espaço "${local.nome}" excluído.`, 'sucesso');
    sairDaEdicaoLocal();
    await carregarLocais();
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

/* =========================================================================
 * TELA 3 — Eventos
 * ====================================================================== */

async function iniciarEventos() {
  await Auth.iniciar('organizador');
  porId('form-evento').addEventListener('submit', salvarEvento);
  porId('cancelar-edicao-evento').addEventListener('click', () => sairDaEdicaoEvento());

  await carregarEventos();
}

async function carregarEventos() {
  const corpo = porId('tbody-eventos');
  const wrap = porId('tabela-eventos');
  const vazio = porId('vazio-eventos');

  try {
    const eventos = await API.listarEventos();

    corpo.textContent = '';
    wrap.hidden = eventos.length === 0;
    vazio.hidden = eventos.length > 0;

    eventos.forEach((evento) => {
      const linha = document.createElement('tr');

      const identificacao = [elemento('span', 'nome-forte', evento.nome)];
      if (evento.descricao) {
        identificacao.push(elemento('span', 'sub', evento.descricao));
      }
      linha.appendChild(celula(identificacao));
      linha.appendChild(celula(formatarPeriodo(evento.data_inicio, evento.data_fim)));
      linha.appendChild(celula(String(evento.total_sessoes)));
      linha.appendChild(celula(badgeEstado(evento.estado)));

      const acoes = celula(null, 'acoes');
      acoes.appendChild(botaoMini('Editar', () => entrarNaEdicaoEvento(evento)));
      if (evento.estado === 'ativo') {
        acoes.appendChild(botaoMini('Cancelar', (botao) => cancelarEvento(evento, botao), true));
      }
      linha.appendChild(acoes);

      corpo.appendChild(linha);
    });
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function lerFormularioEvento() {
  return {
    nome: porId('evento-nome').value,
    descricao: porId('evento-descricao').value,
    data_inicio: porId('evento-inicio').value,
    data_fim: porId('evento-fim').value,
  };
}

async function salvarEvento(evento) {
  evento.preventDefault();
  limparMensagens();

  const dados = lerFormularioEvento();
  const problema = validarEvento(dados);
  if (problema) {
    mostrarMensagem(problema, 'erro');
    return;
  }

  const id = porId('evento-id').value;
  const botao = porId('salvar-evento');

  try {
    await comBotaoOcupado(botao, 'Salvando…', () =>
      id ? API.atualizarEvento({ id: Number(id), ...dados }) : API.criarEvento(dados)
    );
    mostrarMensagem(id ? 'Evento atualizado.' : 'Evento cadastrado.', 'sucesso');
    sairDaEdicaoEvento();
    await carregarEventos();
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function entrarNaEdicaoEvento(evento) {
  porId('evento-id').value = evento.id;
  porId('evento-nome').value = evento.nome;
  porId('evento-descricao').value = evento.descricao || '';
  porId('evento-inicio').value = evento.data_inicio;
  porId('evento-fim').value = evento.data_fim;
  porId('titulo-form-evento').textContent = 'Editar evento';
  porId('cancelar-edicao-evento').hidden = false;
  porId('evento-nome').focus();
}

function sairDaEdicaoEvento() {
  porId('form-evento').reset();
  porId('evento-id').value = '';
  porId('titulo-form-evento').textContent = 'Novo evento';
  porId('cancelar-edicao-evento').hidden = true;
}

async function cancelarEvento(evento, botao) {
  const aviso = evento.total_sessoes > 0
    ? `\n\n${evento.total_sessoes} sessão(ões) deste evento também serão canceladas.`
    : '';
  if (!window.confirm(`Cancelar o evento "${evento.nome}"?${aviso}`)) return;

  limparMensagens();
  try {
    const resultado = await comBotaoOcupado(botao, 'Cancelando…', () => API.deletarEvento(evento.id));
    mostrarMensagem(
      `Evento "${evento.nome}" cancelado. Sessões canceladas: ${resultado.sessoes_canceladas}.`,
      'sucesso'
    );
    sairDaEdicaoEvento();
    await carregarEventos();
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

/* =========================================================================
 * TELA 4 — Sessões (é onde o conflito de espaço aparece)
 * ====================================================================== */

// Guardados para validar janela do evento e capacidade do espaço sem ir à rede.
let eventosCarregados = [];
let locaisCarregados = [];
let temporizadorConflito = null;

async function iniciarSessoes() {
  await Auth.iniciar('organizador');
  porId('form-sessao').addEventListener('submit', salvarSessao);
  porId('cancelar-edicao-sessao').addEventListener('click', () => sairDaEdicaoSessao());
  porId('filtro-evento').addEventListener('change', carregarSessoes);

  porId('sessao-evento').addEventListener('change', aplicarJanelaDoEvento);
  porId('sessao-local').addEventListener('change', aplicarCapacidadeDoLocal);

  // Qualquer mexida no espaço, na data ou no horário refaz a checagem de conflito.
  ['sessao-local', 'sessao-data', 'sessao-inicio', 'sessao-fim'].forEach((id) => {
    porId(id).addEventListener('change', agendarChecagemDeConflito);
    porId(id).addEventListener('input', agendarChecagemDeConflito);
  });

  await carregarSelecoes();
  await carregarSessoes();

  // O evento pode vir pré-selecionado por ?evento_id=1 (link da tela de eventos).
  const preSelecionado = new URLSearchParams(window.location.search).get('evento_id');
  if (preSelecionado) {
    porId('sessao-evento').value = preSelecionado;
    porId('filtro-evento').value = preSelecionado;
    aplicarJanelaDoEvento();
    await carregarSessoes();
  }
}

async function carregarSelecoes() {
  try {
    [eventosCarregados, locaisCarregados] = await Promise.all([
      API.listarEventos({ estado: 'ativo' }),
      API.listarLocais(),
    ]);

    preencherSelect(
      porId('sessao-evento'),
      eventosCarregados,
      'Selecione o evento',
      (e) => `${e.nome} (${formatarPeriodo(e.data_inicio, e.data_fim)})`
    );
    preencherSelect(
      porId('sessao-local'),
      locaisCarregados,
      'Selecione o espaço',
      (l) => `${l.nome} — ${l.capacidade} lugares`
    );
    preencherSelect(porId('filtro-evento'), eventosCarregados, 'Todos os eventos', (e) => e.nome);

    if (eventosCarregados.length === 0) {
      mostrarMensagem('Cadastre um evento antes de criar sessões.', 'aviso');
    } else if (locaisCarregados.length === 0) {
      mostrarMensagem('Cadastre um espaço antes de criar sessões.', 'aviso');
    }
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function eventoSelecionado() {
  const id = Number(porId('sessao-evento').value);
  return eventosCarregados.find((e) => e.id === id) || null;
}

function localSelecionado() {
  const id = Number(porId('sessao-local').value);
  return locaisCarregados.find((l) => l.id === id) || null;
}

/** Limita o campo de data à janela do evento escolhido. */
function aplicarJanelaDoEvento() {
  const evento = eventoSelecionado();
  const data = porId('sessao-data');
  const dica = porId('dica-data');

  if (!evento) {
    data.removeAttribute('min');
    data.removeAttribute('max');
    dica.textContent = 'Escolha o evento para ver o período permitido.';
    return;
  }

  data.min = evento.data_inicio;
  data.max = evento.data_fim;
  dica.textContent = `A sessão precisa cair entre ${formatarPeriodo(evento.data_inicio, evento.data_fim)}.`;
  agendarChecagemDeConflito();
}

function aplicarCapacidadeDoLocal() {
  const local = localSelecionado();
  porId('dica-vagas').textContent = local
    ? `Capacidade do ${local.nome}: ${local.capacidade} lugares.`
    : 'Escolha o espaço para ver a capacidade.';
}

/* ---------------------- aviso de conflito em tempo real ---------------- */

function agendarChecagemDeConflito() {
  window.clearTimeout(temporizadorConflito);
  temporizadorConflito = window.setTimeout(checarConflito, 350);
}

/**
 * Consulta o backend enquanto o usuário preenche, para ele ver o conflito antes
 * de tentar salvar. É conveniência: quem recusa de verdade é o POST.
 */
async function checarConflito() {
  const aviso = porId('aviso-conflito');
  const local_id = porId('sessao-local').value;
  const data = porId('sessao-data').value;
  const hora_inicio = porId('sessao-inicio').value;
  const hora_fim = porId('sessao-fim').value;

  aviso.className = 'aviso-conflito';
  aviso.textContent = '';

  if (!local_id || !data || !hora_inicio || !hora_fim || hora_fim <= hora_inicio) {
    return;
  }

  aviso.className = 'aviso-conflito checando';
  aviso.textContent = 'Verificando a disponibilidade do espaço…';

  try {
    const resultado = await API.verificarConflito({
      local_id,
      data,
      hora_inicio,
      hora_fim,
      sessao_id: porId('sessao-id').value || '',
    });

    if (resultado.conflito) {
      aviso.className = 'aviso-conflito ocupado';
      aviso.textContent = `⚠ ${resultado.mensagem}`;
    } else {
      const local = localSelecionado();
      aviso.className = 'aviso-conflito livre';
      aviso.textContent =
        `✓ ${local ? local.nome : 'O espaço'} está livre em ${formatarData(data)}, ` +
        `das ${hora_inicio} às ${hora_fim}.`;
    }
  } catch (erro) {
    aviso.className = 'aviso-conflito checando';
    aviso.textContent = `Não foi possível verificar a disponibilidade: ${erro.message}`;
  }
}

/* ------------------------------ lista e formulário --------------------- */

async function carregarSessoes() {
  const corpo = porId('tbody-sessoes');
  const wrap = porId('tabela-sessoes');
  const vazio = porId('vazio-sessoes');
  const filtro = porId('filtro-evento').value;

  try {
    const sessoes = await API.listarSessoes(filtro ? { evento_id: filtro } : {});

    corpo.textContent = '';
    wrap.hidden = sessoes.length === 0;
    vazio.hidden = sessoes.length > 0;
    vazio.textContent = filtro
      ? 'Este evento ainda não tem sessões cadastradas.'
      : 'Nenhuma sessão cadastrada ainda. Use o formulário ao lado para criar a primeira.';

    sessoes.forEach((sessao) => {
      const linha = document.createElement('tr');

      const identificacao = [elemento('span', 'nome-forte', sessao.titulo)];
      identificacao.push(elemento('span', 'sub', sessao.evento.nome));
      linha.appendChild(celula(identificacao));

      linha.appendChild(celula([
        elemento('span', 'nome-forte', formatarData(sessao.data)),
        elemento('span', 'sub', `${sessao.hora_inicio}–${sessao.hora_fim}`),
      ]));
      linha.appendChild(celula([
        document.createTextNode(sessao.local.nome),
        elemento('span', 'sub', `capacidade ${sessao.local.capacidade}`),
      ]));
      linha.appendChild(celula(String(sessao.vagas)));
      const inscritos = [elemento('span', 'nome-forte', `${sessao.confirmadas}/${sessao.vagas}`)];
      if (sessao.em_espera > 0) {
        inscritos.push(elemento('span', 'sub', `+${sessao.em_espera} na fila`));
      }
      linha.appendChild(celula(inscritos));
      linha.appendChild(celula(badgeEstado(sessao.estado)));

      const acoes = celula(null, 'acoes');
      acoes.appendChild(botaoMini('Editar', () => entrarNaEdicaoSessao(sessao)));
      if (sessao.estado === 'ativa') {
        acoes.appendChild(botaoMini('Excluir', (botao) => excluirSessao(sessao, botao), true));
      }
      linha.appendChild(acoes);

      corpo.appendChild(linha);
    });
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function lerFormularioSessao() {
  return {
    evento_id: porId('sessao-evento').value,
    local_id: porId('sessao-local').value,
    titulo: porId('sessao-titulo').value,
    descricao: porId('sessao-descricao').value,
    data: porId('sessao-data').value,
    hora_inicio: porId('sessao-inicio').value,
    hora_fim: porId('sessao-fim').value,
    vagas: porId('sessao-vagas').value,
  };
}

async function salvarSessao(evento) {
  evento.preventDefault();
  limparMensagens();

  const dados = lerFormularioSessao();
  const problema = validarSessao(dados, {
    evento: eventoSelecionado(),
    local: localSelecionado(),
  });
  if (problema) {
    mostrarMensagem(problema, 'erro');
    return;
  }

  const id = porId('sessao-id').value;
  const botao = porId('salvar-sessao');

  try {
    await comBotaoOcupado(botao, 'Salvando…', () =>
      id ? API.atualizarSessao({ id: Number(id), ...dados }) : API.criarSessao(dados)
    );
    mostrarMensagem(id ? 'Sessão atualizada.' : 'Sessão cadastrada.', 'sucesso');
    sairDaEdicaoSessao();
    await carregarSessoes();
  } catch (erro) {
    // Inclui o 409 de conflito de espaço, com o nome da sessão que está no caminho.
    mostrarMensagem(erro.message, 'erro');
  }
}

function entrarNaEdicaoSessao(sessao) {
  porId('sessao-id').value = sessao.id;
  porId('sessao-evento').value = sessao.evento.id;
  porId('sessao-local').value = sessao.local.id;
  porId('sessao-titulo').value = sessao.titulo;
  porId('sessao-descricao').value = sessao.descricao || '';
  porId('sessao-data').value = sessao.data;
  porId('sessao-inicio').value = sessao.hora_inicio;
  porId('sessao-fim').value = sessao.hora_fim;
  porId('sessao-vagas').value = sessao.vagas;

  porId('titulo-form-sessao').textContent = 'Editar sessão';
  porId('cancelar-edicao-sessao').hidden = false;

  aplicarJanelaDoEvento();
  aplicarCapacidadeDoLocal();
  agendarChecagemDeConflito();
  porId('sessao-titulo').focus();
}

function sairDaEdicaoSessao() {
  porId('form-sessao').reset();
  porId('sessao-id').value = '';
  porId('titulo-form-sessao').textContent = 'Nova sessão';
  porId('cancelar-edicao-sessao').hidden = true;
  porId('aviso-conflito').className = 'aviso-conflito';
  porId('aviso-conflito').textContent = '';
  aplicarJanelaDoEvento();
  aplicarCapacidadeDoLocal();
}

async function excluirSessao(sessao, botao) {
  const confirmado = window.confirm(
    `Excluir a sessão "${sessao.titulo}"?\n\n` +
    `Ela deixa de ocupar o ${sessao.local.nome} em ${formatarData(sessao.data)}, ` +
    `das ${sessao.hora_inicio} às ${sessao.hora_fim}.`
  );
  if (!confirmado) return;

  limparMensagens();
  try {
    await comBotaoOcupado(botao, 'Excluindo…', () => API.deletarSessao(sessao.id));
    mostrarMensagem(`Sessão "${sessao.titulo}" excluída.`, 'sucesso');
    sairDaEdicaoSessao();
    await carregarSessoes();
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

/* =========================================================================
 * Inicialização — cada página se identifica por data-pagina no <body>
 * ====================================================================== */

document.addEventListener('DOMContentLoaded', () => {
  const iniciadores = {
    inicio: iniciarVisaoGeral,
    locais: iniciarLocais,
    eventos: iniciarEventos,
    sessoes: iniciarSessoes,
  };

  const iniciador = iniciadores[document.body.dataset.pagina];
  if (iniciador) iniciador();
});
