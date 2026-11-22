/**
 * presenca.js — tela do organizador: presença dos inscritos, não inscritos e EaD.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * Usa os helpers de app.js. Todo texto do servidor entra por textContent.
 * As regras (inscrição confirmada, presença única, lugar no espaço, prazo do
 * código EaD) são conferidas pela API; a tela só mostra o resultado.
 */
(() => {
  let sessaoAtual = null; // última resposta de listarPresencas

  const ROTULO_ORIGEM = { inscrito: 'inscrito', avulso: 'não inscrito', ead: 'EaD' };

  async function iniciar() {
    await Auth.iniciar('organizador');

    porId('filtro-evento').addEventListener('change', carregarSessoes);
    porId('filtro-sessao').addEventListener('change', () => carregar());
    porId('atualizar-presenca').addEventListener('click', (e) =>
      comBotaoOcupado(e.currentTarget, 'Atualizando…', () => carregar())
    );
    porId('form-checkin').addEventListener('submit', checkin);
    porId('form-avulso').addEventListener('submit', registrarAvulso);
    document.querySelectorAll('input[name="avulso-tipo"]').forEach((radio) =>
      radio.addEventListener('change', alternarTipoAvulso)
    );
    porId('form-transmissao').addEventListener('submit', salvarTransmissao);
    porId('botao-desativar-transmissao').addEventListener('click', desativarTransmissao);
    porId('botao-novo-codigo').addEventListener('click', novoCodigo);
    porId('botao-aprovar-todos').addEventListener('click', aprovarTodos);

    try {
      const eventos = await API.listarEventos({ estado: 'ativo' });
      preencherSelect(porId('filtro-evento'), eventos, 'Selecione um evento…', (ev) =>
        `${ev.nome} (${formatarPeriodo(ev.data_inicio, ev.data_fim)})`
      );
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function carregarSessoes() {
    const eventoId = porId('filtro-evento').value;
    const seletor = porId('filtro-sessao');
    sessaoAtual = null;
    mostrarPainel(false);

    if (!eventoId) {
      preencherSelect(seletor, [], 'Escolha o evento primeiro', () => '');
      seletor.disabled = true;
      return;
    }

    try {
      const sessoes = await API.listarSessoes({ evento_id: eventoId, estado: 'ativa' });
      preencherSelect(seletor, sessoes, sessoes.length ? 'Selecione a sessão…' : 'Evento sem sessões ativas', (s) =>
        `${s.titulo} — ${formatarData(s.data)} ${s.hora_inicio.slice(0, 5)}`
      );
      seletor.disabled = sessoes.length === 0;
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function mostrarPainel(visivel) {
    porId('painel-presenca').hidden = !visivel;
    porId('sem-sessao').hidden = visivel;
  }

  /** Recarrega a sessão escolhida. Devolve false se nenhuma está escolhida. */
  async function carregar() {
    const sessaoId = porId('filtro-sessao').value;
    if (!sessaoId) {
      sessaoAtual = null;
      mostrarPainel(false);
      return false;
    }

    try {
      sessaoAtual = await API.listarPresencas(sessaoId);
      desenhar();
      mostrarPainel(true);
      return true;
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
      return false;
    }
  }

  /* ------------------------------------------------------------ desenho --- */

  function desenhar() {
    const { sessao, resumo, pode_registrar: podeRegistrar, aberta } = sessaoAtual;

    porId('titulo-sessao').textContent = sessao.titulo;
    porId('meta-sessao').textContent =
      `${sessao.evento.nome} · ${formatarData(sessao.data)} · ${sessao.hora_inicio} às ${sessao.hora_fim} · ${sessao.local.nome}`;
    const estado = porId('estado-sessao');
    estado.textContent = '';
    estado.appendChild(badgeEstado(sessao.estado));

    desenharResumo(resumo);

    const aviso = porId('aviso-presenca');
    if (!aberta) {
      aviso.textContent = 'Sessão ou evento cancelado: não registra presença.';
    } else if (!podeRegistrar) {
      aviso.textContent = `A presença presencial abre no dia da sessão (${formatarData(sessao.data)}). A transmissão EaD já pode ser configurada.`;
    }
    aviso.hidden = aberta && podeRegistrar;

    ['botao-checkin', 'botao-avulso'].forEach((id) => { porId(id).disabled = !podeRegistrar; });

    desenharInscritos(podeRegistrar);
    desenharAvulsos(aberta);
    desenharTransmissao(aberta);
    desenharEad(aberta);
  }

  function numero(rotulo, valor, destaque) {
    const caixa = elemento('div', `numero-presenca${destaque ? ' destaque' : ''}`);
    caixa.appendChild(elemento('strong', null, String(valor)));
    caixa.appendChild(elemento('span', null, rotulo));
    return caixa;
  }

  function desenharResumo(r) {
    const area = porId('resumo-presenca');
    area.textContent = '';
    area.appendChild(numero('presentes no total', r.total_presentes, true));
    area.appendChild(numero(`inscritos presentes (de ${r.confirmados})`, r.presentes_inscritos));
    area.appendChild(numero('inscritos ausentes', r.ausentes));
    area.appendChild(numero('não inscritos', r.avulsos));
    area.appendChild(numero('EaD validados', r.ead_validados));
    area.appendChild(numero('EaD pendentes', r.ead_pendentes));
    area.appendChild(numero(`no espaço (capacidade ${r.capacidade_local})`, r.no_local));
  }

  /** "2026-10-15 14:05:33" vira "14:05" se for hoje, ou "15/10 14:05". */
  function horaRegistro(texto) {
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(texto || '');
    if (!m) return '';
    const hoje = new Date();
    const ehHoje = Number(m[1]) === hoje.getFullYear() && Number(m[2]) === hoje.getMonth() + 1 && Number(m[3]) === hoje.getDate();
    return ehHoje ? `${m[4]}:${m[5]}` : `${m[3]}/${m[2]} ${m[4]}:${m[5]}`;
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

  function selo(texto, classe) {
    return elemento('span', `selo-presenca ${classe}`, texto);
  }

  function desenharInscritos(podeRegistrar) {
    const linhas = sessaoAtual.inscritos.map((item) => {
      const tr = elemento('tr');
      const p = item.presenca;
      tr.appendChild(celula(item.usuario.nome, 'nome-forte'));
      tr.appendChild(celula(item.usuario.usuario));

      if (p && p.estado === 'presente') {
        tr.appendChild(celula(selo(`Presente · ${horaRegistro(p.registrado_em)}${p.origem === 'inscrito' ? '' : ` (${ROTULO_ORIGEM[p.origem]})`}`, 'presente')));
        tr.appendChild(celula(podeRegistrar
          ? botaoMini('Desfazer', (b) => remover(p.id, item.usuario.nome, b), true)
          : ''));
      } else if (p && p.estado === 'pendente') {
        tr.appendChild(celula(selo('EaD aguardando validação', 'pendente')));
        tr.appendChild(celula(''));
      } else {
        tr.appendChild(celula(selo('Ausente', 'ausente')));
        tr.appendChild(celula(podeRegistrar
          ? botaoMini('Marcar presença', (b) => marcar(item, b))
          : ''));
      }
      return tr;
    });

    const area = porId('lista-inscritos');
    area.textContent = '';
    area.appendChild(tabela(['Nome', 'Usuário', 'Situação', ''], linhas, 'Nenhum inscrito confirmado nesta sessão.'));
  }

  function desenharAvulsos(aberta) {
    const linhas = sessaoAtual.avulsos
      .filter((a) => a.estado === 'presente')
      .map((a) => {
        const tr = elemento('tr');
        tr.appendChild(celula(a.nome, 'nome-forte'));
        tr.appendChild(celula(a.usuario ? `conta: ${a.usuario}` : a.documento || ''));
        tr.appendChild(celula(horaRegistro(a.registrado_em)));
        tr.appendChild(celula(aberta ? botaoMini('Desfazer', (b) => remover(a.id, a.nome, b), true) : ''));
        return tr;
      });

    const area = porId('lista-avulsos');
    area.textContent = '';
    area.appendChild(tabela(['Nome', 'Conta ou RA/e-mail', 'Entrada', ''], linhas, 'Ninguém entrou sem inscrição.'));
  }

  function desenharTransmissao(aberta) {
    const t = sessaoAtual.transmissao;
    porId('transmissao-link').value = t ? t.link : '';
    porId('transmissao-prazo').value = t ? t.prazo_horas : 24;
    porId('botao-transmissao').disabled = !aberta;
    porId('botao-desativar-transmissao').hidden = !t;

    const painel = porId('painel-codigo-ead');
    painel.hidden = !t;
    if (!t) return;

    porId('codigo-ead').textContent = t.codigo;
    const [dAbre, hAbre] = t.abre_em.split(' ');
    const [dFecha, hFecha] = t.fecha_em.split(' ');
    porId('janela-ead').textContent =
      `Aceito de ${formatarData(dAbre)} ${hAbre} até ${formatarData(dFecha)} ${hFecha}.`;
    porId('link-transmissao').href = t.link;
  }

  function desenharEad(aberta) {
    const envios = sessaoAtual.ead;
    const pendentes = envios.filter((e) => e.estado === 'pendente').length;
    porId('botao-aprovar-todos').hidden = !aberta || pendentes === 0;

    const textoEstado = { pendente: 'Pendente', presente: 'Aprovado', recusada: 'Recusado' };
    const classeEstado = { pendente: 'pendente', presente: 'presente', recusada: 'recusada' };

    const linhas = envios.map((e) => {
      const tr = elemento('tr');
      tr.appendChild(celula(e.nome, 'nome-forte'));
      tr.appendChild(celula(e.usuario || ''));
      tr.appendChild(celula(horaRegistro(e.registrado_em)));
      tr.appendChild(celula(selo(textoEstado[e.estado], classeEstado[e.estado])));

      const acoes = [];
      if (aberta && e.estado !== 'presente') {
        acoes.push(botaoMini('Aprovar', (b) => validar(e, true, b)));
      }
      if (aberta && e.estado !== 'recusada') {
        acoes.push(botaoMini('Recusar', (b) => validar(e, false, b), true));
      }
      tr.appendChild(celula(acoes, 'acoes'));
      return tr;
    });

    const area = porId('lista-ead');
    area.textContent = '';
    area.appendChild(tabela(['Nome', 'Usuário', 'Enviado', 'Situação', ''], linhas, 'Nenhum aluno EaD enviou o código ainda.'));
  }

  /* ------------------------------------------------------------- ações ---- */

  /** Executa a ação, recarrega a sessão e mostra o resultado. */
  async function executar(botao, rotulo, acao, mensagemSucesso) {
    limparMensagens();
    try {
      const resposta = await comBotaoOcupado(botao, rotulo, acao);
      await carregar();
      mostrarMensagem(typeof mensagemSucesso === 'function' ? mensagemSucesso(resposta) : mensagemSucesso, 'sucesso');
      return true;
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
      return false;
    }
  }

  function marcar(item, botao) {
    executar(botao, '…',
      () => API.registrarPresenca(sessaoAtual.sessao.id, item.usuario.id),
      `Presença de ${item.usuario.nome} registrada.`);
  }

  function remover(presencaId, nome, botao) {
    if (!window.confirm(`Desfazer a presença de "${nome}"?`)) return;
    executar(botao, '…', () => API.removerPresenca(presencaId), `Presença de ${nome} desfeita.`);
  }

  async function checkin(evento) {
    evento.preventDefault();
    const campo = porId('checkin-codigo');
    if (!campo.value.trim()) {
      mostrarMensagem('Digite o código de check-in.', 'erro');
      campo.focus();
      return;
    }
    const ok = await executar(porId('botao-checkin'), 'Registrando…',
      () => API.checkinCodigo(sessaoAtual.sessao.id, campo.value.trim()),
      (r) => `Check-in aceito: ${r.nome}.`);
    if (ok) campo.value = '';
    campo.focus();
  }

  function alternarTipoAvulso() {
    const semConta = document.querySelector('input[name="avulso-tipo"]:checked').value === 'sem-conta';
    porId('avulso-com-conta').hidden = semConta;
    porId('avulso-sem-conta').hidden = !semConta;
  }

  async function registrarAvulso(evento) {
    evento.preventDefault();
    const semConta = document.querySelector('input[name="avulso-tipo"]:checked').value === 'sem-conta';
    const dados = { sessao_id: sessaoAtual.sessao.id };

    if (semConta) {
      dados.nome = porId('avulso-nome').value.trim();
      dados.documento = porId('avulso-documento').value.trim();
      if (dados.nome.length < 3 || dados.documento.length < 3) {
        mostrarMensagem('Informe o nome completo e o RA ou e-mail.', 'erro');
        return;
      }
    } else {
      dados.usuario = porId('avulso-usuario').value.trim();
      if (!dados.usuario) {
        mostrarMensagem('Informe o usuário (login) da pessoa.', 'erro');
        return;
      }
    }

    const ok = await executar(porId('botao-avulso'), 'Registrando…',
      () => API.registrarAvulso(dados),
      (r) => r.observacao || `Entrada de ${r.nome} registrada (não inscrito).`);
    if (ok) {
      ['avulso-usuario', 'avulso-nome', 'avulso-documento'].forEach((id) => { porId(id).value = ''; });
    }
  }

  function salvarTransmissao(evento) {
    evento.preventDefault();
    const link = porId('transmissao-link').value.trim();
    if (!link) {
      mostrarMensagem('Informe o link da transmissão (ou use "Desativar").', 'erro');
      return;
    }
    executar(porId('botao-transmissao'), 'Salvando…',
      () => API.configurarTransmissao({
        sessao_id: sessaoAtual.sessao.id,
        link,
        prazo_horas: porId('transmissao-prazo').value,
      }),
      'Transmissão salva. Mostre o código durante a live.');
  }

  function desativarTransmissao(evento) {
    if (!window.confirm('Desativar a transmissão? O código deixa de ser aceito.')) return;
    executar(evento.currentTarget, '…',
      () => API.configurarTransmissao({ sessao_id: sessaoAtual.sessao.id, link: '' }),
      'Transmissão desativada.');
  }

  function novoCodigo(evento) {
    if (!window.confirm('Gerar um novo código? O código atual deixa de valer.')) return;
    const t = sessaoAtual.transmissao;
    executar(evento.currentTarget, 'Gerando…',
      () => API.configurarTransmissao({
        sessao_id: sessaoAtual.sessao.id,
        link: t.link,
        prazo_horas: t.prazo_horas,
        novo_codigo: true,
      }),
      'Novo código gerado.');
  }

  function validar(envio, aprovar, botao) {
    executar(botao, '…',
      () => API.validarEad({ presenca_id: envio.id, aprovar }),
      aprovar ? `Presença EaD de ${envio.nome} aprovada.` : `Presença EaD de ${envio.nome} recusada.`);
  }

  function aprovarTodos(evento) {
    executar(evento.currentTarget, 'Aprovando…',
      () => API.validarEad({ sessao_id: sessaoAtual.sessao.id }),
      (r) => `${r.aprovadas} presença(s) EaD aprovada(s).`);
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.pagina === 'presenca') iniciar();
  });
})();
