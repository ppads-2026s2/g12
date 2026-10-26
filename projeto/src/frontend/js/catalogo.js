/**
 * catalogo.js — catálogo do participante: filtros, inscrição e fila de espera.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * Usa os helpers de app.js (porId, elemento, mostrarMensagem...). Todo texto
 * vindo do servidor entra no DOM por textContent.
 */

let temporizadorBusca = null;
let numeroDaBusca = 0;

function lerFiltros() {
  const filtros = {};
  const q = porId('filtro-q').value.trim();
  if (q) filtros.q = q;
  if (porId('filtro-evento').value) filtros.evento_id = porId('filtro-evento').value;
  if (porId('filtro-local').value) filtros.local_id = porId('filtro-local').value;
  if (porId('filtro-data-de').value) filtros.data_de = porId('filtro-data-de').value;
  if (porId('filtro-data-ate').value) filtros.data_ate = porId('filtro-data-ate').value;
  if (porId('filtro-vagas').checked) filtros.com_vagas = '1';
  if (porId('filtro-futuras').checked) filtros.futuras = '1';
  return filtros;
}

async function iniciarCatalogo() {
  await Auth.iniciar('participante');

  porId('form-filtros').addEventListener('submit', (e) => e.preventDefault());
  porId('filtro-q').addEventListener('input', () => {
    window.clearTimeout(temporizadorBusca);
    temporizadorBusca = window.setTimeout(carregarCatalogo, 300);
  });
  ['filtro-evento', 'filtro-local', 'filtro-data-de', 'filtro-data-ate', 'filtro-vagas', 'filtro-futuras']
    .forEach((id) => porId(id).addEventListener('change', carregarCatalogo));
  porId('limpar-filtros').addEventListener('click', limparFiltros);

  await carregarOpcoesDeFiltro();
  await carregarCatalogo();
}

