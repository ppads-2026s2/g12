/**
 * auth.js — sessão do usuário nas telas: guarda de acesso e menu por papel.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * A guarda daqui só decide o que MOSTRAR. Quem de fato barra o acesso é a API,
 * que confere o papel em toda ação protegida.
 *
 * Uso, no início de cada tela (antes de carregar dados):
 *     const usuario = await Auth.iniciar('organizador');   // ou 'participante'
 *     // sem argumento: qualquer usuário logado
 * Redireciona para o login se não houver sessão, e para a tela inicial do
 * próprio papel se o papel não for o exigido.
 *
 * Depende de api.js (carregue-o antes).
 */
const Auth = (() => {
  const TELA_INICIAL = {
    admin: `${RAIZ_FRONTEND}pages/usuarios.html`,
    organizador: `${RAIZ_FRONTEND}index.html`,
    participante: `${RAIZ_FRONTEND}pages/catalogo.html`,
  };

  const MENU = {
    admin: [
      ['Usuários', 'pages/usuarios.html'],
    ],
    organizador: [
      ['Visão geral', 'index.html'],
      ['Espaços', 'pages/locais.html'],
      ['Eventos', 'pages/eventos.html'],
      ['Sessões', 'pages/sessoes.html'],
      ['Inscrições', 'pages/gerenciar-inscricoes.html'],
      ['Presença', 'pages/presenca.html'],
      ['Materiais', 'pages/gerenciar-materiais.html'],
      ['Certificados', 'pages/certificados.html'],
      ['Relatórios', 'pages/relatorios.html'],
    ],
    participante: [
      ['Catálogo', 'pages/catalogo.html'],
      ['Minhas inscrições', 'pages/minhas-inscricoes.html'],
      ['EaD', 'pages/ead.html'],
      ['Materiais', 'pages/materiais.html'],
      ['Meus certificados', 'pages/meus-certificados.html'],
    ],
  };

  const ROTULO_PAPEL = { admin: 'Administrador', organizador: 'Organizador', participante: 'Participante' };

  let usuarioAtual = null;

  function irPara(url) {
    window.location.href = url;
  }

  /** Substitui o <nav> da página pelo menu do papel e acrescenta nome + Sair. */
  function montarMenu(usuario) {
    const nav = document.querySelector('.topbar nav');
    if (!nav) return;

    nav.textContent = '';
    const paginaAtual = window.location.pathname.split('/').pop() || 'index.html';

    MENU[usuario.papel].forEach(([rotulo, destino]) => {
      const link = document.createElement('a');
      link.href = `${RAIZ_FRONTEND}${destino}`;
      link.textContent = rotulo;
      if (destino.split('/').pop() === paginaAtual) link.classList.add('ativo');
      nav.appendChild(link);
    });

    const quem = document.createElement('span');
    quem.className = 'nav-usuario';
    quem.textContent = `${usuario.nome} · ${ROTULO_PAPEL[usuario.papel]}`;
    nav.appendChild(quem);

    const sair = document.createElement('button');
    sair.type = 'button';
    sair.className = 'btn-sair';
    sair.textContent = 'Sair';
    sair.addEventListener('click', async () => {
      try {
        await API.logout();
      } finally {
        irPara(`${RAIZ_FRONTEND}pages/login.html`);
      }
    });
    nav.appendChild(sair);
  }

  /**
   * Garante login (e, se pedido, o papel) e monta o menu. Devolve o usuário.
   * Quando redireciona, devolve uma promessa que nunca resolve: a tela não
   * continua a carregar dados que o usuário não pode ver.
   */
  async function iniciar(papelExigido = null) {
    let usuario = null;
    try {
      usuario = await API.sessaoAtual();
    } catch (erro) {
      usuario = null;
    }

    if (!usuario) {
      irPara(`${RAIZ_FRONTEND}pages/login.html`);
      return new Promise(() => {});
    }
    if (papelExigido && usuario.papel !== papelExigido) {
      irPara(TELA_INICIAL[usuario.papel]);
      return new Promise(() => {});
    }

    usuarioAtual = usuario;
    montarMenu(usuario);
    return usuario;
  }

  return {
    iniciar,
    telaInicial: (papel) => TELA_INICIAL[papel],
    usuario: () => usuarioAtual,
  };
})();
