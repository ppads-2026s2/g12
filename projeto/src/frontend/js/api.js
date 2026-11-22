/**
 * api.js — wrapper único de acesso à API.
 *
 * Nenhuma página faz fetch por conta própria: toda chamada de rede passa por
 * aqui. Assim o tratamento de erro e o contrato de resposta ficam num só lugar.
 */

// index.html está em frontend/, as demais telas em frontend/pages/.
// RAIZ_FRONTEND é o caminho relativo até a pasta frontend/ a partir da página atual.
const RAIZ_FRONTEND = window.location.pathname.includes('/pages/') ? '../' : '';
const API_BASE = `${RAIZ_FRONTEND}../backend/api.php`;

/**
 * Executa uma ação da API. Manda POST quando há corpo, GET caso contrário.
 * Lança Error com a mensagem do backend quando a resposta não é de sucesso.
 */
async function chamar(action, { dados = null, query = {} } = {}) {
  const params = new URLSearchParams({ action });
  Object.entries(query).forEach(([chave, valor]) => {
    if (valor !== null && valor !== undefined && valor !== '') {
      params.set(chave, valor);
    }
  });

  const opcoes = { method: dados ? 'POST' : 'GET', credentials: 'same-origin' };
  if (dados) {
    // X-Requested-With: o servidor recusa POST sem ele (proteção contra CSRF).
    opcoes.headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' };
    opcoes.body = JSON.stringify(dados);
  }

  return executarRequisicao(action, `${API_BASE}?${params}`, opcoes);
}

/**
 * Envia um formulário com arquivo (multipart/form-data). O navegador monta o
 * Content-Type com o separador das partes, por isso ele não é definido aqui.
 */
async function enviarFormulario(action, formData) {
  const opcoes = {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'fetch' },
    body: formData,
  };
  return executarRequisicao(action, `${API_BASE}?${new URLSearchParams({ action })}`, opcoes);
}

/** Faz a requisição e aplica o contrato de resposta { sucesso, dados | erro }. */
async function executarRequisicao(action, url, opcoes) {
  let json;
  let status = 0;
  try {
    const resposta = await fetch(url, opcoes);
    status = resposta.status;
    json = await resposta.json();
  } catch (erro) {
    throw new Error('Não foi possível falar com o servidor. Confira se o PHP está rodando.');
  }

  if (!json.sucesso) {
    // Sessão expirada no meio do uso: volta ao login (exceto na própria tela de login).
    if (status === 401 && action !== 'login' && !window.location.pathname.endsWith('login.html')) {
      window.location.href = `${RAIZ_FRONTEND}pages/login.html`;
    }
    const erro = new Error(json.erro || 'Erro desconhecido.');
    erro.status = status;
    throw erro;
  }

  return json.dados;
}

