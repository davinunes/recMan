<?php
require_once __DIR__ . "/classes/repositorio.php";
require_once __DIR__ . "/classes/vds_acesso_service.php";
require_once __DIR__ . "/classes/vds_ocorrencia_service.php";


switch ($_GET['metodo']) {
    case "novoUsuario":
        $dados['email'] = $_POST['email'];
        $dados['senha'] = $_POST['senha']; // Corrigi aqui
        $dados['nome'] = $_POST['nome'];
        $dados['status'] = $_POST['status'] ? $_POST['status'] : true;
        $dados['unidade'] = $_POST['unidade'];

        $response = upsertUsuario($dados);
        echo $response;
        // var_dump($response);
        // var_dump($dados); // Alterei para exibir o array $dados
        break;
    case "carregarUsuario":
        $id = $_GET['id'];
        $usuario = getUsuariosById($id); // Você precisa implementar essa função no repositório
        echo json_encode($usuario);
        break;
    case "editarUsuario":
        $dados['id'] = $_POST['id'];
        $dados['email'] = $_POST['email'];

        if (!empty($_POST['senha'])) {
            $dados['senha'] = $_POST['senha'];
        }

        $dados['nome'] = $_POST['nome'];
        $dados['status'] = $_POST['status'];
        $dados['unidade'] = $_POST['unidade'];

        // Upload de imagem, apenas se houver arquivo válido
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $avatarTmpName = $_FILES['avatar']['tmp_name'];
            $avatarExtension = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
            $avatarFileName = "avatar{$_POST['id']}.$avatarExtension";
            $avatarFullPath = "raw/$avatarFileName";

            if (move_uploaded_file($avatarTmpName, $avatarFullPath)) {
                $dados['avatar'] = $avatarFullPath; // <-- SOMENTE AQUI
            } else {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => "Erro ao mover o arquivo."]);
                exit;
            }
        }

        $response = upsertUsuario($dados);
        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "novoRecurso":
        $dados = $_POST;

        $response = upsertRecurso($dados);
        echo $response;
        // var_dump($response);
        // var_dump($dados); 
        break;
    case "buscaHistorico":
        $num = $_POST['numero'];
        $ano = $_POST['ano'];

        $response = buscaNotificacoes($num, $ano);
        $recursos = buscaRecursoParecer($num, $ano);

        // Prepara a resposta em formato JSON
        $response = [
            'success' => true,
            'data' => [
                'notificacoes' => $response,
                'recursos' => $recursos
            ],
            'timestamp' => date('Y-m-d H:i:s')
        ];

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        // var_dump($response);
        // var_dump($dados); 
        break;
    case "novoComentario":
        session_start();

        $dados = $_POST;
        $dados["user_id"] = $_SESSION["user_id"];

        $id_mensagem = upsertComentario($dados);
        if (is_numeric($id_mensagem)) {
            // Process uploads
            if (isset($_FILES['anexos']) && !empty($_FILES['anexos']['name'][0])) {
                foreach ($_FILES['anexos']['name'] as $i => $name) {
                    if ($_FILES['anexos']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpName = $_FILES['anexos']['tmp_name'][$i];
                        $ext = pathinfo($name, PATHINFO_EXTENSION);
                        $fileName = "msg_{$id_mensagem}_{$i}_" . time() . ".$ext";
                        $fullPath = "storage/comentarios/$fileName";

                        if (!is_dir("storage/comentarios")) mkdir("storage/comentarios", 0777, true);

                        if (move_uploaded_file($tmpName, $fullPath)) {
                            if (!upsertMensagemAnexo($id_mensagem, $name, $fullPath)) {
                                if (file_exists($fullPath)) unlink($fullPath);
                                error_log("Erro ao vincular anexo no banco: $fullPath");
                            }
                        } else {
                            error_log("Erro ao mover arquivo para: $fullPath");
                            echo "Erro ao salvar anexo: no permissões?"; 
                            exit;
                        }
                    }
                }
            }
            echo "ok";
        } else {
            echo $id_mensagem;
        }
        break;
    case "editaComentario":
        session_start();

        if (empty($_POST['id_mensagem']) || !isset($_POST['messageText'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'ID da mensagem ou texto ausente']);
            break;
        }

        $dados = $_POST;
        $dados['id_comentario'] = $dados['id_mensagem']; // Ajuste para o repositório
        $dados['comentario'] = $dados['messageText'];    // Ajuste para o repositório
        $dados['usuario'] = $_SESSION["user_id"];
        
        $response = updateComentario($dados);
        
        if ($response === "ok") {
            $id_msg = $dados['id_mensagem'];
            // Process uploads
            if (isset($_FILES['anexos']) && !empty($_FILES['anexos']['name'][0])) {
                foreach ($_FILES['anexos']['name'] as $i => $name) {
                    if ($_FILES['anexos']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpName = $_FILES['anexos']['tmp_name'][$i];
                        $ext = pathinfo($name, PATHINFO_EXTENSION);
                        $fileName = "msg_{$id_msg}_updated_{$i}_" . time() . ".$ext";
                        $fullPath = "storage/comentarios/$fileName";

                        if (!is_dir("storage/comentarios")) mkdir("storage/comentarios", 0777, true);

                        if (move_uploaded_file($tmpName, $fullPath)) {
                            if (!upsertMensagemAnexo($id_msg, $name, $fullPath)) {
                                if (file_exists($fullPath)) unlink($fullPath);
                                error_log("Erro ao vincular anexo atualizado no banco: $fullPath");
                            }
                        } else {
                            error_log("Erro ao mover arquivo atualizado para: $fullPath");
                            header('Content-Type: application/json; charset=utf-8');
                            echo json_encode(['success' => false, 'error' => "Erro ao salvar anexo durante edição"]);
                            exit;
                        }
                    }
                }
            }
        }
        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "getComentarioAnexos":
        $id = $_POST['id_mensagem'];
        echo json_encode(getMensagemAnexos($id));
        break;
    case "deleteAnexoComentario":
        $id = $_POST['id_anexo'];
        if (deleteMensagemAnexo($id)) {
            echo "ok";
        } else {
            echo "Erro ao deletar";
        }
        break;
    case "novaDiligencia":
        session_start();

        $dados = $_POST;
        $dados["user_id"] = $_SESSION["user_id"];

        $id_diligencia = upsertDiligencia($dados);
        if (is_numeric($id_diligencia)) {
            // Handle file uploads
            if (isset($_FILES['anexos']) && !empty($_FILES['anexos']['name'][0])) {
                $id_dil = $id_diligencia;

                foreach ($_FILES['anexos']['name'] as $i => $name) {
                    if ($_FILES['anexos']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpName = $_FILES['anexos']['tmp_name'][$i];
                        $ext = pathinfo($name, PATHINFO_EXTENSION);
                        $fileName = "dil_{$id_dil}_{$i}_" . time() . ".$ext";
                        $fullPath = "storage/diligencias/$fileName";

                        if (!is_dir("storage/diligencias"))
                            mkdir("storage/diligencias", 0777, true);

                        if (move_uploaded_file($tmpName, $fullPath)) {
                            if (!upsertDiligenciaAnexo($id_diligencia, $name, $fullPath)) {
                                if (file_exists($fullPath)) unlink($fullPath);
                                error_log("Erro ao vincular anexo diligencia no banco: $fullPath");
                            }
                        } else {
                            error_log("Erro ao mover anexo diligencia para: $fullPath");
                            echo "Erro ao salvar anexo de diligência";
                            exit;
                        }
                    }
                }
            }
            echo "ok";
        } else {
            echo $id_diligencia;
        }
        break;
    case "editaDiligencia":
        session_start();

        if (empty($_POST['id_diligencia']) || !isset($_POST['messageText'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'ID da diligência ou texto ausente']);
            break;
        }

        $dados = $_POST;
        $dados['usuario'] = $_SESSION["user_id"];
        $response = updateDiligencia($dados);

        if ($response === "ok") {
            // Se houver novos arquivos no upload
            if (isset($_FILES['anexos']) && !empty($_FILES['anexos']['name'][0])) {
                $id_dil = $dados['id_diligencia'];
                foreach ($_FILES['anexos']['name'] as $i => $name) {
                    if ($_FILES['anexos']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpName = $_FILES['anexos']['tmp_name'][$i];
                        $ext = pathinfo($name, PATHINFO_EXTENSION);
                        $fileName = "dil_{$id_dil}_updated_{$i}_" . time() . ".$ext";
                        $fullPath = "storage/diligencias/$fileName";

                        if (!is_dir("storage/diligencias"))
                            mkdir("storage/diligencias", 0777, true);

                        if (move_uploaded_file($tmpName, $fullPath)) {
                            if (!upsertDiligenciaAnexo($id_dil, $name, $fullPath)) {
                                if (file_exists($fullPath)) unlink($fullPath);
                                error_log("Erro ao vincular anexo diligencia atualizado no banco: $fullPath");
                            }
                        }
                    }
                }
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "getProximoNumeroDocumentoOficial":
        header('Content-Type: application/json; charset=utf-8');
        $tipo = $_POST['tipo'] ?? 'orientacao_tecnica';
        $ano = (int)($_POST['ano'] ?? date('Y'));
        $proximo = getProximoNumeroDocumentoOficial($tipo, $ano);
        echo json_encode(['success' => true, 'proximo_numero' => $proximo]);
        break;
    case "salvarDocumentoOficial":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $dados = $_POST;
        $dados['id_usuario'] = $_SESSION['user_id'] ?? 0;
        $res = upsertDocumentoOficial($dados);
        if ($res) {
            echo json_encode(['success' => true, 'id' => $res]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Erro ao salvar documento oficial']);
        }
        break;
    case "deletarDocumentoOficial":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && deleteDocumentoOficial($id)) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Erro ao excluir documento']);
        }
        break;
    case "getDocumentoOficialById":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $id = (int)($_POST['id'] ?? 0);
        $doc = getDocumentoOficialById($id);
        if ($doc) {
            echo json_encode(['success' => true, 'data' => $doc]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Documento não encontrado']);
        }
        break;
    case "previewDocumentoOficial":
        session_start();
        require_once "classes/typstPdfService.php";
        $dados = $_POST;
        
        if (!empty($dados['id'])) {
            $docDb = getDocumentoOficialById($dados['id']);
            if ($docDb) {
                // Mescla os dados do banco com os dados postados, preservando overrides do POST
                $dados = array_merge($docDb, $dados);
            }
        }
        
        $tiposRotulo = [
            'orientacao_tecnica' => 'ORIENTAÇÃO TÉCNICA',
            'parecer_opinativo'  => 'PARECER OPINATIVO',
            'entendimento'       => 'ENTENDIMENTO DO CONSELHO',
            'instrucao_normativa'=> 'INSTRUÇÃO NORMATIVA'
        ];
        $dados['tipo_rotulo'] = $tiposRotulo[$dados['tipo'] ?? ''] ?? strtoupper(str_replace('_', ' ', $dados['tipo'] ?? 'DOCUMENTO OFICIAL'));
        if (!empty($dados['data_emissao'])) {
            $parts = explode('-', $dados['data_emissao']);
            if (count($parts) === 3) {
                $dados['data_emissao'] = "{$parts[2]}/{$parts[1]}/{$parts[0]}";
            }
        }
        $res = TypstPdfService::gerarDocumentoOficial($dados, true);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($res);
        break;
    case "previaEmailDiligencia":
    case "notificarRequerente":
        session_start();
        require_once "classes/mail_helper.php";
        $action = $_GET['metodo'];

        $id_diligencia = $_POST['id_diligencia'];
        $diligencia = getDiligenciaById($id_diligencia);
        if (!$diligencia) {
            echo json_encode(['error' => "Diligência não encontrada"]);
            break;
        }

        $recurso = getRecursoById($diligencia['id_recurso']);
        if (!$recurso) {
            echo json_encode(['error' => "Recurso não encontrado"]);
            break;
        }

        $emailRequerente = $recurso['email'];
        if (!$emailRequerente) {
            echo json_encode(['error' => "E-mail do requerente não cadastrado"]);
            break;
        }

        // Get boardroom emails
        $configs = getConfigEmails();
        $cc = [];
        $sindicoEmail = null;
        $copiarSubs = getConfigSistema('copiar_subsindicos_diligencia') == '1';

        foreach ($configs as $config) {
            if (!$config['ativo'])
                continue;
            if ($config['funcao'] == 'sindico') {
                $sindicoEmail = $config['email'];
            } else if ($config['funcao'] == 'administracao') {
                $cc[] = $config['email'];
            } else if ($config['funcao'] == 'subsindico' && $copiarSubs) {
                if ($config['bloco'] == $recurso['bloco']) {
                    $cc[] = $config['email'];
                }
            }
        }
        if ($sindicoEmail)
            $cc[] = $sindicoEmail;

        $assunto = "Diligência do Recurso: " . $recurso['numero'];
        $corpo = "<html><body>";
        $corpo .= "<p>Prezado condômino,</p>";
        $corpo .= "<p>Ao analisar o pedido de recurso, foi registrada uma diligência referente ao seu recurso <b>{$recurso['numero']}</b>:</p>";
        $corpo .= "<div style='padding: 15px; border: 1px solid #eee; background: #f9f9f9; font-style: italic;'>";
        $corpo .= nl2br(htmlspecialchars($diligencia['texto']));
        $corpo .= "</div>";
        // $corpo .= "<p>Você também pode acompanhar o andamento do seu recurso através sistema, usando o token <b>{$recurso['token']}</b> e o número do recurso <b>{$recurso['numero']}</b>.</p>";

        $anexos = getDiligenciaAnexos($id_diligencia);
        if (!empty($anexos)) {
            $corpo .= "<p><b>Anexos incluídos:</b></p><ul>";
            foreach ($anexos as $ax) {
                $corpo .= "<li>{$ax['nome_arquivo']}</li>";
            }
            $corpo .= "</ul>";
        }

        $corpo .= "<p>Atenciosamente,<br>Conselho Consultivo e Fiscal</p>";
        $corpo .= "</body></html>";

        if ($action == 'previaEmailDiligencia') {
            echo json_encode([
                'success' => true,
                'to' => $emailRequerente,
                'cc' => array_unique($cc),
                'subject' => $assunto,
                'body' => $corpo,
                'attachments' => $anexos
            ]);
        } else {
            // Proceder com o envio real - notificarRequerente
            $attachments = [];
            foreach ($anexos as $ax) {
                $attachments[] = ['name' => $ax['nome_arquivo'], 'path' => $ax['caminho_arquivo']];
            }

            $mime = MailHelper::buildMimeMessage($emailRequerente, $assunto, $corpo, array_unique($cc), [], $attachments);
            $res = MailHelper::sendViaGmail($mime);

            if (isset($res['id'])) {
                marcarDiligenciaEnviada($id_diligencia, $res['id']);
                echo "ok";
            } else {
                $errorMsg = "Erro desconhecido";
                if (isset($res['error'])) {
                    if (is_array($res['error'])) {
                        $errorMsg = $res['error']['message'] ?? json_encode($res['error']);
                    } else {
                        $errorMsg = $res['error'];
                    }
                }
                echo "Erro ao enviar e-mail: " . $errorMsg;
            }
        }
        break;
    case "buscarOcorrencia":
        $termo = $_POST['termo'];
        $res = buscarOcorrenciaDigital($termo);
        echo json_encode($res);
        break;
    case "vincularOcorrencia":
        $idRec = $_POST['id_recurso'];
        $idOc = $_POST['id_ocorrencia'];
        if (linkRecursoOcorrencia($idRec, $idOc)) {
            echo "ok";
        } else {
            echo "Erro ao vincular";
        }
        break;
    case "getDiligenciaAnexos":
        $id = $_POST['id_diligencia'];
        echo json_encode(getDiligenciaAnexos($id));
        break;
    case "deleteAnexoDiligencia":
        $id = $_POST['id_anexo'];
        if (deleteDiligenciaAnexo($id)) {
            echo "ok";
        } else {
            echo "Erro ao deletar";
        }
        break;
    case "getConfigEmails":
        echo json_encode(getConfigEmails());
        break;
    case "upsertConfigEmail":
        if (upsertConfigEmail($_POST))
            echo "ok";
        else
            echo "erro";
        break;
    case "upsertConfigSistema":
        if (upsertConfigSistema($_POST['chave'], $_POST['valor']))
            echo "ok";
        else
            echo "erro";
        break;
    case "upsertMultipleConfigSistema":
        session_start();
        $success = true;
        if (isset($_POST['configs']) && is_array($_POST['configs'])) {
            foreach ($_POST['configs'] as $chave => $valor) {
                if (!upsertConfigSistema($chave, $valor)) {
                    $success = false;
                }
            }
        } else {
            $success = false;
        }
        echo $success ? "ok" : "erro";
        break;
    case "probeModelosGemini":
        session_start();
        header('Content-Type: application/json; charset=utf-8');

        $geminiKey = trim($_POST['api_key'] ?? '');
        if (empty($geminiKey)) {
            $geminiKey = getConfigSistema('gemini_api_key');
        }
        if (empty($geminiKey)) {
            $envPath = __DIR__ . '/magnacom-sistema/.env';
            if (file_exists($envPath)) {
                $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line) || strpos($line, '#') === 0) continue;
                    $parts = explode('=', $line, 2);
                    if (count($parts) === 2 && trim($parts[0]) === 'GEMINI_API_KEY') {
                        $geminiKey = trim($parts[1]);
                        if (preg_match('/^"([^"]*)"$/', $geminiKey, $matches) || preg_match('/^\'([^\']*)\'$/', $geminiKey, $matches)) {
                            $geminiKey = $matches[1];
                        }
                        break;
                    }
                }
            }
        }

        if (empty($geminiKey)) {
            echo json_encode(['success' => false, 'error' => 'Chave de API não informada e não encontrada no sistema (.env ou banco).']);
            break;
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models?key=" . urlencode($geminiKey);

        $t0 = microtime(true);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        curl_close($ch);
        $latencyMs = round((microtime(true) - $t0) * 1000);

        if ($response === false || $httpCode === 0) {
            $msg = ($curlErrno === 28) ? "Timeout na conexão (20s) com a API do Gemini." : "Falha cURL ({$curlErrno}): {$curlError}";
            echo json_encode(['success' => false, 'error' => $msg, 'latencyMs' => $latencyMs]);
            break;
        }

        $resData = json_decode($response, true);
        if ($httpCode !== 200) {
            $errMsg = $resData['error']['message'] ?? "Código HTTP {$httpCode} retornado pelo Google.";
            echo json_encode(['success' => false, 'httpCode' => $httpCode, 'error' => $errMsg, 'latencyMs' => $latencyMs]);
            break;
        }

        $rawModels = $resData['models'] ?? [];
        $modelList = [];

        foreach ($rawModels as $m) {
            $rawName = $m['name'] ?? '';
            $cleanName = str_replace('models/', '', $rawName);
            $methods = $m['supportedGenerationMethods'] ?? [];

            $modelList[] = [
                'id' => $cleanName,
                'name' => $rawName,
                'displayName' => $m['displayName'] ?? $cleanName,
                'description' => $m['description'] ?? '',
                'inputTokenLimit' => $m['inputTokenLimit'] ?? null,
                'outputTokenLimit' => $m['outputTokenLimit'] ?? null,
                'supportedMethods' => $methods,
                'supportsGenerateContent' => in_array('generateContent', $methods)
            ];
        }

        echo json_encode([
            'success' => true,
            'total' => count($modelList),
            'latencyMs' => $latencyMs,
            'keyPrefix' => substr($geminiKey, 0, 8) . '...',
            'models' => $modelList
        ], JSON_UNESCAPED_UNICODE);
        break;
    case "iaListarProvedores":
    case "iaSalvarProvedor":
    case "iaExcluirProvedor":
    case "iaProbeProvedor":
    case "iaSalvarEstrategia":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessão expirada.']);
            break;
        }
        require_once __DIR__ . "/classes/ia_service.php";

        if ($_GET['metodo'] === 'iaListarProvedores') {
            echo json_encode([
                'success' => true,
                'estrategia' => getConfigSistema('ia_estrategia') ?: 'fallback',
                'provedores' => iaListarProvedores(false, false)
            ], JSON_UNESCAPED_UNICODE);
        } elseif ($_GET['metodo'] === 'iaSalvarProvedor') {
            list($novoId, $erro) = iaSalvarProvedor($_POST);
            echo json_encode($novoId ? ['success' => true, 'id' => $novoId] : ['success' => false, 'error' => $erro], JSON_UNESCAPED_UNICODE);
        } elseif ($_GET['metodo'] === 'iaExcluirProvedor') {
            echo json_encode(['success' => iaExcluirProvedor((int)($_POST['id'] ?? 0))]);
        } elseif ($_GET['metodo'] === 'iaSalvarEstrategia') {
            $est = ($_POST['estrategia'] ?? '') === 'balanceado' ? 'balanceado' : 'fallback';
            echo json_encode(['success' => (bool)upsertConfigSistema('ia_estrategia', $est)]);
        } else { // iaProbeProvedor: usa dados do formulário; chave vazia + id => chave salva
            $tipo = trim($_POST['tipo_api'] ?? '');
            if (!in_array($tipo, IA_TIPOS_API, true)) {
                echo json_encode(['success' => false, 'error' => 'Tipo de API inválido.']);
                break;
            }
            $baseUrl = trim($_POST['base_url'] ?? '');
            if ($baseUrl === '' && $tipo === 'gemini') {
                $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
            }
            list($baseUrl, $erroUrl) = iaValidarBaseUrl($baseUrl, $tipo);
            if ($erroUrl) {
                echo json_encode(['success' => false, 'error' => $erroUrl]);
                break;
            }
            $chave = trim($_POST['api_key'] ?? '');
            if ($chave === '' && !empty($_POST['id'])) {
                $salvo = iaGetProvedor((int)$_POST['id'], true);
                $chave = $salvo ? $salvo['api_key'] : '';
            }
            if ($chave === '') {
                echo json_encode(['success' => false, 'error' => 'Informe a chave de API.']);
                break;
            }
            echo json_encode(iaListarModelos(['tipo_api' => $tipo, 'base_url' => $baseUrl, 'api_key' => $chave]), JSON_UNESCAPED_UNICODE);
        }
        break;
    case "sugerirParecerIA":
        session_start();
        header('Content-Type: application/json; charset=utf-8');

        $rec = $_POST['rec'] ?? '';
        if (empty($rec)) {
            echo json_encode(['success' => false, 'error' => 'Parâmetro rec ausente.']);
            break;
        }

        // 1. Obter os dados do recurso
        $sql = "SELECT r.* FROM recurso r WHERE r.numero = '" . DBEscape($rec) . "'";
        $res = DBExecute($sql);
        if (!$res || mysqli_num_rows($res) === 0) {
            echo json_encode(['success' => false, 'error' => 'Recurso não encontrado.']);
            break;
        }
        $recurso = mysqli_fetch_assoc($res);
        $recursoId = $recurso['id'];

        // 2. Obter o tipo e artigo da notificação correspondente
        $parts = explode('/', $rec);
        $num = isset($parts[0]) ? (int) $parts[0] : 0;
        $ano = isset($parts[1]) ? (int) $parts[1] : 0;
        $notifRecurso = getNotificacaoByNumeroAno($num, $ano);
        $artigoNota = ($notifRecurso && isset($notifRecurso['artigo'])) ? $notifRecurso['artigo'] : null;

        $artigoTexto = "Não informado.";
        if ($artigoNota) {
            $artigoTexto = getArtigoRegimentoTexto($artigoNota);
        }

        // 3. Obter comentários dos conselheiros (e eventuais anexos)
        $mensagens = getMensagens($recursoId);
        $comentariosStr = "";
        if (!empty($mensagens)) {
            foreach ($mensagens as $msg) {
                $linha = "- " . ($msg['nome'] ?? 'Conselheiro') . ": " . $msg['texto'];
                if (!empty($msg['id'])) {
                    $msgAnexos = getMensagemAnexos($msg['id']);
                    if (!empty($msgAnexos)) {
                        $nomesMsgAnx = array_filter(array_column($msgAnexos, 'nome_arquivo'));
                        if (!empty($nomesMsgAnx)) {
                            $linha .= " [Anexos: " . implode(', ', $nomesMsgAnx) . "]";
                        }
                    }
                }
                $comentariosStr .= $linha . "\n";
            }
        } else {
            $comentariosStr = "Nenhum comentário registrado.";
        }

        // 3b. Obter nomes dos anexos do recurso
        $anexosRecurso = getAnexos($rec);
        $anexosStr = "Nenhum anexo enviado.";
        if (!empty($anexosRecurso)) {
            $nomesAnexos = array_filter(array_column($anexosRecurso, 'nome_arquivo'));
            if (!empty($nomesAnexos)) {
                $anexosStr = "- " . implode("\n- ", $nomesAnexos);
            }
        }

        // 3c. Obter diligências do recurso (e seus anexos)
        $diligencias = getDiligencias($recursoId);
        $diligenciasStr = "Nenhuma diligência registrada.";
        if (!empty($diligencias)) {
            $linhasDil = [];
            foreach ($diligencias as $dil) {
                $dataDil = !empty($dil['timestamp']) ? date('d/m/Y H:i', strtotime($dil['timestamp'])) : '';
                $statusDil = !empty($dil['enviada_ao_requerente']) ? 'Enviada ao morador' : 'Interna';
                $autorDil = $dil['nome'] ?? 'Conselheiro';
                $linhaDil = "- [{$dataDil}] {$autorDil} ({$statusDil}): " . trim((string)($dil['texto'] ?? ''));
                if (!empty($dil['id'])) {
                    $dilAnexos = getDiligenciaAnexos($dil['id']);
                    if (!empty($dilAnexos)) {
                        $nomesDilAnx = array_filter(array_column($dilAnexos, 'nome_arquivo'));
                        if (!empty($nomesDilAnx)) {
                            $linhaDil .= " [Anexos: " . implode(', ', $nomesDilAnx) . "]";
                        }
                    }
                }
                $linhasDil[] = $linhaDil;
            }
            $diligenciasStr = implode("\n", $linhasDil);
        }

        // 4. Obter resultado da votação
        $votos = getMaisVotado($recursoId);
        $resultadoVoto = ($votos && isset($votos['voto'])) ? strtoupper($votos['voto']) : 'MANTER'; // assume MANTER por padrão se não houver votos

        // 5. Carregar chave da API Gemini
        $geminiKey = getConfigSistema('gemini_api_key');
        if (empty($geminiKey)) {
            $envPath = __DIR__ . '/magnacom-sistema/.env';
            if (file_exists($envPath)) {
                $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line) || strpos($line, '#') === 0) continue;
                    $parts = explode('=', $line, 2);
                    if (count($parts) === 2 && trim($parts[0]) === 'GEMINI_API_KEY') {
                        $geminiKey = trim($parts[1]);
                        if (preg_match('/^"([^"]*)"$/', $geminiKey, $matches) || preg_match('/^\'([^\']*)\'$/', $geminiKey, $matches)) {
                            $geminiKey = $matches[1];
                        }
                        break;
                    }
                }
            }
        }

        // Provedores genéricos cadastrados (ia_provedor) têm prioridade sobre a config legada do Gemini
        require_once __DIR__ . "/classes/ia_service.php";
        $usarProvedores = count(iaListarProvedores(true, false)) > 0;

        if (!$usarProvedores && empty($geminiKey)) {
            echo json_encode(['success' => false, 'error' => 'Nenhum provedor de IA ativo cadastrado e chave do Gemini (GEMINI_API_KEY) não configurada.']);
            break;
        }

        // 6. Preparar o prompt
        $systemPrompt = getConfigSistema('gemini_prompt_main');
        if (empty($systemPrompt)) {
            // Tenta backward compatibility com a chave antiga
            $systemPrompt = getConfigSistema('gemini_system_prompt');
        }
        if (empty($systemPrompt)) {
            $systemPrompt = "Você é um assistente de inteligência artificial encarregado de redigir pareceres formais e profissionais para o Conselho Consultivo e Fiscal de um condomínio residencial de alto padrão.\nSeu objetivo é sugerir textos profissionais e bem redigidos para cada campo do Parecer com base nas informações fornecidas.\n\nInstruções importantes para a redação:\n1. O estilo deve ser extremamente formal, profissional, claro e objetivo, adequado para um parecer administrativo/jurídico de condomínio de luxo.\n2. Evite linguagem informal. Utilize a norma padrão da língua portuguesa (Português do Brasil).\n3. Adapte a fundamentação e a análise à decisão do Conselho:\n   - Se for MANTER, justifique tecnicamente por que a multa/advertência está de acordo com as regras e por que a defesa do morador não prospera.\n   - Se for REVOGAR, explique com razoabilidade por que a infração deve ser desconsiderada/anulada.\n   - Se for CONVERTER, fundamente a aplicação da conversão da multa para advertência (ex: por primariedade ou menor gravidade do fato).";
        }

        // Sublocar placeholders se houver no prompt principal
        $systemPrompt = str_replace('[NUMERO_RECURSO]', $rec, $systemPrompt);

        // Resgatar descrições dinâmicas com fallbacks estritos
        $descAssunto = getConfigSistema('gemini_desc_assunto');
        if (empty($descAssunto)) {
            $descAssunto = 'Título formal do parecer (ex: "Parecer do Conselho - Recurso de Notificação nº [NUMERO_RECURSO]").';
        }
        $descAssunto = str_replace('[NUMERO_RECURSO]', $rec, $descAssunto);

        $descNotificacao = getConfigSistema('gemini_desc_notificacao');
        if (empty($descNotificacao)) {
            $descNotificacao = 'Resumo profissional do fato/infração ocorrido.';
        }

        $descAnalise = getConfigSistema('gemini_desc_analise');
        if (empty($descAnalise)) {
            $descAnalise = 'Fundamentação técnica confrontando os argumentos do morador com o regimento interno.';
        }

        $descResultado = getConfigSistema('gemini_desc_resultado');
        if (empty($descResultado)) {
            $descResultado = 'Considerações finais baseadas nos votos/debates dos conselheiros.';
        }

        $descConclusao = getConfigSistema('gemini_desc_conclusao');
        if (empty($descConclusao)) {
            $descConclusao = 'Decisão e veredito final em letras maiúsculas (ex: "MANTIDA A PENALIDADE DE MULTA", "REVOGADA A PENALIDADE APLICADA", "CONVERTIDA A PENALIDADE DE MULTA EM ADVERTÊNCIA").';
        }

        $prompt = $systemPrompt . "\n\n";
        $prompt .= "Informações específicas deste Recurso:\n";
        $prompt .= "- Unidade/Bloco: {$recurso['bloco']}-{$recurso['unidade']}\n";
        $prompt .= "- Decisão do Conselho (Resultado do Voto): {$resultadoVoto}\n";
        $prompt .= "- Argumentação do Morador (Defesa):\n{$recurso['detalhes']}\n\n";
        $prompt .= "- Artigo do Regulamento Interno infringido:\n{$artigoTexto}\n\n";
        $prompt .= "- Comentários/Debates dos Conselheiros:\n{$comentariosStr}\n\n";
        $prompt .= "- Anexos do Recurso (nomes dos arquivos):\n{$anexosStr}\n\n";
        $prompt .= "- Diligências Registradas:\n{$diligenciasStr}\n\n";

        $enviarRegimentoCompleto = getConfigSistema('ia_enviar_regimento_completo');
        if ($enviarRegimentoCompleto === null || $enviarRegimentoCompleto === '' || $enviarRegimentoCompleto === '1') {
            $regimentoPath = __DIR__ . '/regimento/database.json';
            if (is_readable($regimentoPath)) {
                $regimentoRaw = file_get_contents($regimentoPath);
                $regimentoDecoded = json_decode((string)$regimentoRaw, true);
                $regimentoJson = is_array($regimentoDecoded)
                    ? json_encode($regimentoDecoded, JSON_UNESCAPED_UNICODE)
                    : trim((string)$regimentoRaw);
                if (!empty($regimentoJson)) {
                    $prompt .= "- Regimento Interno Completo (JSON para consulta e fundamentação dos artigos pertinentes):\n{$regimentoJson}\n\n";
                }
            }
        }

        $prompt .= "Retorne apenas o JSON correspondente ao schema solicitado, sem marcações markdown de bloco de código.";

        // 7a. Fluxo novo: provedores cadastrados com fallback/balanceamento
        if ($usarProvedores) {
            $ia = iaGerarComFallback($prompt, [
                'assunto' => $descAssunto,
                'notificacao' => $descNotificacao,
                'analise' => $descAnalise,
                'resultado' => $descResultado,
                'conclusao' => $descConclusao
            ], getConfigSistema('ia_estrategia') ?: 'fallback');

            if ($ia['success']) {
                echo json_encode([
                    'success' => true,
                    'suggestions' => $ia['data'],
                    'provedor' => $ia['provedor'],
                    'modelo' => $ia['modelo']
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['success' => false, 'error' => implode(' | ', $ia['erros'])], JSON_UNESCAPED_UNICODE);
            }
            break;
        }

        // 7. (Legado) Configuração do modelo e requisição HTTP para a API do Gemini
        $modelConfig = getConfigSistema('gemini_modelo');
        if (empty($modelConfig)) {
            $modelConfig = 'gemini-2.5-flash';
        }

        // Lista de modelos a tentar (modelo primário + fallback estável)
        $modelsToTry = [$modelConfig];
        $fallbackModel = ($modelConfig === 'gemini-flash-latest') ? 'gemini-2.5-flash-lite' : 'gemini-flash-latest';
        if (!in_array($fallbackModel, $modelsToTry)) {
            $modelsToTry[] = $fallbackModel;
        }

        $errors = [];
        $lastError = 'Erro desconhecido ao consultar a API do Gemini.';
        $suggestions = null;

        foreach ($modelsToTry as $currentModel) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$currentModel}:generateContent?key=" . $geminiKey;

            $generationConfig = [
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'assunto' => [
                            'type' => 'string',
                            'description' => $descAssunto
                        ],
                        'notificacao' => [
                            'type' => 'string',
                            'description' => $descNotificacao
                        ],
                        'analise' => [
                            'type' => 'string',
                            'description' => $descAnalise
                        ],
                        'resultado' => [
                            'type' => 'string',
                            'description' => $descResultado
                        ],
                        'conclusao' => [
                            'type' => 'string',
                            'description' => $descConclusao
                        ]
                    ],
                    'required' => ['assunto', 'notificacao', 'analise', 'resultado', 'conclusao']
                ]
            ];

            // Para modelos da família 2.5, desativa o thinking excessivo para respostas ultra rápidas (~2 a 4s)
            if (strpos($currentModel, '2.5') !== false) {
                $generationConfig['thinkingConfig'] = [
                    'thinkingBudget' => 0
                ];
            }

            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ],
                'generationConfig' => $generationConfig
            ];

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrno = curl_errno($ch);
            $curlError = curl_error($ch);
            curl_close($ch);

            // Se houve erro de transporte do cURL (HTTP 0)
            if ($response === false || $httpCode === 0) {
                if ($curlErrno === 28) { // CURLE_OPERATION_TIMEDOUT
                    $errors[] = "Tempo limite esgotado (timeout de 60s) aguardando resposta da IA no modelo {$currentModel}.";
                } else {
                    $errors[] = "Falha de conexão cURL no modelo {$currentModel} (código {$curlErrno}): {$curlError}";
                }
                $lastError = implode(' | ', $errors);
                continue; // Tenta o próximo modelo no fallback
            }

            // Se o Google retornou erro HTTP (ex: 429 quota, 503 indisponível, 404 modelo)
            if ($httpCode !== 200) {
                $errData = json_decode($response, true);
                $errMsg = isset($errData['error']['message']) ? $errData['error']['message'] : 'Erro desconhecido na API do Gemini.';
                $errors[] = "API Gemini ({$currentModel}) retornou código HTTP {$httpCode}: {$errMsg}";
                $lastError = implode(' | ', $errors);
                continue; // Tenta o próximo modelo no fallback
            }

            $resData = json_decode($response, true);
            $jsonText = $resData['candidates'][0]['content']['parts'][0]['text'] ?? '';

            if (empty($jsonText)) {
                $errors[] = "Nenhum texto retornado pela IA ({$currentModel}).";
                $lastError = implode(' | ', $errors);
                continue;
            }

            $decodedSuggestions = json_decode(trim($jsonText), true);
            if (!$decodedSuggestions) {
                $errors[] = "Resposta da IA ({$currentModel}) não pôde ser decodificada como JSON: " . $jsonText;
                $lastError = implode(' | ', $errors);
                continue;
            }

            // Sucesso!
            $suggestions = $decodedSuggestions;
            break;
        }

        if (!$suggestions) {
            echo json_encode(['success' => false, 'error' => $lastError]);
            break;
        }

        echo json_encode([
            'success' => true,
            'suggestions' => $suggestions,
            'provedor' => 'Gemini (legado)',
            'modelo' => $currentModel
        ]);
        break;
    case "editaParecer":
        session_start();

        $dados = $_POST;

        $response = updateParecer($dados);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $response]);
        break;
    case "finalizaParecer":
        session_start();

        $dados = $_POST;
        $dados["userId"] = $_SESSION["user_id"];
        $response = finalizaParecer($dados);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $response]);
        break;
    case "votar":
        session_start();

        $dados = $_POST;
        $dados["user_id"] = $_SESSION["user_id"];

        $response = upsertVoto($dados);
        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "upsertMultaCobrada":
        session_start();
        $dados = $_POST;

        // Extrair número e ano do ID (formato: numero/ano)
        $aux = explode("/", $dados['id']);
        $data['numero'] = $aux[0];
        $data['ano'] = $aux[1];
        $data['valor'] = $dados['valor'];
        $data['data_vencimento'] = $dados['data_vencimento'];

        // Data de pagamento pode ser NULL se estiver vazia
        $data['data_pagamento'] = !empty($dados['data_pagamento']) ? $dados['data_pagamento'] : null;

        // Validações
        if (empty($data['valor']) || empty($data['data_vencimento'])) {
            echo "Valor e Data de Vencimento são obrigatórios";
            break;
        }

        // Buscar unidade e bloco da notificação original
        $notificacao = getNotificacaoByNumeroAno($data['numero'], $data['ano']);
        if ($notificacao) {
            $data['unidade'] = $notificacao['unidade'];
            $data['bloco'] = $notificacao['torre'];
        } else {
            echo "Notificação não encontrada";
            break;
        }

        $try = upsertMultaCobrada($data);
        if ($try === "ok")
            echo "success";
        else
            echo "Erro no banco de dados";
        break;
    case "mudaFase":
        session_start();

        $dados = $_POST;
        $dados["user_id"] = $_SESSION["user_id"];

        $response = upsertFase($dados);
        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "trocaSenha":
        session_start();
        $dados = $_POST;
        header('Content-Type: application/json; charset=utf-8');
        if ($_SESSION['user_pwd'] != hash('sha256', $dados["currentPassword"])) {
            echo json_encode(['success' => false, 'error' => 'Senha atual incorreta!']);
            break;
        }
        $dados["user_id"] = $_SESSION["user_id"];

        $response = trocaSenha($dados);
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "updateThisUser":
        session_start();
        $dados = $_POST;
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $avatarTmpName = $_FILES['avatar']['tmp_name'];

            // Obter a extensão do arquivo
            $avatarExtension = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);

            // Construir o nome do arquivo
            $avatarFileName = "avatar{$_SESSION['user_id']}.$avatarExtension";
            // Caminho completo para salvar
            $avatarFullPath = "raw/$avatarFileName";
            // var_dump($avatarFullPath);

            // Mover o arquivo para o destino final
            if (move_uploaded_file($avatarTmpName, $avatarFullPath)) {
                // echo "O arquivo foi movido com sucesso.";
            } else {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => "Houve um erro ao mover o arquivo de avatar."]);
                exit;
            }
            // Atualizar a variável $avatarBase64 para ser o caminho completo
            $avatarBase64 = $avatarFullPath;
        } else {
            // Caso nenhum arquivo tenha sido enviado, defina o valor como vazio
            $avatarBase64 = '';
        }

        $response = updateUsuario($dados, $avatarBase64);
        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "atualizarRecurso":
        session_start();
        $dados = $_POST;

        $response = upsertRecurso($dados);
        header('Content-Type: application/json; charset=utf-8');
        if ($response === "ok") {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $response]);
        }
        break;
    case "historicoPorUnidade":
        session_start();
        $dados = $_GET;

        $response = getNotificacoes($dados['unidade'], $dados['torre']);
        echo json_encode($response);
        break;

    case "toolsetUnidadeLocal":
    case "toolsetUnidadeVds":
    case "toolsetUnidade":
        header('Content-Type: application/json; charset=utf-8');
        session_start();
        $usuarioId = $_SESSION['user_id'] ?? null;
        session_write_close(); // Libera trava de sessão PHP imediatamente para concorrência de requests

        $reqMetodo = $_GET['metodo'] ?? ($_POST['metodo'] ?? '');
        $modo = $_GET['modo'] ?? ($_POST['modo'] ?? '');
        if ($reqMetodo === 'toolsetUnidadeLocal') $modo = 'local';
        if ($reqMetodo === 'toolsetUnidadeVds') $modo = 'vds';
        if (empty($modo)) $modo = 'todos';

        $unidade = $_GET['unidade'] ?? ($_POST['unidade'] ?? '');
        $torre = $_GET['torre'] ?? ($_GET['bloco'] ?? ($_POST['torre'] ?? ($_POST['bloco'] ?? '')));
        $mesAno = $_GET['mesAno'] ?? ($_POST['mesAno'] ?? date('Y-m'));

        if (empty($unidade) || empty($torre)) {
            echo json_encode(['success' => false, 'error' => 'Unidade e Bloco são obrigatórios.']);
            break;
        }

        $torreClean = strtoupper(trim(str_replace(['bloco', 'bl.', 'bl'], '', strtolower($torre))));
        $unidadeClean = trim($unidade);

        // MODO LOCAL: Executa consultas no MySQL local (resposta em milissegundos)
        if ($modo === 'local') {
            $notificacoes = getNotificacoes($unidade, $torre);
            if (!is_array($notificacoes)) $notificacoes = [];

            $vagasLocais = getEstacionamento($torre, $unidade);
            if (!is_array($vagasLocais)) $vagasLocais = [];

            $totalNotif = count($notificacoes);
            $totalMultas = 0;
            $totalAdvertencias = 0;
            $totalRecursos = 0;
            $recursosMantidos = 0;
            $recursosRevogados = 0;
            $recursosConvertidos = 0;

            foreach ($notificacoes as $n) {
                $nf = strtolower($n['notificacao'] ?? '');
                if (strpos($nf, 'multa') !== false) $totalMultas++;
                else $totalAdvertencias++;

                $stRec = trim($n['status_recurso'] ?? '');
                if (!empty($stRec)) {
                    $totalRecursos++;
                    $p = strtoupper($n['parecer_conselho'] ?? '');
                    if (strpos($p, 'MANTER') !== false) $recursosMantidos++;
                    elseif (strpos($p, 'REVOGAR') !== false) $recursosRevogados++;
                    elseif (strpos($p, 'CONVERTER') !== false) $recursosConvertidos++;
                }
            }

            $estatisticasLocais = [
                'unidade' => $unidadeClean,
                'bloco' => $torreClean,
                'mesAno' => $mesAno,
                'totalNotificacoes' => $totalNotif,
                'totalMultas' => $totalMultas,
                'totalAdvertencias' => $totalAdvertencias,
                'totalRecursos' => $totalRecursos,
                'recursosMantidos' => $recursosMantidos,
                'recursosRevogados' => $recursosRevogados,
                'recursosConvertidos' => $recursosConvertidos,
                'totalVagas' => count($vagasLocais)
            ];

            echo json_encode([
                'success' => true,
                'modo' => 'local',
                'estatisticas' => $estatisticasLocais,
                'notificacoes' => $notificacoes,
                'vagas' => $vagasLocais
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        // MODO VDS OU TODOS: Consultas remotas à API V8 do Vida de Síndico
        require_once __DIR__ . "/classes/vds_acesso_service.php";

        $ano = substr($mesAno, 0, 4);
        $mes = substr($mesAno, 5, 2);
        $dtInicio = "{$mesAno}-01";
        $dtFim = date("Y-m-t", strtotime($dtInicio));

        // Encomendas do Mês
        $entregas = vds_get_entregas_unidade($torre, $unidade, $dtInicio, $dtFim);

        // Autorizações de Acesso do Mês
        $autorizacoes = vds_get_autorizacoes_acesso($torre, $unidade, $dtInicio, $dtFim);

        // Reservas de Área Comum do Mês
        $reservas = vds_get_reservas_unidade($torre, $unidade, $dtInicio, $dtFim);

        // Chamados / Ocorrências (Autoria vs Tag)
        $chamadosTodos = vds_get_chamados_unidade($torre, $unidade);
        $ocorrenciasAutoria = [];
        $ocorrenciasTag = [];

        foreach ($chamadosTodos as $ch) {
            $chBloco = strtoupper(trim($ch['bloco'] ?? ''));
            $chUnid = trim($ch['unidade'] ?? '');
            
            if ($chBloco === $torreClean && $chUnid === $unidadeClean) {
                $ocorrenciasAutoria[] = $ch;
            } else {
                $ocorrenciasTag[] = $ch;
            }
        }

        // Lista de Boletos do Ano
        $boletos = vds_get_boletos_unidade($torre, $unidade, $ano);

        // Moradores da Unidade e Verificação de Inadimplência
        $resMoradores = vds_get_moradores_unidade($torre, $unidade);
        $moradores = $resMoradores['moradores'] ?? [];
        $inadimplente = $resMoradores['inadimplente'] ?? false;

        // Veículos Cadastrados na Unidade
        $veiculos = vds_get_veiculos_unidade($torre, $unidade);

        // Visitantes e Prestadores da Portaria
        $visitantes = vds_get_visitantes_unidade($torre, $unidade);

        // Liberações da Portaria (Caixa 9 VDS)
        $liberacoesPortaria = vds_get_liberacoes_portaria_unidade($torre, $unidade, $dtInicio, $dtFim);

        // Eventos de Acesso da Unidade
        $dtInicioAcesso = "{$mesAno}-01T00:00";
        $dtFimAcesso = date("Y-m-t\T23:59", strtotime("{$mesAno}-01"));
        $acessos = vds_get_eventos_acesso($torre, $unidade, $dtInicioAcesso, $dtFimAcesso, $usuarioId);
        if (!is_array($acessos)) $acessos = [];

        $entregasPendentes = 0;
        foreach ($entregas as $e) {
            $st = strtolower($e['status'] ?? '');
            if ($st !== 'entregue' && $st !== 'retirado') {
                $entregasPendentes++;
            }
        }

        $boletosAbertos = 0;
        foreach ($boletos as $b) {
            $stB = strtolower(vds_extract_string_value($b['status'] ?? null, ''));
            if ($stB !== 'liquidado' && $stB !== 'pago') {
                $boletosAbertos++;
            }
        }

        $estatisticasVds = [
            'unidade' => $unidadeClean,
            'bloco' => $torreClean,
            'mesAno' => $mesAno,
            'periodoExtenso' => date('m/Y', strtotime($dtInicio)),
            'inadimplente' => $inadimplente,
            'totalMoradores' => count($moradores),
            'totalVeiculos' => count($veiculos),
            'totalVisitantes' => count($visitantes),
            'totalEntregas' => count($entregas),
            'entregasPendentes' => $entregasPendentes,
            'totalAutorizacoes' => count($autorizacoes),
            'totalReservas' => count($reservas),
            'totalChamadosAutoria' => count($ocorrenciasAutoria),
            'totalChamadosTag' => count($ocorrenciasTag),
            'totalBoletos' => count($boletos),
            'boletosAbertos' => $boletosAbertos,
            'totalLiberacoesPortaria' => count($liberacoesPortaria),
            'totalAcessos' => count($acessos)
        ];

        if ($modo === 'vds') {
            echo json_encode([
                'success' => true,
                'modo' => 'vds',
                'estatisticas' => $estatisticasVds,
                'inadimplente' => $inadimplente,
                'moradores' => $moradores,
                'veiculos' => $veiculos,
                'visitantes' => $visitantes,
                'entregas' => $entregas,
                'autorizacoes' => $autorizacoes,
                'acessos' => $acessos,
                'reservas' => $reservas,
                'ocorrenciasAutoria' => $ocorrenciasAutoria,
                'ocorrenciasTag' => $ocorrenciasTag,
                'boletos' => $boletos,
                'liberacoesPortaria' => $liberacoesPortaria
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        // MODO TODOS (compatibilidade legada)
        $notificacoes = getNotificacoes($unidade, $torre);
        if (!is_array($notificacoes)) $notificacoes = [];
        $vagasLocais = getEstacionamento($torre, $unidade);
        if (!is_array($vagasLocais)) $vagasLocais = [];

        $totalNotif = count($notificacoes);
        $totalMultas = 0;
        $totalAdvertencias = 0;
        $totalRecursos = 0;
        $recursosMantidos = 0;
        $recursosRevogados = 0;
        $recursosConvertidos = 0;

        foreach ($notificacoes as $n) {
            $nf = strtolower($n['notificacao'] ?? '');
            if (strpos($nf, 'multa') !== false) $totalMultas++;
            else $totalAdvertencias++;

            $stRec = trim($n['status_recurso'] ?? '');
            if (!empty($stRec)) {
                $totalRecursos++;
                $p = strtoupper($n['parecer_conselho'] ?? '');
                if (strpos($p, 'MANTER') !== false) $recursosMantidos++;
                elseif (strpos($p, 'REVOGAR') !== false) $recursosRevogados++;
                elseif (strpos($p, 'CONVERTER') !== false) $recursosConvertidos++;
            }
        }

        $estatisticas = array_merge($estatisticasVds, [
            'totalVagas' => count($vagasLocais),
            'totalNotificacoes' => $totalNotif,
            'totalMultas' => $totalMultas,
            'totalAdvertencias' => $totalAdvertencias,
            'totalRecursos' => $totalRecursos,
            'recursosMantidos' => $recursosMantidos,
            'recursosRevogados' => $recursosRevogados,
            'recursosConvertidos' => $recursosConvertidos
        ]);

        echo json_encode([
            'success' => true,
            'modo' => 'todos',
            'estatisticas' => $estatisticas,
            'inadimplente' => $inadimplente,
            'moradores' => $moradores,
            'veiculos' => $veiculos,
            'vagas' => $vagasLocais,
            'visitantes' => $visitantes,
            'notificacoes' => $notificacoes,
            'entregas' => $entregas,
            'autorizacoes' => $autorizacoes,
            'acessos' => $acessos,
            'reservas' => $reservas,
            'ocorrenciasAutoria' => $ocorrenciasAutoria,
            'ocorrenciasTag' => $ocorrenciasTag,
            'boletos' => $boletos,
            'liberacoesPortaria' => $liberacoesPortaria
        ], JSON_UNESCAPED_UNICODE);
        break;

    case "buscarUnidadePorVaga":
        $vaga = $_GET['vaga'] ?? $_POST['vaga'] ?? '';
        if (empty($vaga)) {
            echo json_encode(['success' => false, 'error' => 'Informe o número da vaga.']);
            break;
        }
        $info = getUnidadePorVaga($vaga);
        if ($info) {
            echo json_encode([
                'success' => true,
                'bloco' => $info['bloco'],
                'unidade' => $info['unidade'],
                'local' => $info['local'] ?? '',
                'tipo' => $info['tipo'] ?? '',
                'vaga' => $info['id_estacionamento']
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'error' => "Vaga {$vaga} não encontrada no cadastro."], JSON_UNESCAPED_UNICODE);
        }
        break;

    case "detalhesLiberacaoPortaria":
        $uuid = $_GET['uuid'] ?? $_POST['uuid'] ?? '';
        $res = vds_get_liberacao_portaria_detalhes($uuid);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        break;







    case "atualizaDataRetiradaNotificacao":
        session_start();
        $dados = $_POST;
        $aux = explode("/", $dados['virtual']);
        $data['notificacao'] = $aux[0];
        $data['ano'] = $aux[1];
        $data['dia_retirada'] = $dados['dia_retirada'];

        $try = upsertDatasDeRetirada($data);
        if ($try === "ok")
            echo "success";
        // dump($try);
        break;
    case "logon":
        $dados = $_POST;
        $response = verificarLogin($dados['email'], $dados['password']);
        if ($response) {
            session_start();
            $usuario = getUsuario($dados['email']);
            $_SESSION['user_id'] = $usuario['id'];
            $_SESSION['user_email'] = $usuario['email'];
            $_SESSION['user_nome'] = $usuario['nome'];
            $_SESSION['user_pwd'] = $usuario['senha'];
            $_SESSION['avatar'] = $usuario['avatar'];
            
            // Gerar token de lembrar dispositivo se selecionado
            if (isset($dados['remember_device']) && $dados['remember_device'] == 'on') {
                $token = bin2hex(random_bytes(32));
                upsertConfigSistema("remember_token_" . $token, $usuario['id']);
                echo "ok|" . $token;
            } else {
                echo "ok";
            }
        } else {
            echo "erro";
        }
        break;
    case "logout":
        session_start();
        
        // Deletar o token de lembrar dispositivo se fornecido
        $token = $_GET['token'] ?? '';
        if (!empty($token)) {
            deleteConfigSistema("remember_token_" . $token);
        }

        session_destroy();
        break;
    case "loginComToken":
        header('Content-Type: application/json; charset=utf-8');
        $token = $_POST['token'] ?? '';
        if (empty($token)) {
            echo json_encode(['success' => false, 'error' => 'Token ausente']);
            break;
        }

        // Buscar o id_usuario na tabela config_sistema
        $userId = getConfigSistema("remember_token_" . $token);
        if ($userId) {
            // Validar se o usuário existe e está ativo
            $usuario = getUsuariosById((int)$userId);
            if ($usuario && $usuario['status'] == 1) {
                session_start();
                $_SESSION['user_id'] = $usuario['id'];
                $_SESSION['user_email'] = $usuario['email'];
                $_SESSION['user_nome'] = $usuario['nome'];
                $_SESSION['user_pwd'] = $usuario['senha'];
                $_SESSION['avatar'] = $usuario['avatar'];

                echo json_encode(['success' => true]);
                break;
            }
        }

        echo json_encode(['success' => false, 'error' => 'Token inválido ou usuário inativo']);
        break;

    case "buscarBoletosUnidade":
        header('Content-Type: application/json; charset=utf-8');
        require_once __DIR__ . "/classes/vds_acesso_service.php";
        
        $bloco = $_GET['bloco'] ?? ($_POST['bloco'] ?? '');
        $unidade = $_GET['unidade'] ?? ($_POST['unidade'] ?? '');
        $ano = $_GET['ano'] ?? ($_POST['ano'] ?? date('Y'));
        
        if (empty($bloco) || empty($unidade)) {
            echo json_encode(['success' => false, 'message' => 'Bloco e Unidade são obrigatórios.']);
            break;
        }

        $boletos = vds_get_boletos_unidade($bloco, $unidade, $ano);

        echo json_encode([
            'success' => true,
            'bloco' => $bloco,
            'unidade' => $unidade,
            'ano' => $ano,
            'count' => count($boletos),
            'data' => $boletos
        ], JSON_UNESCAPED_UNICODE);
        break;

    case "extrairSugestoesBoleto":
        header('Content-Type: application/json; charset=utf-8');
        require_once __DIR__ . "/classes/vds_acesso_service.php";

        $url = $_GET['url'] ?? ($_POST['url'] ?? '');
        $status = $_GET['status'] ?? ($_POST['status'] ?? '');
        $dtVencimento = $_GET['dtVencimento'] ?? ($_POST['dtVencimento'] ?? '');

        if (empty($url)) {
            echo json_encode(['success' => false, 'sugestoes' => []]);
            break;
        }

        $res = vds_extrair_sugestoes_multa_boleto($url, $status, $dtVencimento);
        echo json_encode([
            'success' => true,
            'sugestoes' => $res['sugestoes'] ?? [],
            'httpCode' => $res['httpCode'] ?? 0,
            'htmlLength' => $res['htmlLength'] ?? 0,
            'snippet' => $res['snippet'] ?? ''
        ], JSON_UNESCAPED_UNICODE);
        break;

    case "proxyFaturaHtml":
        header('Content-Type: text/html; charset=utf-8');
        $url = $_GET['url'] ?? ($_POST['url'] ?? '');
        if (empty($url)) {
            echo '';
            break;
        }

        $urls = [$url];
        if (preg_match('/-FaturaHtml-flSegundaVia$/i', $url)) {
            $urls[] = preg_replace('/-FaturaHtml-flSegundaVia$/i', '', $url);
            $urls[] = preg_replace('/-FaturaHtml-flSegundaVia$/i', '-flSegundaVia', $url);
        }

        $htmlResult = '';
        foreach ($urls as $targetUrl) {
            $ch = curl_init($targetUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_ENCODING => '',
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
            ]);
            $html = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code === 200 && !empty($html)) {
                if (preg_match('/corpoComposicao|Composição|class=["\']item["\']/i', $html)) {
                    $htmlResult = $html;
                    break;
                } elseif (empty($htmlResult)) {
                    $htmlResult = $html;
                }
            }
        }

        echo $htmlResult;
        break;

    case "obterDetalhesEntrega":
        header('Content-Type: application/json; charset=utf-8');
        require_once __DIR__ . "/classes/vds_acesso_service.php";
        
        $uuid = $_GET['uuid'] ?? ($_POST['uuid'] ?? '');
        if (empty($uuid)) {
            echo json_encode(['success' => false, 'message' => 'UUID é obrigatório.']);
            break;
        }

        $res = vds_get_entrega_detalhe($uuid);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        break;

    case "obterDetalhesMorador":
        header('Content-Type: application/json; charset=utf-8');
        require_once __DIR__ . "/classes/vds_acesso_service.php";

        $uuid = $_GET['uuid'] ?? ($_POST['uuid'] ?? '');
        if (empty($uuid)) {
            echo json_encode(['success' => false, 'message' => 'UUID é obrigatório.']);
            break;
        }

        $res = vds_get_morador_detalhe($uuid);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        break;

    case "salvarConfigMagnacom":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $url = trim($_POST['url'] ?? '');
        $anonKey = trim($_POST['anon_key'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');

        if (!empty($url)) upsertConfigSistema('magnacom_supabase_url', rtrim($url, '/'));
        if (!empty($anonKey)) upsertConfigSistema('magnacom_supabase_anon_key', $anonKey);
        if (!empty($email)) upsertConfigSistema('magnacom_supabase_email', $email);
        if (!empty($password)) upsertConfigSistema('magnacom_supabase_password', $password);

        echo json_encode(['success' => true, 'message' => 'Configurações básicas salvas com sucesso!'], JSON_UNESCAPED_UNICODE);
        break;

    case "salvarTokensMagnacomJson":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $rawJson = trim($_POST['tokens_json'] ?? '');

        $access = trim($_POST['access_token'] ?? '');
        $refresh = trim($_POST['refresh_token'] ?? '');
        $grant = trim($_POST['grant'] ?? '');

        if (!empty($rawJson)) {
            $parsed = json_decode($rawJson, true);
            if (!is_array($parsed)) {
                echo json_encode(['success' => false, 'error' => 'O texto colado não é um JSON válido. Verifique as aspas e o formato.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $access = $parsed['access_token'] ?? ($parsed['accessToken'] ?? $access);
            $refresh = $parsed['refresh_token'] ?? ($parsed['refreshToken'] ?? $refresh);
            $grant = $parsed['grant'] ?? ($parsed['token_type'] ?? $grant);
        }

        if (empty($access)) {
            echo json_encode(['success' => false, 'error' => 'Nenhum "access_token" foi localizado no JSON informado.'], JSON_UNESCAPED_UNICODE);
            break;
        }

        $formattedJson = !empty($rawJson) ? $rawJson : json_encode([
            'access_token' => $access,
            'refresh_token' => $refresh,
            'grant' => $grant
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        salvarTokensMagnacom($access, $refresh, $grant, $formattedJson);

        echo json_encode([
            'success' => true,
            'message' => 'Tokens da Magnacom salvos com sucesso no banco de dados!',
            'access_token' => $access,
            'refresh_token' => $refresh,
            'grant' => $grant,
            'updated_at' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        break;

    case "testarLoginMagnacomDirect":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $cfg = getMagnacomConfig();

        $url = trim($_POST['url'] ?? '') ?: $cfg['url'];
        $anonKey = trim($_POST['anon_key'] ?? '') ?: $cfg['anon_key'];
        $email = trim($_POST['email'] ?? '') ?: $cfg['email'];
        $password = trim($_POST['password'] ?? '') ?: $cfg['password'];

        if (empty($url) || empty($anonKey) || empty($email) || empty($password)) {
            echo json_encode(['success' => false, 'error' => 'URL, Anon Key, E-mail e Senha são obrigatórios para o teste de login direto.'], JSON_UNESCAPED_UNICODE);
            break;
        }

        $authUrl = rtrim($url, '/') . '/auth/v1/token?grant_type=password';
        $payload = json_encode(['email' => $email, 'password' => $password]);

        $t0 = microtime(true);
        $ch = curl_init($authUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'apikey: ' . $anonKey
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        $res = curl_exec($ch);
        $latencyMs = round((microtime(true) - $t0) * 1000);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            echo json_encode(['success' => false, 'error' => 'Falha de comunicação: ' . $curlErr, 'latencyMs' => $latencyMs], JSON_UNESCAPED_UNICODE);
            break;
        }

        $parsed = json_decode($res, true);
        $hasCaptcha = false;

        if (stripos($res, 'captcha') !== false || stripos($res, 'turnstile') !== false || stripos($res, 'nonce') !== false) {
            $hasCaptcha = true;
        }

        if ($httpCode === 200 && !empty($parsed['access_token'])) {
            if (!empty($_POST['auto_salvar'])) {
                $newAccess = $parsed['access_token'];
                $newRefresh = $parsed['refresh_token'] ?? '';
                $jsonRep = json_encode([
                    'access_token' => $newAccess,
                    'refresh_token' => $newRefresh
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                salvarTokensMagnacom($newAccess, $newRefresh, '', $jsonRep);
            }

            echo json_encode([
                'success' => true,
                'httpCode' => $httpCode,
                'latencyMs' => $latencyMs,
                'message' => 'Login direto no Supabase realizado com SUCESSO! O endpoint direto ainda não está bloqueado por captcha.',
                'access_token' => $parsed['access_token'],
                'refresh_token' => $parsed['refresh_token'] ?? null,
                'expires_in' => $parsed['expires_in'] ?? null,
                'user' => [
                    'id' => $parsed['user']['id'] ?? null,
                    'email' => $parsed['user']['email'] ?? null,
                    'role' => $parsed['user']['role'] ?? null
                ]
            ], JSON_UNESCAPED_UNICODE);
        } else {
            $errorMsg = $parsed['msg'] ?? ($parsed['error_description'] ?? ($parsed['error'] ?? 'Falha na autenticação (HTTP ' . $httpCode . ')'));
            echo json_encode([
                'success' => false,
                'httpCode' => $httpCode,
                'latencyMs' => $latencyMs,
                'error' => $errorMsg,
                'hasCaptcha' => $hasCaptcha,
                'rawResponse' => $parsed ?: $res
            ], JSON_UNESCAPED_UNICODE);
        }
        break;

    case "testarRefreshTokenMagnacom":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $res = renovarTokenMagnacomViaRefresh();
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        break;

    case "testarConsultaNotificacaoMagnacom":
        session_start();
        header('Content-Type: application/json; charset=utf-8');
        $cfg = getMagnacomConfig();
        $token = trim($_POST['token'] ?? '') ?: getValidMagnacomToken();

        if (empty($token)) {
            echo json_encode(['success' => false, 'error' => 'Nenhum token disponível (nem no banco nem informado). Cole um token ou teste o login.'], JSON_UNESCAPED_UNICODE);
            break;
        }

        if (empty($cfg['url']) || empty($cfg['anon_key'])) {
            echo json_encode(['success' => false, 'error' => 'URL do Supabase e Anon Key devem estar configurados.'], JSON_UNESCAPED_UNICODE);
            break;
        }

        $apiUrl = $cfg['url'] . '/rest/v1/notificacoes?select=*&order=id.desc&limit=1';
        $t0 = microtime(true);
        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'apikey: ' . $cfg['anon_key'],
            'authorization: Bearer ' . $token,
            'accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        $latencyMs = round((microtime(true) - $t0) * 1000);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            echo json_encode(['success' => false, 'error' => 'Erro de rede: ' . $curlErr, 'latencyMs' => $latencyMs], JSON_UNESCAPED_UNICODE);
            break;
        }

        $data = json_decode($res, true);
        if ($httpCode === 200 && is_array($data)) {
            $primeiroRegistro = $data[0] ?? null;
            $colunas = $primeiroRegistro ? array_keys($primeiroRegistro) : [];

            echo json_encode([
                'success' => true,
                'httpCode' => $httpCode,
                'latencyMs' => $latencyMs,
                'total_encontrado' => count($data),
                'colunas' => $colunas,
                'exemplo_registro' => $primeiroRegistro
            ], JSON_UNESCAPED_UNICODE);
        } else {
            $msg = $data['message'] ?? ($data['error'] ?? "Erro HTTP $httpCode");
            echo json_encode([
                'success' => false,
                'httpCode' => $httpCode,
                'latencyMs' => $latencyMs,
                'error' => $msg,
                'raw' => $data ?: $res
            ], JSON_UNESCAPED_UNICODE);
        }
        break;
}