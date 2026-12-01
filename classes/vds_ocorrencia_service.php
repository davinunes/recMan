<?php

require_once __DIR__ . "/database.php";
require_once __DIR__ . "/vds_auth_service.php";

define('VDS_TEST_PROTOCOL', '259564');
define('VDS_TEST_MODE', false);

/**
 * Limpa e formata texto de mensagem evitando exibição de tags HTML brutas como <br/>.
 */
function vds_format_mensagem_text($text) {
    if (!$text) return '';
    $clean = preg_replace('/<br\s*\/?>/i', "\n", $text);
    $clean = preg_replace('/<\/p>/i', "\n", $clean);
    $clean = strip_tags($clean);
    return nl2br(htmlspecialchars(trim($clean)));
}

/**
 * Consulta a lista de ocorrências da VDS e sincroniza na tabela `ocorrencias`.
 */
/**
 * Consulta a lista de ocorrências da VDS e sincroniza na tabela `ocorrencias`.
 * Utiliza o limit=10 e checagem de totalRegs para requisições ultra-rápidas sem timeout.
 */
function vds_sync_ocorrencias($condominioUuid = null, $usuarioIdConselho = null, $maxPages = 2, $limitPerPage = 10) {
    // Para sincronização automática global, priorizar o token do condomínio/sistema
    $token = vds_get_token(null);
    if (!$token) {
        $token = vds_get_token($usuarioIdConselho);
    }
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para sincronização.'];
    }

    $link = DBConnect();
    $count = 0;
    $insertedCount = 0;
    $totalRegs = 0;

    for ($page = 1; $page <= $maxPages; $page++) {
        $url = VDS_BASE_URL . '/ocorrencia?page=' . $page . '&limit=' . (int)$limitPerPage . '&sortBy=dtExibicao&order=desc&Caixa=0&Lida=9';
        if ($condominioUuid) {
            $url .= '&Condominio.Uuid=' . urlencode($condominioUuid);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Origin: ' . VDS_ORIGIN_HEADER
            ]
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 401) {
            vds_mark_token_expired($token);
            if ($count === 0) {
                DBClose($link);
                return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao sincronizar ocorrências.'];
            }
            break;
        }

        if ($httpCode !== 200 || !$response) {
            if ($count === 0) {
                DBClose($link);
                return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro ao consultar ocorrências da VDS.'];
            }
            break;
        }

        $data = json_decode($response, true);
        $items = $data['regs'] ?? ($data['items'] ?? ($data['data'] ?? (is_array($data) ? $data : [])));
        $totalRegs = (int)($data['totalRegs'] ?? ($data['total'] ?? $totalRegs));

        if (empty($items)) {
            break;
        }

        foreach ($items as $item) {
            $ocoId = (int)($item['ocorrenciaId'] ?? ($item['id'] ?? 0));
            $protocolo = $item['protocolo'] ?? ($item['Protocolo'] ?? null);
            $uuidRemoto = $item['uuid'] ?? ($item['uuid_remoto'] ?? null);

            $bloco = null;
            $unidade = null;
            $cargoStr = $item['cargo'] ?? '';
            if (preg_match('/Bl(?:oco|\.)\s*([A-Za-z0-9]+)\s*-\s*(\d+)/i', $cargoStr, $bu)) {
                $bloco = trim($bu[1]);
                $unidade = trim($bu[2]);
            }
            if (empty($bloco)) { $bloco = 'Z'; }
            if (empty($unidade)) { $unidade = '999'; }

            $rawDt = $item['dtExibicao'] ?? ($item['abertura'] ?? null);
            if ($rawDt && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $rawDt, $m)) {
                $abertura = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
            } elseif ($rawDt && preg_match('/^\d{4}-\d{2}-\d{2}/', $rawDt)) {
                $abertura = date('Y-m-d H:i:s', strtotime($rawDt));
            } else {
                $abertura = date('Y-m-d H:i:s');
            }

            $ocoTipo = (int)($item['tipoId'] ?? ($item['tipo'] ?? ($item['ocoTipo'] ?? 115)));
            $status = $item['statusNome'] ?? ($item['statusStr'] ?? ($item['status'] ?? 'Aberto'));

            if (!$protocolo && !$uuidRemoto && !$ocoId) continue;

            $stmtFind = mysqli_prepare($link, "SELECT id FROM ocorrencias WHERE id = ? OR protocolo_vds = ? OR uuid_remoto = ? OR id = ? LIMIT 1");
            $protoStr = (string)($protocolo ?? $ocoId);
            $protoInt = (int)$protoStr;
            $uuidStr = (string)$uuidRemoto;
            mysqli_stmt_bind_param($stmtFind, "issi", $ocoId, $protoStr, $uuidStr, $protoInt);
            mysqli_stmt_execute($stmtFind);
            $resFind = mysqli_stmt_get_result($stmtFind);
            $rowFind = mysqli_fetch_assoc($resFind);
            mysqli_stmt_close($stmtFind);

            $jsonEncoded = json_encode($item, JSON_UNESCAPED_UNICODE);

            if ($rowFind) {
                $blocoReal = ($bloco !== 'Z') ? $bloco : null;
                $unidadeReal = ($unidade !== '999') ? $unidade : null;
                $stmtUp = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), status = ?, dados_json = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmtUp, "ssissssi", $uuidStr, $protoStr, $ocoTipo, $blocoReal, $unidadeReal, $status, $jsonEncoded, $rowFind['id']);
                mysqli_stmt_execute($stmtUp);
                mysqli_stmt_close($stmtUp);
            } else {
                if ($ocoId > 0) {
                    $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencias (id, abertura, bloco, unidade, status, uuid_remoto, protocolo_vds, oco_tipo, dados_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmtIns, "issssssis", $ocoId, $abertura, $bloco, $unidade, $status, $uuidStr, $protoStr, $ocoTipo, $jsonEncoded);
                } else {
                    $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencias (abertura, bloco, unidade, status, uuid_remoto, protocolo_vds, oco_tipo, dados_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmtIns, "ssssssis", $abertura, $bloco, $unidade, $status, $uuidStr, $protoStr, $ocoTipo, $jsonEncoded);
                }
                mysqli_stmt_execute($stmtIns);
                mysqli_stmt_close($stmtIns);
                $insertedCount++;
            }

            // Mapear unidade na vds_uuid_mapping se houver bloco e unidade
            if ($bloco && $unidade && !empty($item['unidade']['uuid'])) {
                $chave = strtoupper($bloco) . ":" . trim($unidade);
                $stmtMap = mysqli_prepare($link, "INSERT INTO vds_uuid_mapping (entidade_tipo, chave_local, uuid_remoto) VALUES ('unidade', ?, ?) ON DUPLICATE KEY UPDATE uuid_remoto = VALUES(uuid_remoto)");
                $uUuid = $item['unidade']['uuid'];
                mysqli_stmt_bind_param($stmtMap, "ss", $chave, $uUuid);
                mysqli_stmt_execute($stmtMap);
                mysqli_stmt_close($stmtMap);
            }

            $count++;
        }

        if ($totalRegs > 0 && ($page * $limitPerPage >= $totalRegs)) {
            break;
        }
    }

    DBClose($link);
    return ['success' => true, 'count' => $count, 'inserted' => $insertedCount, 'totalRegs' => $totalRegs];
}

/**
 * Retorna os detalhes de uma ocorrência (histórico de eventos e notas internas).
 * Se a ocorrência legada não possui uuid_remoto ou não existe localmente, busca na VDS pelo protocolo para resolver o UUID e sincronizar.
 */