const API = {
  // Espaços
  listarLocais: () => chamar('listar_locais'),
  criarLocal: (dados) => chamar('criar_local', { dados }),
  atualizarLocal: (dados) => chamar('atualizar_local', { dados }),
  deletarLocal: (id) => chamar('deletar_local', { dados: { id } }),

  // Eventos
  listarEventos: (filtros = {}) => chamar('listar_eventos', { query: filtros }),
  criarEvento: (dados) => chamar('criar_evento', { dados }),
  atualizarEvento: (dados) => chamar('atualizar_evento', { dados }),
  deletarEvento: (id) => chamar('deletar_evento', { dados: { id } }),

  // Sessões
  listarSessoes: (filtros = {}) => chamar('listar_sessoes', { query: filtros }),
  criarSessao: (dados) => chamar('criar_sessao', { dados }),
  atualizarSessao: (dados) => chamar('atualizar_sessao', { dados }),
  deletarSessao: (id) => chamar('deletar_sessao', { dados: { id } }),

  // Conflito de uso do espaço físico
  verificarConflito: (filtros) => chamar('verificar_conflito', { query: filtros }),

  // Autenticação
  login: (usuario, senha) => chamar('login', { dados: { usuario, senha } }),
  logout: () => chamar('logout', { dados: {} }),
  sessaoAtual: () => chamar('sessao_atual'),

  // Participante
  // listarSessoes/listarEventos aceitam, para o catálogo: q, data, data_de, data_ate,
  // evento_id, local_id, com_vagas ('1'), futuras ('1').
  // Cada sessão traz: vagas, confirmadas, em_espera, vagas_livres e minha_inscricao
  // (null ou { estado: 'confirmada' | 'espera', posicao: number | null }).
  inscrever: (sessao_id) => chamar('inscrever', { dados: { sessao_id } }),
  cancelarInscricao: (sessao_id) => chamar('cancelar_inscricao', { dados: { sessao_id } }),
  minhasInscricoes: (incluirCanceladas = false) =>
    chamar('minhas_inscricoes', { query: { incluir_canceladas: incluirCanceladas ? '1' : '' } }),

  // Organizador — passe { sessao_id } ou { evento_id }; devolve uma lista, uma entrada por sessão.
  listarInscricoes: (filtro) => chamar('listar_inscricoes', { query: filtro }),
  removerInscricao: (inscricao_id) => chamar('remover_inscricao', { dados: { inscricao_id } }),

  // Sprint 4 — presença (organizador)
  listarPresencas: (sessao_id) => chamar('listar_presencas', { query: { sessao_id } }),
  registrarPresenca: (sessao_id, usuario_id) => chamar('registrar_presenca', { dados: { sessao_id, usuario_id } }),
  checkinCodigo: (sessao_id, codigo) => chamar('checkin_codigo', { dados: { sessao_id, codigo } }),
  // { sessao_id, usuario } para quem tem conta; { sessao_id, nome, documento } para quem não tem.
  registrarAvulso: (dados) => chamar('registrar_avulso', { dados }),
  removerPresenca: (presenca_id) => chamar('remover_presenca', { dados: { presenca_id } }),
  configurarTransmissao: (dados) => chamar('configurar_transmissao', { dados }),
  // { presenca_id, aprovar } para um envio; { sessao_id } aprova todos os pendentes.
  validarEad: (dados) => chamar('validar_ead', { dados }),

  // Sprint 4 — EaD (participante)
  minhasTransmissoes: () => chamar('minhas_transmissoes'),
  registrarEad: (sessao_id, codigo) => chamar('registrar_ead', { dados: { sessao_id, codigo } }),

  // Sprint 4 — materiais
  listarMateriais: (evento_id) => chamar('listar_materiais', { query: { evento_id } }),
  // FormData com evento_id, sessao_id?, titulo, descricao?, tipo, publicar, e arquivo OU url.
  enviarMaterial: (formData) => enviarFormulario('enviar_material', formData),
  atualizarMaterial: (dados) => chamar('atualizar_material', { dados }),
  removerMaterial: (id) => chamar('remover_material', { dados: { id } }),
  materiaisPublicados: (evento_id = '') => chamar('materiais_publicados', { query: { evento_id } }),
  // Endereço do arquivo (para <img src> e links); o servidor confere login e publicação.
  urlMaterial: (id, baixar = false) =>
    `${API_BASE}?${new URLSearchParams({ action: 'baixar_material', id, ...(baixar ? { download: '1' } : {}) })}`,

  // Sprint 4 — certificados
  listarCertificados: (evento_id) => chamar('listar_certificados', { query: { evento_id } }),
  // { sessao_id, funcao, usuario } ou { sessao_id, funcao, nome, documento? }; carga_horas opcional.
  adicionarColaborador: (dados) => chamar('adicionar_colaborador', { dados }),
  removerColaborador: (colaborador_id) => chamar('remover_colaborador', { dados: { colaborador_id } }),
  // { sessao_id } ou { evento_id } (todas as sessões que já terminaram).
  emitirCertificados: (dados) => chamar('emitir_certificados', { dados }),
  meusCertificados: () => chamar('meus_certificados'),
  validarCertificado: (codigo) => chamar('validar_certificado', { query: { codigo } }),

  // Sprint 4 — relatórios
  relatorioGeral: () => chamar('relatorio_geral'),
  relatorioEvento: (evento_id) => chamar('relatorio_evento', { query: { evento_id } }),
  relatorioSessao: (sessao_id) => chamar('relatorio_sessao', { query: { sessao_id } }),

  // Administrador — contas de organizadores e participantes
  listarUsuarios: () => chamar('listar_usuarios'),
  criarUsuario: (dados) => chamar('criar_usuario', { dados }),
  atualizarUsuario: (dados) => chamar('atualizar_usuario', { dados }),
};