/** Preenche os selects de evento e espaço (sem filtros: participante só vê ativos). */
async function carregarOpcoesDeFiltro() {
  try {
    const [eventos, sessoes] = await Promise.all([API.listarEventos(), API.listarSessoes()]);
    const locais = new Map();
    sessoes.forEach((s) => locais.set(s.local.id, s.local));

    preencherSelect(porId('filtro-evento'), eventos, 'Todos os eventos', (e) => e.nome);
    preencherSelect(
      porId('filtro-local'),
      Array.from(locais.values()).sort((a, b) => a.nome.localeCompare(b.nome)),
      'Todos os espaços',
      (l) => l.nome
    );
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
}

function limparFiltros() {
  porId('form-filtros').reset(); // "futuras" volta a marcado (checked no HTML)
  carregarCatalogo();
}

async function carregarCatalogo() {
  const container = porId('resultado-catalogo');
  const filtros = lerFiltros();
  const minhaBusca = ++numeroDaBusca;

  if (!container.firstChild) {
    container.appendChild(elemento('p', 'carregando', 'Carregando sessões…'));
  }

  try {
    const [eventos, sessoes] = await Promise.all([
      API.listarEventos(filtros.evento_id ? { evento_id: filtros.evento_id } : {}),
      API.listarSessoes(filtros),
    ]);
    if (minhaBusca !== numeroDaBusca) return; // resposta de uma busca já superada

    renderizarCatalogo(container, eventos, sessoes);
  } catch (erro) {
    if (minhaBusca !== numeroDaBusca) return;
    mostrarVazio(container, 'Não foi possível carregar o catálogo.');
    mostrarMensagem(erro.message, 'erro');
  }
}

function renderizarCatalogo(container, eventos, sessoes) {
  container.textContent = '';

  // Agrupa por evento, na ordem em que o servidor devolveu os eventos.
  const porEvento = new Map();
  sessoes.forEach((s) => {
    if (!porEvento.has(s.evento.id)) porEvento.set(s.evento.id, []);
    porEvento.get(s.evento.id).push(s);
  });

  const ordem = eventos.filter((e) => porEvento.has(e.id));
  // Sessões cujo evento não veio na lista de eventos ainda aparecem.
  porEvento.forEach((lista, id) => {
    if (!ordem.some((e) => e.id === id)) ordem.push({ id, nome: lista[0].evento.nome });
  });

  ordem.forEach((evento) => {
    container.appendChild(montarBlocoCatalogo(evento, porEvento.get(evento.id)));
  });

  if (ordem.length === 0) {
    mostrarVazio(
      container,
      'Nenhuma sessão encontrada com esses filtros. Tente ampliar a busca ou clique em "Limpar filtros".'
    );
  }
}

function montarBlocoCatalogo(evento, sessoes) {
  const bloco = elemento('article', 'evento-bloco');

  const cabecalho = elemento('header');
  cabecalho.appendChild(elemento('h2', null, evento.nome));
  if (evento.data_inicio && evento.data_fim) {
    cabecalho.appendChild(
      elemento('span', 'periodo', formatarPeriodo(evento.data_inicio, evento.data_fim))
    );
  }
  bloco.appendChild(cabecalho);

  if (evento.descricao) bloco.appendChild(elemento('p', 'descricao', evento.descricao));

  const lista = elemento('div', 'sessoes');
  sessoes.forEach((s) => lista.appendChild(montarCardCatalogo(s)));
  bloco.appendChild(lista);
  return bloco;
}

function montarOcupacao(sessao) {
  const bloco = elemento('div', 'ocupacao');
  const lotada = sessao.vagas_livres <= 0;
  const pct = sessao.vagas > 0
    ? Math.min(100, Math.round((sessao.confirmadas / sessao.vagas) * 100))
    : 100;

  const trilho = elemento('div', 'ocupacao-barra');
  trilho.setAttribute('role', 'progressbar');
  trilho.setAttribute('aria-valuemin', '0');
  trilho.setAttribute('aria-valuemax', String(sessao.vagas));
  trilho.setAttribute('aria-valuenow', String(sessao.confirmadas));
  trilho.setAttribute('aria-label', 'Ocupação da sessão');
  const preenchido = elemento('span', lotada ? 'cheia' : pct >= 80 ? 'quase' : '');
  preenchido.style.width = `${pct}%`;
  trilho.appendChild(preenchido);
  bloco.appendChild(trilho);

  const texto = lotada
    ? `Lotada · ${sessao.em_espera} na fila de espera`
    : `${sessao.confirmadas} de ${sessao.vagas} vagas ocupadas`;
  bloco.appendChild(elemento('span', 'ocupacao-texto', texto));
  return bloco;
}

function botaoInscricao(texto, ocupado, classe, aoClicar) {
  const botao = elemento('button', `btn ${classe}`.trim(), texto);
  botao.type = 'button';
  botao.addEventListener('click', () => aoClicar(botao, ocupado));
  return botao;
}

function montarCardCatalogo(sessao) {
  const card = elemento('article', 'sessao-card');
  card.appendChild(elemento('h3', null, sessao.titulo));

  const meta = elemento('p', 'meta');
  meta.appendChild(elemento('b', null, formatarData(sessao.data)));
  meta.appendChild(document.createTextNode(` · ${sessao.hora_inicio}–${sessao.hora_fim} · `));
  meta.appendChild(elemento('b', null, sessao.local.nome));
  card.appendChild(meta);

  if (sessao.descricao) card.appendChild(elemento('p', 'meta', sessao.descricao));

  card.appendChild(montarOcupacao(sessao));

  const rodape = elemento('div', 'inscricao-acao');
  const minha = sessao.minha_inscricao;
  const cancelar = (b, ocupado) => cancelarNoCatalogo(sessao, b, ocupado);
  const inscrever = (b, ocupado) => inscreverNoCatalogo(sessao, b, ocupado);

  if (sessao.ja_comecou) {
    // Depois do início o servidor recusa inscrição e cancelamento; não oferece botão.
    if (minha && minha.estado === 'confirmada') {
      rodape.appendChild(elemento('span', 'selo-inscricao confirmada', 'Você estava inscrito'));
    }
    rodape.appendChild(elemento('span', 'selo-inscricao', 'Sessão já começou'));
  } else if (minha && minha.estado === 'confirmada') {
    rodape.appendChild(elemento('span', 'selo-inscricao confirmada', 'Você está inscrito'));
    rodape.appendChild(botaoInscricao('Cancelar inscrição', 'Cancelando…', 'perigo', cancelar));
  } else if (minha && minha.estado === 'espera') {
    const pos = minha.posicao ? `: posição ${minha.posicao}` : '';
    rodape.appendChild(elemento('span', 'selo-inscricao espera', `Você está na fila${pos}`));
    rodape.appendChild(botaoInscricao('Cancelar', 'Cancelando…', 'perigo', cancelar));
  } else if (sessao.vagas_livres > 0) {
    rodape.appendChild(botaoInscricao('Inscrever-se', 'Inscrevendo…', 'primary', inscrever));
  } else {
    rodape.appendChild(botaoInscricao('Entrar na fila de espera', 'Entrando…', '', inscrever));
  }
  card.appendChild(rodape);
  return card;
}

async function inscreverNoCatalogo(sessao, botao, ocupado) {
  limparMensagens();
  try {
    const r = await comBotaoOcupado(botao, ocupado, () => API.inscrever(sessao.id));
    mostrarMensagem(
      r.estado === 'confirmada'
        ? 'Inscrição confirmada!'
        : `Sessão lotada: você entrou na fila, posição ${r.posicao}.`,
      'sucesso'
    );
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
  await carregarCatalogo();
}

async function cancelarNoCatalogo(sessao, botao, ocupado) {
  const naFila = sessao.minha_inscricao && sessao.minha_inscricao.estado === 'espera';
  const pergunta = naFila
    ? `Sair da fila de espera da sessão "${sessao.titulo}"?`
    : `Cancelar sua inscrição na sessão "${sessao.titulo}"?\n\nA vaga será liberada para o próximo da fila.`;
  if (!window.confirm(pergunta)) return;

  limparMensagens();
  try {
    await comBotaoOcupado(botao, ocupado, () => API.cancelarInscricao(sessao.id));
    mostrarMensagem(naFila ? 'Você saiu da fila de espera.' : 'Inscrição cancelada.', 'sucesso');
  } catch (erro) {
    mostrarMensagem(erro.message, 'erro');
  }
  await carregarCatalogo();
}

document.addEventListener('DOMContentLoaded', iniciarCatalogo);