function vds_get_ocorrencia_detalhe($ocorrenciaId, $usuarioIdConselho = null) {
    $debug = [
        'input_ocorrencia_id' => $ocorrenciaId,
        'usuario_id_conselho' => $usuarioIdConselho,
        'local_found' => false,
        'token_found' => false,
        'search_api_called' => false,
        'search_url' => null,
        'search_http_code' => null,
        'search_raw_response' => null,
        'detail_api_called' => false,
        'detail_url' => null,
        'detail_http_code' => null,
        'detail_raw_response' => null,
        'error_log' => []
    ];

    $link = DBConnect();

    // 1. Tentar buscar no banco local por ID (numérico) ou por protocolo_vds (string)
    $stmt = mysqli_prepare($link, "SELECT * FROM ocorrencias WHERE id = ? OR protocolo_vds = ? LIMIT 1");
    $ocoInt = (int)$ocorrenciaId;
    $ocoStr = (string)$ocorrenciaId;
    mysqli_stmt_bind_param($stmt, "is", $ocoInt, $ocoStr);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $ocorrencia = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if ($ocorrencia) {
        $debug['local_found'] = true;
        $debug['local_record'] = $ocorrencia;

        // Auto-corrigir bloco/unidade se estão com fallback Z/999 — parsear do cargo no dados_json
        if (($ocorrencia['bloco'] === 'Z' || $ocorrencia['unidade'] === '999') && !empty($ocorrencia['dados_json'])) {
            $dadosJson = json_decode($ocorrencia['dados_json'], true);
            $cargoStr = $dadosJson['cargo'] ?? '';
            if (preg_match('/Bl(?:oco|\.)\s*([A-Za-z0-9]+)\s*-\s*(\d+)/i', $cargoStr, $bu)) {
                $blocoCorrigido = trim($bu[1]);
                $unidadeCorrigida = trim($bu[2]);
                $stmtFix = mysqli_prepare($link, "UPDATE ocorrencias SET bloco = ?, unidade = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmtFix, "ssi", $blocoCorrigido, $unidadeCorrigida, $ocorrencia['id']);
                mysqli_stmt_execute($stmtFix);
                mysqli_stmt_close($stmtFix);
                $ocorrencia['bloco'] = $blocoCorrigido;
                $ocorrencia['unidade'] = $unidadeCorrigida;
                $debug['bloco_unidade_corrigido'] = true;
            }
        }
    }

    $token = vds_get_token($usuarioIdConselho);
    $debug['token_found'] = !empty($token);
    if (!$token) {
        $debug['error_log'][] = 'Token da VDS não encontrado no banco (vds_tokens). Faça login em Configurações.';
    }

    // 2. Se a ocorrência não existe no banco ou não tem uuid_remoto, consulta na VDS por Protocolo ou ID
    if ((!$ocorrencia || empty($ocorrencia['uuid_remoto'])) && $token) {
        $protoSearch = !empty($ocorrencia['protocolo_vds']) ? trim((string)$ocorrencia['protocolo_vds']) : trim((string)$ocoStr);
        if (!empty($protoSearch)) {
            // IDs internos da VDS e legados possuem 8 ou mais dígitos, enquanto números de protocolo possuem até 7 dígitos (geralmente 4 a 6)
            $isLargeId = (is_numeric($protoSearch) && strlen($protoSearch) >= 8);
            $debug['search_is_large_id'] = $isLargeId;
            $debug['search_identifier'] = $protoSearch;

            $execQuickCurl = function($urlPath) use ($token) {
                $ch = curl_init(VDS_BASE_URL . $urlPath);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 8,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_HTTPHEADER => [
                        'Authorization: Bearer ' . $token,
                        'Origin: ' . VDS_ORIGIN_HEADER
                    ]
                ]);
                $resp = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);
                return ['code' => $code, 'err' => $err, 'json' => $resp ? json_decode($resp, true) : null, 'raw' => $resp];
            };

            $item = null;

            if ($isLargeId) {
                // Se for ID longo (>= 8 dígitos), busca especificamente por ID para não contaminar a busca de protocolo
                $debug['search_api_called'] = true;
                $debug['search_url'] = VDS_BASE_URL . '/ocorrencia/' . urlencode($protoSearch);

                // Tentativa 1: GET direto por ID no endpoint de detalhe
                $r1 = $execQuickCurl('/ocorrencia/' . urlencode($protoSearch));
                $debug['search_http_code'] = $r1['code'];
                if ($r1['code'] === 401) {
                    vds_mark_token_expired($token);
                }
                if ($r1['code'] === 200 && is_array($r1['json'])) {
                    $candId = (int)($r1['json']['ocorrenciaId'] ?? ($r1['json']['id'] ?? 0));
                    if ($candId === (int)$protoSearch || !empty($r1['json']['uuid'])) {
                        $item = $r1['json'];
                    }
                }

                // Tentativa 2: Busca por query param ocorrenciaId= na listagem
                if (!$item) {
                    $r2 = $execQuickCurl('/ocorrencia?page=1&limit=5&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&ocorrenciaId=' . urlencode($protoSearch));
                    if ($r2['code'] === 200 && is_array($r2['json'])) {
                        $regs = $r2['json']['regs'] ?? ($r2['json']['items'] ?? []);
                        foreach ($regs as $cand) {
                            $candId = (int)($cand['ocorrenciaId'] ?? ($cand['id'] ?? 0));
                            if ($candId === (int)$protoSearch) {
                                $item = $cand;
                                break;
                            }
                        }
                    }
                }
            } else {
                // Se for Protocolo (<= 7 dígitos), busca filtrando pelo parâmetro Protocolo
                $urlSearch = VDS_BASE_URL . '/ocorrencia?page=1&limit=20&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&Protocolo=' . urlencode($protoSearch);
                $debug['search_api_called'] = true;
                $debug['search_url'] = $urlSearch;

                $rProto = $execQuickCurl('/ocorrencia?page=1&limit=20&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&Protocolo=' . urlencode($protoSearch));
                $debug['search_http_code'] = $rProto['code'];
                $debug['search_raw_response'] = $rProto['raw'];
                if ($rProto['err']) {
                    $debug['error_log'][] = "Erro cURL na busca de protocolo: {$rProto['err']}";
                }
                if ($rProto['code'] === 401) {
                    vds_mark_token_expired($token);
                }

                if ($rProto['code'] === 200 && is_array($rProto['json'])) {
                    $regsSearch = $rProto['json']['regs'] ?? ($rProto['json']['items'] ?? []);
                    $debug['search_regs_count'] = count($regsSearch);

                    // Validação estrita: Percorre os registros e só aceita aquele que realmente bate com o protocolo buscado
                    $protoLimpo = ltrim($protoSearch, '0');
                    foreach ($regsSearch as $cand) {
                        $candProto = trim((string)($cand['protocolo'] ?? ($cand['Protocolo'] ?? '')));
                        $candProtoLimpo = ltrim($candProto, '0');
                        $candId = (int)($cand['ocorrenciaId'] ?? ($cand['id'] ?? 0));

                        if ($candProto === $protoSearch || ($protoLimpo !== '' && $candProtoLimpo === $protoLimpo) || $candId === (int)$protoSearch) {
                            $item = $cand;
                            break;
                        }
                    }

                    if (!$item && !empty($regsSearch)) {
                        $debug['error_log'][] = "Aviso: A API da VDS retornou " . count($regsSearch) . " ocorrência(s), mas nenhuma coincidiu com o protocolo buscado #{$protoSearch}. Descartado para evitar contaminação cruzada.";
                    }
                }
            }

            if (!empty($item)) {
                $realOcoId = (int)($item['ocorrenciaId'] ?? ($item['id'] ?? 0));
                $realProtocolo = $item['protocolo'] ?? $protoSearch;
                $realUuid = $item['uuid'] ?? null;
                
                // Parsear bloco e unidade do campo 'cargo'
                $bloco = null;
                $unidade = null;
                $cargoStr = $item['cargo'] ?? '';
                if (preg_match('/Bl(?:oco|\.)\s*([A-Za-z0-9]+)\s*-\s*(\d+)/i', $cargoStr, $bu)) {
                    $bloco = trim($bu[1]);
                    $unidade = trim($bu[2]);
                }
                if (empty($bloco)) { $bloco = 'Z'; }
                if (empty($unidade)) { $unidade = '999'; }

                // Prioriza dthora (data real de abertura da VDS) em vez de dtExibicao (que é a última mensagem)
                $rawDt = $item['dthora'] ?? ($item['dtini'] ?? ($item['dtExibicao'] ?? null));
                if ($rawDt && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $rawDt, $m)) {
                    $abertura = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
                } elseif ($rawDt && preg_match('/^\d{4}-\d{2}-\d{2}/', $rawDt)) {
                    $abertura = date('Y-m-d H:i:s', strtotime($rawDt));
                } else {
                    $abertura = date('Y-m-d H:i:s');
                }

                $ocoTipo = (int)($item['tipoId'] ?? ($item['tipo'] ?? 115));
                $status = $item['statusNome'] ?? 'Aberto';
                $jsonEnc = json_encode($item, JSON_UNESCAPED_UNICODE);

                if ($ocorrencia) {
                    // Atualizar dados remotos, data real de abertura e corrigir bloco/unidade se necessário
                    $blocoReal = ($bloco !== 'Z') ? $bloco : null;
                    $unidadeReal = ($unidade !== '999') ? $unidade : null;
                    $stmtUp = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), dados_json = ?, abertura = ? WHERE id = ?");
                    mysqli_stmt_bind_param($stmtUp, "ssissssi", $realUuid, $realProtocolo, $ocoTipo, $blocoReal, $unidadeReal, $jsonEnc, $abertura, $ocorrencia['id']);
                    if (!mysqli_stmt_execute($stmtUp)) {
                        $debug['error_log'][] = "Erro MySQL UPDATE: " . mysqli_stmt_error($stmtUp);
                    }
                    mysqli_stmt_close($stmtUp);

                    $ocorrencia['uuid_remoto'] = $realUuid;
                    $ocorrencia['protocolo_vds'] = $realProtocolo;
                    $ocorrencia['oco_tipo'] = $ocoTipo;
                    $ocorrencia['dados_json'] = $jsonEnc;
                    $ocorrencia['abertura'] = $abertura;
                    if ($blocoReal) { $ocorrencia['bloco'] = $blocoReal; }
                    if ($unidadeReal) { $ocorrencia['unidade'] = $unidadeReal; }
                } else {
                    $stmtCheck = mysqli_prepare($link, "SELECT id FROM ocorrencias WHERE id = ? LIMIT 1");
                    mysqli_stmt_bind_param($stmtCheck, "i", $realOcoId);
                    mysqli_stmt_execute($stmtCheck);
                    $resCheck = mysqli_stmt_get_result($stmtCheck);
                    $rowCheck = mysqli_fetch_assoc($resCheck);
                    mysqli_stmt_close($stmtCheck);

                    if ($rowCheck) {
                        $stmtUp = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), dados_json = ?, abertura = ? WHERE id = ?");
                        $blocoReal2 = ($bloco !== 'Z') ? $bloco : null;
                        $unidadeReal2 = ($unidade !== '999') ? $unidade : null;
                        mysqli_stmt_bind_param($stmtUp, "ssissssi", $realUuid, $realProtocolo, $ocoTipo, $blocoReal2, $unidadeReal2, $jsonEnc, $abertura, $realOcoId);
                        if (!mysqli_stmt_execute($stmtUp)) {
                            $debug['error_log'][] = "Erro MySQL UPDATE (rowCheck): " . mysqli_stmt_error($stmtUp);
                        }
                        mysqli_stmt_close($stmtUp);
                        $targetId = $realOcoId;
                    } else {
                        if ($realOcoId > 0) {
                            $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencias (id, abertura, bloco, unidade, status, uuid_remoto, protocolo_vds, oco_tipo, dados_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                            mysqli_stmt_bind_param($stmtIns, "issssssis", $realOcoId, $abertura, $bloco, $unidade, $status, $realUuid, $realProtocolo, $ocoTipo, $jsonEnc);
                        } else {
                            $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencias (abertura, bloco, unidade, status, uuid_remoto, protocolo_vds, oco_tipo, dados_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                            mysqli_stmt_bind_param($stmtIns, "ssssssis", $abertura, $bloco, $unidade, $status, $realUuid, $realProtocolo, $ocoTipo, $jsonEnc);
                        }
                        if (!mysqli_stmt_execute($stmtIns)) {
                            $debug['error_log'][] = "Erro MySQL INSERT ocorrencia: " . mysqli_stmt_error($stmtIns);
                        }
                        $targetId = ($realOcoId > 0) ? $realOcoId : mysqli_insert_id($link);
                        mysqli_stmt_close($stmtIns);
                    }

                    $stmtFetch = mysqli_prepare($link, "SELECT * FROM ocorrencias WHERE id = ? LIMIT 1");
                    mysqli_stmt_bind_param($stmtFetch, "i", $targetId);
                    mysqli_stmt_execute($stmtFetch);
                    $resFetch = mysqli_stmt_get_result($stmtFetch);
                    $ocorrencia = mysqli_fetch_assoc($resFetch);
                    mysqli_stmt_close($stmtFetch);
                }
            } else {
                $debug['error_log'][] = "Identificador '{$protoSearch}' não localizado com correspondência exata na VDS.";
            }
        }
    }

    if (!$ocorrencia) {
        DBClose($link);
        return [
            'local' => null,
            'notasInternas' => [],
            'tagsUnidades' => [],
            'remoteData' => null,
            'debug' => $debug
        ];
    }

    // 3. Buscar Notas Internas locais do Conselho (incluindo avatar do usuário local)
    $sqlNotas = "SELECT n.*, u.avatar as conselheiro_avatar, u.nome as usuario_nome_db FROM ocorrencia_notas_internas n LEFT JOIN usuarios u ON u.id = n.conselheiro_id WHERE n.ocorrencia_id = ? ORDER BY n.created_at ASC";
    $stmtNotas = @mysqli_prepare($link, $sqlNotas);
    if (!$stmtNotas) {
        $sqlNotas = "SELECT n.*, u.avatar as conselheiro_avatar, u.nome as usuario_nome_db FROM ocorrencia_notas_internas n LEFT JOIN conselho.usuarios u ON u.id = n.conselheiro_id WHERE n.ocorrencia_id = ? ORDER BY n.created_at ASC";
        $stmtNotas = @mysqli_prepare($link, $sqlNotas);
    }
    if (!$stmtNotas) {
        $stmtNotas = mysqli_prepare($link, "SELECT * FROM ocorrencia_notas_internas WHERE ocorrencia_id = ? ORDER BY created_at ASC");
    }
    mysqli_stmt_bind_param($stmtNotas, "i", $ocorrencia['id']);
    mysqli_stmt_execute($stmtNotas);
    $resNotas = mysqli_stmt_get_result($stmtNotas);
    $notasInternas = [];
    while ($n = mysqli_fetch_assoc($resNotas)) {
        if (!empty($n['usuario_nome_db'])) {
            $n['conselheiro_nome'] = $n['usuario_nome_db'];
        }
        $notasInternas[] = $n;
    }
    mysqli_stmt_close($stmtNotas);

    // 4. Buscar Tags de Unidades vinculadas
    $stmtTags = mysqli_prepare($link, "SELECT * FROM ocorrencia_unidade_tag WHERE ocorrencia_id = ?");
    mysqli_stmt_bind_param($stmtTags, "i", $ocorrencia['id']);
    mysqli_stmt_execute($stmtTags);
    $resTags = mysqli_stmt_get_result($stmtTags);
    $tagsUnidades = [];
    while ($t = mysqli_fetch_assoc($resTags)) {
        $tagsUnidades[] = $t;
    }
    mysqli_stmt_close($stmtTags);

    DBClose($link);

    // 5. Buscar os detalhes reais de eventos na API VDS via HTTP GET /ocorrencia/{uuid}
    $remoteData = null;
    $uuidRemoto = $ocorrencia['uuid_remoto'] ?? null;

    if ($uuidRemoto && $token) {
        $urlDetail = VDS_BASE_URL . '/ocorrencia/' . urlencode($uuidRemoto);
        $debug['detail_api_called'] = true;
        $debug['detail_url'] = $urlDetail;

        $ch = curl_init($urlDetail);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Origin: ' . VDS_ORIGIN_HEADER
            ]
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $detailCurlErr = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 401) {
            vds_mark_token_expired($token);
        }

        $debug['detail_http_code'] = $httpCode;
        $debug['detail_raw_response'] = $response;
        if ($detailCurlErr) {
            $debug['error_log'][] = "Erro cURL nos detalhes da ocorrência: {$detailCurlErr}";
        }

        if ($httpCode === 200 && $response) {
            $remoteData = json_decode($response, true);
        } else {
            $debug['error_log'][] = "HTTP {$httpCode} ao buscar detalhes /ocorrencia/{$uuidRemoto}.";
        }
    } else {
        if (empty($uuidRemoto)) {
            $debug['error_log'][] = "uuid_remoto está vazio na ocorrência local ID {$ocorrencia['id']}.";
        }
    }

    // 6. Consultar vínculos de duplicidade
    $duplicidades = vds_get_duplicidades_ocorrencia($ocorrencia['id']);

    // 7. Extrair eventos remotos consolidados para cálculo de delay
    $eventosParaDelay = [];
    if (!empty($remoteData)) {
        if (isset($remoteData['eventos']) && is_array($remoteData['eventos'])) {
            $eventosParaDelay = $remoteData['eventos'];
        } elseif (isset($remoteData['regs']) && is_array($remoteData['regs'])) {
            $eventosParaDelay = $remoteData['regs'];
        } elseif (isset($remoteData['data']['eventos']) && is_array($remoteData['data']['eventos'])) {
            $eventosParaDelay = $remoteData['data']['eventos'];
        } elseif (is_array($remoteData) && isset($remoteData[0])) {
            $eventosParaDelay = $remoteData;
        }
    }

    $delays = vds_calcular_delays_ocorrencia($ocorrencia, $eventosParaDelay, $notasInternas);

    // Persistir timestamp da última interação e auto-curar abertura no banco para manter paridade na listagem analítica
    if (!empty($ocorrencia['id'])) {
        $fieldsSync = [];
        $paramsSync = [];
        $typesSync = '';

        if (!empty($delays['ts_ultima_interacao']) && $delays['ts_ultima_interacao'] > 0) {
            $dataUltimaMsgStr = date('Y-m-d H:i:s', $delays['ts_ultima_interacao']);
            if (($ocorrencia['data_ultima_mensagem'] ?? '') !== $dataUltimaMsgStr) {
                $fieldsSync[] = "data_ultima_mensagem = ?";
                $paramsSync[] = $dataUltimaMsgStr;
                $typesSync .= 's';
                $ocorrencia['data_ultima_mensagem'] = $dataUltimaMsgStr;
            }
        }

        if (!empty($delays['ts_abertura']) && $delays['ts_abertura'] > 0) {
            $dataAberturaRealStr = date('Y-m-d H:i:s', $delays['ts_abertura']);
            if (($ocorrencia['abertura'] ?? '') !== $dataAberturaRealStr) {
                $fieldsSync[] = "abertura = ?";
                $paramsSync[] = $dataAberturaRealStr;
                $typesSync .= 's';
                $ocorrencia['abertura'] = $dataAberturaRealStr;
            }
        }

        if (!empty($fieldsSync)) {
            $linkSync = DBConnect();
            $paramsSync[] = $ocorrencia['id'];
            $typesSync .= 'i';
            $sqlSync = "UPDATE ocorrencias SET " . implode(', ', $fieldsSync) . " WHERE id = ?";
            $stmtSync = mysqli_prepare($linkSync, $sqlSync);
            if ($stmtSync) {
                mysqli_stmt_bind_param($stmtSync, $typesSync, ...$paramsSync);
                mysqli_stmt_execute($stmtSync);
                mysqli_stmt_close($stmtSync);
            }
            DBClose($linkSync);
        }
    }

    return [
        'local' => $ocorrencia,
        'notasInternas' => $notasInternas,
        'tagsUnidades' => $tagsUnidades,
        'remoteData' => $remoteData,
        'duplicidades' => $duplicidades,
        'delays' => $delays,
        'debug' => $debug
    ];
}

/**
 * Adiciona uma Nota Interna do Conselho (1º Fator - Salva localmente por padrão).
 */
function vds_adicionar_nota_interna($ocorrenciaId, $conselheiroId, $conselheiroNome, $texto, $anexoData = null) {
    $link = DBConnect();

    // Obter protocolo
    $stmtOco = mysqli_prepare($link, "SELECT protocolo_vds FROM ocorrencias WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtOco, "i", $ocorrenciaId);
    mysqli_stmt_execute($stmtOco);
    $resOco = mysqli_stmt_get_result($stmtOco);
    $rowOco = mysqli_fetch_assoc($resOco);
    $protocolo = $rowOco['protocolo_vds'] ?? null;
    mysqli_stmt_close($stmtOco);

    $anexoCaminho = null;

    if (!empty($anexoData)) {
        $storageDir = __DIR__ . '/../storage/comentarios/';
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }

        if (is_array($anexoData) && isset($anexoData['tmp_name']) && $anexoData['error'] === UPLOAD_ERR_OK) {
            $ext = pathinfo($anexoData['name'], PATHINFO_EXTENSION);
            if (empty($ext)) $ext = 'jpg';
            $fileName = 'anexo_' . date('Ymd_His') . '_' . uniqid() . '.' . strtolower($ext);
            $fullPath = $storageDir . $fileName;
            if (move_uploaded_file($anexoData['tmp_name'], $fullPath)) {
                $anexoCaminho = 'storage/comentarios/' . $fileName;
            }
        } elseif (is_string($anexoData) && preg_match('/^data:([a-zA-Z0-9\/\-\+\.]+);base64,/', $anexoData, $typeMatch)) {
            $mimeCaptured = strtolower($typeMatch[1]);
            $mapMimeExt = [
                'application/pdf' => 'pdf',
                'image/jpeg'      => 'jpg',
                'image/jpg'       => 'jpg',
                'image/png'       => 'png',
                'image/gif'       => 'gif',
                'image/webp'      => 'webp',
                'text/plain'      => 'txt',
            ];
            $ext = $mapMimeExt[$mimeCaptured] ?? null;
            if (!$ext && strpos($mimeCaptured, 'image/') === 0) {
                $ext = str_replace('image/', '', $mimeCaptured);
                if ($ext === 'jpeg') $ext = 'jpg';
            }
            if (empty($ext)) $ext = 'bin';

            $data = substr($anexoData, strpos($anexoData, ',') + 1);
            $data = base64_decode($data);

            if ($data !== false) {
                $fileName = 'anexo_' . date('Ymd_His') . '_' . uniqid() . '.' . $ext;
                $fullPath = $storageDir . $fileName;
                if (file_put_contents($fullPath, $data)) {
                    $anexoCaminho = 'storage/comentarios/' . $fileName;
                }
            }
        } elseif (is_string($anexoData) && !empty($anexoData)) {
            $anexoCaminho = $anexoData;
        }
    }

    $stmt = mysqli_prepare($link, "INSERT INTO ocorrencia_notas_internas (ocorrencia_id, protocolo_vds, conselheiro_id, conselheiro_nome, texto, anexo_caminho, enviado_remoto) VALUES (?, ?, ?, ?, ?, ?, 0)");
    mysqli_stmt_bind_param($stmt, "isisss", $ocorrenciaId, $protocolo, $conselheiroId, $conselheiroNome, $texto, $anexoCaminho);
    $success = mysqli_stmt_execute($stmt);
    $notaId = mysqli_insert_id($link);
    mysqli_stmt_close($stmt);

    DBClose($link);
    return ['success' => $success, 'notaId' => $notaId, 'anexo_caminho' => $anexoCaminho];
}

