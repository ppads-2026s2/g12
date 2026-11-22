/**
 * materiais.js — materiais dos eventos: gestão (organizador) e consulta (participante).
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * Duas telas usam este arquivo:
 *   gerenciar-materiais.html — organizador envia, publica e remove;
 *   materiais.html           — participante vê e baixa o que foi publicado.
 * Usa os helpers de app.js. Todo texto do servidor entra por textContent, e
 * link externo só vira <a href> se começar com http:// ou https://.
 */
(() => {
  const ACEITOS = {
    slides: ['pdf', 'ppt', 'pptx', 'odp'],
    foto: ['jpg', 'jpeg', 'png', 'gif', 'webp'],
    documento: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'odt'],
    video: [],
  };
  const ROTULO_TIPO = { foto: 'Foto', slides: 'Slides', documento: 'Documento', video: 'Vídeo' };
  const LIMITE_BYTES = 10 * 1024 * 1024;

  /* --------------------------------------------------------- comuns ------ */

  function tamanhoLegivel(bytes) {
    if (bytes === null || bytes === undefined) return '';
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
  }

  function linkSeguro(texto, url, classe) {
    const a = elemento('a', classe, texto);
    if (/^https?:\/\//i.test(url || '')) {
      a.href = url;
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
    }
    return a;
  }

  /** Cartão de um material. `gestao` traz os botões do organizador. */
  function montarCartao(m, gestao = null) {
    const cartao = elemento('article', `cartao-material tipo-${m.tipo}${m.publicado ? '' : ' rascunho'}`);

    if (m.tipo === 'foto' && m.tem_arquivo) {
      const link = elemento('a', 'miniatura');
      link.href = API.urlMaterial(m.id); // endereço da própria API (mesma origem)
      link.target = '_blank';
      link.rel = 'noopener';
      const img = elemento('img');
      img.src = API.urlMaterial(m.id);
      img.alt = m.titulo;
      img.loading = 'lazy';
      link.appendChild(img);
      cartao.appendChild(link);
    }

    const topo = elemento('div', 'material-topo');
    topo.appendChild(elemento('span', 'tipo-material', ROTULO_TIPO[m.tipo] || m.tipo));
    if (gestao) {
      topo.appendChild(elemento('span', `selo-material ${m.publicado ? 'publicado' : 'rascunho'}`,
        m.publicado ? 'Publicado' : 'Rascunho'));
    }
    cartao.appendChild(topo);

    cartao.appendChild(elemento('h3', null, m.titulo));
    cartao.appendChild(elemento('p', 'meta',
      m.sessao ? `Sessão: ${m.sessao.titulo}${m.sessao.data ? ` (${formatarData(m.sessao.data)})` : ''}` : 'Evento todo'));
    if (m.descricao) cartao.appendChild(elemento('p', 'descricao-material', m.descricao));

    const acoes = elemento('div', 'acoes-material');
    if (m.tem_arquivo) {
      const abrir = elemento('a', 'btn-mini', m.tipo === 'foto' || m.extensao === 'pdf' ? 'Abrir' : 'Baixar');
      abrir.href = API.urlMaterial(m.id, !(m.tipo === 'foto' || m.extensao === 'pdf'));
      abrir.target = '_blank';
      abrir.rel = 'noopener';
      acoes.appendChild(abrir);
      if (m.tipo === 'foto' || m.extensao === 'pdf') {
        const baixar = elemento('a', 'btn-mini', 'Baixar');
        baixar.href = API.urlMaterial(m.id, true);
        acoes.appendChild(baixar);
      }
      acoes.appendChild(elemento('span', 'sub', `${(m.extensao || '').toUpperCase()} · ${tamanhoLegivel(m.tamanho)}`));
    } else {
      acoes.appendChild(linkSeguro('Abrir link ↗', m.url, 'btn-mini'));
    }

    if (gestao) {
      acoes.appendChild(botaoMini(m.publicado ? 'Voltar a rascunho' : 'Publicar', (b) => gestao.alternar(m, b)));
      acoes.appendChild(botaoMini('Remover', (b) => gestao.remover(m, b), true));
    }
    cartao.appendChild(acoes);
    return cartao;
  }

  /* ------------------------------------------------------ organizador ---- */

  async function iniciarGestao() {
    await Auth.iniciar('organizador');

    porId('material-evento').addEventListener('change', aoTrocarEvento);
    porId('material-tipo').addEventListener('change', aoTrocarTipo);
    document.querySelectorAll('input[name="material-origem"]').forEach((r) =>
      r.addEventListener('change', aoTrocarOrigem));
    porId('form-material').addEventListener('submit', salvar);
    aoTrocarTipo();

    try {
      const eventos = await API.listarEventos({ estado: 'ativo' });
      preencherSelect(porId('material-evento'), eventos, 'Selecione um evento…', (ev) =>
        `${ev.nome} (${formatarPeriodo(ev.data_inicio, ev.data_fim)})`);
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function origemEhLink() {
    return document.querySelector('input[name="material-origem"]:checked').value === 'link';
  }

  function aoTrocarTipo() {
    const tipo = porId('material-tipo').value;
    const extensoes = ACEITOS[tipo];
    const radioArquivo = document.querySelector('input[name="material-origem"][value="arquivo"]');
    radioArquivo.disabled = extensoes.length === 0;
    if (extensoes.length === 0) {
      document.querySelector('input[name="material-origem"][value="link"]').checked = true;
    }
    porId('material-arquivo').accept = extensoes.map((e) => `.${e}`).join(',');
    porId('dica-arquivo').textContent = extensoes.length
      ? `Aceitos: ${extensoes.join(', ')} — até 10 MB.`
      : 'Vídeo é cadastrado por link.';
    aoTrocarOrigem();
  }

  function aoTrocarOrigem() {
    const link = origemEhLink();
    porId('campo-arquivo').hidden = link;
    porId('campo-link').hidden = !link;
  }

  async function aoTrocarEvento() {
    const eventoId = porId('material-evento').value;
    const seletor = porId('material-sessao');
    preencherSelect(seletor, [], 'Material do evento todo', () => '');
    seletor.disabled = true;

    if (!eventoId) {
      porId('sub-lista').textContent = 'Escolha um evento para ver os materiais.';
      porId('lista-materiais').textContent = '';
      return;
    }

    try {
      const sessoes = await API.listarSessoes({ evento_id: eventoId, estado: 'ativa' });
      preencherSelect(seletor, sessoes, 'Material do evento todo', (s) =>
        `${s.titulo} — ${formatarData(s.data)} ${s.hora_inicio.slice(0, 5)}`);
      seletor.disabled = sessoes.length === 0;
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
    await carregarLista();
  }

  async function carregarLista() {
    const eventoId = porId('material-evento').value;
    const lista = porId('lista-materiais');
    if (!eventoId) return;

    try {
      const materiais = await API.listarMateriais(eventoId);
      const publicados = materiais.filter((m) => m.publicado).length;
      porId('sub-lista').textContent =
        `${materiais.length} material(is) · ${publicados} publicado(s) · ${materiais.length - publicados} rascunho(s)`;
      lista.textContent = '';
      if (materiais.length === 0) {
        mostrarVazio(lista, 'Nenhum material neste evento ainda.');
        return;
      }
      const gestao = { alternar, remover };
      materiais.forEach((m) => lista.appendChild(montarCartao(m, gestao)));
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function salvar(evento) {
    evento.preventDefault();
    limparMensagens();

    const eventoId = porId('material-evento').value;
    const titulo = porId('material-titulo').value.trim();
    const tipo = porId('material-tipo').value;
    if (!eventoId) return mostrarMensagem('Escolha o evento.', 'erro');
    if (!titulo) return mostrarMensagem('Informe o título do material.', 'erro');

    const dados = new FormData();
    dados.append('evento_id', eventoId);
    dados.append('sessao_id', porId('material-sessao').value);
    dados.append('titulo', titulo);
    dados.append('descricao', porId('material-descricao').value.trim());
    dados.append('tipo', tipo);
    dados.append('publicar', porId('material-publicar').checked ? '1' : '0');

    if (origemEhLink()) {
      const url = porId('material-url').value.trim();
      if (!/^https?:\/\//i.test(url)) return mostrarMensagem('Informe o link completo, começando com https://', 'erro');
      dados.append('url', url);
    } else {
      const arquivo = porId('material-arquivo').files[0];
      if (!arquivo) return mostrarMensagem('Escolha o arquivo.', 'erro');
      const extensao = arquivo.name.split('.').pop().toLowerCase();
      if (!ACEITOS[tipo].includes(extensao)) {
        return mostrarMensagem(`Para ${ROTULO_TIPO[tipo]} são aceitos: ${ACEITOS[tipo].join(', ')}.`, 'erro');
      }
      if (arquivo.size > LIMITE_BYTES) {
        return mostrarMensagem('O arquivo passa de 10 MB. Para arquivos maiores, use um link.', 'erro');
      }
      dados.append('arquivo', arquivo);
    }

    try {
      const material = await comBotaoOcupado(porId('salvar-material'), 'Enviando…', () => API.enviarMaterial(dados));
      ['material-titulo', 'material-descricao', 'material-url'].forEach((id) => { porId(id).value = ''; });
      porId('material-arquivo').value = '';
      await carregarLista();
      mostrarMensagem(material.publicado
        ? `"${material.titulo}" publicado. Os participantes já podem ver.`
        : `"${material.titulo}" salvo como rascunho.`, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
    return undefined;
  }

  async function alternar(m, botao) {
    limparMensagens();
    try {
      await comBotaoOcupado(botao, '…', () => API.atualizarMaterial({ id: m.id, publicado: !m.publicado }));
      await carregarLista();
      mostrarMensagem(m.publicado ? `"${m.titulo}" voltou a rascunho.` : `"${m.titulo}" publicado.`, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function remover(m, botao) {
    if (!window.confirm(`Remover o material "${m.titulo}"? Ele deixa de aparecer para todos.`)) return;
    limparMensagens();
    try {
      await comBotaoOcupado(botao, '…', () => API.removerMaterial(m.id));
      await carregarLista();
      mostrarMensagem(`"${m.titulo}" removido.`, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  /* ----------------------------------------------------- participante ---- */

  let publicados = [];

  async function iniciarConsulta() {
    await Auth.iniciar('participante');
    porId('filtro-evento-material').addEventListener('change', desenharConsulta);
    porId('filtro-tipo-material').addEventListener('change', desenharConsulta);

    try {
      publicados = await API.materiaisPublicados();
      const eventos = [];
      publicados.forEach((m) => {
        if (!eventos.some((e) => e.id === m.evento.id)) eventos.push({ id: m.evento.id, nome: m.evento.nome });
      });
      preencherSelect(porId('filtro-evento-material'), eventos, 'Todos os eventos', (e) => e.nome);
      desenharConsulta();
    } catch (erro) {
      mostrarVazio(porId('lista-publicados'), 'Não foi possível carregar os materiais.');
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function desenharConsulta() {
    const eventoId = porId('filtro-evento-material').value;
    const tipo = porId('filtro-tipo-material').value;
    const container = porId('lista-publicados');
    const visiveis = publicados.filter((m) =>
      (!eventoId || String(m.evento.id) === eventoId) && (!tipo || m.tipo === tipo));

    container.textContent = '';
    if (visiveis.length === 0) {
      mostrarVazio(container, publicados.length
        ? 'Nenhum material com esses filtros.'
        : 'Ainda não há materiais publicados.');
      return;
    }

    // Agrupa por evento, mantendo a ordem que veio do servidor.
    const grupos = new Map();
    visiveis.forEach((m) => {
      if (!grupos.has(m.evento.id)) grupos.set(m.evento.id, { nome: m.evento.nome, itens: [] });
      grupos.get(m.evento.id).itens.push(m);
    });
    grupos.forEach((grupo) => {
      const bloco = elemento('section', 'grupo-materiais');
      bloco.appendChild(elemento('h2', null, grupo.nome));
      const grade = elemento('div', 'lista-materiais');
      grupo.itens.forEach((m) => grade.appendChild(montarCartao(m)));
      bloco.appendChild(grade);
      container.appendChild(bloco);
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    const pagina = document.body.dataset.pagina;
    if (pagina === 'gerenciar-materiais') iniciarGestao();
    if (pagina === 'materiais') iniciarConsulta();
  });
})();
