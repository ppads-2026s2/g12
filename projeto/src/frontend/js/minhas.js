/**
 * minhas.js — tela do participante: suas inscrições e posição nas filas.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * Usa os helpers de app.js. Todo texto do servidor entra por textContent.
 */
(() => {
  async function iniciar() {
    await Auth.iniciar('participante');
    porId('mostrar-canceladas').addEventListener('change', () => carregar());
    await carregar();
  }

  async function carregar() {
    const container = porId('lista-inscricoes');
    const incluir = porId('mostrar-canceladas').checked;

    try {
      const inscricoes = await API.minhasInscricoes(incluir);
      desenhar(container, inscricoes);
    } catch (erro) {
      porId('resumo-inscricoes').textContent = '';
      mostrarVazio(container, 'Não foi possível carregar as inscrições.');
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function desenhar(container, inscricoes) {
    const ativas = inscricoes.filter((i) => i.estado !== 'cancelada');
    const confirmadas = ativas.filter((i) => i.estado === 'confirmada').length;
    const fila = ativas.length - confirmadas;
    porId('resumo-inscricoes').textContent = `${confirmadas} confirmada(s) · ${fila} na fila`;

    container.textContent = '';
    if (inscricoes.length === 0) {
      const vazio = elemento('div', 'vazio', 'Você ainda não tem inscrições. ');
      const link = elemento('a', null, 'Ver o catálogo de sessões');
      link.href = 'catalogo.html';
      vazio.appendChild(link);
      container.appendChild(vazio);
      return;
    }

    inscricoes.forEach((inscricao) => container.appendChild(montarCartao(inscricao)));
  }

  function textoSelo(inscricao) {
    if (inscricao.estado === 'confirmada') return 'Confirmada';
    if (inscricao.estado === 'espera') return `Na fila de espera — posição ${inscricao.posicao}`;
    return 'Cancelada';
  }

  function linhaMeta(rotulo, valor) {
    const p = elemento('p', 'meta');
    p.appendChild(elemento('strong', null, `${rotulo}: `));
    p.appendChild(document.createTextNode(valor));
    return p;
  }

  function montarCartao(inscricao) {
    const { sessao, evento, local } = inscricao;
    const cancelada = inscricao.estado === 'cancelada';
    const cartao = elemento('article', `cartao-inscricao${cancelada ? ' cancelada' : ''}`);

    cartao.appendChild(elemento('span', `selo-inscricao ${inscricao.estado}`, textoSelo(inscricao)));
    cartao.appendChild(elemento('h3', null, sessao.titulo));
    cartao.appendChild(linhaMeta('Evento', evento.nome));
    cartao.appendChild(linhaMeta('Espaço', local.nome));
    cartao.appendChild(linhaMeta(
      'Quando',
      `${formatarData(sessao.data)} · ${sessao.hora_inicio.slice(0, 5)} às ${sessao.hora_fim.slice(0, 5)}`
    ));

    // Sprint 4: presença registrada ou código para o check-in na entrada.
    const presenca = inscricao.presenca;
    if (presenca && presenca.estado === 'presente') {
      cartao.appendChild(elemento('p', 'presenca-ok',
        presenca.origem === 'ead' ? 'Presença EaD registrada.' : 'Presença registrada.'));
    } else if (presenca && presenca.estado === 'pendente') {
      cartao.appendChild(elemento('p', 'aviso-inscricao', 'Presença EaD aguardando validação da organização.'));
    } else if (inscricao.codigo_checkin && !cancelada) {
      const caixa = elemento('div', 'checkin-participante');
      caixa.appendChild(elemento('span', null, 'Código de check-in — mostre na entrada'));
      caixa.appendChild(elemento('strong', 'codigo-checkin', inscricao.codigo_checkin));
      cartao.appendChild(caixa);
    }

    if (sessao.estado === 'cancelada') {
      cartao.appendChild(elemento('p', 'aviso-inscricao', 'Esta sessão foi cancelada pela organização.'));
    } else if (sessao.ja_comecou && !(presenca && presenca.estado === 'presente')) {
      cartao.appendChild(elemento('p', 'aviso-inscricao', 'Esta sessão já começou.'));
    }

    if (inscricao.pode_cancelar && !cancelada) {
      const acao = elemento('div', 'inscricao-acao');
      const botao = elemento('button', 'btn perigo', 'Cancelar inscrição');
      botao.type = 'button';
      botao.addEventListener('click', () => cancelar(inscricao, botao));
      acao.appendChild(botao);
      cartao.appendChild(acao);
    }

    return cartao;
  }

  async function cancelar(inscricao, botao) {
    const titulo = inscricao.sessao.titulo;
    if (!window.confirm(`Cancelar a inscrição em "${titulo}"?`)) return;

    limparMensagens();
    try {
      await comBotaoOcupado(botao, 'Cancelando…', () => API.cancelarInscricao(inscricao.sessao.id));
      await carregar();
      mostrarMensagem(
        inscricao.estado === 'confirmada'
          ? `Inscrição em "${titulo}" cancelada. A vaga foi liberada para a fila de espera.`
          : `Inscrição em "${titulo}" cancelada. Você saiu da fila de espera.`,
        'sucesso'
      );
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.pagina === 'minhas') iniciar();
  });
})();