/**
 * Publica uma Nota Interna no Sistema Remoto VDS (2º Fator).
 * COM TRAVA DE SEGURANÇA: Permite postagem apenas no protocolo 259564 em modo de teste.
 */
function vds_publicar_nota_remoto($notaId, $usuarioIdConselho = null) {
    $link = DBConnect();

    $stmt = mysqli_prepare($link, "SELECT n.*, o.id as local_oco_id, o.uuid_remoto, o.dados_json FROM ocorrencia_notas_internas n JOIN ocorrencias o ON o.id = n.ocorrencia_id WHERE n.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $notaId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $nota = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$nota) {
        DBClose($link);
        return ['success' => false, 'message' => 'Nota interna não encontrada.'];
    }

    // Regra de Negócio: Apenas o próprio autor da nota interna pode publicá-la no remoto
    if ($usuarioIdConselho !== null && (int)($nota['conselheiro_id'] ?? 0) !== (int)$usuarioIdConselho) {
        DBClose($link);
        return ['success' => false, 'message' => 'Permissão negada: Apenas o autor da nota interna pode publicá-la no sistema remoto VDS.'];
    }

    // Resolvendo o ID remoto real da VDS
    $remoteOcoId = (int)$nota['local_oco_id'];
    if (!empty($nota['dados_json'])) {
        $dataDec = json_decode($nota['dados_json'], true);
        if (!empty($dataDec['ocorrenciaId'])) {
            $remoteOcoId = (int)$dataDec['ocorrenciaId'];
        } elseif (!empty($dataDec['id'])) {
            $remoteOcoId = (int)$dataDec['id'];
        }
    }

    // TRAVA DE SEGURANÇA PARA TESTES DE ESCRITA
    $protocolo = $nota['protocolo_vds'];
    if (VDS_TEST_MODE && $protocolo !== VDS_TEST_PROTOCOL) {
        DBClose($link);
        return [
            'success' => false,
            'blockedByLock' => true,
            'message' => 'Modo de Teste Ativo: A publicação remota está restrita EXCLUSIVAMENTE ao Protocolo ' . VDS_TEST_PROTOCOL . '. (Protocolo atual: ' . ($protocolo ?? 'Desconhecido') . ').'
        ];
    }

    // Exigir Ultra-Login individual do conselheiro para postar comentário na VDS
    $token = vds_get_token($usuarioIdConselho, false);
    if (!$token) {
        DBClose($link);
        return ['success' => false, 'message' => 'Publicação no VDS bloqueada: É necessário ativá-lo via Ultra-Login em Configurações VDS. Somente Notas Internas do Conselho são permitidas sem Ultra-Login.'];
    }

    // Enviar mensagem/comentário para a API VDS (Endpoint: POST /ocorrencia/comentario)
    $textoComentario = trim($nota['texto'] ?? '');
    if ($textoComentario === '' && !empty($nota['anexo_caminho'])) {
        $textoComentario = "Segue documento em anexo.";
    }

    $payloadData = [
        'uuid' => $nota['uuid_remoto'],
        'mensagem' => $textoComentario,
        'ocorrenciaPaiId' => $remoteOcoId
    ];

    $payload = json_encode($payloadData, JSON_UNESCAPED_UNICODE);

    $ch = curl_init(VDS_BASE_URL . '/ocorrencia/comentario');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
    }

    if ($httpCode === 200 || $httpCode === 201) {
        $resJson = json_decode($response, true);
        $vdsEventoId = (string)($resJson['ocorrenciaId'] ?? ($resJson['id'] ?? null));

        // Se a nota possuía um anexo local, realiza o upload e vinculação na VDS (3 Etapas)
        $anexoEnviadoVds = false;
        $anexoAvisoErro = null;
        if (!empty($nota['anexo_caminho'])) {
            $localFullPath = __DIR__ . '/../' . ltrim($nota['anexo_caminho'], '/\\');
            if (file_exists($localFullPath)) {
                $fileBytes = file_get_contents($localFullPath);
                if ($fileBytes !== false) {
                    $ext = strtolower(pathinfo($localFullPath, PATHINFO_EXTENSION));
                    $mapMimes = [
                        'pdf'  => 'application/pdf',
                        'png'  => 'image/png',
                        'jpg'  => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'gif'  => 'image/gif',
                        'webp' => 'image/webp',
                        'txt'  => 'text/plain',
                        'doc'  => 'application/msword',
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                    ];
                    $mime = $mapMimes[$ext] ?? 'application/octet-stream';
                    $base64String = 'data:' . $mime . ';base64,' . base64_encode($fileBytes);
                    $originalFileName = basename($localFullPath);
                    $isImagem = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                    $cortarQuadrado = $isImagem; // Para PDFs e documentos em geral cortarQuadrado deve ser false

                    // Passo 1 VDS: Upload temporário enviando base64 e nome do arquivo
                    $resUp = vds_upload_midia($base64String, $originalFileName, $usuarioIdConselho);
                    if ($resUp['success'] && !empty($resUp['data']['url'])) {
                        $rawUrl = $resUp['data']['url'];
                        $tempFileName = basename(str_replace('\\', '/', $rawUrl));
                        
                        // Passo 3 VDS: Vinculação do Anexo ao evento/comentário criado
                        if ($vdsEventoId) {
                            $resBind = vds_vincular_anexo_remoto($tempFileName, $originalFileName, $vdsEventoId, $usuarioIdConselho, $cortarQuadrado);
                            if ($resBind['success']) {
                                $anexoEnviadoVds = true;
                                // Remove o arquivo físico local conforme solicitado
                                @unlink($localFullPath);
                            } else {
                                $anexoAvisoErro = "Comentário postado, mas falha ao vincular anexo: " . ($resBind['message'] ?? 'Erro');
                            }
                        }
                    } else {
                        $anexoAvisoErro = "Comentário postado, mas falha no upload do anexo: " . ($resUp['message'] ?? 'Erro');
                    }
                }
            }
        }

        $stmtUp = mysqli_prepare($link, "UPDATE ocorrencia_notas_internas SET enviado_remoto = 1, data_envio_remoto = NOW(), vds_evento_uuid = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtUp, "si", $vdsEventoId, $notaId);
        mysqli_stmt_execute($stmtUp);
        mysqli_stmt_close($stmtUp);
        DBClose($link);

        $msgSucesso = "Nota publicada com sucesso no chamado remoto (ID VDS {$remoteOcoId}" . ($vdsEventoId ? ", Evento VDS {$vdsEventoId}" : "") . ")!";
        if ($anexoEnviadoVds) {
            $msgSucesso .= " Anexo enviado para a VDS e limpo do servidor local.";
        } elseif ($anexoAvisoErro) {
            $msgSucesso .= " Aviso: {$anexoAvisoErro}";
        }
        return ['success' => true, 'message' => $msgSucesso, 'anexoEnviado' => $anexoEnviadoVds];
    }

    DBClose($link);
    return ['success' => false, 'httpCode' => $httpCode, 'message' => "Erro ao enviar mensagem para a VDS ({$httpCode}). Resposta: " . substr($response, 0, 300)];
}

/**
 * Upload de mídias/anexos na VDS (Passo 1).
 */
function vds_upload_midia($base64String, $fileName = null, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Token indisponível para upload.'];
    }

    $payloadData = ['base64String' => $base64String];
    if (!empty($fileName)) {
        $payloadData['fileName'] = $fileName;
    }

    $payload = json_encode($payloadData, JSON_UNESCAPED_UNICODE);

    $ch = curl_init(VDS_BASE_URL . '/upload');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
    }

    if ($httpCode === 200 && $response) {
        return ['success' => true, 'data' => json_decode($response, true)];
    }

    $errDetail = $response ? substr($response, 0, 200) : ($curlErr ?: "HTTP {$httpCode}");
    return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro no upload de imagem/arquivo: ' . $errDetail];
}

/**
 * Vincula um arquivo/anexo (upload temporário no staging) a uma ocorrência/comentário VDS (Passo 3).
 */
function vds_vincular_anexo_remoto($tempFileName, $originalFileName, $vdsEventoId, $usuarioIdConselho = null, $cortarQuadrado = true) {
    $token = vds_get_token($usuarioIdConselho, false);
    if (!$token) {
        return ['success' => false, 'message' => 'Token indisponível para vinculação de anexo.'];
    }

    $anexoCaminho = $tempFileName . '*' . $originalFileName;

    $payloadData = [
        'anexoCaminho' => $anexoCaminho,
        'tipoId' => '35',
        'destinoUuid' => (string)$vdsEventoId,
        'cortarQuadrado' => (bool)$cortarQuadrado
    ];

    $payload = json_encode($payloadData, JSON_UNESCAPED_UNICODE);

    $ch = curl_init(VDS_BASE_URL . '/anexo');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
    }

    if ($httpCode === 200 || $httpCode === 201) {
        return ['success' => true, 'data' => json_decode($response, true)];
    }

    return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro ao vincular anexo na VDS (' . $httpCode . '). Resposta: ' . substr($response, 0, 200)];
}

/**
 * Vincula uma unidade (Tag) a uma ocorrência.
 * Idempotente: se já existir tag idêntica (mesma ocorrencia/bloco/unidade), retorna a existente.
 *
 * @return array ['success'=>bool, 'already_exists'=>bool, 'tag_id'=>int, 'tag'=>array]
 */
function vds_vincular_unidade_tag($ocorrenciaId, $bloco, $unidade, $tipoVinculo = 'citada', $linkParam = null) {
    $closeLink = false;
    $link = $linkParam;
    if (!$link) {
        $link = DBConnect();
        $closeLink = true;
    }

    $protocolo = null;
    $stmtOco = mysqli_prepare($link, "SELECT protocolo_vds FROM ocorrencias WHERE id = ? LIMIT 1");
    if ($stmtOco) {
        mysqli_stmt_bind_param($stmtOco, "i", $ocorrenciaId);
        mysqli_stmt_execute($stmtOco);
        $resOco = mysqli_stmt_get_result($stmtOco);
        $rowOco = mysqli_fetch_assoc($resOco);
        $protocolo = $rowOco['protocolo_vds'] ?? null;
        mysqli_stmt_close($stmtOco);
    }

    // Idempotência: tag idêntica já existente
    $stmtCheck = mysqli_prepare($link, "SELECT id FROM ocorrencia_unidade_tag WHERE ocorrencia_id = ? AND bloco = ? AND unidade = ? LIMIT 1");
    if ($stmtCheck) {
        mysqli_stmt_bind_param($stmtCheck, "iss", $ocorrenciaId, $bloco, $unidade);
        mysqli_stmt_execute($stmtCheck);
        $resCheck = mysqli_stmt_get_result($stmtCheck);
        if ($rowCheck = mysqli_fetch_assoc($resCheck)) {
            $existingId = (int)$rowCheck['id'];
            mysqli_stmt_close($stmtCheck);
            if ($closeLink) DBClose($link);
            return [
                'success' => true,
                'already_exists' => true,
                'tag_id' => $existingId,
                'tag' => ['id' => $existingId, 'bloco' => $bloco, 'unidade' => $unidade, 'tipo_vinculo' => $tipoVinculo]
            ];
        }
        mysqli_stmt_close($stmtCheck);
    }

    $stmt = mysqli_prepare($link, "INSERT INTO ocorrencia_unidade_tag (ocorrencia_id, protocolo_vds, bloco, unidade, tipo_vinculo) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "issss", $ocorrenciaId, $protocolo, $bloco, $unidade, $tipoVinculo);
    $success = mysqli_stmt_execute($stmt);
    $tagId = $success ? (int)mysqli_insert_id($link) : 0;
    mysqli_stmt_close($stmt);

    if ($closeLink) DBClose($link);

    if (!$success) {
        return ['success' => false, 'already_exists' => false, 'tag_id' => 0, 'tag' => null, 'message' => 'Falha ao gravar a tag no banco.'];
    }

    return [
        'success' => true,
        'already_exists' => false,
        'tag_id' => $tagId,
        'tag' => ['id' => $tagId, 'bloco' => $bloco, 'unidade' => $unidade, 'tipo_vinculo' => $tipoVinculo]
    ];
}

/**
 * Persiste/Atualiza um item individual vindo da API da VDS na tabela local `ocorrencias`.
 */
function vds_persist_item_local($item, $linkParam = null) {
    $closeLink = false;
    $link = $linkParam;
    if (!$link) {
        $link = DBConnect();
        $closeLink = true;
    }

    $ocoId = (int)($item['ocorrenciaId'] ?? ($item['id'] ?? 0));
    $protocolo = $item['protocolo'] ?? ($item['Protocolo'] ?? null);
    $uuidRemoto = $item['uuid'] ?? ($item['uuid_remoto'] ?? null);

    $bloco = null;
    $unidade = null;
    if (!empty($item['autor']) && is_array($item['autor'])) {
        $bloco = $item['autor']['bloco'] ?? null;
        $unidade = $item['autor']['unidade'] ?? null;
    }
    if (empty($bloco) || empty($unidade)) {
        $cargoStr = $item['cargo'] ?? ($item['unidadeNome'] ?? '');
        if (preg_match('/Bl(?:oco|\.)\s*([A-Za-z0-9]+)\s*-\s*(\d+)/i', $cargoStr, $bu)) {
            $bloco = trim($bu[1]);
            $unidade = trim($bu[2]);
        }
    }
    $bloco = !empty($bloco) ? strtoupper(trim((string)$bloco)) : 'Z';
    if (!in_array($bloco, ['A', 'B', 'C', 'D', 'E', 'F', 'Z'], true)) {
        $bloco = 'Z';
    }
    if (empty($unidade)) { $unidade = '999'; }

    // Prioriza dthora (data real de criação na VDS) em vez de dtExibicao (que é a última mensagem)
    $rawDt = $item['dthora'] ?? ($item['dtini'] ?? ($item['dtExibicao'] ?? ($item['abertura'] ?? null)));
    if ($rawDt && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $rawDt, $m)) {
        $abertura = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
    } elseif ($rawDt && preg_match('/^\d{4}-\d{2}-\d{2}/', $rawDt)) {
        $abertura = date('Y-m-d H:i:s', strtotime($rawDt));
    } else {
        $abertura = date('Y-m-d H:i:s');
    }

    $ocoTipo = (int)($item['tipoId'] ?? ($item['tipo'] ?? ($item['ocoTipo'] ?? 115)));
    $status = $item['statusNome'] ?? ($item['statusStr'] ?? ($item['status'] ?? 'Aberto'));

    // Timestamp da última interação/mensagem (dtExibicao na VDS representa a última mensagem)
    $dtUltimaMsgSql = null;
    $rawExib = $item['dtExibicao'] ?? ($item['dthora'] ?? null);
    if ($rawExib && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $rawExib, $mE)) {
        $dtUltimaMsgSql = "{$mE[3]}-{$mE[2]}-{$mE[1]} {$mE[4]}";
    } elseif ($rawExib && preg_match('/^\d{4}-\d{2}-\d{2}/', $rawExib)) {
        $dtUltimaMsgSql = date('Y-m-d H:i:s', strtotime($rawExib));
    }

    $localId = $ocoId;

    if ($protocolo || $uuidRemoto || $ocoId) {
        $stmtFind = mysqli_prepare($link, "SELECT id, bloco, unidade FROM ocorrencias WHERE (? > 0 AND id = ?) OR (? != '' AND protocolo_vds = ?) OR (? != '' AND uuid_remoto = ?) LIMIT 1");
        $protoStr = trim((string)($protocolo ?? ($ocoId > 0 ? $ocoId : '')));
        $uuidStr = trim((string)$uuidRemoto);
        mysqli_stmt_bind_param($stmtFind, "iissss", $ocoId, $ocoId, $protoStr, $protoStr, $uuidStr, $uuidStr);
        mysqli_stmt_execute($stmtFind);
        $resFind = mysqli_stmt_get_result($stmtFind);
        $rowFind = mysqli_fetch_assoc($resFind);
        mysqli_stmt_close($stmtFind);

        $jsonEncoded = json_encode($item, JSON_UNESCAPED_UNICODE);

        if ($rowFind) {
            $blocoReal = ($bloco !== 'Z') ? $bloco : null;
            $unidadeReal = ($unidade !== '999') ? $unidade : null;
            $stmtUp = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), status = ?, dados_json = ?, data_ultima_mensagem = IFNULL(?, data_ultima_mensagem), abertura = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmtUp, "ssissssssi", $uuidStr, $protoStr, $ocoTipo, $blocoReal, $unidadeReal, $status, $jsonEncoded, $dtUltimaMsgSql, $abertura, $rowFind['id']);
            mysqli_stmt_execute($stmtUp);
            mysqli_stmt_close($stmtUp);
            $localId = $rowFind['id'];
        } else {
            if ($ocoId > 0) {
                $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencias (id, abertura, bloco, unidade, status, uuid_remoto, protocolo_vds, oco_tipo, dados_json, data_ultima_mensagem) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmtIns, "issssssiss", $ocoId, $abertura, $bloco, $unidade, $status, $uuidStr, $protoStr, $ocoTipo, $jsonEncoded, $dtUltimaMsgSql);
            } else {
                $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencias (abertura, bloco, unidade, status, uuid_remoto, protocolo_vds, oco_tipo, dados_json, data_ultima_mensagem) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmtIns, "ssssssiss", $abertura, $bloco, $unidade, $status, $uuidStr, $protoStr, $ocoTipo, $jsonEncoded, $dtUltimaMsgSql);
            }
            mysqli_stmt_execute($stmtIns);
            $localId = mysqli_insert_id($link) ?: $ocoId;
            mysqli_stmt_close($stmtIns);
        }
    }

    if ($closeLink) {
        DBClose($link);
    }

    return $localId;
}

