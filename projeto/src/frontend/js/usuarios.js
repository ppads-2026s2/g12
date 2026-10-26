/**
 * usuarios.js — tela do administrador: criar contas e gerenciá-las.
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 3
 *
 * Usa os helpers de app.js (porId, mostrarMensagem, elemento, celula,
 * botaoMini, comBotaoOcupado). Todo texto do servidor entra por textContent.
 */
(() => {
  const ROTULO_PAPEL = { admin: 'Administrador', organizador: 'Organizador', participante: 'Participante' };

  async function iniciar() {
    await Auth.iniciar('admin');
    porId('form-usuario').addEventListener('submit', criarUsuario);
    await carregarUsuarios();
  }

  async function carregarUsuarios() {
    const corpo = porId('tbody-usuarios');
    const tabela = porId('tabela-usuarios');
    const carregando = porId('carregando-usuarios');

    try {
      const usuarios = await API.listarUsuarios();

      corpo.textContent = '';
      usuarios.forEach((usuario) => corpo.appendChild(montarLinha(usuario)));
      tabela.hidden = false;
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    } finally {
      carregando.hidden = true;
    }
  }

  function montarLinha(usuario) {
    const linha = document.createElement('tr');

    linha.appendChild(celula([
      elemento('span', 'nome-forte', usuario.nome),
      elemento('span', 'sub', usuario.usuario),
    ]));
    linha.appendChild(celula(ROTULO_PAPEL[usuario.papel] || usuario.papel));
    linha.appendChild(celula(elemento('span', `badge ${usuario.ativo ? 'ativo' : 'cancelado'}`, usuario.ativo ? 'ativo' : 'inativo')));

    const acoes = celula(null, 'acoes');
    if (usuario.papel !== 'admin') {
      acoes.appendChild(botaoMini('Redefinir senha', () => redefinirSenha(usuario)));
      acoes.appendChild(botaoMini(
        usuario.ativo ? 'Desativar' : 'Reativar',
        (botao) => alternarAtivo(usuario, botao),
        usuario.ativo
      ));
    }
    linha.appendChild(acoes);

    return linha;
  }

  async function criarUsuario(evento) {
    evento.preventDefault();
    limparMensagens();

    const dados = {
      nome: porId('usuario-nome').value.trim(),
      usuario: porId('usuario-login').value.trim().toLowerCase(),
      papel: porId('usuario-papel').value,
      senha: porId('usuario-senha').value,
    };

    if (!dados.nome) return mostrarMensagem('Informe o nome.', 'erro');
    if (!/^[a-z0-9._-]{3,40}$/.test(dados.usuario)) {
      return mostrarMensagem('O usuário precisa ter de 3 a 40 caracteres: letras minúsculas, números, ponto, hífen ou sublinhado.', 'erro');
    }
    if (dados.senha.length < 4) return mostrarMensagem('A senha precisa ter pelo menos 4 caracteres.', 'erro');

    try {
      await comBotaoOcupado(porId('salvar-usuario'), 'Criando…', () => API.criarUsuario(dados));
      mostrarMensagem(`Conta "${dados.usuario}" criada como ${ROTULO_PAPEL[dados.papel].toLowerCase()}.`, 'sucesso');
      porId('form-usuario').reset();
      await carregarUsuarios();
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function redefinirSenha(usuario) {
    const nova = window.prompt(`Nova senha para "${usuario.usuario}" (4 a 72 caracteres):`);
    if (nova === null) return;
    if (nova.length < 4) return mostrarMensagem('A senha precisa ter pelo menos 4 caracteres.', 'erro');

    limparMensagens();
    try {
      await API.atualizarUsuario({ id: usuario.id, senha: nova });
      mostrarMensagem(`Senha de "${usuario.usuario}" redefinida.`, 'sucesso');
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  async function alternarAtivo(usuario, botao) {
    const desativar = usuario.ativo;
    if (desativar) {
      const aviso = usuario.papel === 'participante'
        ? '\n\nAs inscrições dele serão canceladas e as vagas, liberadas para a fila de espera.'
        : '';
      if (!window.confirm(`Desativar "${usuario.usuario}"? Ele não conseguirá mais entrar.${aviso}`)) return;
    }

    limparMensagens();
    try {
      const resposta = await comBotaoOcupado(botao, '…', () =>
        API.atualizarUsuario({ id: usuario.id, ativo: !desativar })
      );
      mostrarMensagem(
        desativar
          ? `"${usuario.usuario}" desativado. Inscrições canceladas: ${resposta.inscricoes_canceladas}.`
          : `"${usuario.usuario}" reativado.`,
        'sucesso'
      );
      await carregarUsuarios();
    } catch (erro) {
      mostrarMensagem(erro.message, 'erro');
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.body.dataset.pagina === 'usuarios') iniciar();
  });
})();
