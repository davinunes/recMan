<?php
/**
 * Migração: tabela de provedores de IA (OpenAI-compatível, Anthropic-compatível, Gemini).
 * As chaves são armazenadas criptografadas (AES-256-GCM) em api_key_enc.
 *
 * Se a tabela estiver vazia e existir `gemini_api_key` em config_sistema, importa
 * a configuração atual do Gemini como o primeiro provedor.
 *
 * Execução: php migrates/migrate_ia_provedor.php
 */
require_once __DIR__ . "/../classes/repositorio.php";
require_once __DIR__ . "/../classes/ia_service.php";

echo "Iniciando migração da tabela ia_provedor...\n";

$link = DBConnect();

$sql = "CREATE TABLE IF NOT EXISTS ia_provedor (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    tipo_api ENUM('openai','anthropic','gemini') NOT NULL,
    base_url VARCHAR(255) NOT NULL,
    api_key_enc TEXT NOT NULL,
    modelo VARCHAR(150) NOT NULL,
    prioridade INT NOT NULL DEFAULT 10,
    peso INT NOT NULL DEFAULT 1,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    timeout_s INT NOT NULL DEFAULT 60,
    falhas_consecutivas INT NOT NULL DEFAULT 0,
    cooldown_ate DATETIME NULL,
    ultimo_erro VARCHAR(500) NULL,
    ultimo_sucesso DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_ativo_prioridade (ativo, prioridade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($link, $sql)) {
    echo "[OK] Tabela ia_provedor verificada/criada.\n";
} else {
    echo "[ERRO] " . mysqli_error($link) . "\n";
    exit(1);
}
DBClose($link);

if (empty(iaListarProvedores(false))) {
    $chave = getConfigSistema('gemini_api_key');
    if (!empty($chave)) {
        $modelo = getConfigSistema('gemini_modelo') ?: 'gemini-2.5-flash';
        list($id, $erro) = iaSalvarProvedor([
            'nome' => 'Gemini (importado)',
            'tipo_api' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'api_key' => $chave,
            'modelo' => $modelo,
            'prioridade' => 10,
            'peso' => 1,
            'ativo' => 1,
            'timeout_s' => 60,
        ]);
        echo $id ? "[OK] Gemini atual importado como provedor #{$id}.\n" : "[AVISO] Não foi possível importar o Gemini: {$erro}\n";
    } else {
        echo "[INFO] Nenhuma chave Gemini legada no banco; nada a importar.\n";
    }
}

if (getConfigSistema('ia_estrategia') === null) {
    upsertConfigSistema('ia_estrategia', 'fallback');
}
echo "Migração concluída.\n";