/**
 * Garante que a tabela relacional de leitura por conselheiro existe no banco de dados.
 */
function vds_ensure_leitura_table_exists($link) {
    @mysqli_query($link, "CREATE TABLE IF NOT EXISTS ocorrencia_leitura_conselheiro (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        conselheiro_id INT NOT NULL,
        ocorrencia_id INT NOT NULL,
        uuid_remoto VARCHAR(100) DEFAULT NULL,
        lido TINYINT(1) DEFAULT 1,
        sincronizado_remoto TINYINT(1) DEFAULT 0,
        read_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_conselheiro_ocorrencia (conselheiro_id, ocorrencia_id),
        KEY idx_conselheiro_lido (conselheiro_id, lido),
        KEY idx_sincronizado (sincronizado_remoto)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
}

/**
 * Converte diferentes formatos de data/hora retornados pela VDS ou banco para timestamp Unix.
 */
function vds_parse_datetime_to_timestamp($dtStr) {
    if (empty($dtStr)) return null;
    $dtStr = trim($dtStr);
    
    // Formato BR com hora: 17/11/2026 14:30:00 ou 17/11/2026 14:30
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?/', $dtStr, $m)) {
        $dia = (int)$m[1];
        $mes = (int)$m[2];
        $ano = (int)$m[3];
        $hora = isset($m[4]) ? (int)$m[4] : 0;
        $min = isset($m[5]) ? (int)$m[5] : 0;
        $sec = isset($m[6]) ? (int)$m[6] : 0;
        return mktime($hora, $min, $sec, $mes, $dia, $ano);
    }

    // Formato ISO ou SQL: 2026-11-17 14:30:00 ou 2026-11-17T14:30:00Z
    $ts = strtotime($dtStr);
    if ($ts !== false && $ts > 0) {
        return $ts;
    }

    return null;
}

/**
 * Calcula sinalizadores de delay no atendimento para uma ocorrência.
 * - Chamados abertos/pendentes: quantos dias desde a abertura até hoje, e quantos dias desde a última interação até hoje.
 * - Chamados resolvidos: mantém apenas um indicador da abertura até a última interação (tempo total de resolução).
 */
function vds_calcular_delays_ocorrencia($local, $eventosRemotos = [], $notasInternas = []) {
    $now = time();

    // 1. Timestamp de Abertura
    $tsAbertura = null;
    $dadosJson = !empty($local['dados_json']) ? (is_array($local['dados_json']) ? $local['dados_json'] : json_decode($local['dados_json'], true)) : [];

    // Prioridade 1: dthora ou dtini da VDS (data e hora real de abertura oficial do chamado na API)
    if (!empty($dadosJson['dthora'])) {
        $tsAbertura = vds_parse_datetime_to_timestamp($dadosJson['dthora']);
    } elseif (!empty($dadosJson['dtini'])) {
        $tsAbertura = vds_parse_datetime_to_timestamp($dadosJson['dtini']);
    }

    // Prioridade 2: Coluna abertura do banco local (caso não haja dthora no JSON ou em registros puramente locais)
    if (!$tsAbertura && !empty($local['abertura'])) {
        $tsAbertura = vds_parse_datetime_to_timestamp($local['abertura']);
    }

    // Fallbacks secundários do JSON
    if (!$tsAbertura && !empty($dadosJson['abertura'])) {
        $tsAbertura = vds_parse_datetime_to_timestamp($dadosJson['abertura']);
    }
    if (!$tsAbertura && !empty($dadosJson['dtExibicao'])) {
        $tsAbertura = vds_parse_datetime_to_timestamp($dadosJson['dtExibicao']);
    }

    // Validação com eventos remotos (a abertura real nunca pode ser posterior ao evento mais antigo do chamado)
    if (!empty($eventosRemotos) && is_array($eventosRemotos)) {
        $tsPrimeiroEvento = null;
        foreach ($eventosRemotos as $ev) {
            $dtEv = $ev['dtHora'] ?? ($ev['dthora'] ?? ($ev['data'] ?? ($ev['dtExibicao'] ?? null)));
            if ($dtEv) {
                $tsEv = vds_parse_datetime_to_timestamp($dtEv);
                if ($tsEv && ($tsPrimeiroEvento === null || $tsEv < $tsPrimeiroEvento)) {
                    $tsPrimeiroEvento = $tsEv;
                }
            }
        }
        if ($tsPrimeiroEvento && (!$tsAbertura || $tsAbertura > $tsPrimeiroEvento)) {
            $tsAbertura = $tsPrimeiroEvento;
        }
    }

    if (!$tsAbertura) {
        $tsAbertura = $now;
    }

    // 2. Timestamp da Última Interação
    $tsUltimaInteracao = $tsAbertura;

    // Verificar se o registro já possui data_ultima_mensagem registrada no banco local
    if (!empty($local['data_ultima_mensagem'])) {
        $tsMsg = vds_parse_datetime_to_timestamp($local['data_ultima_mensagem']);
        if ($tsMsg && $tsMsg > $tsUltimaInteracao) {
            $tsUltimaInteracao = $tsMsg;
        }
    }

    // Verificar dtExibicao / dthora do JSON local (retornado em listagens da VDS)
    $rawJsonDt = $dadosJson['dtExibicao'] ?? ($dadosJson['dthora'] ?? null);
    if (!empty($rawJsonDt)) {
        $tsExib = vds_parse_datetime_to_timestamp($rawJsonDt);
        if ($tsExib && $tsExib > $tsUltimaInteracao) {
            $tsUltimaInteracao = $tsExib;
        }
    }

    // Verificar se foi informada nota interna mais recente em lote (max_nota_interna)
    if (!empty($local['max_nota_interna'])) {
        $tsNotaLote = vds_parse_datetime_to_timestamp($local['max_nota_interna']);
        if ($tsNotaLote && $tsNotaLote > $tsUltimaInteracao) {
            $tsUltimaInteracao = $tsNotaLote;
        }
    }

    // Verificar eventos remotos VDS (quando consultados no detalhe do chamado)
    if (!empty($eventosRemotos) && is_array($eventosRemotos)) {
        foreach ($eventosRemotos as $ev) {
            $dtEv = $ev['dtHora'] ?? ($ev['dthora'] ?? ($ev['data'] ?? ($ev['dtExibicao'] ?? null)));
            if ($dtEv) {
                $tsEv = vds_parse_datetime_to_timestamp($dtEv);
                if ($tsEv && $tsEv > $tsUltimaInteracao) {
                    $tsUltimaInteracao = $tsEv;
                }
            }
        }
    }

    // Verificar notas internas do conselho (quando passadas no detalhe do chamado)
    if (!empty($notasInternas) && is_array($notasInternas)) {
        foreach ($notasInternas as $n) {
            $dtNota = $n['created_at'] ?? null;
            if ($dtNota) {
                $tsNota = vds_parse_datetime_to_timestamp($dtNota);
                if ($tsNota && $tsNota > $tsUltimaInteracao) {
                    $tsUltimaInteracao = $tsNota;
                }
            }
        }
    }

    // 3. Status de Resolução
    $statusStr = strtolower(trim($local['status'] ?? ''));
    $isResolvido = !empty($local['resolvido']) || in_array($statusStr, ['resolvido', 'resolvida', 'concluido', 'concluida', 'fechado', 'fechada', 'finalizado', 'finalizada']);

    // 4. Cálculos dos Delays
    $diasAbertura = max(0, (int)floor(($now - $tsAbertura) / 86400));
    $diasUltimaInteracao = max(0, (int)floor(($now - $tsUltimaInteracao) / 86400));
    $diasResolucao = max(0, (int)floor(($tsUltimaInteracao - $tsAbertura) / 86400));

    // Determinar severidade/cor do delay para chamados abertos
    // Verde: < 3 dias sem resposta; Laranja: 3 a 6 dias; Vermelho: >= 7 dias
    $severidadeInteracao = 'normal';
    $corInteracao = '#2e7d32'; // verde
    $bgInteracao = '#e8f5e9';
    if ($diasUltimaInteracao >= 7) {
        $severidadeInteracao = 'critico';
        $corInteracao = '#c62828'; // vermelho
        $bgInteracao = '#ffebee';
    } elseif ($diasUltimaInteracao >= 3) {
        $severidadeInteracao = 'alerta';
        $corInteracao = '#ef6c00'; // laranja escuro
        $bgInteracao = '#fff3e0';
    }

    // Textos descritivos amigáveis
    if ($diasAbertura === 0) {
        $textoAbertura = "Aberto hoje";
    } elseif ($diasAbertura === 1) {
        $textoAbertura = "Aberto há 1 dia";
    } else {
        $textoAbertura = "Aberto há {$diasAbertura} dias";
    }

    if ($diasUltimaInteracao === 0) {
        $textoInteracao = "Última interação hoje";
    } elseif ($diasUltimaInteracao === 1) {
        $textoInteracao = "Última interação há 1 dia";
    } else {
        $textoInteracao = "Última interação há {$diasUltimaInteracao} dias";
    }

    if ($diasResolucao === 0) {
        $textoResolucao = "Resolvido no mesmo dia";
    } elseif ($diasResolucao === 1) {
        $textoResolucao = "Resolvido em 1 dia";
    } else {
        $textoResolucao = "Resolvido em {$diasResolucao} dias";
    }

    return [
        'is_resolvido' => $isResolvido,
        'ts_abertura' => $tsAbertura,
        'ts_ultima_interacao' => $tsUltimaInteracao,
        'data_abertura_formatada' => date('d/m/Y H:i', $tsAbertura),
        'data_ultima_interacao_formatada' => date('d/m/Y H:i', $tsUltimaInteracao),
        'dias_abertura' => $diasAbertura,
        'dias_ultima_interacao' => $diasUltimaInteracao,
        'dias_resolucao' => $diasResolucao,
        'texto_abertura' => $textoAbertura,
        'texto_interacao' => $textoInteracao,
        'texto_resolucao' => $textoResolucao,
        'severidade_interacao' => $severidadeInteracao,
        'cor_interacao' => $corInteracao,
        'bg_interacao' => $bgInteracao
    ];
}

/**
 * Garante que a tabela `ocorrencia_duplicadas` existe no banco.
 */
function vds_ensure_duplicadas_table_exists($link) {
    $sql = "CREATE TABLE IF NOT EXISTS ocorrencia_duplicadas (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ocorrencia_id_principal INT NOT NULL COMMENT 'ID da ocorrência principal / de referência',
        ocorrencia_id_duplicada INT NOT NULL COMMENT 'ID da ocorrência duplicada',
        motivo VARCHAR(255) DEFAULT 'Pedido duplicado',
        criado_por INT DEFAULT NULL COMMENT 'ID do conselheiro que realizou o vínculo',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_duplicidade (ocorrencia_id_principal, ocorrencia_id_duplicada),
        KEY idx_principal (ocorrencia_id_principal),
        KEY idx_duplicada (ocorrencia_id_duplicada)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    @mysqli_query($link, $sql);
}

/**
 * Consulta todas as duplicidades vinculadas a uma ocorrência (tanto se ela for duplicada quanto se for principal).
 */
