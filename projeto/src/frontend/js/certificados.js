/**
 * certificados.js — certificados: emissão (organizador), "Meus certificados"
 * (participante) e a página pública que mostra e confere um certificado.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * Três telas usam este arquivo:
 *   certificados.html      — organizador: palestrantes/voluntários e emissão;
 *   meus-certificados.html — participante: lista dos seus certificados;
 *   certificado.html       — pública: certificado pronto para imprimir/salvar
 *                            em PDF e conferência pelo código.
 * Todo texto do servidor entra por textContent.
 */
(() => {
  const ROTULO_TIPO = { participante: 'Participante', palestrante: 'Palestrante', voluntario: 'Voluntário(a)' };

  /* --------------------------------------------------------- comuns ------ */

  /** 120 vira "2h"; 90 vira "1h30". */
  function cargaHoraria(minutos) {
    const h = Math.floor(minutos / 60);
    const m = minutos % 60;
    if (h === 0) return `${m} min`;
    return m ? `${h}h${String(m).padStart(2, '0')}` : `${h}h`;
  }

  function urlCertificado(codigo, raiz = '') {
    return `${raiz}certificado.html?codigo=${encodeURIComponent(codigo)}`;
  }

  function dataEmissao(texto) {
    return texto ? formatarData(String(texto).slice(0, 10)) : '';
  }

  function tabela(colunas, linhas, textoVazio) {
    if (linhas.length === 0) return elemento('div', 'vazio', textoVazio);
    const wrap = elemento('div', 'tabela-wrap');
    const t = elemento('table');
    const thead = elemento('thead');
    const cab = elemento('tr');
    colunas.forEach((c) => cab.appendChild(elemento('th', null, c)));
    thead.appendChild(cab);
    t.appendChild(thead);
    const tbody = elemento('tbody');
    linhas.forEach((l) => tbody.appendChild(l));
    t.appendChild(tbody);
    wrap.appendChild(t);
    return wrap;
  }

  /* ------------------------------------------------------ organizador ---- */

  async function iniciarGestao() {
    await Auth.iniciar('organizador');

    porId('filtro-evento').addEventListener('change', carregar);
    porId('emitir-evento').addEventListener('click', (e) => emitir({ evento_id: porId('filtro-evento').value }, e.currentTarget));

    try {
      const eventos = await API.listarEventos({ estado: 'ativo' });
      preencherSelect(porId('filtro-evento'), eventos, 'Selecione um evento…', (ev) =>
        `${ev.nome} (${formatarPeriodo(ev.data_inicio, ev.data_fim)})`);
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function carregar() {
    const eventoId = porId('filtro-evento').value;
    const container = porId('blocos-certificados');
    porId('emitir-evento').disabled = !eventoId;

    if (!eventoId) {
      mostrarVazio(container, 'Escolha um evento.');
      return;
    }

    try {
      const dados = await API.listarCertificados(eventoId);
      container.textContent = '';
      if (dados.sessoes.length === 0) {
        mostrarVazio(container, 'Este evento não tem sessões ativas.');
        return;
      }
      dados.sessoes.forEach((item) => container.appendChild(montarBloco(item)));
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function montarBloco(item) {
    const { sessao } = item;
    const bloco = elemento('section', 'card bloco-sessao');

    const topo = elemento('div', 'bloco-sessao-topo');
    const titulos = elemento('div');
    titulos.appendChild(elemento('h2', null, sessao.titulo));
    titulos.appendChild(elemento('p', 'bloco-sessao-meta',
      `${formatarData(sessao.data)} · ${sessao.hora_inicio} às ${sessao.hora_fim} · ${sessao.local.nome} · ${cargaHoraria(item.duracao_min)}`));
    topo.appendChild(titulos);
    topo.appendChild(elemento('span', `selo-material ${item.terminou ? 'publicado' : 'rascunho'}`,
      item.terminou ? 'Realizada' : 'Ainda não terminou'));
    bloco.appendChild(topo);

    const resumo = elemento('p', 'resumo-certificados',
      `${item.presentes} presente(s) · ${item.colaboradores.length} palestrante(s)/voluntário(s) · ${item.validos} certificado(s) válido(s)`);
    bloco.appendChild(resumo);

    const emitirBotao = elemento('button', 'btn primary', item.validos ? 'Emitir novamente / atualizar' : 'Emitir certificados desta sessão');
    emitirBotao.type = 'button';
    emitirBotao.disabled = !item.terminou;
    emitirBotao.title = item.terminou ? '' : 'Os certificados são emitidos depois do fim da sessão.';
    emitirBotao.addEventListener('click', () => emitir({ sessao_id: sessao.id }, emitirBotao));
    const linhaAcao = elemento('div', 'acoes-form');
    linhaAcao.appendChild(emitirBotao);
    bloco.appendChild(linhaAcao);

    const colunas = elemento('div', 'tabelas-inscricao');
    colunas.appendChild(montarColaboradores(item));
    colunas.appendChild(montarCertificados(item));
    bloco.appendChild(colunas);
    return bloco;
  }

  function montarColaboradores(item) {
    const caixa = elemento('div');
    caixa.appendChild(elemento('h3', null, 'Palestrantes e voluntários'));

    const linhas = item.colaboradores.map((k) => {
      const tr = elemento('tr');
      tr.appendChild(celula(k.nome, 'nome-forte'));
      tr.appendChild(celula(ROTULO_TIPO[k.funcao]));
      tr.appendChild(celula(cargaHoraria(k.carga_horaria_min)));
      tr.appendChild(celula(botaoMini('Remover', (b) => removerColaborador(k, b), true)));
      return tr;
    });
    caixa.appendChild(tabela(['Nome', 'Função', 'Carga', ''], linhas, 'Nenhum palestrante ou voluntário cadastrado.'));
    caixa.appendChild(montarFormColaborador(item));
    return caixa;
  }

  function campo(rotulo, controle) {
    const c = elemento('div', 'campo');
    const label = elemento('label', null, rotulo);
    controle.id = `campo-${Math.random().toString(36).slice(2)}`;
    label.htmlFor = controle.id;
    c.appendChild(label);
    c.appendChild(controle);
    return c;
  }

  function montarFormColaborador(item) {
    const form = elemento('form', 'form-colaborador');
    form.noValidate = true;

    const funcao = elemento('select');
    [['palestrante', 'Palestrante'], ['voluntario', 'Voluntário(a)']].forEach(([valor, texto]) => {
      const o = elemento('option', null, texto);
      o.value = valor;
      funcao.appendChild(o);
    });
    const pessoa = elemento('input');
    pessoa.type = 'text';
    pessoa.maxLength = 120;
    pessoa.placeholder = 'Login (ex.: ana) ou nome completo';
    const carga = elemento('input');
    carga.type = 'text';
    carga.inputMode = 'decimal';
    carga.maxLength = 5;
    carga.placeholder = `${String(Math.round((item.duracao_min / 60) * 100) / 100).replace('.', ',')} (duração da sessão)`;

    const grade = elemento('div', 'grade-colaborador');
    grade.appendChild(campo('Função', funcao));
    grade.appendChild(campo('Pessoa', pessoa));
    grade.appendChild(campo('Carga (horas)', carga));
    form.appendChild(grade);

    const botao = elemento('button', 'btn', 'Adicionar');
    botao.type = 'submit';
    form.appendChild(botao);

    form.addEventListener('submit', async (evento) => {
      evento.preventDefault();
      const texto = pessoa.value.trim();
      if (!texto) {
        mostrarMensagem('Informe o login ou o nome completo da pessoa.', 'erro');
        return;
      }
      // Login não tem espaço; nome completo tem. Assim um campo só atende os dois casos.
      const dados = { sessao_id: item.sessao.id, funcao: funcao.value };
      if (/^[a-z0-9._-]{3,40}$/i.test(texto)) dados.usuario = texto;
      else dados.nome = texto;
      if (carga.value.trim()) dados.carga_horas = carga.value.trim();

      limparMensagens();
      try {
        const r = await comBotaoOcupado(botao, '…', () => API.adicionarColaborador(dados));
        await carregar();
        mostrarMensagem(`${r.nome} adicionado(a) como ${ROTULO_TIPO[r.funcao].toLowerCase()} (${cargaHoraria(r.carga_horaria_min)}). Emita os certificados da sessão para gerar o dele(a).`, 'sucesso');
      } catch (erro) {
        mostrarMensagem(erro.message, 'erro');
      }
    });
    return form;
  }

  function montarCertificados(item) {
    const caixa = elemento('div');
    caixa.appendChild(elemento('h3', null, 'Certificados emitidos'));
    const linhas = item.certificados.map((c) => {
      const tr = elemento('tr', c.valido ? '' : 'invalido');
      tr.appendChild(celula(c.nome, 'nome-forte'));
      tr.appendChild(celula(c.tipo === 'participante'
        ? `Participante${c.modalidade === 'ead' ? ' (EaD)' : ''}`
        : ROTULO_TIPO[c.tipo]));
      tr.appendChild(celula(c.valido ? c.codigo : `${c.codigo} — sem validade`, 'codigo-cert'));
      const abrir = elemento('a', 'btn-mini', 'Abrir');
      abrir.href = urlCertificado(c.codigo);
      abrir.target = '_blank';
      abrir.rel = 'noopener';
      tr.appendChild(celula(c.valido ? abrir : ''));
      return tr;
    });
    caixa.appendChild(tabela(['Nome', 'Tipo', 'Código', ''], linhas,
      item.terminou ? 'Nenhum certificado emitido ainda.' : 'A sessão ainda não terminou.'));
    return caixa;
  }

  async function emitir(dados, botao) {
    limparMensagens();
    try {
      const r = await comBotaoOcupado(botao, 'Emitindo…', () => API.emitirCertificados(dados));
      await carregar();
      const soma = (campo) => r.sessoes.reduce((total, s) => total + s[campo], 0);
      let texto = `Certificados: ${soma('novos')} novo(s), ${soma('atualizados')} atualizado(s), ${soma('validos')} válido(s) no total`;
      if (soma('revogados')) texto += `, ${soma('revogados')} sem validade (presença desfeita ou colaborador removido)`;
      texto += '.';
      if (r.ignoradas) texto += ` ${r.ignoradas} sessão(ões) ainda não terminou(aram).`;
      mostrarMensagem(texto, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function removerColaborador(k, botao) {
    if (!window.confirm(`Remover ${k.nome}? O certificado dele(a) nesta sessão deixa de valer.`)) return;
    limparMensagens();
    try {
      await comBotaoOcupado(botao, '…', () => API.removerColaborador(k.id));
      await carregar();
      mostrarMensagem(`${k.nome} removido(a).`, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  /* -------------------------------------------- meus certificados -------- */

  async function iniciarMeus() {
    await Auth.iniciar('participante');
    const container = porId('lista-certificados');
    try {
      const certificados = await API.meusCertificados();
      container.textContent = '';
      porId('resumo-certificados').textContent = `${certificados.length} certificado(s)`;
      if (certificados.length === 0) {
        mostrarVazio(container, 'Você ainda não tem certificados. Eles aparecem aqui depois que a organização registra a sua presença e emite os certificados da sessão.');
        return;
      }
      certificados.forEach((c) => container.appendChild(cartaoMeu(c)));
    } catch (erro) {
      mostrarVazio(container, 'Não foi possível carregar os certificados.');
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function linhaMeta(rotulo, valor) {
    const p = elemento('p', 'meta');
    p.appendChild(elemento('strong', null, `${rotulo}: `));
    p.appendChild(document.createTextNode(valor));
    return p;
  }

  function cartaoMeu(c) {
    const cartao = elemento('article', 'cartao-inscricao');
    const rotulo = c.tipo === 'participante'
      ? (c.modalidade === 'ead' ? 'Participação EaD' : 'Participação presencial')
      : ROTULO_TIPO[c.tipo];
    cartao.appendChild(elemento('span', 'selo-material publicado', rotulo));
    cartao.appendChild(elemento('h3', null, c.sessao.titulo));
    cartao.appendChild(linhaMeta('Evento', c.evento.nome));
    cartao.appendChild(linhaMeta('Data', `${formatarData(c.sessao.data)} · ${c.sessao.hora_inicio} às ${c.sessao.hora_fim}`));
    cartao.appendChild(linhaMeta('Carga horária', cargaHoraria(c.carga_horaria_min)));
    cartao.appendChild(linhaMeta('Código', c.codigo));
    const acao = elemento('div', 'inscricao-acao');
    const abrir = elemento('a', 'btn primary', 'Abrir certificado');
    abrir.href = urlCertificado(c.codigo);
    acao.appendChild(abrir);
    cartao.appendChild(acao);
    return cartao;
  }

  /* --------------------------------------------- página pública ---------- */

  function iniciarPublico() {
    const form = porId('form-validar');
    const campoCodigo = porId('codigo-certificado');
    porId('imprimir-certificado').addEventListener('click', () => window.print());

    form.addEventListener('submit', (evento) => {
      evento.preventDefault();
      const codigo = campoCodigo.value.trim();
      if (!codigo) {
        mostrarMensagem('Digite o código de verificação.', 'erro');
        return;
      }
      // Atualiza o endereço: o link da página passa a apontar para este certificado.
      window.history.replaceState(null, '', `?codigo=${encodeURIComponent(codigo)}`);
      conferir(codigo);
    });

    const codigo = new URLSearchParams(window.location.search).get('codigo');
    if (codigo) {
      campoCodigo.value = codigo;
      conferir(codigo);
    }
  }

  async function conferir(codigo) {
    limparMensagens();
    const area = porId('area-certificado');
    const situacao = porId('situacao-certificado');
    area.textContent = '';
    situacao.hidden = true;
    porId('imprimir-certificado').hidden = true;

    try {
      const c = await comBotaoOcupado(porId('botao-validar'), 'Conferindo…', () => API.validarCertificado(codigo));
      situacao.hidden = false;
      situacao.className = `situacao-certificado ${c.valido ? 'valido' : 'invalido'}`;
      situacao.textContent = c.valido
        ? `Certificado válido — emitido em ${dataEmissao(c.emitido_em)} para ${c.nome}.`
        : 'Este certificado foi emitido, mas NÃO é mais válido (a presença foi desfeita ou o certificado foi cancelado pela organização).';
      if (c.valido) {
        area.appendChild(montarCertificado(c));
        porId('imprimir-certificado').hidden = false;
        document.title = `Certificado — ${c.nome}`;
      }
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function montarCertificado(c) {
    const folha = elemento('article', 'certificado');
    const borda = elemento('div', 'cert-borda');

    borda.appendChild(elemento('p', 'cert-instituicao', 'Sistema de Gestão de Eventos e Auditórios'));
    borda.appendChild(elemento('h2', 'cert-titulo', 'Certificado'));
    borda.appendChild(elemento('p', 'cert-subtitulo', {
      participante: 'de participação',
      palestrante: 'de palestrante',
      voluntario: 'de trabalho voluntário',
    }[c.tipo]));

    const texto = elemento('p', 'cert-texto');
    const acao = {
      participante: c.modalidade === 'ead'
        ? 'participou a distância, pela transmissão da TV Mackenzie, da sessão'
        : 'participou presencialmente da sessão',
      palestrante: 'atuou como palestrante na sessão',
      voluntario: 'atuou como voluntário(a) na sessão',
    }[c.tipo];
    texto.appendChild(document.createTextNode('Certificamos que '));
    texto.appendChild(elemento('strong', 'cert-nome', c.nome));
    texto.appendChild(document.createTextNode(` ${acao} `));
    texto.appendChild(elemento('strong', null, `“${c.sessao.titulo}”`));
    texto.appendChild(document.createTextNode(', parte do evento '));
    texto.appendChild(elemento('strong', null, `“${c.evento.nome}”`));
    texto.appendChild(document.createTextNode(
      `, realizada em ${formatarData(c.sessao.data)}, das ${c.sessao.hora_inicio} às ${c.sessao.hora_fim}, no ${c.local.nome}, com carga horária de `));
    texto.appendChild(elemento('strong', null, cargaHoraria(c.carga_horaria_min)));
    texto.appendChild(document.createTextNode('.'));
    borda.appendChild(texto);

    const rodape = elemento('div', 'cert-rodape');
    const assinatura = elemento('div', 'cert-assinatura');
    assinatura.appendChild(elemento('span', 'cert-linha'));
    assinatura.appendChild(elemento('span', null, 'Organização do evento'));
    assinatura.appendChild(elemento('small', null, `Emitido em ${dataEmissao(c.emitido_em)}`));
    rodape.appendChild(assinatura);

    const verificacao = elemento('div', 'cert-verificacao');
    verificacao.appendChild(elemento('span', null, 'Código de verificação'));
    verificacao.appendChild(elemento('strong', null, c.codigo));
    const endereco = `${window.location.origin}${window.location.pathname}`;
    verificacao.appendChild(elemento('small', null, `Confira em ${endereco}`));
    rodape.appendChild(verificacao);
    borda.appendChild(rodape);

    folha.appendChild(borda);
    return folha;
  }

  document.addEventListener('DOMContentLoaded', () => {
    const pagina = document.body.dataset.pagina;
    if (pagina === 'certificados') iniciarGestao();
    if (pagina === 'meus-certificados') iniciarMeus();
    if (pagina === 'certificado') iniciarPublico();
  });
})();
