<?php
/**
 * Serviço genérico de provedores de IA (OpenAI-compatível, Anthropic-compatível e Gemini).
 *
 * - Cadastro em `ia_provedor` (chaves criptografadas com AES-256-GCM).
 * - Fallback por prioridade ou balanceamento ponderado por peso.
 * - Cooldown automático de provedores com falhas consecutivas.
 *
 * Chave mestra de criptografia: defina IA_ENC_KEY em classes/key.php (ignorado no Git).
 * Se não definida, é derivada das credenciais do banco (funciona, mas trocar a senha do
 * banco invalidaria as chaves salvas - por isso recomenda-se definir IA_ENC_KEY).
 */
require_once __DIR__ . "/database.php";

const IA_TIPOS_API = ['openai', 'anthropic', 'gemini'];

// ---------------------------------------------------------------------------
// Criptografia
// ---------------------------------------------------------------------------

function iaChaveMestra()
{
    // 1) constante em classes/key.php
    $segredo = (defined('IA_ENC_KEY') && IA_ENC_KEY !== '') ? IA_ENC_KEY : '';
    // 2) variável de ambiente (php-fpm env[], Apache SetEnv, systemd, container)
    if ($segredo === '') {
        $env = getenv('IA_ENC_KEY');
        if ($env === false || $env === '') $env = $_SERVER['IA_ENC_KEY'] ?? ($_SERVER['REDIRECT_IA_ENC_KEY'] ?? '');
        $segredo = (string)$env;
    }
    // 3) arquivo apontado por IA_ENC_KEY_FILE (padrão Docker/Kubernetes secrets)
    if ($segredo === '') {
        $arq = getenv('IA_ENC_KEY_FILE');
        if ($arq === false || $arq === '') $arq = $_SERVER['IA_ENC_KEY_FILE'] ?? '';
        if ($arq !== '' && is_readable($arq)) $segredo = trim((string)file_get_contents($arq));
    }
    if ($segredo !== '') {
        return hash('sha256', $segredo, true);
    }
    // 4) fallback: derivado das credenciais do banco
    $seed = (defined('DB_PASSWORD') ? DB_PASSWORD : '') . '|' . (defined('DB_DATABASE') ? DB_DATABASE : '') . '|recman-ia-v1';
    return hash('sha256', $seed, true);
}