function vds_get_duplicidades_ocorrencia($ocorrenciaId, $linkParam = null) {
    $ocorrenciaId = (int)$ocorrenciaId;
    if ($ocorrenciaId <= 0) {
        return [
            'total' => 0,
            'eh_duplicada' => false,
            'possui_duplicadas' => false,
            'principal' => null,
            'duplicadas' => [],
            'links' => []
        ];
    }

    $closeLink = false;
    $link = $linkParam;
    if (!$link) {
        $link = DBConnect();
        $closeLink = true;
    }

    vds_ensure_duplicadas_table_exists($link);

    // Buscar onde é duplicada (ou seja, foi marcada como duplicada de uma principal)
    $stmt1 = mysqli_prepare($link, "SELECT d.id as link_id, d.motivo, d.created_at, d.criado_por,
            o.id as outro_id, o.protocolo_vds, o.bloco, o.unidade, o.abertura, o.status, o.resolvido, o.oco_tipo
        FROM ocorrencia_duplicadas d
        INNER JOIN ocorrencias o ON o.id = d.ocorrencia_id_principal
        WHERE d.ocorrencia_id_duplicada = ?");
    
    $principal = null;
    $links = [];
    if ($stmt1) {
        mysqli_stmt_bind_param($stmt1, "i", $ocorrenciaId);
        mysqli_stmt_execute($stmt1);
        $res1 = mysqli_stmt_get_result($stmt1);
        while ($row = mysqli_fetch_assoc($res1)) {
            $row['tipo_relacao'] = 'eh_duplicada_de';
            $principal = $row;
            $links[] = $row;
        }
        mysqli_stmt_close($stmt1);
    }

    // Buscar onde é principal (ou seja, outras ocorrências foram marcadas como duplicadas desta)
    $stmt2 = mysqli_prepare($link, "SELECT d.id as link_id, d.motivo, d.created_at, d.criado_por,
            o.id as outro_id, o.protocolo_vds, o.bloco, o.unidade, o.abertura, o.status, o.resolvido, o.oco_tipo
        FROM ocorrencia_duplicadas d
        INNER JOIN ocorrencias o ON o.id = d.ocorrencia_id_duplicada
        WHERE d.ocorrencia_id_principal = ?");
    
    $duplicadas = [];
    if ($stmt2) {
        mysqli_stmt_bind_param($stmt2, "i", $ocorrenciaId);
        mysqli_stmt_execute($stmt2);
        $res2 = mysqli_stmt_get_result($stmt2);
        while ($row = mysqli_fetch_assoc($res2)) {
            $row['tipo_relacao'] = 'possui_duplicada';
            $duplicadas[] = $row;
            $links[] = $row;
        }
        mysqli_stmt_close($stmt2);
    }

    if ($closeLink) {
        DBClose($link);
    }

    return [
        'total' => count($links),
        'eh_duplicada' => !empty($principal),
        'possui_duplicadas' => !empty($duplicadas),
        'principal' => $principal,
        'duplicadas' => $duplicadas,
        'links' => $links
    ];
}

/**
 * Linka duas ocorrências como duplicidade.
 * $tipoRelacao: 'atual_duplicada' (a atual é a duplicada da outra) ou 'atual_principal' (a atual é a principal e a outra é a duplicada).
 */
function vds_linkar_ocorrencias_duplicadas($ocorrenciaIdAtual, $alvoProtocoloOuId, $usuarioId = null, $tipoRelacao = 'atual_duplicada', $motivo = 'Pedido duplicado') {
    $ocorrenciaIdAtual = (int)$ocorrenciaIdAtual;
    $alvoLimpo = trim((string)$alvoProtocoloOuId);
    if ($ocorrenciaIdAtual <= 0 || empty($alvoLimpo)) {
        return ['success' => false, 'message' => 'Informe o ID ou protocolo da ocorrência a ser linkada.'];
    }

    $link = DBConnect();
    vds_ensure_duplicadas_table_exists($link);

    // 1. Resolver ocorrência alvo (por id numérico ou protocolo_vds)
    $alvoId = null;
    $alvoProtocolo = null;
    $alvoBloco = null;
    $alvoUnidade = null;

    $stmtFind = mysqli_prepare($link, "SELECT id, protocolo_vds, bloco, unidade FROM ocorrencias WHERE id = ? OR protocolo_vds = ? LIMIT 1");
    $alvoInt = (int)$alvoLimpo;
    mysqli_stmt_bind_param($stmtFind, "is", $alvoInt, $alvoLimpo);
    mysqli_stmt_execute($stmtFind);
    $resFind = mysqli_stmt_get_result($stmtFind);
    $rowAlvo = mysqli_fetch_assoc($resFind);
    mysqli_stmt_close($stmtFind);

    if ($rowAlvo) {
        $alvoId = (int)$rowAlvo['id'];
        $alvoProtocolo = $rowAlvo['protocolo_vds'] ?: (string)$alvoId;
        $alvoBloco = $rowAlvo['bloco'];
        $alvoUnidade = $rowAlvo['unidade'];
    } else {
        // Tentar buscar na VDS e persistir localmente
        $detalheRemoto = vds_get_ocorrencia_detalhe($alvoLimpo, $usuarioId);
        if (!empty($detalheRemoto['local']['id'])) {
            $alvoId = (int)$detalheRemoto['local']['id'];
            $alvoProtocolo = $detalheRemoto['local']['protocolo_vds'] ?: (string)$alvoId;
            $alvoBloco = $detalheRemoto['local']['bloco'];
            $alvoUnidade = $detalheRemoto['local']['unidade'];
        }
    }

    if (!$alvoId) {
        DBClose($link);
        return ['success' => false, 'message' => "Ocorrência com protocolo ou ID '{$alvoLimpo}' não foi encontrada."];
    }

    if ($alvoId === $ocorrenciaIdAtual) {
        DBClose($link);
        return ['success' => false, 'message' => 'Não é possível linkar uma ocorrência consigo mesma.'];
    }

    // Definir quem é a principal e quem é a duplicada
    if ($tipoRelacao === 'atual_principal') {
        $idPrincipal = $ocorrenciaIdAtual;
        $idDuplicada = $alvoId;
    } else {
        $idPrincipal = $alvoId;
        $idDuplicada = $ocorrenciaIdAtual;
    }

    // Verificar se o vínculo já existe
    $stmtCheck = mysqli_prepare($link, "SELECT id FROM ocorrencia_duplicadas WHERE ocorrencia_id_principal = ? AND ocorrencia_id_duplicada = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtCheck, "ii", $idPrincipal, $idDuplicada);
    mysqli_stmt_execute($stmtCheck);
    $resCheck = mysqli_stmt_get_result($stmtCheck);
    $jaExiste = (bool)mysqli_fetch_assoc($resCheck);
    mysqli_stmt_close($stmtCheck);

    if ($jaExiste) {
        DBClose($link);
        return ['success' => true, 'already_exists' => true, 'message' => 'Ocorrências já estão linkadas como duplicidade.'];
    }

    $stmtIns = mysqli_prepare($link, "INSERT INTO ocorrencia_duplicadas (ocorrencia_id_principal, ocorrencia_id_duplicada, motivo, criado_por) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmtIns, "iisi", $idPrincipal, $idDuplicada, $motivo, $usuarioId);
    $ok = mysqli_stmt_execute($stmtIns);
    $insertId = mysqli_insert_id($link);
    mysqli_stmt_close($stmtIns);

    DBClose($link);

    if (!$ok) {
        return ['success' => false, 'message' => 'Falha ao gravar vínculo de duplicidade no banco.'];
    }

    return [
        'success' => true,
        'link_id' => $insertId,
        'principal_id' => $idPrincipal,
        'duplicada_id' => $idDuplicada,
        'outro_protocolo' => $alvoProtocolo,
        'outro_bloco' => $alvoBloco,
        'outro_unidade' => $alvoUnidade,
        'message' => "Ocorrência linkada com sucesso como duplicidade de #{$alvoProtocolo} (Bloco {$alvoBloco} - Apt {$alvoUnidade})!"
    ];
}

/**
 * Remove um vínculo de duplicidade.
 */
function vds_desvincular_ocorrencia_duplicada($linkId, $ocorrenciaId = null) {
    $linkId = (int)$linkId;
    if ($linkId <= 0) {
        return ['success' => false, 'message' => 'ID de vínculo inválido.'];
    }

    $link = DBConnect();
    vds_ensure_duplicadas_table_exists($link);

    if ($ocorrenciaId) {
        $stmtDel = mysqli_prepare($link, "DELETE FROM ocorrencia_duplicadas WHERE id = ? AND (ocorrencia_id_principal = ? OR ocorrencia_id_duplicada = ?)");
        $ocoId = (int)$ocorrenciaId;
        mysqli_stmt_bind_param($stmtDel, "iii", $linkId, $ocoId, $ocoId);
    } else {
        $stmtDel = mysqli_prepare($link, "DELETE FROM ocorrencia_duplicadas WHERE id = ?");
        mysqli_stmt_bind_param($stmtDel, "i", $linkId);
    }

    $ok = mysqli_stmt_execute($stmtDel);
    $affected = mysqli_stmt_affected_rows($stmtDel);
    mysqli_stmt_close($stmtDel);
    DBClose($link);

    if (!$ok || $affected === 0) {
        return ['success' => false, 'message' => 'Vínculo de duplicidade não encontrado ou já removido.'];
    }

    return ['success' => true, 'message' => 'Vínculo de duplicidade removido com sucesso.'];
}

/**
 * Consulta a lista de chamados não lidos (Lida=0) diretamente na VDS API para a Visão Prática.
 * Alinhado com o app oficial da VDS: sortBy=dtExibicao&order=desc (mais recentes primeiro), limit=20 e Condominio.Uuid.
 */
function vds_get_ocorrencias_pratico($usuarioIdConselho = null, $limit = 20, $page = 1, $condominioUuid = null) {
    $uId = (int)($usuarioIdConselho ?? 1);
    $page = max(1, (int)$page);
    $limit = max(1, (int)$limit);

    $debug = [
        'usuario_id_conselho' => $uId,
        'page' => $page,
        'limit' => $limit,
        'token_found' => false,
        'url' => null,
        'http_code' => null,
        'curl_error' => null,
        'response_preview' => null
    ];

    // Visão Prática exige o Ultra-Login individual do conselheiro
    $token = vds_get_token($usuarioIdConselho, false);
    $debug['token_found'] = !empty($token);

    if (!$token) {
        return [
            'success' => false,
            'message' => 'Ultra-Login não ativado para o seu usuário (ID ' . $uId . '). Acesse Configurações VDS para conectar.',
            'items' => [],
            'page' => $page,
            'limit' => $limit,
            'totalRegs' => 0,
            'hasMore' => false,
            'debug' => $debug
        ];
    }

    $condUuid = $condominioUuid ?: vds_get_default_condominio_uuid();
    $url = VDS_BASE_URL . '/ocorrencia?page=' . $page . '&limit=' . $limit . '&sortBy=dtExibicao&order=desc&Caixa=0&Lida=0&Tipo=';
    if (!empty($condUuid)) {
        $url .= '&Condominio.Uuid=' . urlencode($condUuid);
    }
    $debug['url'] = $url;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) RecManVDS/1.0',
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Origin: ' . VDS_ORIGIN_HEADER,
            'Referer: ' . VDS_ORIGIN_HEADER . '/',
            'Accept: application/json, text/plain, */*',
            'Cache-Control: no-cache'
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $debug['http_code'] = $httpCode;
    $debug['curl_error'] = $curlErr;
    $debug['response_preview'] = substr((string)$response, 0, 1000);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        $retryToken = vds_get_token($usuarioIdConselho, false);
        if ($retryToken && $retryToken !== $token) {
            $chRetry = curl_init($url);
            curl_setopt_array($chRetry, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) RecManVDS/1.0',
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $retryToken,
                    'Origin: ' . VDS_ORIGIN_HEADER,
                    'Referer: ' . VDS_ORIGIN_HEADER . '/',
                    'Accept: application/json, text/plain, */*',
                    'Cache-Control: no-cache'
                ]
            ]);
            $response = curl_exec($chRetry);
            $httpCode = curl_getinfo($chRetry, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($chRetry);
            curl_close($chRetry);

            $debug['http_code'] = $httpCode;
            $debug['curl_error'] = $curlErr;
            $debug['response_preview'] = substr((string)$response, 0, 1000);
        }
    }

    if ($httpCode !== 200 || !$response) {
        $errDetail = !empty($curlErr) ? "cURL: {$curlErr}" : "HTTP {$httpCode}";
        return [
            'success' => false,
            'httpCode' => $httpCode,
            'message' => "Erro ao consultar chamados não lidos na VDS ({$errDetail}).",
            'items' => [],
            'page' => $page,
            'limit' => $limit,
            'totalRegs' => 0,
            'hasMore' => false,
            'debug' => $debug
        ];
    }

    $data = json_decode($response, true);
    $rawItems = $data['regs'] ?? ($data['items'] ?? ($data['data'] ?? (is_array($data) ? $data : [])));
    $totalRegs = (int)($data['totalRegs'] ?? ($data['total'] ?? count($rawItems)));
    $hasMore = ($page * $limit) < $totalRegs;

    $items = [];
    $link = DBConnect();

    foreach ($rawItems as $item) {
        $localId = vds_persist_item_local($item, $link);

        // Como estes itens vieram da VDS via consulta de não lidos (Lida=0),
        // garantir no banco relacional que o status deste conselheiro seja lido = 0 (Não Lido)
        if ($localId > 0) {
            vds_ensure_leitura_table_exists($link);
            $uuidVal = $item['uuid'] ?? ($item['uuid_remoto'] ?? null);
            $uuidEsc = mysqli_real_escape_string($link, (string)$uuidVal);
            @mysqli_query($link, "INSERT INTO ocorrencia_leitura_conselheiro (conselheiro_id, ocorrencia_id, uuid_remoto, lido, sincronizado_remoto) VALUES ({$uId}, {$localId}, '{$uuidEsc}', 0, 1) ON DUPLICATE KEY UPDATE lido = 0, sincronizado_remoto = 1");
        }

        $stmtLoc = mysqli_prepare($link, "SELECT * FROM ocorrencias WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtLoc, "i", $localId);
        mysqli_stmt_execute($stmtLoc);
        $resLoc = mysqli_stmt_get_result($stmtLoc);
        $rowLoc = mysqli_fetch_assoc($resLoc);
        mysqli_stmt_close($stmtLoc);

        if ($rowLoc) {
            $items[] = $rowLoc;
        } else {
            $bloco = 'Z'; $unidade = '999';
            if (preg_match('/Bl(?:oco|\.)\s*([A-Za-z0-9]+)\s*-\s*(\d+)/i', $item['cargo'] ?? '', $bu)) {
                $bloco = trim($bu[1]); $unidade = trim($bu[2]);
            }
            $items[] = [
                'id' => $localId,
                'uuid_remoto' => $item['uuid'] ?? null,
                'protocolo_vds' => $item['protocolo'] ?? null,
                'abertura' => $item['dtExibicao'] ?? ($item['dthora'] ?? date('Y-m-d H:i:s')),
                'bloco' => $bloco,
                'unidade' => $unidade,
                'oco_tipo' => $item['tipoId'] ?? 115,
                'status' => $item['statusNome'] ?? 'Aberto',
                'responsabilidade' => null,
                'resolvido' => 0,
                'dados_json' => json_encode($item, JSON_UNESCAPED_UNICODE)
            ];
        }
    }

    DBClose($link);

    return [
        'success' => true,
        'items' => $items,
        'page' => $page,
        'limit' => $limit,
        'totalRegs' => $totalRegs,
        'hasMore' => $hasMore,
        'debug' => $debug
    ];
}

/**
 * Marca uma ocorrência como lida localmente no controle relacional do conselheiro
 * e tenta o envio síncrono/assíncrono para a VDS API.
 */
function vds_marcar_como_lido($uuidRemoto, $usuarioIdConselho = null, $ocorrenciaId = null, $novoStatusLido = true) {
    $uId = (int)($usuarioIdConselho ?? 1);
    $ocoId = (int)$ocorrenciaId;
    $lidoVal = $novoStatusLido ? 1 : 0;

    $link = DBConnect();
    vds_ensure_leitura_table_exists($link);

    if (!$ocoId && !empty($uuidRemoto)) {
        $stmtF = mysqli_prepare($link, "SELECT id FROM ocorrencias WHERE uuid_remoto = ? LIMIT 1");
        if ($stmtF) {
            mysqli_stmt_bind_param($stmtF, "s", $uuidRemoto);
            mysqli_stmt_execute($stmtF);
            $resF = mysqli_stmt_get_result($stmtF);
            $rF = mysqli_fetch_assoc($resF);
            if ($rF) { $ocoId = (int)$rF['id']; }
            mysqli_stmt_close($stmtF);
        }
    }

    if ($ocoId > 0) {
        $stmtUpsert = mysqli_prepare($link, "INSERT INTO ocorrencia_leitura_conselheiro (conselheiro_id, ocorrencia_id, uuid_remoto, lido, sincronizado_remoto, read_at) VALUES (?, ?, ?, ?, 0, NOW()) ON DUPLICATE KEY UPDATE lido = VALUES(lido), sincronizado_remoto = 0, read_at = NOW()");
        if ($stmtUpsert) {
            mysqli_stmt_bind_param($stmtUpsert, "iisi", $uId, $ocoId, $uuidRemoto, $lidoVal);
            mysqli_stmt_execute($stmtUpsert);
            mysqli_stmt_close($stmtUpsert);
        }
    }
    DBClose($link);

    // Tentar envio à VDS via PUT com timeout adequado (12s) se tiver Ultra-Login
    $token = vds_get_token($usuarioIdConselho, false);
    if ($token && $uuidRemoto) {
        $urlLeitura = VDS_BASE_URL . '/ocorrencia/leitura/' . urlencode($uuidRemoto);
        $ch = curl_init($urlLeitura);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Length: 0',
                'Origin: ' . VDS_ORIGIN_HEADER,
                'Referer: ' . VDS_ORIGIN_HEADER . '/'
            ]
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 || $httpCode === 204) {
            $link2 = DBConnect();
            $stmtUpSync = mysqli_prepare($link2, "UPDATE ocorrencia_leitura_conselheiro SET sincronizado_remoto = 1 WHERE conselheiro_id = ? AND ocorrencia_id = ?");
            if ($stmtUpSync) {
                mysqli_stmt_bind_param($stmtUpSync, "ii", $uId, $ocoId);
                mysqli_stmt_execute($stmtUpSync);
                mysqli_stmt_close($stmtUpSync);
            }
            DBClose($link2);
        }
    }

    return ['success' => true, 'message' => 'Status de leitura atualizado localmente!'];
}

