<?php
/**
 * materiais.php — inserção e publicação de materiais (fotos, slides etc.).
 *
 * Grupo G12 — PPADS-2026s2 · Sprint 4
 *
 * ---------------------------------------------------------------------------
 * O organizador envia um ARQUIVO ou cadastra um LINK (Google Slides, YouTube...)
 * para um evento ou para uma sessão. O material nasce como rascunho e só é visto
 * pelos participantes depois de publicado.
 *
 * SEGURANÇA DO UPLOAD
 *   - lista fechada de extensões por tipo (nada de .php, .html, .svg, .js...);
 *   - o conteúdo é conferido: imagem precisa ser imagem de verdade
 *     (getimagesize), PDF precisa começar com %PDF, Office precisa ser zip/OLE;
 *   - o arquivo é gravado com nome aleatório gerado aqui, nunca com o nome
 *     enviado (o original só aparece no download);
 *   - a pasta uploads/ tem "Require all denied": ninguém abre o arquivo direto.
 *     O download passa por baixar_material, que confere login, publicação e
 *     manda o Content-Type da lista (não o informado pelo navegador), com
 *     X-Content-Type-Options: nosniff;
 *   - limite de 10 MB por arquivo (o da hospedagem).
 * ---------------------------------------------------------------------------
 */

const MAT_LIMITE_BYTES = 10 * 1024 * 1024;
const MAT_LIMITE_URL   = 500;
const MAT_PASTA        = __DIR__ . '/uploads';

/** Extensões aceitas por tipo e o Content-Type usado no download. */
const MAT_EXTENSOES = [
    'foto' => [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ],
    'slides' => [
        'pdf'  => 'application/pdf',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odp'  => 'application/vnd.oasis.opendocument.presentation',
    ],
    'documento' => [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'odt'  => 'application/vnd.oasis.opendocument.text',
    ],
    'video' => [],   // vídeo só por link (YouTube): não cabe no limite de upload
];

const MAT_ROTULO_TIPO = [
    'foto'      => 'Foto',
    'slides'    => 'Slides',
    'documento' => 'Documento',
    'video'     => 'Vídeo',
];

/* -------------------------------------------------------------------------
 * Auxiliares
 * ---------------------------------------------------------------------- */

function mat_montar(array $l): array
{
    return [
        'id'            => (int) $l['id'],
        'evento'        => ['id' => (int) $l['evento_id'], 'nome' => $l['evento_nome'] ?? ''],
        'sessao'        => $l['sessao_id'] === null ? null : [
            'id'     => (int) $l['sessao_id'],
            'titulo' => $l['sessao_titulo'] ?? '',
            'data'   => $l['sessao_data'] ?? null,
        ],
        'titulo'        => $l['titulo'],
        'descricao'     => $l['descricao'],
        'tipo'          => $l['tipo'],
        'tem_arquivo'   => $l['arquivo'] !== null,
        'nome_original' => $l['nome_original'],
        'extensao'      => $l['extensao'],
        'tamanho'       => $l['tamanho'] === null ? null : (int) $l['tamanho'],
        'url'           => $l['url'],
        'publicado'     => (int) $l['publicado'] === 1,
        'criado_em'     => $l['criado_em'],
        'publicado_em'  => $l['publicado_em'],
    ];
}

const MAT_SELECT = "SELECT m.*, e.nome AS evento_nome, e.estado AS evento_estado,
                           s.titulo AS sessao_titulo, s.data AS sessao_data, s.estado AS sessao_estado
                    FROM materiais m
                    JOIN eventos e ON e.id = m.evento_id
                    LEFT JOIN sessoes s ON s.id = m.sessao_id";

