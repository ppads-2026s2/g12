/**
 * api.js — wrapper único de acesso à API.
 *
 * Nenhuma página faz fetch por conta própria: toda chamada de rede passa por
 * aqui. Assim o tratamento de erro e o contrato de resposta ficam num só lugar.
 */

// index.html está em frontend/, as demais telas em frontend/pages/.
const API_BASE = window.location.pathname.includes('/pages/')
  ? '../../backend/api.php'
  : '../backend/api.php';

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

  const opcoes = { method: dados ? 'POST' : 'GET' };
  if (dados) {
    opcoes.headers = { 'Content-Type': 'application/json' };
    opcoes.body = JSON.stringify(dados);
  }

  let json;
  try {
    const resposta = await fetch(`${API_BASE}?${params}`, opcoes);
    json = await resposta.json();
  } catch (erro) {
    throw new Error('Não foi possível falar com o servidor. Confira se o PHP está rodando.');
  }

  if (!json.sucesso) {
    throw new Error(json.erro || 'Erro desconhecido.');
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
};