/**
 * Descarrega a fila de marcações de leitura pendentes enviando-as para a VDS API.
 */
function vds_flush_pending_reads($usuarioIdConselho = null) {
    $link = DBConnect();
    vds_ensure_leitura_table_exists($link);

    $sql = "SELECT l.*, o.uuid_remoto as oco_uuid FROM ocorrencia_leitura_conselheiro l
            LEFT JOIN ocorrencias o ON o.id = l.ocorrencia_id
            WHERE l.sincronizado_remoto = 0 AND (l.uuid_remoto IS NOT NULL OR o.uuid_remoto IS NOT NULL)";
    if ($usuarioIdConselho) {
        $sql .= " AND l.conselheiro_id = " . (int)$usuarioIdConselho;
    }
    $sql .= " LIMIT 50";

    $res = mysqli_query($link, $sql);
    $pending = [];
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $pending[] = $r;
        }
    }
    DBClose($link);

    $flushedCount = 0;
    foreach ($pending as $p) {
        $cId = (int)$p['conselheiro_id'];
        $uuid = !empty($p['uuid_remoto']) ? $p['uuid_remoto'] : ($p['oco_uuid'] ?? null);

        if (!$uuid) continue;

        $token = vds_get_token($cId, false);
        if (!$token) continue;

        $urlLeitura = VDS_BASE_URL . '/ocorrencia/leitura/' . urlencode($uuid);
        $ch = curl_init($urlLeitura);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Length: 0',
                'Origin: ' . VDS_ORIGIN_HEADER
            ]
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 || $httpCode === 204) {
            $link2 = DBConnect();
            $stmtUp = mysqli_prepare($link2, "UPDATE ocorrencia_leitura_conselheiro SET sincronizado_remoto = 1 WHERE id = ?");
            if ($stmtUp) {
                mysqli_stmt_bind_param($stmtUp, "i", $p['id']);
                mysqli_stmt_execute($stmtUp);
                mysqli_stmt_close($stmtUp);
            }
            DBClose($link2);
            $flushedCount++;
        }
    }

    return $flushedCount;
}

/**
 * Adiciona uma tag livre com auto-detecção de tipo (Unidade B1108 ou Recurso/Notificação 123/2026).
 *
 * Regras:
 * - Input `numero/numero` (ex: 123/2026, 45/26) => vínculo com RECURSO (id composto = numero_ano_virtual da notificação).
 * - Input com letra+número (ex: B1108, 1108) => vínculo com UNIDADE.
 */
function vds_adicionar_tag_livre($ocorrenciaId, $tagInput) {
    $tagInput = trim($tagInput);
    if (empty($tagInput)) {
        return ['success' => false, 'message' => 'Tag vazia.'];
    }

    // 0. Duplicidade (ex: dup:259564, duplicada:259564, #259564)
    if (preg_match('/^(?:dup(?:licada)?|duplicado|#)[\s:]*(\d+)/i', $tagInput, $mDup)) {
        return vds_linkar_ocorrencias_duplicadas($ocorrenciaId, $mDup[1]);
    }

    // 1. Recurso / Notificação (ex: 123/2026, 45/26, N123/2026) — testado ANTES de unidade
    if (preg_match('/(?:N[oº\.\s]*)?(\d+)\/(\d{2,4})/i', $tagInput, $m)) {
        $num = $m[1];
        $ano = strlen($m[2]) == 2 ? '20' . $m[2] : $m[2];
        return vds_vincular_tag_recurso($ocorrenciaId, "{$num}/{$ano}");
    }

    // 2. Unidade (ex: B1108, 1108, B-102, a1010, 1010a, a 1010, 1010 a)
    if (preg_match('/(?:Bl(?:oco|\.)?\s*)?\s*([A-Za-z]?)\s*[-:]?\s*(\d{2,4})\s*[-:]?\s*([A-Za-z]?)/i', $tagInput, $m)) {
        $bloco = !empty($m[1]) ? strtoupper($m[1]) : (!empty($m[3]) ? strtoupper($m[3]) : 'Z');
        $unidade = $m[2];
        return vds_vincular_unidade_tag($ocorrenciaId, $bloco, $unidade, 'unidade');
    }

    // 3. Tag livre genérica
    return vds_vincular_unidade_tag($ocorrenciaId, 'TAG', $tagInput, 'tag');
}

/**
 * Vincula uma ocorrência a um Recurso/Notificação (ex: 123/2026).
 *
 * O `numero` do recurso é o mesmo id composto (numero_ano_virtual) da notificação.
 * Grava a tag de exibição (NOTIF) e, se o recurso existir, também o vínculo funcional
 * em `recurso_ocorrencia` (legado lido por getOcorrenciasVinculadas) e `ocorrencia_recurso_link`.
 */
function vds_vincular_tag_recurso($ocorrenciaId, $numeroRecurso) {
    $link = DBConnect();

    // Resolve protocolo da ocorrência
    $protocolo = null;
    $stmtOco = mysqli_prepare($link, "SELECT protocolo_vds FROM ocorrencias WHERE id = ? LIMIT 1");
    if ($stmtOco) {
        mysqli_stmt_bind_param($stmtOco, "i", $ocorrenciaId);
        mysqli_stmt_execute($stmtOco);
        $resOco = mysqli_stmt_get_result($stmtOco);
        if ($rowOco = mysqli_fetch_assoc($resOco)) {
            $protocolo = $rowOco['protocolo_vds'] ?? null;
        }
        mysqli_stmt_close($stmtOco);
    }

    // Resolve recurso pelo número composto (recurso.numero = notificacoes.numero_ano_virtual)
    $recursoId = null;
    $numVar1 = $numeroRecurso;
    $numVar2 = $numeroRecurso;
    if (preg_match('/^(\d+)\/(\d{4})$/', $numeroRecurso, $mRec)) {
        $numVar2 = $mRec[1] . '/' . substr($mRec[2], -2);
    } elseif (preg_match('/^(\d+)\/(\d{2})$/', $numeroRecurso, $mRec)) {
        $numVar2 = $mRec[1] . '/20' . $mRec[2];
    }
    $stmtRec = mysqli_prepare($link, "SELECT id FROM recurso WHERE numero = ? OR numero = ? LIMIT 1");
    if ($stmtRec) {
        mysqli_stmt_bind_param($stmtRec, "ss", $numVar1, $numVar2);
        mysqli_stmt_execute($stmtRec);
        $resRec = mysqli_stmt_get_result($stmtRec);
        if ($rowRec = mysqli_fetch_assoc($resRec)) {
            $recursoId = (int)$rowRec['id'];
        }
        mysqli_stmt_close($stmtRec);
    }

    // 1) Tag de exibição (NOTIF)
    $resTag = vds_vincular_unidade_tag($ocorrenciaId, 'NOTIF', $numeroRecurso, 'notificacao', $link);
    if (!$resTag['success']) {
        DBClose($link);
        return $resTag;
    }
    $tagId = $resTag['tag_id'];

    // 2) Vínculo funcional com o recurso (legado) — só se o recurso existir
    if ($recursoId) {
        $stmtLegacy = mysqli_prepare($link, "INSERT IGNORE INTO recurso_ocorrencia (id_recurso, id_ocorrencia) VALUES (?, ?)");
        if ($stmtLegacy) {
            mysqli_stmt_bind_param($stmtLegacy, "ii", $recursoId, $ocorrenciaId);
            mysqli_stmt_execute($stmtLegacy);
            mysqli_stmt_close($stmtLegacy);
        }
    }

    // 3) Tabela de vínculo com número do recurso (evita duplicar quando a tag já existia)
    $stmtLinkCheck = mysqli_prepare($link, "SELECT id FROM ocorrencia_recurso_link WHERE ocorrencia_id = ? AND numero_recurso = ? LIMIT 1");
    $linkJaExiste = false;
    if ($stmtLinkCheck) {
        mysqli_stmt_bind_param($stmtLinkCheck, "is", $ocorrenciaId, $numeroRecurso);
        mysqli_stmt_execute($stmtLinkCheck);
        $resLinkCheck = mysqli_stmt_get_result($stmtLinkCheck);
        $linkJaExiste = (bool)mysqli_fetch_assoc($resLinkCheck);
        mysqli_stmt_close($stmtLinkCheck);
    }
    if (!$linkJaExiste) {
        $stmtLink = mysqli_prepare($link, "INSERT INTO ocorrencia_recurso_link (ocorrencia_id, protocolo_vds, numero_recurso) VALUES (?, ?, ?)");
        if ($stmtLink) {
            mysqli_stmt_bind_param($stmtLink, "iss", $ocorrenciaId, $protocolo, $numeroRecurso);
            mysqli_stmt_execute($stmtLink);
            mysqli_stmt_close($stmtLink);
        }
    }

    DBClose($link);

    if ($resTag['already_exists']) {
        return [
            'success' => true,
            'already_exists' => true,
            'tag_id' => $tagId,
            'tag' => $resTag['tag'],
            'recurso_id' => $recursoId,
            'message' => "Recurso/Notificação {$numeroRecurso} já vinculado a esta ocorrência."
        ];
    }

    return [
        'success' => true,
        'already_exists' => false,
        'tag_id' => $tagId,
        'tag' => $resTag['tag'],
        'recurso_id' => $recursoId,
        'message' => "Recurso/Notificação {$numeroRecurso} vinculado com sucesso!"
    ];
}

/**
 * Remove uma tag (e, se for tag de recurso/notificação, também os vínculos associados).
 */
function vds_remover_tag($tagId, $ocorrenciaId = null) {
    $link = DBConnect();

    $tagRow = null;
    $stmtSel = mysqli_prepare($link, "SELECT bloco, unidade FROM ocorrencia_unidade_tag WHERE id = ? LIMIT 1");
    if ($stmtSel) {
        mysqli_stmt_bind_param($stmtSel, "i", $tagId);
        mysqli_stmt_execute($stmtSel);
        $resSel = mysqli_stmt_get_result($stmtSel);
        $tagRow = mysqli_fetch_assoc($resSel);
        mysqli_stmt_close($stmtSel);
    }

    $stmtDel = mysqli_prepare($link, "DELETE FROM ocorrencia_unidade_tag WHERE id = ?");
    mysqli_stmt_bind_param($stmtDel, "i", $tagId);
    $success = mysqli_stmt_execute($stmtDel);
    mysqli_stmt_close($stmtDel);

    if (!$success) {
        DBClose($link);
        return ['success' => false, 'message' => 'Falha ao remover a tag.'];
    }

    // Se era uma tag de notificação/recurso, remove também os vínculos associados
    if ($tagRow && strtoupper($tagRow['bloco']) === 'NOTIF' && $ocorrenciaId) {
        $numeroRecurso = $tagRow['unidade'];

        $recursoId = null;
        $stmtRec = mysqli_prepare($link, "SELECT id FROM recurso WHERE numero = ? LIMIT 1");
        if ($stmtRec) {
            mysqli_stmt_bind_param($stmtRec, "s", $numeroRecurso);
            mysqli_stmt_execute($stmtRec);
            $resRec = mysqli_stmt_get_result($stmtRec);
            if ($rowRec = mysqli_fetch_assoc($resRec)) {
                $recursoId = (int)$rowRec['id'];
            }
            mysqli_stmt_close($stmtRec);
        }

        if ($recursoId) {
            $stmtLeg = mysqli_prepare($link, "DELETE FROM recurso_ocorrencia WHERE id_recurso = ? AND id_ocorrencia = ?");
            if ($stmtLeg) {
                mysqli_stmt_bind_param($stmtLeg, "ii", $recursoId, $ocorrenciaId);
                mysqli_stmt_execute($stmtLeg);
                mysqli_stmt_close($stmtLeg);
            }
        }

        $stmtLink = mysqli_prepare($link, "DELETE FROM ocorrencia_recurso_link WHERE ocorrencia_id = ? AND numero_recurso = ?");
        if ($stmtLink) {
            mysqli_stmt_bind_param($stmtLink, "is", $ocorrenciaId, $numeroRecurso);
            mysqli_stmt_execute($stmtLink);
            mysqli_stmt_close($stmtLink);
        }
    }

    DBClose($link);
    return ['success' => true, 'tag_id' => $tagId, 'message' => 'Tag removida com sucesso!'];
}

/**
 * Consulta a API v8 da VDS por número de protocolo e atualiza os dados cadastrais
 * (uuid_remoto, oco_tipo, bloco, unidade, status, dados_json) na tabela local `ocorrencias`.
 * Faz uma requisição ultra-rápida (limit=1) sem puxar todos os eventos de mensagens.
 */