function mat_buscar(int $id): ?array
{
    $consulta = db()->prepare(MAT_SELECT . ' WHERE m.id = ? AND m.ativo = 1');
    $consulta->execute([$id]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

/**
 * Confere se o conteúdo do arquivo bate com a extensão — não basta o nome
 * terminar em .jpg. Devolve false se não bater.
 */
function mat_conteudo_confere(string $caminho, string $extensao): bool
{
    $inicio = (string) file_get_contents($caminho, false, null, 0, 8);

    if (isset(MAT_EXTENSOES['foto'][$extensao])) {
        $info = @getimagesize($caminho);
        return is_array($info) && $info['mime'] === MAT_EXTENSOES['foto'][$extensao];
    }
    if ($extensao === 'pdf') {
        return strncmp($inicio, '%PDF', 4) === 0;
    }
    if (in_array($extensao, ['pptx', 'docx', 'xlsx', 'odp', 'odt'], true)) {
        return strncmp($inicio, "PK\x03\x04", 4) === 0;               // zip (Office Open XML / OpenDocument)
    }
    if (in_array($extensao, ['ppt', 'doc', 'xls'], true)) {
        return strncmp($inicio, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0;   // Office antigo (OLE)
    }

    return false;
}

/** Nome seguro para o cabeçalho de download (sem aspas, barras nem quebras). */
function mat_nome_download(array $material): string
{
    $base = $material['nome_original'] ?: ($material['titulo'] . '.' . $material['extensao']);
    $base = preg_replace('/[\x00-\x1F\x7F"\\\\\/:*?<>|]+/u', '_', $base);

    return $base === '' ? 'material.' . $material['extensao'] : $base;
}

/** Mensagem legível para os códigos de erro do upload do PHP. */
function mat_erro_upload(int $codigo): string
{
    switch ($codigo) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'O arquivo passa do limite de 10 MB. Para arquivos maiores, use um link (Google Drive, YouTube...).';
        case UPLOAD_ERR_PARTIAL:
            return 'O envio do arquivo foi interrompido. Tente de novo.';
        case UPLOAD_ERR_NO_FILE:
            return 'Escolha um arquivo ou informe um link.';
        default:
            return 'O servidor não conseguiu receber o arquivo. Tente de novo.';
    }
}

/* =========================================================================
 * ORGANIZADOR
 * ====================================================================== */

/** GET listar_materiais?evento_id=N — todos os materiais do evento (rascunhos também). */
function acao_listar_materiais(): void
{
    $evento_id = ler_inteiro_positivo($_GET, 'evento_id', 'Evento');
    obter_evento_ou_falhar($evento_id);

    $consulta = db()->prepare(MAT_SELECT . ' WHERE m.evento_id = ? AND m.ativo = 1 ORDER BY m.criado_em DESC, m.id DESC');
    $consulta->execute([$evento_id]);

    json_ok(array_map('mat_montar', $consulta->fetchAll()));
}

/**
 * POST enviar_material (multipart/form-data)
 *   evento_id, sessao_id?, titulo, descricao?, tipo, publicar (0/1)
 *   e um dos dois: arquivo (upload) ou url.
 */
function acao_enviar_material(array $organizador): void
{
    // POST maior que o post_max_size chega sem nenhum campo: avisa do tamanho.
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        json_erro(mat_erro_upload(UPLOAD_ERR_INI_SIZE), 413);
    }

    $dados     = $_POST;
    $evento_id = ler_inteiro_positivo($dados, 'evento_id', 'Evento');
    $sessao_id = informado($dados, 'sessao_id') ? ler_inteiro_positivo($dados, 'sessao_id', 'Sessão') : null;
    $titulo    = ler_texto($dados, 'titulo', 'Título', 1, LIMITE_TITULO);
    $descricao = ler_texto_opcional($dados, 'descricao', 'Descrição', LIMITE_DESCRICAO);
    $tipo      = valor_escalar($dados, 'tipo', 'Tipo');
    $publicar  = in_array($dados['publicar'] ?? '0', ['1', 'true'], true);
    $url       = ler_texto_opcional($dados, 'url', 'Link', MAT_LIMITE_URL);

    if (!isset(MAT_EXTENSOES[$tipo])) {
        json_erro('Tipo de material inválido. Use foto, slides, documento ou vídeo.');
    }

    $evento = obter_evento_ou_falhar($evento_id);
    if ($evento['estado'] !== 'ativo') {
        json_erro('Este evento foi cancelado; não recebe materiais.', 409);
    }
    if ($sessao_id !== null) {
        $sessao = obter_sessao_ou_falhar($sessao_id);
        if ((int) $sessao['evento_id'] !== $evento_id) {
            json_erro('Esta sessão não pertence ao evento escolhido.');
        }
    }

    $tem_arquivo = isset($_FILES['arquivo']) && is_array($_FILES['arquivo'])
        && ($_FILES['arquivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($tem_arquivo === ($url !== null)) {
        json_erro('Envie um arquivo OU informe um link (um dos dois).');
    }

    $campos = [
        'arquivo' => null, 'nome_original' => null, 'extensao' => null, 'tamanho' => null, 'url' => null,
    ];

    if ($url !== null) {
        $esquema = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($esquema, ['http', 'https'], true)) {
            json_erro('Informe um link completo, começando com https://');
        }
        $campos['url'] = $url;
    } else {
        $envio = $_FILES['arquivo'];
        if (!is_string($envio['name'] ?? null) || !is_string($envio['tmp_name'] ?? null)) {
            json_erro('Envie um arquivo por vez.');
        }
        if ((int) $envio['error'] !== UPLOAD_ERR_OK) {
            json_erro(mat_erro_upload((int) $envio['error']));
        }
        if (!is_uploaded_file($envio['tmp_name'])) {
            json_erro('Arquivo inválido.');
        }
        if (MAT_EXTENSOES[$tipo] === []) {
            json_erro('Vídeo é cadastrado por link (YouTube, por exemplo), não por arquivo.');
        }

        $tamanho = (int) filesize($envio['tmp_name']);
        if ($tamanho <= 0) {
            json_erro('O arquivo está vazio.');
        }
        if ($tamanho > MAT_LIMITE_BYTES) {
            json_erro(mat_erro_upload(UPLOAD_ERR_INI_SIZE), 413);
        }

        $extensao = strtolower(pathinfo($envio['name'], PATHINFO_EXTENSION));
        if (!isset(MAT_EXTENSOES[$tipo][$extensao])) {
            json_erro(sprintf(
                'Para "%s" são aceitos: %s.',
                MAT_ROTULO_TIPO[$tipo],
                implode(', ', array_keys(MAT_EXTENSOES[$tipo]))
            ));
        }
        if (!mat_conteudo_confere($envio['tmp_name'], $extensao)) {
            json_erro('O conteúdo do arquivo não corresponde a um .' . $extensao . ' válido.');
        }

        if (!is_dir(MAT_PASTA) && !mkdir(MAT_PASTA, 0755, true)) {
            error_log('[materiais] não foi possível criar a pasta de uploads');
            json_erro('O servidor não conseguiu guardar o arquivo.', 500);
        }
        $nome_disco = 'm' . bin2hex(random_bytes(16)) . '.' . $extensao;
        if (!move_uploaded_file($envio['tmp_name'], MAT_PASTA . '/' . $nome_disco)) {
            error_log('[materiais] move_uploaded_file falhou');
            json_erro('O servidor não conseguiu guardar o arquivo.', 500);
        }

        $nome_original = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', basename($envio['name'])));
        if (tamanho_texto($nome_original) > 255) {
            $nome_original = $titulo . '.' . $extensao;
        }

        $campos = [
            'arquivo'       => $nome_disco,
            'nome_original' => $nome_original,
            'extensao'      => $extensao,
            'tamanho'       => $tamanho,
            'url'           => null,
        ];
    }

    $pdo = db();
    $pdo->prepare(
        'INSERT INTO materiais
            (evento_id, sessao_id, titulo, descricao, tipo, arquivo, nome_original, extensao, tamanho, url,
             publicado, enviado_por, publicado_em)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $evento_id, $sessao_id, $titulo, $descricao, $tipo,
        $campos['arquivo'], $campos['nome_original'], $campos['extensao'], $campos['tamanho'], $campos['url'],
        $publicar ? 1 : 0, $organizador['id'], $publicar ? date('Y-m-d H:i:s') : null,
    ]);

    json_ok(mat_montar(mat_buscar((int) $pdo->lastInsertId())));
}

