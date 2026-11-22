/**
 * relatorios.js — relatórios de inscrições, presenças e participação.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * Três níveis na mesma tela: todos os eventos -> sessões de um evento -> lista
 * nominal de uma sessão. Os números vêm prontos da API; aqui só se desenha e
 * se exporta. Todo texto do servidor entra por textContent.
 */
(() => {
  let geral = null;
  let evento = null;
  let sessao = null;

  const ROTULO_ORIGEM = { inscrito: 'Inscrito', avulso: 'Não inscrito', ead: 'EaD' };
  const ROTULO_PRESENCA = { presente: 'Presente', pendente: 'EaD pendente', recusada: 'EaD recusado' };

  /* --------------------------------------------------------- comuns ------ */

  function taxa(valor) {
    return valor === null || valor === undefined ? '—' : `${String(valor).replace('.', ',')}%`;
  }

  function horaDe(texto) {
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(texto || '');
    return m ? `${m[3]}/${m[2]} ${m[4]}:${m[5]}` : '';
  }

  function cargaHoraria(minutos) {
    const h = Math.floor(minutos / 60);
    const m = minutos % 60;
    return m ? `${h}h${String(m).padStart(2, '0')}` : `${h}h`;
  }

  function numero(rotulo, valor, destaque) {
    const caixa = elemento('div', `numero-presenca${destaque ? ' destaque' : ''}`);
    caixa.appendChild(elemento('strong', null, String(valor)));
    caixa.appendChild(elemento('span', null, rotulo));
    return caixa;
  }

  function desenharNumeros(area, t) {
    area.textContent = '';
    area.appendChild(numero('taxa de presença', taxa(t.taxa_presenca), true));
    area.appendChild(numero('inscrições confirmadas', t.confirmadas));
    area.appendChild(numero('na fila de espera', t.espera));
    area.appendChild(numero('inscritos presentes', t.inscritos_presentes));
    area.appendChild(numero('não inscritos', t.avulsos));
    area.appendChild(numero('EaD validados', t.ead_validados));
    area.appendChild(numero('certificados válidos', t.certificados));
  }

  /** Tabela a partir de colunas [rótulo, função que devolve texto ou nó]. */
  function tabela(colunas, itens, textoVazio, aoClicar) {
    if (itens.length === 0) return elemento('div', 'vazio', textoVazio);
    const wrap = elemento('div', 'tabela-wrap');
    const t = elemento('table', 'tabela-relatorio');
    const thead = elemento('thead');
    const cab = elemento('tr');
    colunas.forEach(([rotulo]) => cab.appendChild(elemento('th', null, rotulo)));
    thead.appendChild(cab);
    t.appendChild(thead);
    const tbody = elemento('tbody');
    itens.forEach((item) => {
      const tr = elemento('tr', item.estado && item.estado !== 'ativa' && item.estado !== 'ativo' ? 'cancelada' : '');
      colunas.forEach(([, valor, classe]) => {
        const v = valor(item);
        tr.appendChild(celula(typeof v === 'number' ? String(v) : v, classe));
      });
      if (aoClicar) {
        tr.classList.add('clicavel');
        tr.tabIndex = 0;
        tr.addEventListener('click', () => aoClicar(item));
        tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') aoClicar(item); });
      }
      tbody.appendChild(tr);
    });
    t.appendChild(tbody);
    wrap.appendChild(t);
    return wrap;
  }

  /**
   * Gera e baixa um CSV que abre direto no Excel em português: separador ";",
   * BOM UTF-8 para os acentos. Célula que começa com = + - @ ganha um apóstrofo
   * na frente, para o Excel não executá-la como fórmula (injeção de CSV).
   */
  function baixarCsv(nomeArquivo, cabecalho, linhas) {
    const escapar = (valor) => {
      let texto = valor === null || valor === undefined ? '' : String(valor);
      if (/^[=+\-@\t\r]/.test(texto)) texto = `'${texto}`;
      return `"${texto.replace(/"/g, '""')}"`;
    };
    const conteudo = [cabecalho, ...linhas].map((l) => l.map(escapar).join(';')).join('\r\n');
    const blob = new Blob([`﻿${conteudo}`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = elemento('a');
    a.href = url;
    a.download = nomeArquivo;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  function nomeArquivo(base) {
    const limpo = base.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase();
    return `relatorio-${limpo || 'g12'}.csv`;
  }

  /* --------------------------------------------- nível 1: geral ---------- */

  async function iniciar() {
    await Auth.iniciar('organizador');
    porId('imprimir').addEventListener('click', () => window.print());
    porId('csv-geral').addEventListener('click', exportarGeral);
    porId('csv-evento').addEventListener('click', exportarEvento);
    porId('csv-sessao').addEventListener('click', exportarSessao);

    try {
      geral = await API.relatorioGeral();
      desenharNumeros(porId('numeros-geral'), geral.totais);
      const area = porId('tabela-geral');
      area.textContent = '';
      area.appendChild(elemento('p', 'dica-relatorio nao-imprimir', 'Clique num evento para ver as sessões.'));
      area.appendChild(tabela([
        ['Evento', (i) => i.evento.nome, 'nome-forte'],
        ['Período', (i) => formatarPeriodo(i.evento.data_inicio, i.evento.data_fim)],
        ['Estado', (i) => i.evento.estado],
        ['Sessões', (i) => `${i.totais.sessoes_realizadas}/${i.totais.sessoes}`, 'num'],
        ['Confirmadas', (i) => i.totais.confirmadas, 'num'],
        ['Fila', (i) => i.totais.espera, 'num'],
        ['Presentes', (i) => i.totais.total_presentes, 'num'],
        ['Taxa', (i) => taxa(i.totais.taxa_presenca), 'num'],
        ['Certificados', (i) => i.totais.certificados, 'num'],
      ], geral.eventos.map((i) => ({ ...i, estado: i.evento.estado })), 'Nenhum evento cadastrado.', (i) => abrirEvento(i.evento.id)));
    } catch (erro) {
      mostrarVazio(porId('tabela-geral'), 'Não foi possível carregar o relatório.');
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function exportarGeral() {
    if (!geral) return;
    baixarCsv('relatorio-eventos.csv',
      ['Evento', 'Início', 'Fim', 'Estado', 'Sessões', 'Sessões realizadas', 'Vagas', 'Inscrições confirmadas',
        'Fila de espera', 'Inscritos presentes', 'Ausentes', 'Não inscritos', 'EaD validados', 'EaD pendentes',
        'Total de presentes', 'Taxa de presença (%)', 'Certificados válidos'],
      geral.eventos.map(({ evento: e, totais: t }) => [
        e.nome, formatarData(e.data_inicio), formatarData(e.data_fim), e.estado, t.sessoes, t.sessoes_realizadas,
        t.vagas, t.confirmadas, t.espera, t.inscritos_presentes, t.ausentes, t.avulsos, t.ead_validados,
        t.ead_pendentes, t.total_presentes, t.taxa_presenca === null ? '' : String(t.taxa_presenca).replace('.', ','),
        t.certificados,
      ]));
  }

  /* --------------------------------------------- nível 2: evento --------- */

  async function abrirEvento(eventoId) {
    limparMensagens();
    try {
      evento = await API.relatorioEvento(eventoId);
      porId('secao-sessao').hidden = true;
      porId('titulo-evento').textContent =
        `${evento.evento.nome} · ${formatarPeriodo(evento.evento.data_inicio, evento.evento.data_fim)}`;
      desenharNumeros(porId('numeros-evento'), evento.totais);

      const area = porId('tabela-evento');
      area.textContent = '';
      area.appendChild(elemento('p', 'dica-relatorio nao-imprimir', 'Clique numa sessão para ver a lista nominal.'));
      area.appendChild(tabela([
        ['Sessão', (s) => s.titulo, 'nome-forte'],
        ['Data', (s) => `${formatarData(s.data)} ${s.hora_inicio}`],
        ['Espaço', (s) => s.local],
        ['Vagas', (s) => s.vagas, 'num'],
        ['Confirm.', (s) => s.confirmadas, 'num'],
        ['Fila', (s) => s.espera, 'num'],
        ['Presentes insc.', (s) => s.inscritos_presentes, 'num'],
        ['Ausentes', (s) => (s.ausentes === null ? '—' : s.ausentes), 'num'],
        ['Não insc.', (s) => s.avulsos, 'num'],
        ['EaD', (s) => (s.ead_pendentes ? `${s.ead_validados} (+${s.ead_pendentes} pend.)` : s.ead_validados), 'num'],
        ['Total', (s) => s.total_presentes, 'num'],
        ['Taxa', (s) => (s.estado === 'ativa' ? taxa(s.taxa_presenca) : 'cancelada'), 'num'],
        ['Certif.', (s) => s.certificados, 'num'],
      ], evento.sessoes, 'Este evento não tem sessões.', (s) => abrirSessao(s.id)));

      porId('secao-evento').hidden = false;
      porId('secao-evento').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function exportarEvento() {
    if (!evento) return;
    baixarCsv(nomeArquivo(evento.evento.nome),
      ['Sessão', 'Data', 'Início', 'Fim', 'Espaço', 'Estado', 'Vagas', 'Inscrições confirmadas', 'Fila de espera',
        'Inscrições canceladas', 'Inscritos presentes', 'Ausentes', 'Não inscritos', 'EaD validados', 'EaD pendentes',
        'Total de presentes', 'Taxa de presença (%)', 'Certificados válidos'],
      evento.sessoes.map((s) => [
        s.titulo, formatarData(s.data), s.hora_inicio, s.hora_fim, s.local, s.estado, s.vagas, s.confirmadas, s.espera,
        s.canceladas, s.inscritos_presentes, s.ausentes === null ? '' : s.ausentes, s.avulsos, s.ead_validados,
        s.ead_pendentes, s.total_presentes, s.taxa_presenca === null ? '' : String(s.taxa_presenca).replace('.', ','),
        s.certificados,
      ]));
  }

  /* --------------------------------------------- nível 3: sessão --------- */

  function situacaoInscrito(i) {
    if (i.inscricao === 'espera') return 'Fila de espera';
    if (i.presenca === 'presente') return i.origem === 'ead' ? 'Presente (EaD)' : 'Presente';
    if (i.presenca === 'pendente') return 'EaD pendente';
    return 'Ausente';
  }

  async function abrirSessao(sessaoId) {
    limparMensagens();
    try {
      sessao = await API.relatorioSessao(sessaoId);
      const s = sessao.sessao;
      porId('titulo-sessao').textContent = `Lista nominal — ${s.titulo}`;
      porId('meta-sessao').textContent =
        `${s.evento.nome} · ${formatarData(s.data)} · ${s.hora_inicio} às ${s.hora_fim} · ${s.local.nome} · ${s.vagas} vagas`;

      const area = porId('tabelas-sessao');
      area.textContent = '';

      area.appendChild(elemento('h3', null, `Inscritos (${sessao.inscritos.length})`));
      area.appendChild(tabela([
        ['Nome', (i) => i.nome, 'nome-forte'],
        ['Usuário', (i) => i.usuario],
        ['Situação', situacaoInscrito],
        ['Registro', (i) => horaDe(i.registrado_em)],
        ['Certificado', (i) => i.certificado || '—', 'codigo-cert'],
      ], sessao.inscritos, 'Nenhum inscrito.'));

      area.appendChild(elemento('h3', null, `Não inscritos e EaD (${sessao.outros.length})`));
      area.appendChild(tabela([
        ['Nome', (o) => o.nome, 'nome-forte'],
        ['Conta ou RA/e-mail', (o) => o.usuario || o.documento || ''],
        ['Origem', (o) => ROTULO_ORIGEM[o.origem]],
        ['Situação', (o) => ROTULO_PRESENCA[o.presenca] || o.presenca],
        ['Registro', (o) => horaDe(o.registrado_em)],
        ['Certificado', (o) => o.certificado || '—', 'codigo-cert'],
      ], sessao.outros, 'Ninguém além dos inscritos.'));

      area.appendChild(elemento('h3', null, `Palestrantes e voluntários (${sessao.colaboradores.length})`));
      area.appendChild(tabela([
        ['Nome', (k) => k.nome, 'nome-forte'],
        ['Função', (k) => (k.funcao === 'palestrante' ? 'Palestrante' : 'Voluntário(a)')],
        ['Carga', (k) => cargaHoraria(k.carga_horaria_min)],
        ['Certificado', (k) => k.certificado || '—', 'codigo-cert'],
      ], sessao.colaboradores, 'Nenhum palestrante ou voluntário cadastrado.'));

      porId('secao-sessao').hidden = false;
      porId('secao-sessao').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function exportarSessao() {
    if (!sessao) return;
    const linhas = [
      ...sessao.inscritos.map((i) => [i.nome, i.usuario, '', 'Inscrito', situacaoInscrito(i), horaDe(i.registrado_em), i.certificado || '']),
      ...sessao.outros.map((o) => [o.nome, o.usuario || '', o.documento || '', ROTULO_ORIGEM[o.origem],
        ROTULO_PRESENCA[o.presenca] || o.presenca, horaDe(o.registrado_em), o.certificado || '']),
      ...sessao.colaboradores.map((k) => [k.nome, k.usuario || '', '', k.funcao === 'palestrante' ? 'Palestrante' : 'Voluntário(a)',
        cargaHoraria(k.carga_horaria_min), '', k.certificado || '']),
    ];
    baixarCsv(nomeArquivo(`${sessao.sessao.titulo}-${sessao.sessao.data}`),
      ['Nome', 'Usuário', 'RA/e-mail', 'Vínculo', 'Situação', 'Registro', 'Certificado'], linhas);
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.pagina === 'relatorios') iniciar();
  });
})();