function vds_atualizar_ocorrencia_por_protocolo($protocoloOuId, $usuarioIdConselho = null, $tokenPreCarregado = null, $linkPreCarregado = null) {
    $protoSearch = trim((string)$protocoloOuId);
    if (empty($protoSearch)) {
        return ['success' => false, 'message' => 'Protocolo ou ID inválido.'];
    }

    $token = $tokenPreCarregado ?: vds_get_token($usuarioIdConselho);
    if (!$token) {
        $token = vds_get_token(null, true);
    }
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token VDS ativo disponível.'];
    }

    $closeLink = false;
    $link = $linkPreCarregado;
    if (!$link) {
        $link = DBConnect();
        $closeLink = true;
    }

    $isLargeId = (is_numeric($protoSearch) && strlen($protoSearch) >= 8);
    $item = null;
    $ultimoErro = null;

    // Função interna curl para requisições rápidas
    $execCurlVds = function($urlPath) use ($token) {
        $ch = curl_init(VDS_BASE_URL . $urlPath);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Origin: ' . VDS_ORIGIN_HEADER
            ]
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return ['code' => $code, 'err' => $err, 'json' => $resp ? json_decode($resp, true) : null];
    };

    if ($isLargeId) {
        // IDs com 8 dígitos ou mais representam o `ocorrenciaId` interno da VDS
        // Tentativa 1: Detalhe direto pelo ID no path: GET /ocorrencia/{id}
        $r1 = $execCurlVds('/ocorrencia/' . urlencode($protoSearch));
        if ($r1['code'] === 200 && is_array($r1['json']) && (!empty($r1['json']['uuid']) || !empty($r1['json']['protocolo']))) {
            $candId = (int)($r1['json']['ocorrenciaId'] ?? ($r1['json']['id'] ?? 0));
            if ($candId === (int)$protoSearch || !empty($r1['json']['uuid'])) {
                $item = $r1['json'];
            }
        }

        // Tentativa 2: Busca por query param Id= na lista: GET /ocorrencia?Id={id}
        if (!$item) {
            $r2 = $execCurlVds('/ocorrencia?page=1&limit=5&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&Id=' . urlencode($protoSearch));
            if ($r2['code'] === 200 && is_array($r2['json'])) {
                $regs = $r2['json']['regs'] ?? ($r2['json']['items'] ?? []);
                foreach ($regs as $cand) {
                    $candId = (int)($cand['ocorrenciaId'] ?? ($cand['id'] ?? 0));
                    if ($candId === (int)$protoSearch) {
                        $item = $cand;
                        break;
                    }
                }
            }
        }

        // Tentativa 3: Busca por query param ocorrenciaId= na lista: GET /ocorrencia?ocorrenciaId={id}
        if (!$item) {
            $r3 = $execCurlVds('/ocorrencia?page=1&limit=5&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&ocorrenciaId=' . urlencode($protoSearch));
            if ($r3['code'] === 200 && is_array($r3['json'])) {
                $regs = $r3['json']['regs'] ?? ($r3['json']['items'] ?? []);
                foreach ($regs as $cand) {
                    $candId = (int)($cand['ocorrenciaId'] ?? ($cand['id'] ?? 0));
                    if ($candId === (int)$protoSearch) {
                        $item = $cand;
                        break;
                    }
                }
            }
        }
    }

    // Se for protocolo de tamanho normal (<= 7 dígitos) OU se as tentativas por ID não acharam
    if (!$item) {
        $rProto = $execCurlVds('/ocorrencia?page=1&limit=5&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&Protocolo=' . urlencode($protoSearch));
        if ($rProto['code'] === 401) {
            vds_mark_token_expired($token);
            if ($closeLink) DBClose($link);
            return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado na VDS.'];
        }
        if ($rProto['code'] === 200 && is_array($rProto['json'])) {
            $regs = $rProto['json']['regs'] ?? ($rProto['json']['items'] ?? []);
            $protoLimpo = ltrim($protoSearch, '0');
            foreach ($regs as $cand) {
                $candProto = trim((string)($cand['protocolo'] ?? ($cand['Protocolo'] ?? '')));
                $candProtoLimpo = ltrim($candProto, '0');
                $candId = (int)($cand['ocorrenciaId'] ?? ($cand['id'] ?? 0));

                if ($candProto === $protoSearch || ($protoLimpo !== '' && $candProtoLimpo === $protoLimpo) || ($isLargeId && $candId === (int)$protoSearch)) {
                    $item = $cand;
                    break;
                }
            }
        } else {
            $ultimoErro = $rProto['err'] ?: "HTTP {$rProto['code']}";
        }
    }

    if (empty($item)) {
        // Gravar marcador em dados_json para evitar que identificadores inexistentes na VDS travem a fila em execuções seguintes
        $stmtNotFound = mysqli_prepare($link, "UPDATE ocorrencias SET dados_json = '{\"vds_not_found\":true}' WHERE (id = ? OR protocolo_vds = ?) AND dados_json IS NULL");
        if ($stmtNotFound) {
            $tId = (int)$protoSearch;
            mysqli_stmt_bind_param($stmtNotFound, "is", $tId, $protoSearch);
            mysqli_stmt_execute($stmtNotFound);
            mysqli_stmt_close($stmtNotFound);
        }
        if ($closeLink) DBClose($link);
        $descTipo = $isLargeId ? "ID interno / Protocolo" : "Protocolo";
        return ['success' => false, 'message' => "{$descTipo} #{$protoSearch} não localizado na VDS." . ($ultimoErro ? " ({$ultimoErro})" : "")];
    }

    $realOcoId = (int)($item['ocorrenciaId'] ?? ($item['id'] ?? 0));
    $realProtocolo = $item['protocolo'] ?? ($item['Protocolo'] ?? $protoSearch);
    $realUuid = $item['uuid'] ?? ($item['uuid_remoto'] ?? null);

    // Parsear bloco e unidade (do campo cargo ou autor ou unidadeNome)
    $bloco = null;
    $unidade = null;
    if (!empty($item['autor']) && is_array($item['autor'])) {
        $bloco = $item['autor']['bloco'] ?? null;
        $unidade = $item['autor']['unidade'] ?? null;
    }
    if (empty($bloco) || empty($unidade)) {
        $cargoStr = $item['cargo'] ?? ($item['unidadeNome'] ?? '');
        if (preg_match('/Bl(?:oco|\.)\s*([A-Za-z0-9]+)\s*-\s*(\d+)/i', $cargoStr, $bu)) {
            $bloco = trim($bu[1]);
            $unidade = trim($bu[2]);
        }
    }
    if (empty($bloco)) { $bloco = 'Z'; }
    if (empty($unidade)) { $unidade = '999'; }

    // Prioriza dthora (data real de criação na VDS) em vez de dtExibicao (que é a última mensagem)
    $rawDt = $item['dthora'] ?? ($item['dtini'] ?? ($item['dtExibicao'] ?? ($item['abertura'] ?? null)));
    if ($rawDt && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $rawDt, $m)) {
        $abertura = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
    } elseif ($rawDt && preg_match('/^\d{4}-\d{2}-\d{2}/', $rawDt)) {
        $abertura = date('Y-m-d H:i:s', strtotime($rawDt));
    } else {
        $abertura = date('Y-m-d H:i:s');
    }

    $ocoTipo = (int)($item['tipoId'] ?? ($item['tipo'] ?? ($item['ocoTipo'] ?? 115)));
    $status = $item['statusNome'] ?? ($item['statusStr'] ?? ($item['status'] ?? 'Aberto'));
    $jsonEnc = json_encode($item, JSON_UNESCAPED_UNICODE);

    // Timestamp da última interação/mensagem vindo da VDS
    $dtUltimaMsgSql = null;
    $rawExib = $item['dtExibicao'] ?? ($item['dthora'] ?? null);
    if ($rawExib && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}:\d{2}:\d{2})/', $rawExib, $mE)) {
        $dtUltimaMsgSql = "{$mE[3]}-{$mE[2]}-{$mE[1]} {$mE[4]}";
    } elseif ($rawExib && preg_match('/^\d{4}-\d{2}-\d{2}/', $rawExib)) {
        $dtUltimaMsgSql = date('Y-m-d H:i:s', strtotime($rawExib));
    }

    $blocoReal = ($bloco !== 'Z') ? $bloco : null;
    $unidadeReal = ($unidade !== '999') ? $unidade : null;

    $stmtUp = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), status = ?, dados_json = ?, data_ultima_mensagem = IFNULL(?, data_ultima_mensagem), abertura = ? WHERE id = ? OR protocolo_vds = ?");
    $targetId = is_numeric($protoSearch) ? (int)$protoSearch : $realOcoId;
    mysqli_stmt_bind_param($stmtUp, "ssissssssis", $realUuid, $realProtocolo, $ocoTipo, $blocoReal, $unidadeReal, $status, $jsonEnc, $dtUltimaMsgSql, $abertura, $targetId, $protoSearch);
    $ok = mysqli_stmt_execute($stmtUp);
    $rowsAffected = mysqli_stmt_affected_rows($stmtUp);
    mysqli_stmt_close($stmtUp);

    // Se não havia o registro com id ou protocolo_vds, tenta atualizar pelo id retornado pela VDS
    if ($rowsAffected === 0 && $realOcoId > 0 && $realOcoId !== $targetId) {
        $stmtUp2 = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), status = ?, dados_json = ?, data_ultima_mensagem = IFNULL(?, data_ultima_mensagem), abertura = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtUp2, "ssissssssi", $realUuid, $realProtocolo, $ocoTipo, $blocoReal, $unidadeReal, $status, $jsonEnc, $dtUltimaMsgSql, $abertura, $realOcoId);
        mysqli_stmt_execute($stmtUp2);
        mysqli_stmt_close($stmtUp2);
    }

    $mapaNomes = [
        115 => 'Fale com o Conselho',
        247 => 'Monitoramento',
        114 => 'Livro de ocorrência',
        86  => 'Fale com o Síndico',
        109 => 'Fale com o Síndico de Bloco',
        102 => 'Fale com a Administração',
        145 => 'Fale com a Mensageria',
        87  => 'Fale com a portaria',
        126 => 'Fale com a Supervisão',
        172 => 'Suporte ao Controle de Acesso'
    ];

    if ($closeLink) {
        DBClose($link);
    }

    return [
        'success' => true,
        'protocolo' => $realProtocolo,
        'uuid' => $realUuid,
        'oco_tipo' => $ocoTipo,
        'tipo_nome' => $mapaNomes[$ocoTipo] ?? 'Outros / Diversos',
        'bloco' => $blocoReal,
        'unidade' => $unidadeReal,
        'status' => $status
    ];
}

/**
 * Varre o banco local por ocorrências legadas (sem protocolo_vds, sem uuid_remoto ou com tipo Outros/Diversos)
 * e realiza a busca na API VDS para enriquecer e preencher uuid_remoto, oco_tipo, bloco/unidade e dados_json.
 */
function vds_enrich_legacy_ocorrencias($filtro = 'outros', $limit = 100, $delayMs = 150, $usuarioIdConselho = null, $callbackProgresso = null) {
    $link = DBConnect();

    // 1. Garantir que protocolo_vds seja populado com o id numérico legado para onde estivesse NULL
    @mysqli_query($link, "UPDATE ocorrencias SET protocolo_vds = CAST(id AS CHAR) WHERE (protocolo_vds IS NULL OR protocolo_vds = '') AND id > 0");

    // 2. Montar cláusula WHERE conforme filtro selecionado
    // Ignora registros que já foram testados e confirmados como inexistentes na VDS (vds_not_found)
    $sqlWhere = " WHERE id > 0 AND (dados_json IS NULL OR dados_json NOT LIKE '%vds_not_found%') ";
    if ($filtro === 'sem_uuid') {
        $sqlWhere .= " AND (uuid_remoto IS NULL OR uuid_remoto = '') ";
    } elseif ($filtro === 'vds' || $filtro === 'vds_reais') {
        // Foca estritamente nos protocolos legítimos da VDS (IDs até 7 dígitos) que precisam de UUID ou classificação
        $sqlWhere .= " AND (uuid_remoto IS NULL OR uuid_remoto = '' OR oco_tipo IS NULL OR oco_tipo = 0 OR oco_tipo NOT IN (115,247,114,86,109,102,145,87,126,172) OR dados_json IS NULL) AND (LENGTH(protocolo_vds) <= 7 OR id < 10000000) ";
    } elseif ($filtro === 'todos') {
        // Todas as ocorrências
    } else {
        // Padrão 'outros': não tem uuid, ou não tem tipo, ou tipo = 0, ou tipo não mapeado nas 10 categorias oficiais, ou sem dados_json
        $sqlWhere .= " AND (uuid_remoto IS NULL OR uuid_remoto = '' OR oco_tipo IS NULL OR oco_tipo = 0 OR oco_tipo NOT IN (115,247,114,86,109,102,145,87,126,172) OR dados_json IS NULL) ";
    }

    $sqlLimit = "";
    $limit = (int)$limit;
    if ($limit > 0) {
        $sqlLimit = " LIMIT " . $limit;
    }

    $sql = "SELECT id, protocolo_vds, oco_tipo, uuid_remoto, bloco, unidade FROM ocorrencias {$sqlWhere} ORDER BY id DESC {$sqlLimit}";
    $res = mysqli_query($link, $sql);

    $count = 0;
    $naoEncontrados = 0;
    $erros = 0;
    $total = 0;

    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        $token = vds_get_token(null, true);
    }

    if ($res) {
        $total = mysqli_num_rows($res);
        $idx = 0;
        while ($row = mysqli_fetch_assoc($res)) {
            $idx++;
            $proto = !empty($row['protocolo_vds']) ? $row['protocolo_vds'] : (string)$row['id'];
            
            $resUpdate = vds_atualizar_ocorrencia_por_protocolo($proto, $usuarioIdConselho, $token, $link);
            
            if ($resUpdate['success']) {
                $count++;
            } elseif (!empty($resUpdate['httpCode']) && $resUpdate['httpCode'] === 401) {
                // Token expirou, renovar
                $token = vds_get_token($usuarioIdConselho) ?: vds_get_token(null, true);
                $erros++;
            } else {
                $naoEncontrados++;
            }

            if (is_callable($callbackProgresso)) {
                $callbackProgresso($idx, $total, $row, $resUpdate);
            }

            if ($delayMs > 0 && $idx < $total) {
                usleep((int)$delayMs * 1000);
            }
        }
    }

    DBClose($link);
    return [
        'success' => true,
        'updated' => $count,
        'nao_encontrados' => $naoEncontrados,
        'erros' => $erros,
        'total' => $total
    ];
}

/**
 * Recupera o UUID padrão do condomínio VDS cadastrado no cache local ou fallback fixo.
 */
function vds_get_default_condominio_uuid() {
    $link = DBConnect();
    $res = mysqli_query($link, "SELECT uuid_remoto FROM vds_uuid_mapping WHERE entidade_tipo = 'condominio' AND uuid_remoto IS NOT NULL AND uuid_remoto != '' LIMIT 1");
    if ($res && $row = mysqli_fetch_assoc($res)) {
        DBClose($link);
        return $row['uuid_remoto'];
    }
    DBClose($link);
    return '7AD5A317-7494-429C-9A9C-BBA69BA1A6BD';
}

/**
 * Consulta a lista de funcionários elegíveis para encaminhamento de uma ocorrência.
 * GET /ocorrencia/encaminhar/funcionarios?condominioUuid={condominioUuid}&ocorrenciaUuid={ocorrenciaUuid}
 */
