/**
 * validate.js — validação dos formulários no navegador.
 *
 * É conveniência, para o usuário receber o retorno sem esperar a rede. As mesmas
 * regras existem no PHP, e é a validação do PHP que protege o banco.
 *
 * Cada função devolve a mensagem do primeiro problema encontrado, ou null quando
 * o formulário está válido.
 */

const LIMITE_TITULO = 120;

function textoEntre(valor, rotulo, min, max) {
  const texto = (valor || '').trim();
  if (texto.length < min) {
    return min === 1
      ? `Informe o ${rotulo}.`
      : `O ${rotulo} precisa de pelo menos ${min} caracteres.`;
  }
  if (texto.length > max) {
    return `O ${rotulo} aceita no máximo ${max} caracteres.`;
  }
  return null;
}

function inteiroPositivo(valor, rotulo) {
  if (!/^\d+$/.test(String(valor || '').trim()) || Number(valor) <= 0) {
    return `${rotulo} precisa ser um número inteiro maior que zero.`;
  }
  return null;
}

function dataPreenchida(valor, rotulo) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(valor || '')) {
    return `Informe ${rotulo}.`;
  }
  return null;
}

function horaPreenchida(valor, rotulo) {
  if (!/^\d{1,2}:\d{2}(:\d{2})?$/.test(valor || '')) {
    return `Informe ${rotulo}.`;
  }
  return null;
}

function dataBr(iso) {
  return iso.split('-').reverse().join('/');
}

/** Espaço físico: nome, endereço e capacidade. */
function validarLocal(dados) {
  return (
    textoEntre(dados.nome, 'nome do espaço', 1, LIMITE_TITULO) ||
    textoEntre(dados.endereco, 'endereço', 5, 255) ||
    inteiroPositivo(dados.capacidade, 'A capacidade') ||
    null
  );
}

/** Evento: nome e janela de datas. */
function validarEvento(dados) {
  const erro =
    textoEntre(dados.nome, 'nome do evento', 1, LIMITE_TITULO) ||
    dataPreenchida(dados.data_inicio, 'a data de início') ||
    dataPreenchida(dados.data_fim, 'a data de término');

  if (erro) return erro;

  if (dados.data_fim < dados.data_inicio) {
    return 'A data de término não pode ser anterior à data de início.';
  }
  return null;
}

/**
 * Sessão. Além dos campos próprios, confere as duas regras que dependem de
 * outro registro: a data tem de cair na janela do evento e as vagas não podem
 * passar da capacidade do espaço.
 *
 * @param {object} contexto { evento, local } — os objetos escolhidos nos selects.
 */
function validarSessao(dados, contexto = {}) {
  const erro =
    inteiroPositivo(dados.evento_id, 'O evento') ||
    inteiroPositivo(dados.local_id, 'O espaço') ||
    textoEntre(dados.titulo, 'título da sessão', 1, LIMITE_TITULO) ||
    dataPreenchida(dados.data, 'a data da sessão') ||
    horaPreenchida(dados.hora_inicio, 'a hora de início') ||
    horaPreenchida(dados.hora_fim, 'a hora de término') ||
    inteiroPositivo(dados.vagas, 'As vagas');

  if (erro) return erro;

  if (dados.hora_fim <= dados.hora_inicio) {
    return 'O horário de término precisa ser posterior ao horário de início.';
  }

  const evento = contexto.evento;
  if (evento && (dados.data < evento.data_inicio || dados.data > evento.data_fim)) {
    return `A data ${dataBr(dados.data)} está fora do período do evento "${evento.nome}" ` +
      `(${dataBr(evento.data_inicio)} a ${dataBr(evento.data_fim)}).`;
  }

  const local = contexto.local;
  if (local && Number(dados.vagas) > local.capacidade) {
    return `O ${local.nome} tem capacidade para ${local.capacidade} pessoas; ` +
      `a sessão pede ${dados.vagas} vagas.`;
  }

  return null;
}