/** POST atualizar_material { id, publicado?, titulo?, descricao? } — publicar ou voltar a rascunho. */
function acao_atualizar_material(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    $material = mat_buscar($id);
    if (!$material) {
        json_erro('Material não encontrado.', 404);
    }

    $sets = [];
    $valores = [];
    if (informado($corpo, 'titulo')) {
        $sets[] = 'titulo = ?';
        $valores[] = ler_texto($corpo, 'titulo', 'Título', 1, LIMITE_TITULO);
    }
    if (array_key_exists('descricao', $corpo)) {
        $sets[] = 'descricao = ?';
        $valores[] = ler_texto_opcional($corpo, 'descricao', 'Descrição', LIMITE_DESCRICAO);
    }
    if (array_key_exists('publicado', $corpo)) {
        $publicar = pres_ler_booleano($corpo, 'publicado', 'Publicado');
        if ($publicar && $material['evento_estado'] !== 'ativo') {
            json_erro('Este evento foi cancelado; o material não pode ser publicado.', 409);
        }
        $sets[] = 'publicado = ?';
        $valores[] = $publicar ? 1 : 0;
        $sets[] = 'publicado_em = ?';
        $valores[] = $publicar ? date('Y-m-d H:i:s') : null;
    }
    if (!$sets) {
        json_erro('Nada para alterar.');
    }

    db()->prepare('UPDATE materiais SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute([...$valores, $id]);

    json_ok(mat_montar(mat_buscar($id)));
}

/** POST remover_material { id } — exclusão lógica: some das listas e do download. */
function acao_remover_material(array $corpo): void
{
    $id = ler_inteiro_positivo($corpo, 'id', 'id');
    if (!mat_buscar($id)) {
        json_erro('Material não encontrado.', 404);
    }
    db()->prepare('UPDATE materiais SET ativo = 0, publicado = 0 WHERE id = ?')->execute([$id]);

    json_ok(['id' => $id]);
}

/* =========================================================================
 * PARTICIPANTE
 * ====================================================================== */

/** GET materiais_publicados?evento_id=N (opcional) — só o que está publicado, de eventos ativos. */
function acao_materiais_publicados(): void
{
    $sql = MAT_SELECT . " WHERE m.ativo = 1 AND m.publicado = 1 AND e.estado = 'ativo'
                            AND (m.sessao_id IS NULL OR s.estado = 'ativa')";
    $parametros = [];
    if (isset($_GET['evento_id']) && $_GET['evento_id'] !== '') {
        $sql .= ' AND m.evento_id = ?';
        $parametros[] = ler_inteiro_positivo($_GET, 'evento_id', 'Evento');
    }
    $sql .= ' ORDER BY e.data_inicio DESC, e.id, m.publicado_em DESC, m.id DESC';

    $consulta = db()->prepare($sql);
    $consulta->execute($parametros);

    json_ok(array_map('mat_montar', $consulta->fetchAll()));
}

/* =========================================================================
 * DOWNLOAD (organizador e participante)
 * ====================================================================== */

/**
 * GET baixar_material?id=N[&download=1] — entrega o arquivo. Foto e PDF abrem no
 * navegador; o resto (ou download=1) vem como anexo. Participante só baixa o
 * que está publicado.
 */
function acao_baixar_material(array $usuario): void
{
    $id = ler_inteiro_positivo($_GET, 'id', 'id');
    $material = mat_buscar($id);

    $visivel = $material && (
        $usuario['papel'] === PAPEL_ORGANIZADOR
        || ((int) $material['publicado'] === 1
            && $material['evento_estado'] === 'ativo'
            && ($material['sessao_id'] === null || $material['sessao_estado'] === 'ativa'))
    );
    if (!$visivel) {
        json_erro('Material não encontrado.', 404);
    }
    if ($material['arquivo'] === null) {
        json_erro('Este material é um link, não um arquivo.');
    }

    // O nome no disco foi gerado pelo sistema; ainda assim, só letras, números e ponto.
    $nome_disco = basename($material['arquivo']);
    $caminho = MAT_PASTA . '/' . $nome_disco;
    if (!preg_match('/^m[0-9a-f]{32}\.[a-z0-9]{2,5}$/', $nome_disco) || !is_file($caminho)) {
        error_log('[materiais] arquivo ausente no disco: material ' . $id);
        json_erro('O arquivo deste material não está mais disponível.', 404);
    }

    $tipo_conteudo = MAT_EXTENSOES[$material['tipo']][$material['extensao']] ?? 'application/octet-stream';
    $abre_no_navegador = ($material['tipo'] === 'foto' || $material['extensao'] === 'pdf')
        && ($_GET['download'] ?? '') !== '1';
    $nome = mat_nome_download($material);
    $nome_ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $nome);

    header('Content-Type: ' . $tipo_conteudo);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($caminho));
    header('Cache-Control: private, max-age=600');
    header(sprintf(
        'Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s',
        $abre_no_navegador ? 'inline' : 'attachment',
        $nome_ascii,
        rawurlencode($nome)
    ));
    readfile($caminho);
    exit;
}