function iaCriptografar($texto)
{
    if ($texto === null || $texto === '') {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt((string)$texto, 'aes-256-gcm', iaChaveMestra(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) {
        return '';
    }
    return 'v1:' . base64_encode($iv . $tag . $ct);
}

function iaDescriptografar($payload)
{
    if (!is_string($payload) || strpos($payload, 'v1:') !== 0) {
        return '';
    }
    $raw = base64_decode(substr($payload, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $ct = substr($raw, 28);
    $pt = openssl_decrypt($ct, 'aes-256-gcm', iaChaveMestra(), OPENSSL_RAW_DATA, $iv, $tag);
    return $pt === false ? '' : $pt;
}

function iaMascararChave($chave)
{
    $n = strlen($chave);
    if ($n === 0) return '';
    if ($n <= 8) return str_repeat('•', $n);
    return substr($chave, 0, 4) . '••••••' . substr($chave, -3);
}

// ---------------------------------------------------------------------------
// Validação
// ---------------------------------------------------------------------------

/**
 * Normaliza e valida a URL base. Retorna [urlNormalizada|null, erro|null].
 * Exige https e bloqueia hosts que resolvem para IPs privados/loopback (SSRF).
 */
function iaValidarBaseUrl($url, $tipo)
{
    $url = rtrim(trim((string)$url), '/');
    $p = parse_url($url);
    if (!$p || empty($p['host']) || strtolower($p['scheme'] ?? '') !== 'https') {
        return [null, 'A URL base deve ser válida e usar https.'];
    }
    if (isset($p['user']) || isset($p['pass'])) {
        return [null, 'A URL base não pode conter credenciais.'];
    }
    $host = $p['host'];
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
    if (empty($ips)) {
        return [null, 'Não foi possível resolver o host da URL base.'];
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [null, 'A URL base aponta para um endereço interno/reservado, o que não é permitido.'];
        }
    }
    // Anthropic: o código adiciona /v1/...; remove /v1 final para não duplicar
    if ($tipo === 'anthropic' && substr($url, -3) === '/v1') {
        $url = substr($url, 0, -3);
    }
    return [$url, null];
}

// ---------------------------------------------------------------------------
// Persistência (prepared statements)
// ---------------------------------------------------------------------------

function iaProvedorDeLinha($row, $incluirChave = false)
{
    if (!$row) return null;
    $chave = iaDescriptografar($row['api_key_enc'] ?? '');
    $p = [
        'id' => (int)$row['id'],
        'nome' => $row['nome'],
        'tipo_api' => $row['tipo_api'],
        'base_url' => $row['base_url'],
        'modelo' => $row['modelo'],
        'prioridade' => (int)$row['prioridade'],
        'peso' => (int)$row['peso'],
        'ativo' => (int)$row['ativo'],
        'timeout_s' => (int)$row['timeout_s'],
        'falhas_consecutivas' => (int)$row['falhas_consecutivas'],
        'cooldown_ate' => $row['cooldown_ate'],
        'ultimo_erro' => $row['ultimo_erro'],
        'ultimo_sucesso' => $row['ultimo_sucesso'],
        'tem_chave' => $chave !== '',
        'chave_mascarada' => iaMascararChave($chave),
    ];
    if ($incluirChave) {
        $p['api_key'] = $chave;
    }
    return $p;
}

function iaListarProvedores($apenasAtivos = false, $incluirChave = false)
{
    $link = DBConnect();
    $sql = "SELECT * FROM ia_provedor" . ($apenasAtivos ? " WHERE ativo = 1" : "") . " ORDER BY prioridade ASC, id ASC";
    $res = mysqli_query($link, $sql);
    $out = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $out[] = iaProvedorDeLinha($row, $incluirChave);
        }
    }
    DBClose($link);
    return $out;
}

function iaGetProvedor($id, $incluirChave = true)
{
    $link = DBConnect();
    $stmt = mysqli_prepare($link, "SELECT * FROM ia_provedor WHERE id = ?");
    $id = (int)$id;
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    DBClose($link);
    return iaProvedorDeLinha($row, $incluirChave);
}

/**
 * Cria/atualiza provedor. Em edição, chave vazia mantém a chave atual.
 * Retorna [id|null, erro|null].
 */
function iaSalvarProvedor($d)
{
    $id = (int)($d['id'] ?? 0);
    $nome = trim($d['nome'] ?? '');
    $tipo = trim($d['tipo_api'] ?? '');
    $modelo = trim($d['modelo'] ?? '');
    $prioridade = max(0, (int)($d['prioridade'] ?? 10));
    $peso = max(1, min(100, (int)($d['peso'] ?? 1)));
    $ativo = !empty($d['ativo']) ? 1 : 0;
    $timeout = max(5, min(300, (int)($d['timeout_s'] ?? 60)));
    $chaveNova = trim($d['api_key'] ?? '');

    if ($nome === '' || mb_strlen($nome) > 100) return [null, 'Informe um nome (até 100 caracteres).'];
    if (!in_array($tipo, IA_TIPOS_API, true)) return [null, 'Tipo de API inválido.'];
    if ($modelo === '' || strlen($modelo) > 150) return [null, 'Informe/selecione um modelo.'];

    $baseUrl = trim($d['base_url'] ?? '');
    if ($baseUrl === '' && $tipo === 'gemini') {
        $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
    }
    list($baseUrl, $erroUrl) = iaValidarBaseUrl($baseUrl, $tipo);
    if ($erroUrl) return [null, $erroUrl];

    if ($id > 0) {
        $atual = iaGetProvedor($id, true);
        if (!$atual) return [null, 'Provedor não encontrado.'];
        $chaveEnc = $chaveNova !== '' ? iaCriptografar($chaveNova) : iaCriptografar($atual['api_key']);
    } else {
        if ($chaveNova === '') return [null, 'Informe a chave de API.'];
        $chaveEnc = iaCriptografar($chaveNova);
    }
    if ($chaveEnc === '') return [null, 'Falha ao criptografar a chave (extensão openssl disponível?).'];

    $link = DBConnect();
    if ($id > 0) {
        $stmt = mysqli_prepare($link, "UPDATE ia_provedor SET nome=?, tipo_api=?, base_url=?, api_key_enc=?, modelo=?, prioridade=?, peso=?, ativo=?, timeout_s=? WHERE id=?");
        mysqli_stmt_bind_param($stmt, "sssssiiiii", $nome, $tipo, $baseUrl, $chaveEnc, $modelo, $prioridade, $peso, $ativo, $timeout, $id);
    } else {
        $stmt = mysqli_prepare($link, "INSERT INTO ia_provedor (nome, tipo_api, base_url, api_key_enc, modelo, prioridade, peso, ativo, timeout_s) VALUES (?,?,?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($stmt, "sssssiiii", $nome, $tipo, $baseUrl, $chaveEnc, $modelo, $prioridade, $peso, $ativo, $timeout);
    }
    $ok = mysqli_stmt_execute($stmt);
    $novoId = $id > 0 ? $id : mysqli_insert_id($link);
    $err = $ok ? null : mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);
    DBClose($link);
    return $ok ? [$novoId, null] : [null, 'Erro ao salvar: ' . $err];
}

function iaExcluirProvedor($id)
{
    $link = DBConnect();
    $stmt = mysqli_prepare($link, "DELETE FROM ia_provedor WHERE id = ?");
    $id = (int)$id;
    mysqli_stmt_bind_param($stmt, "i", $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    DBClose($link);
    return $ok;
}

function iaRegistrarResultado($id, $sucesso, $erro = null, $cooldownSegundos = 0)
{
    $link = DBConnect();
    $id = (int)$id;
    if ($sucesso) {
        $stmt = mysqli_prepare($link, "UPDATE ia_provedor SET falhas_consecutivas = 0, cooldown_ate = NULL, ultimo_erro = NULL, ultimo_sucesso = NOW() WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id);
    } else {
        $erro = mb_substr((string)$erro, 0, 500);
        $cooldownSegundos = (int)$cooldownSegundos;
        $stmt = mysqli_prepare($link, "UPDATE ia_provedor SET falhas_consecutivas = falhas_consecutivas + 1, ultimo_erro = ?, cooldown_ate = IF(? > 0, DATE_ADD(NOW(), INTERVAL ? SECOND), cooldown_ate) WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "siii", $erro, $cooldownSegundos, $cooldownSegundos, $id);
    }
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    DBClose($link);
}

// ---------------------------------------------------------------------------
// HTTP
// ---------------------------------------------------------------------------

function iaHttp($metodo, $url, $headers, $body = null, $timeout = 60)
{
    $t0 = microtime(true);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_TIMEOUT, (int)$timeout);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    if ($metodo === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        $headers[] = 'Content-Type: application/json';
    } else {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $resp = curl_exec($ch);
    $r = [
        'code' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'body' => $resp === false ? '' : $resp,
        'errno' => curl_errno($ch),
        'error' => curl_error($ch),
        'latency_ms' => (int)round((microtime(true) - $t0) * 1000),
    ];
    curl_close($ch);
    return $r;
}

function iaMensagemErroHttp($r, $tipo)
{
    if ($r['errno'] !== 0 || $r['code'] === 0) {
        return $r['errno'] === 28 ? 'Timeout aguardando resposta do provedor.' : 'Falha de conexão (' . $r['errno'] . '): ' . $r['error'];
    }
    $d = json_decode($r['body'], true);
    $msg = $d['error']['message'] ?? ($d['error'] ?? ($d['message'] ?? ''));
    if (is_array($msg)) $msg = json_encode($msg, JSON_UNESCAPED_UNICODE);
    return 'HTTP ' . $r['code'] . ($msg !== '' ? ': ' . mb_substr((string)$msg, 0, 300) : '');
}

function iaHeaders($p)
{
    switch ($p['tipo_api']) {
        case 'anthropic':
            return ['x-api-key: ' . $p['api_key'], 'Authorization: Bearer ' . $p['api_key'], 'anthropic-version: 2023-06-01'];
        case 'gemini':
            return ['x-goog-api-key: ' . $p['api_key']];
        default:
            return ['Authorization: Bearer ' . $p['api_key']];
    }
}

// ---------------------------------------------------------------------------
// Listagem de modelos (probe)
// ---------------------------------------------------------------------------

/** $p precisa de tipo_api, base_url, api_key. Retorna ['success','models'=>[['id','displayName']],'latencyMs',...] */
function iaListarModelos($p)
{
    $base = $p['base_url'];
    switch ($p['tipo_api']) {
        case 'anthropic': $url = $base . '/v1/models?limit=1000'; break;
        case 'gemini':    $url = $base . '/models?pageSize=1000'; break;
        default:          $url = $base . '/models';
    }
    $r = iaHttp('GET', $url, iaHeaders($p), null, 20);
    if ($r['errno'] !== 0 || $r['code'] !== 200) {
        return ['success' => false, 'error' => iaMensagemErroHttp($r, $p['tipo_api']), 'httpCode' => $r['code'], 'latencyMs' => $r['latency_ms']];
    }
    $d = json_decode($r['body'], true);
    $models = [];
    if ($p['tipo_api'] === 'gemini') {
        foreach (($d['models'] ?? []) as $m) {
            $id = str_replace('models/', '', $m['name'] ?? '');
            if ($id === '') continue;
            $methods = $m['supportedGenerationMethods'] ?? [];
            if ($methods && !in_array('generateContent', $methods, true)) continue;
            $models[] = ['id' => $id, 'displayName' => $m['displayName'] ?? $id];
        }
    } else {
        foreach (($d['data'] ?? ($d['models'] ?? [])) as $m) {
            $id = is_array($m) ? ($m['id'] ?? '') : (string)$m;
            if ($id === '') continue;
            $models[] = ['id' => $id, 'displayName' => (is_array($m) ? ($m['display_name'] ?? $m['name'] ?? $id) : $id)];
        }
    }
    return ['success' => true, 'total' => count($models), 'latencyMs' => $r['latency_ms'], 'models' => $models];
}

// ---------------------------------------------------------------------------
// Geração de JSON estruturado
// ---------------------------------------------------------------------------

function iaExtrairJson($texto)
{
    $texto = trim((string)$texto);
    if ($texto === '') return null;
    $d = json_decode($texto, true);
    if (is_array($d)) return $d;
    $texto = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $texto);
    $d = json_decode(trim($texto), true);
    if (is_array($d)) return $d;
    $i = strpos($texto, '{');
    $j = strrpos($texto, '}');
    if ($i !== false && $j !== false && $j > $i) {
        $d = json_decode(substr($texto, $i, $j - $i + 1), true);
        if (is_array($d)) return $d;
    }
    return null;
}

function iaInstrucaoSchema($props)
{
    $t = "\n\nResponda SOMENTE com um objeto JSON válido (sem markdown, sem texto extra) contendo exatamente as chaves abaixo, todas strings:\n";
    foreach ($props as $k => $desc) {
        $t .= "- \"{$k}\": {$desc}\n";
    }
    return $t;
}

/**
 * Chama um provedor e devolve ['success'=>bool,'data'=>array,'error'=>string,'httpCode'=>int,'latencyMs'=>int].
 * $props: [campo => descrição]. Todos os campos são obrigatórios.
 */
function iaGerarJson($p, $prompt, $props)
{
    $timeout = $p['timeout_s'] ?? 60;
    $base = $p['base_url'];
    $headers = iaHeaders($p);
    $modelo = $p['modelo'];
    $required = array_keys($props);

    switch ($p['tipo_api']) {
        case 'gemini':
            $schemaProps = [];
            foreach ($props as $k => $desc) $schemaProps[$k] = ['type' => 'string', 'description' => $desc];
            $gen = ['responseMimeType' => 'application/json', 'responseSchema' => ['type' => 'object', 'properties' => $schemaProps, 'required' => $required]];
            if (strpos($modelo, '2.5') !== false) $gen['thinkingConfig'] = ['thinkingBudget' => 0];
            $r = iaHttp('POST', $base . '/models/' . rawurlencode($modelo) . ':generateContent', $headers,
                ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => $gen], $timeout);
            $extrair = function ($d) { return $d['candidates'][0]['content']['parts'][0]['text'] ?? ''; };
            break;

        case 'anthropic':
            $r = iaHttp('POST', $base . '/v1/messages', $headers, [
                'model' => $modelo,
                'max_tokens' => 4096,
                'messages' => [['role' => 'user', 'content' => $prompt . iaInstrucaoSchema($props)]],
            ], $timeout);
            $extrair = function ($d) {
                $t = '';
                foreach (($d['content'] ?? []) as $b) {
                    if (($b['type'] ?? '') === 'text') $t .= $b['text'];
                }
                return $t;
            };
            break;

        default: // openai
            $payload = [
                'model' => $modelo,
                'messages' => [['role' => 'user', 'content' => $prompt . iaInstrucaoSchema($props)]],
                'response_format' => ['type' => 'json_object'],
            ];
            $r = iaHttp('POST', $base . '/chat/completions', $headers, $payload, $timeout);
            if ($r['code'] === 400) { // provedor pode não suportar response_format
                unset($payload['response_format']);
                $r = iaHttp('POST', $base . '/chat/completions', $headers, $payload, $timeout);
            }
            $extrair = function ($d) { return $d['choices'][0]['message']['content'] ?? ''; };
    }

    $res = ['success' => false, 'httpCode' => $r['code'], 'latencyMs' => $r['latency_ms']];
    if ($r['errno'] !== 0 || $r['code'] !== 200) {
        $res['error'] = iaMensagemErroHttp($r, $p['tipo_api']);
        return $res;
    }
    $texto = $extrair(json_decode($r['body'], true) ?: []);
    $data = iaExtrairJson($texto);
    if (!$data) {
        $res['error'] = 'Resposta não pôde ser interpretada como JSON.';
        return $res;
    }
    foreach ($required as $k) {
        if (!isset($data[$k]) || !is_string($data[$k]) || trim($data[$k]) === '') {
            $res['error'] = "Resposta JSON sem o campo obrigatório '{$k}'.";
            return $res;
        }
    }
    $res['success'] = true;
    $res['data'] = $data;
    return $res;
}

// ---------------------------------------------------------------------------
// Seleção (fallback / balanceamento) e orquestração
// ---------------------------------------------------------------------------

function iaOrdenarProvedores($lista, $estrategia)
{
    $agora = time();
    $aptos = array_values(array_filter($lista, function ($p) use ($agora) {
        return empty($p['cooldown_ate']) || strtotime($p['cooldown_ate']) <= $agora;
    }));
    $emCooldown = array_values(array_filter($lista, function ($p) use ($agora) {
        return !empty($p['cooldown_ate']) && strtotime($p['cooldown_ate']) > $agora;
    }));

    if ($estrategia === 'balanceado') {
        $ordem = [];
        $pool = $aptos;
        while ($pool) {
            $soma = array_sum(array_column($pool, 'peso'));
            $sorteio = mt_rand(1, max(1, $soma));
            $acum = 0;
            foreach ($pool as $i => $p) {
                $acum += $p['peso'];
                if ($sorteio <= $acum) {
                    $ordem[] = $p;
                    array_splice($pool, $i, 1);
                    break;
                }
            }
        }
        $aptos = $ordem;
    }
    // provedores em cooldown ficam por último (última tentativa se todos falharem)
    return array_merge($aptos, $emCooldown);
}

function iaCooldownPorFalha($resultado, $falhasAnteriores)
{
    $code = (int)($resultado['httpCode'] ?? 0);
    if ($code === 401 || $code === 403) return 600;
    return min(600, 60 * ($falhasAnteriores + 1));
}

/**
 * Gera JSON usando os provedores ativos com fallback.
 * Retorna ['success','data','provedor','modelo','erros'=>[]].
 */
function iaGerarComFallback($prompt, $props, $estrategia = 'fallback')
{
    $lista = iaListarProvedores(true, true);
    if (empty($lista)) {
        return ['success' => false, 'erros' => ['Nenhum provedor de IA ativo cadastrado.']];
    }
    $erros = [];
    foreach (iaOrdenarProvedores($lista, $estrategia) as $p) {
        if (empty($p['api_key'])) {
            $erros[] = "{$p['nome']}: chave ausente/ilegível (verifique IA_ENC_KEY).";
            continue;
        }
        $r = iaGerarJson($p, $prompt, $props);
        if ($r['success']) {
            iaRegistrarResultado($p['id'], true);
            return ['success' => true, 'data' => $r['data'], 'provedor' => $p['nome'], 'modelo' => $p['modelo'], 'erros' => $erros];
        }
        $erros[] = "{$p['nome']} ({$p['modelo']}): {$r['error']}";
        iaRegistrarResultado($p['id'], false, $r['error'], iaCooldownPorFalha($r, $p['falhas_consecutivas']));
    }
    return ['success' => false, 'erros' => $erros];
}