function vds_get_encaminhar_funcionarios($ocorrenciaUuid, $condominioUuid = null, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para VDS.'];
    }

    $condominioUuid = $condominioUuid ?: vds_get_default_condominio_uuid();
    $url = VDS_BASE_URL . '/ocorrencia/encaminhar/funcionarios?condominioUuid=' . urlencode($condominioUuid) . '&ocorrenciaUuid=' . urlencode($ocorrenciaUuid);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) RecManVDS/1.0',
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json, text/plain, */*',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao consultar funcionários para encaminhamento.'];
    }

    if ($httpCode !== 200 || !$response) {
        return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro ao consultar funcionários elegíveis na VDS.'];
    }

    $data = json_decode($response, true);
    return [
        'success' => true,
        'totalRegs' => $data['totalRegs'] ?? 0,
        'page' => $data['page'] ?? 1,
        'limit' => $data['limit'] ?? 0,
        'regs' => $data['regs'] ?? (is_array($data) ? $data : [])
    ];
}

/**
 * Consulta a lista de grupos elegíveis para encaminhamento de uma ocorrência.
 * GET /ocorrencia/encaminhar/grupos?condominioUuid={condominioUuid}&ocorrenciaUuid={ocorrenciaUuid}
 */
function vds_get_encaminhar_grupos($ocorrenciaUuid, $condominioUuid = null, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para VDS.'];
    }

    $condominioUuid = $condominioUuid ?: vds_get_default_condominio_uuid();
    $url = VDS_BASE_URL . '/ocorrencia/encaminhar/grupos?condominioUuid=' . urlencode($condominioUuid) . '&ocorrenciaUuid=' . urlencode($ocorrenciaUuid);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) RecManVDS/1.0',
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json, text/plain, */*',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao consultar grupos para encaminhamento.'];
    }

    if ($httpCode !== 200 || !$response) {
        return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro ao consultar grupos elegíveis na VDS.'];
    }

    $data = json_decode($response, true);
    return [
        'success' => true,
        'data' => is_array($data) ? $data : []
    ];
}

/**
 * Realiza o encaminhamento de uma ocorrência para um Grupo (G) ou Funcionário (F).
 * POST /ocorrencia/encaminhar
 */
function vds_encaminhar_ocorrencia($ocorrenciaUuid, $destinoTipo, $destinoIdOrUuid, $comentario = null, $dataPrevista = null, $condominioUuid = null, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para VDS.'];
    }

    $condominioUuid = $condominioUuid ?: vds_get_default_condominio_uuid();
    $destinoTipoClean = strtoupper(trim($destinoTipo)); // 'G' ou 'F'

    $payload = [
        'uuid' => $ocorrenciaUuid,
        'condominioUuid' => $condominioUuid,
        'tipo' => 'E',
        'destinoTipo' => $destinoTipoClean,
        'dataPrevista' => $dataPrevista,
        'comentario' => $comentario
    ];

    if ($destinoTipoClean === 'G') {
        $payload['destinoId'] = (int)$destinoIdOrUuid;
    } else {
        $payload['destinoId'] = 0;
        $payload['destinoUuid'] = (string)$destinoIdOrUuid;
    }

    $ch = curl_init(VDS_BASE_URL . '/ocorrencia/encaminhar');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 35,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) RecManVDS/1.0',
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json, text/plain, */*',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao encaminhar ocorrência.'];
    }

    if (($httpCode !== 200 && $httpCode !== 201) || !$response) {
        if ($httpCode === 0 || $curlErrno === CURLE_OPERATION_TIMEDOUT) {
            return [
                'success' => false,
                'httpCode' => 0,
                'curlError' => $curlError,
                'message' => 'Tempo limite esgotado ao aguardar resposta da VDS (Timeout). A VDS costuma processar o encaminhamento em segundo plano. Por favor, recarregue o chamado para verificar se o encaminhamento foi aplicado antes de tentar novamente.'
            ];
        }

        $remoteMsg = null;
        if ($response) {
            $errData = json_decode($response, true);
            if (is_array($errData)) {
                $remoteMsg = $errData['message'] ?? $errData['msg'] ?? null;
            }
        }

        return [
            'success' => false,
            'httpCode' => $httpCode,
            'curlError' => $curlError ?: null,
            'message' => $remoteMsg ?: ('Erro ao encaminhar ocorrência na VDS' . ($httpCode ? ' (HTTP ' . $httpCode . ')' : '') . '.')
        ];
    }

    $data = json_decode($response, true);
    return [
        'success' => true,
        'ocorrenciaId' => $data['ocorrenciaId'] ?? null,
        'msg' => $data['msg'] ?? 'Encaminhado com sucesso!',
        'raw' => $data
    ];
}

/**
 * Listar tipos/subtipos de classificação de ocorrência.
 * GET /ocorrencia_tipo?Ativo=true&OcoTipo={grupoId}&OcoPai={grupoId}
 */
function vds_get_ocorrencia_tipos_classificacao($ocoTipo = null, $ocoPai = null, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para VDS.'];
    }

    $url = VDS_BASE_URL . '/ocorrencia_tipo?Ativo=true';
    if ($ocoTipo !== null) {
        $url .= '&OcoTipo=' . urlencode($ocoTipo);
    }
    if ($ocoPai !== null) {
        $url .= '&OcoPai=' . urlencode($ocoPai);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json, text/plain, */*',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao consultar tipos de ocorrência.'];
    }

    if ($httpCode !== 200 || !$response) {
        return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro ao consultar tipos de ocorrência na VDS.'];
    }

    $data = json_decode($response, true);
    return [
        'success' => true,
        'data' => is_array($data) ? $data : []
    ];
}

/**
 * Consulta os status possíveis de ocorrência para um determinado grupo.
 * GET /ocorrencia/status?grupo={grupoId}
 */
function vds_get_ocorrencia_status_possiveis($grupoId, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para VDS.'];
    }

    $url = VDS_BASE_URL . '/ocorrencia/status?grupo=' . urlencode($grupoId);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json, text/plain, */*',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao consultar status na VDS.'];
    }

    if ($httpCode !== 200 || !$response) {
        return ['success' => false, 'httpCode' => $httpCode, 'message' => 'Erro ao consultar status possíveis na VDS.'];
    }

    $data = json_decode($response, true);
    return [
        'success' => true,
        'data' => is_array($data) ? $data : []
    ];
}

/**
 * Altera a classificação ou status de uma ocorrência remota na VDS (ex: Fechar chamado com statusId = 25).
 * PUT /ocorrencia/{ocorrenciaUuid}/classificacao?condominioUuid={condominioUuid}
 */
function vds_alterar_status_classificacao($ocorrenciaUuid, $statusId, $classificacaoTipo = null, $prioridade = null, $condominioUuid = null, $usuarioIdConselho = null) {
    $token = vds_get_token($usuarioIdConselho);
    if (!$token) {
        return ['success' => false, 'message' => 'Nenhum token ativo disponível para VDS.'];
    }

    $condominioUuid = $condominioUuid ?: vds_get_default_condominio_uuid();
    $url = VDS_BASE_URL . '/ocorrencia/' . urlencode($ocorrenciaUuid) . '/classificacao?condominioUuid=' . urlencode($condominioUuid);

    $payload = [
        'classificacaoTipo' => $classificacaoTipo !== null ? (int)$classificacaoTipo : null,
        'statusId' => $statusId !== null ? (int)$statusId : null,
        'prioridade' => $prioridade !== null ? (int)$prioridade : null
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) RecManVDS/1.0',
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json, text/plain, */*',
            'Origin: ' . VDS_ORIGIN_HEADER
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode === 401) {
        vds_mark_token_expired($token);
        return ['success' => false, 'httpCode' => 401, 'message' => 'Token expirado ao alterar status da ocorrência.'];
    }

    if ($httpCode !== 200 || !$response) {
        if ($httpCode === 0 || $curlErrno === CURLE_OPERATION_TIMEDOUT) {
            return [
                'success' => false,
                'httpCode' => 0,
                'curlError' => $curlError,
                'message' => 'Tempo limite esgotado ao aguardar resposta da VDS (Timeout). Por favor, recarregue a tela para verificar se o status foi atualizado.'
            ];
        }

        $remoteMsg = null;
        if ($response) {
            $errData = json_decode($response, true);
            if (is_array($errData)) {
                $remoteMsg = $errData['message'] ?? $errData['msg'] ?? null;
            }
        }

        return [
            'success' => false,
            'httpCode' => $httpCode,
            'curlError' => $curlError ?: null,
            'message' => $remoteMsg ?: ('Erro ao alterar status/classificação na VDS' . ($httpCode ? ' (HTTP ' . $httpCode . ')' : '') . '.')
        ];
    }

    $jsonDec = json_decode($response, true);
    return [
        'success' => true,
        'response' => $jsonDec ?? true
    ];
}

/**
 * Garante que a tabela ocorrencias_respostas_rapidas existe e insere modelos padrão se vazia.
 */
function vds_ensure_respostas_rapidas_table_exists($link) {
    $sqlTabela = "CREATE TABLE IF NOT EXISTS ocorrencias_respostas_rapidas (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        titulo VARCHAR(150) NOT NULL,
        categoria VARCHAR(80) NOT NULL DEFAULT 'Geral',
        texto TEXT NOT NULL,
        conselheiro_id INT NULL,
        ativo TINYINT(1) NOT NULL DEFAULT 1,
        ordem INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_ativo (ativo),
        KEY idx_categoria (categoria),
        KEY idx_ordem (ordem)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    @mysqli_query($link, $sqlTabela);

    // Se estiver vazia, insere sementes iniciais
    $resCheck = @mysqli_query($link, "SELECT COUNT(*) as total FROM ocorrencias_respostas_rapidas");
    if ($resCheck) {
        $row = mysqli_fetch_assoc($resCheck);
        if ($row && (int)$row['total'] === 0) {
            $modelos = [
                ['Barulho fora do horário regulamentar', 'Convivência', 10, "Prezado(a) morador(a) da unidade {bloco}-{unidade},\n\nRecebemos o registro referente ao protocolo {protocolo}. Esclarecemos que o regimento interno do condomínio estabelece silêncio e respeito à convivência, especialmente fora dos horários permitidos. O chamado foi registrado e as providências cabíveis de orientação e monitoramento estão sendo adotadas pela administração."],
                ['Solicitação de fotos/evidências complementares', 'Esclarecimento', 20, "Prezado(a) condômino(a),\n\nPara que o Conselho e a Administração possam apurar adequadamente o ocorrido registrado no protocolo {protocolo}, solicitamos por gentileza o envio de mais informações e, se houver, fotos, vídeos ou identificação de data e horário exatos dos fatos narrados.\n\nAguardamos seu retorno para darmos prosseguimento."],
                ['Regras de Mudança e Cargas', 'Operacional', 30, "Prezado(a) morador(a) da unidade {bloco}-{unidade},\n\nLembramos que todas as mudanças e transportes de grandes volumes devem ser previamente agendados junto à administração/portaria, respeitando os horários permitidos e a reserva do elevador de serviço devidamente protegido.\n\nQualquer dúvida, estamos à disposição."],
                ['Encaminhado ao Síndico / Administração', 'Encaminhamento', 40, "Olá, agradecemos pelo seu contato.\n\nInformamos que a sua solicitação registrada no protocolo {protocolo} foi formalmente encaminhada ao Síndico e à equipe da Administração do condomínio para análise técnica e execução das providências necessárias."],
                ['Descarte de Lixo e Entulho', 'Áreas Comuns', 50, "Prezado(a) morador(a),\n\nOrientamos que o descarte de resíduos domésticos e recicláveis deve ser realizado exclusivamente nas lixeiras designadas e em sacos bem vedados. É expressamente vedado o descarte de entulhos de obras ou móveis descartados nas áreas comuns sem autorização prévia da administração."],
                ['Ocorrência Finalizada / Providências Adotadas', 'Encerramento', 60, "Prezado(a) morador(a),\n\nInformamos que as verificações pertinentes ao protocolo {protocolo} foram concluídas e as medidas cabíveis foram adotadas pela gestão condominial. Agradecemos pela sua colaboração na manutenção da ordem e boa convivência em nosso condomínio."]
            ];
            $stmt = @mysqli_prepare($link, "INSERT INTO ocorrencias_respostas_rapidas (titulo, categoria, ordem, texto, ativo) VALUES (?, ?, ?, ?, 1)");
            if ($stmt) {
                foreach ($modelos as $m) {
                    mysqli_stmt_bind_param($stmt, "ssis", $m[0], $m[1], $m[2], $m[3]);
                    mysqli_stmt_execute($stmt);
                }
                mysqli_stmt_close($stmt);
            }
        }
    }
}

/**
 * Retorna lista de respostas rápidas cadastradas.
 */
function vds_listar_respostas_rapidas($ativoApenas = true) {
    $link = DBConnect();
    vds_ensure_respostas_rapidas_table_exists($link);

    $sql = "SELECT * FROM ocorrencias_respostas_rapidas";
    if ($ativoApenas) {
        $sql .= " WHERE ativo = 1";
    }
    $sql .= " ORDER BY categoria ASC, ordem ASC, titulo ASC";

    $res = mysqli_query($link, $sql);
    $lista = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $lista[] = $row;
        }
    }
    DBClose($link);
    return $lista;
}

/**
 * Salva ou atualiza uma resposta rápida.
 */
function vds_salvar_resposta_rapida($id, $titulo, $categoria, $texto, $conselheiroId = null, $ordem = 0) {
    $titulo = trim($titulo ?? '');
    $categoria = trim($categoria ?? '') ?: 'Geral';
    $texto = trim($texto ?? '');
    $id = (int)$id;
    $ordem = (int)$ordem;

    if (empty($titulo) || empty($texto)) {
        return ['success' => false, 'message' => 'Título e texto da resposta rápida são obrigatórios.'];
    }

    $link = DBConnect();
    vds_ensure_respostas_rapidas_table_exists($link);

    if ($id > 0) {
        $stmt = mysqli_prepare($link, "UPDATE ocorrencias_respostas_rapidas SET titulo = ?, categoria = ?, texto = ?, ordem = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "sssii", $titulo, $categoria, $texto, $ordem, $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        DBClose($link);
        return ['success' => $ok, 'message' => $ok ? 'Resposta rápida atualizada com sucesso!' : 'Erro ao atualizar resposta rápida.', 'id' => $id];
    } else {
        $stmt = mysqli_prepare($link, "INSERT INTO ocorrencias_respostas_rapidas (titulo, categoria, texto, conselheiro_id, ordem, ativo) VALUES (?, ?, ?, ?, ?, 1)");
        mysqli_stmt_bind_param($stmt, "sssii", $titulo, $categoria, $texto, $conselheiroId, $ordem);
        $ok = mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($link);
        mysqli_stmt_close($stmt);
        DBClose($link);
        return ['success' => $ok, 'message' => $ok ? 'Resposta rápida cadastrada com sucesso!' : 'Erro ao cadastrar resposta rápida.', 'id' => $newId];
    }
}

/**
 * Exclui uma resposta rápida.
 */
function vds_excluir_resposta_rapida($id) {
    $id = (int)$id;
    if ($id <= 0) {
        return ['success' => false, 'message' => 'ID inválido.'];
    }

    $link = DBConnect();
    vds_ensure_respostas_rapidas_table_exists($link);
    $stmt = mysqli_prepare($link, "DELETE FROM ocorrencias_respostas_rapidas WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    DBClose($link);

    return ['success' => $ok, 'message' => $ok ? 'Resposta rápida excluída com sucesso!' : 'Erro ao excluir resposta rápida.'];
}



