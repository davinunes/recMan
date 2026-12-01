<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$usuarioIdConselho = $_SESSION['user_id'] ?? ($_SESSION['usuario_id'] ?? 1);
// Liberar lock de sessão imediatamente para não bloquear outras requisições AJAX da tela
session_write_close();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . "/classes/database.php";
require_once __DIR__ . "/classes/vds_auth_service.php";
require_once __DIR__ . "/classes/vds_ocorrencia_service.php";

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = max(1, (int)($_GET['limit'] ?? 20));
$mode = $_GET['mode'] ?? 'page'; // 'page' (paginação progressiva) ou 'poll' (checagem de 1 min)

// 1. Descarregar confirmações de leitura pendentes do conselheiro em segundo plano
$flushedReads = vds_flush_pending_reads($usuarioIdConselho);

// 2. Consultar a página especificada de não lidos (Lida=0, order=desc) diretamente na VDS API
$resPratico = vds_get_ocorrencias_pratico($usuarioIdConselho, $limit, $page);
$items = $resPratico['items'] ?? [];
$totalRegs = (int)($resPratico['totalRegs'] ?? 0);
$hasMore = !empty($resPratico['hasMore']);

// Mapear duplicidades e notas internas para enriquecer os cards injetados via AJAX
$now = date('Y-m-d H:i:s');
$link = DBConnect();
vds_ensure_duplicadas_table_exists($link);

$mapaDup = [];
if (!empty($items)) {
    $idsInt = array_filter(array_map(function($x) { return (int)($x['id'] ?? 0); }, $items));
    if (!empty($idsInt)) {
        $inList = implode(',', $idsInt);
        $resD = @mysqli_query($link, "SELECT ocorrencia_id_principal, ocorrencia_id_duplicada FROM ocorrencia_duplicadas WHERE ocorrencia_id_principal IN ({$inList}) OR ocorrencia_id_duplicada IN ({$inList})");
        if ($resD) {
            while ($rD = mysqli_fetch_assoc($resD)) {
                $mapaDup[(int)$rD['ocorrencia_id_duplicada']]['eh_duplicada'] = true;
                $mapaDup[(int)$rD['ocorrencia_id_principal']]['possui_duplicadas'] = true;
            }
        }
        $resN = @mysqli_query($link, "SELECT ocorrencia_id, MAX(created_at) as max_nota FROM ocorrencia_notas_internas WHERE ocorrencia_id IN ({$inList}) GROUP BY ocorrencia_id");
        if ($resN) {
            $mapaNotas = [];
            while ($rN = mysqli_fetch_assoc($resN)) {
                $mapaNotas[(int)$rN['ocorrencia_id']] = $rN['max_nota'];
            }
            foreach ($items as &$itN) {
                $idN = (int)($itN['id'] ?? 0);
                if (isset($mapaNotas[$idN])) {
                    $itN['max_nota_interna'] = $mapaNotas[$idN];
                }
            }
            unset($itN);
        }
    }
}

// Pré-calcular delays e flag de duplicidade de cada ocorrência para renderização imediata na sidebar do frontend
foreach ($items as &$it) {
    $idIt = (int)($it['id'] ?? 0);
    $it['delays'] = vds_calcular_delays_ocorrencia($it);
    $it['has_dup'] = !empty($mapaDup[$idIt]);
    $it['eh_duplicada'] = !empty($mapaDup[$idIt]['eh_duplicada']);
}
unset($it);

// 3. Registrar a data da última sincronização bem-sucedida
if (!empty($resPratico['success'])) {
    $stmtUp = mysqli_prepare($link, "INSERT INTO vds_uuid_mapping (entidade_tipo, chave_local, uuid_remoto, dados_extras_json) VALUES ('controle', 'ultima_sincronizacao_ocorrencias', ?, ?) ON DUPLICATE KEY UPDATE uuid_remoto = VALUES(uuid_remoto), dados_extras_json = VALUES(dados_extras_json)");
    if ($stmtUp) {
        $jsonInfo = json_encode(['last_sync' => $now, 'by_user' => $usuarioIdConselho, 'total_regs' => $totalRegs, 'page' => $page, 'mode' => $mode], JSON_UNESCAPED_UNICODE);
        mysqli_stmt_bind_param($stmtUp, "ss", $now, $jsonInfo);
        mysqli_stmt_execute($stmtUp);
        mysqli_stmt_close($stmtUp);
    }
}
DBClose($link);

echo json_encode([
    'success' => $resPratico['success'] ?? false,
    'mode' => $mode,
    'count' => count($items),
    'page' => $page,
    'limit' => $limit,
    'totalRegs' => $totalRegs,
    'hasMore' => $hasMore,
    'lastSync' => $now,
    'flushedReads' => $flushedReads,
    'message' => $resPratico['message'] ?? null,
    'items' => $items,
    'debug' => $resPratico['debug'] ?? []
], JSON_UNESCAPED_UNICODE);
