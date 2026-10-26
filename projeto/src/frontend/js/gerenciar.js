/**
 * gerenciar.js — tela do organizador: inscritos e fila de espera por sessão.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * Usa os helpers de app.js. Todo texto do servidor entra por textContent.
 */
(() => {
  let dados = []; // última resposta de listarInscricoes (todas as sessões do evento)

  async function iniciar() {
    await Auth.iniciar('organizador');

    porId('filtro-evento').addEventListener('change', () => {
      porId('filtro-sessao').value = '';
      carregar();
    });
    porId('filtro-sessao').addEventListener('change', desenhar);
    porId('atualizar-inscricoes').addEventListener('click', (e) =>
      comBotaoOcupado(e.currentTarget, 'Atualizando…', () => carregar())
    );

    try {
      const eventos = await API.listarEventos();
      preencherSelect(porId('filtro-evento'), eventos, 'Selecione um evento…', (ev) =>
        ev.estado && ev.estado !== 'ativo' ? `${ev.nome} (${ev.estado})` : ev.nome
      );
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function carregar() {
    const eventoId = porId('filtro-evento').value;
    const container = porId('blocos-sessoes');

    if (!eventoId) {
      dados = [];
      preencherSessoes('');
      mostrarVazio(container, 'Escolha um evento para ver as inscrições.');
      return;
    }

    try {
      dados = await API.listarInscricoes({ evento_id: eventoId });
      preencherSessoes(porId('filtro-sessao').value);
      desenhar();
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  /** Reconstrói o filtro de sessão mantendo a seleção, se ainda existir. */
  function preencherSessoes(selecionada) {
    const seletor = porId('filtro-sessao');
    preencherSelect(
      seletor,
      dados.map((d) => d.sessao),
      'Todas as sessões',
      (s) => `${s.titulo} — ${formatarData(s.data)} ${s.hora_inicio.slice(0, 5)}`
    );
    seletor.disabled = dados.length === 0;
    if (selecionada && dados.some((d) => String(d.sessao.id) === String(selecionada))) {
      seletor.value = selecionada;
    }
  }

  function desenhar() {
    const container = porId('blocos-sessoes');
    const sessaoId = porId('filtro-sessao').value;
    const visiveis = sessaoId
      ? dados.filter((d) => String(d.sessao.id) === String(sessaoId))
      : dados;

    container.textContent = '';
    if (visiveis.length === 0) {
      mostrarVazio(container, 'Este evento ainda não tem sessões.');
      return;
    }
    visiveis.forEach((item) => container.appendChild(montarBloco(item)));
  }

  /** "2026-10-26 14:30:00" vira "26/10/2026 14:30"; outro formato volta cru. */
  function formatarEntrada(texto) {
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(texto || '');
    return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(texto ?? '');
  }

  function montarBloco(item) {
    const { sessao } = item;
    const cancelada = sessao.estado !== 'ativa';
    const bloco = elemento('section', `card bloco-sessao${cancelada ? ' cancelada' : ''}`);

    const topo = elemento('div', 'bloco-sessao-topo');
    const titulos = elemento('div');
    titulos.appendChild(elemento('h2', null, sessao.titulo));
    titulos.appendChild(elemento(
      'p',
      'bloco-sessao-meta',
      `${formatarData(sessao.data)} · ${sessao.hora_inicio.slice(0, 5)} às ${sessao.hora_fim.slice(0, 5)} · ${sessao.local.nome}`
    ));
    topo.appendChild(titulos);
    topo.appendChild(badgeEstado(sessao.estado));
    bloco.appendChild(topo);

    bloco.appendChild(montarOcupacao(item));

    const tabelas = elemento('div', 'tabelas-inscricao');
    tabelas.appendChild(montarInscritos(item, cancelada));
    tabelas.appendChild(montarFila(item, cancelada));
    bloco.appendChild(tabelas);
    return bloco;
  }

  function montarOcupacao(item) {
    const { vagas, confirmadas } = item;
    const pct = vagas > 0 ? Math.min(100, Math.round((confirmadas / vagas) * 100)) : 0;
    const caixa = elemento('div', 'ocupacao');
    const barra = elemento('div', 'ocupacao-barra');
    const classe = pct >= 100 ? 'cheia' : pct >= 80 ? 'quase' : '';
    const preenchimento = elemento('span', classe);
    preenchimento.style.width = `${pct}%`;
    barra.appendChild(preenchimento);
    caixa.appendChild(barra);
    caixa.appendChild(elemento('span', 'ocupacao-texto', `${confirmadas}/${vagas} confirmadas`));
    return caixa;
  }

  function montarTabela(titulo, colunas, linhas, textoVazio) {
    const caixa = elemento('div');
    caixa.appendChild(elemento('h3', null, titulo));
    if (linhas.length === 0) {
      caixa.appendChild(elemento('div', 'vazio', textoVazio));
      return caixa;
    }

    const wrap = elemento('div', 'tabela-wrap');
    const tabela = elemento('table');
    const cabecalho = elemento('tr');
    colunas.forEach((c) => cabecalho.appendChild(elemento('th', null, c)));
    const thead = elemento('thead');
    thead.appendChild(cabecalho);
    tabela.appendChild(thead);
    const corpo = elemento('tbody');
    linhas.forEach((l) => corpo.appendChild(l));
    tabela.appendChild(corpo);
    wrap.appendChild(tabela);
    caixa.appendChild(wrap);
    return caixa;
  }

  function celulaRemover(item, entrada, cancelada) {
    if (cancelada) return celula('');
    return celula(botaoMini('Remover', (botao) => remover(item, entrada, botao), true));
  }

  function montarInscritos(item, cancelada) {
    const linhas = item.inscritos.map((entrada) => {
      const tr = elemento('tr');
      tr.appendChild(celula(entrada.usuario.nome));
      tr.appendChild(celula(entrada.usuario.usuario));
      tr.appendChild(celula(formatarEntrada(entrada.entrou_em)));
      tr.appendChild(celulaRemover(item, entrada, cancelada));
      return tr;
    });
    return montarTabela('Inscritos', ['Nome', 'Usuário', 'Desde', ''], linhas, 'Nenhum inscrito confirmado.');
  }

  function montarFila(item, cancelada) {
    const linhas = item.fila.map((entrada) => {
      const tr = elemento('tr');
      tr.appendChild(celula(String(entrada.posicao), 'num'));
      tr.appendChild(celula(entrada.usuario.nome));
      tr.appendChild(celula(entrada.usuario.usuario));
      tr.appendChild(celula(formatarEntrada(entrada.entrou_em)));
      tr.appendChild(celulaRemover(item, entrada, cancelada));
      return tr;
    });
    return montarTabela('Fila de espera', ['Pos.', 'Nome', 'Usuário', 'Desde', ''], linhas, 'Fila de espera vazia.');
  }

  async function remover(item, entrada, botao) {
    const nome = entrada.usuario.nome;
    if (!window.confirm(`Remover "${nome}" da sessão "${item.sessao.titulo}"?`)) return;

    // Primeiro da fila exibida antes da remoção (quem seria promovido).
    const primeiroDaFila = item.fila.length > 0 ? item.fila[0].usuario.nome : null;

    limparMensagens();
    try {
      const resposta = await comBotaoOcupado(botao, '…', () => API.removerInscricao(entrada.inscricao_id));
      await carregar();

      let texto = `"${nome}" removido da sessão "${item.sessao.titulo}".`;
      const promovidos = Number(resposta.promovidos) || 0;
      if (promovidos === 1 && primeiroDaFila) {
        texto += ` 1 participante da fila promovido automaticamente: ${primeiroDaFila}.`;
      } else if (promovidos > 0) {
        texto += ` ${promovidos} participante(s) da fila promovido(s) automaticamente.`;
      }
      mostrarMensagem(texto, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.pagina === 'gerenciar') iniciar();
  });
})();
