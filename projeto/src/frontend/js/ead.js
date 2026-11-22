/**
 * ead.js — tela do participante: presença EaD pelas transmissões da TV Mackenzie.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * Usa os helpers de app.js. Todo texto do servidor entra por textContent.
 * A API nunca devolve o código da transmissão para o participante: ele só
 * aparece na própria transmissão.
 */
(() => {
  const SITUACAO_MINHA = {
    pendente: ['Enviado — aguardando validação', 'pendente'],
    presente: ['Presença registrada', 'presente'],
    recusada: ['Recusado pela organização', 'recusada'],
  };

  async function iniciar() {
    await Auth.iniciar('participante');
    await carregar();
  }

  async function carregar() {
    const container = porId('lista-transmissoes');
    try {
      const transmissoes = await API.minhasTransmissoes();
      container.textContent = '';
      if (transmissoes.length === 0) {
        mostrarVazio(container, 'Nenhuma sessão com transmissão EaD aberta no momento.');
        return;
      }
      transmissoes.forEach((t) => container.appendChild(montarCartao(t)));
    } catch (erro) {
      mostrarVazio(container, 'Não foi possível carregar as transmissões.');
      mostrarMensagem(erro.message, 'erro');
    }
  }

  function linhaMeta(rotulo, valor) {
    const p = elemento('p', 'meta');
    p.appendChild(elemento('strong', null, `${rotulo}: `));
    p.appendChild(document.createTextNode(valor));
    return p;
  }

  function dataHora(texto) {
    const [data, hora] = texto.split(' ');
    return `${formatarData(data)} ${hora}`;
  }

  function montarCartao(t) {
    const { sessao } = t;
    const cartao = elemento('article', 'cartao-inscricao');

    const minha = t.minha_presenca;
    if (minha && minha.origem !== 'ead' && minha.estado === 'presente') {
      cartao.appendChild(elemento('span', 'selo-presenca presente', 'Presença presencial registrada'));
    } else if (minha) {
      const [texto, classe] = SITUACAO_MINHA[minha.estado] || ['', ''];
      cartao.appendChild(elemento('span', `selo-presenca ${classe}`, texto));
    } else {
      const rotulo = { aberta: 'Código aceito agora', em_breve: 'Em breve', encerrada: 'Prazo encerrado' }[t.situacao];
      cartao.appendChild(elemento('span', `selo-presenca ${t.situacao === 'aberta' ? 'aberta' : 'ausente'}`, rotulo));
    }

    cartao.appendChild(elemento('h3', null, sessao.titulo));
    cartao.appendChild(linhaMeta('Evento', t.evento.nome));
    cartao.appendChild(linhaMeta('Quando', `${formatarData(sessao.data)} · ${sessao.hora_inicio} às ${sessao.hora_fim}`));
    cartao.appendChild(linhaMeta('Código aceito', `de ${dataHora(t.abre_em)} até ${dataHora(t.fecha_em)}`));

    const assistir = elemento('a', 'link-transmissao', 'Assistir na TV Mackenzie (YouTube) ↗');
    assistir.href = t.link;
    assistir.target = '_blank';
    assistir.rel = 'noopener noreferrer';
    cartao.appendChild(assistir);

    if (!minha && t.situacao === 'aberta') {
      cartao.appendChild(montarFormulario(t));
    }
    return cartao;
  }

  function montarFormulario(t) {
    const form = elemento('form', 'form-ead');
    form.noValidate = true;

    const campo = elemento('input', 'codigo-input');
    campo.type = 'text';
    campo.maxLength = 9;
    campo.placeholder = 'Código da transmissão';
    campo.autocomplete = 'off';
    campo.setAttribute('aria-label', `Código da transmissão de ${t.sessao.titulo}`);

    const botao = elemento('button', 'btn primary', 'Enviar código');
    botao.type = 'submit';

    form.appendChild(campo);
    form.appendChild(botao);
    form.addEventListener('submit', async (evento) => {
      evento.preventDefault();
      if (!campo.value.trim()) {
        mostrarMensagem('Digite o código mostrado na transmissão.', 'erro');
        campo.focus();
        return;
      }
      limparMensagens();
      try {
        await comBotaoOcupado(botao, 'Enviando…', () => API.registrarEad(t.sessao.id, campo.value.trim()));
        await carregar();
        mostrarMensagem(`Código aceito para "${t.sessao.titulo}". Agora é só aguardar a validação da organização.`, 'sucesso');
      } catch (erro) {
        mostrarMensagem(erro.message, 'erro');
      }
    });
    return form;
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.pagina === 'ead') iniciar();
  });
})();
