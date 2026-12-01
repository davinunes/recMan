<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/classes/database.php";
require_once __DIR__ . "/classes/repositorio.php";
require_once __DIR__ . "/classes/mail_helper.php";
require_once __DIR__ . "/classes/vds_auth_service.php";
require_once __DIR__ . "/classes/vds_ocorrencia_service.php";

$usuarioIdConselho = $_SESSION['user_id'] ?? ($_SESSION['usuario_id'] ?? 1);
$toastAlert = vds_get_toast_alerts($usuarioIdConselho);

// Verificar se o conselheiro logado possui Ultra-Login ativo (sem fallback de condomínio)
$tokenConselheiroAtual = vds_get_token($usuarioIdConselho, false);
$hasUltraLogin = !empty($tokenConselheiroAtual);

// Visão atual (Prático = padrão; Analítico = baseado no banco local)
$visao = $_GET['visao'] ?? 'pratico';

// Mapa de cores para ocoTipo
$mapaCoresTipo = [
    115 => ['nome' => 'Fale com o Conselho', 'bg' => '#6f42c1', 'color' => '#ffffff'],
    247 => ['nome' => 'Monitoramento', 'bg' => '#fd7e14', 'color' => '#ffffff'],
    114 => ['nome' => 'Livro de ocorrência', 'bg' => '#0d6efd', 'color' => '#ffffff'],
    86  => ['nome' => 'Fale com o Síndico', 'bg' => '#dc3545', 'color' => '#ffffff'],
    109 => ['nome' => 'Fale com o Síndico de Bloco', 'bg' => '#b02a37', 'color' => '#ffffff'],
    102 => ['nome' => 'Fale com a Administração', 'bg' => '#20c997', 'color' => '#ffffff'],
    145 => ['nome' => 'Fale com a Mensageria', 'bg' => '#ffc107', 'color' => '#000000'],
    87  => ['nome' => 'Fale com a portaria', 'bg' => '#795548', 'color' => '#ffffff'],
    126 => ['nome' => 'Fale com a Supervisão', 'bg' => '#0dcaf0', 'color' => '#000000'],
    172 => ['nome' => 'Suporte ao Controle de Acesso', 'bg' => '#495057', 'color' => '#ffffff']
];

/**
 * Função para renderizar o bloco completo do chat/detalhes da ocorrência
 */
function vds_render_chat_detalhe_conteudo($detalheSel, $visao, $usuarioIdConselho, $hasUltraLogin, $mapaCoresTipo) {
    if (!$detalheSel || empty($detalheSel['local'])) {
        return '<div style="padding: 40px; text-align: center; color: #888;">Selecione uma ocorrência na lista para visualizar o chat e mensagens.</div>';
    }

    $local = $detalheSel['local'];
    $notas = $detalheSel['notasInternas'] ?? [];
    $tags = $detalheSel['tagsUnidades'] ?? [];
    $remote = $detalheSel['remoteData'] ?? null;
    $tipoId = (int)($local['oco_tipo'] ?? 115);
    $infoTipo = $mapaCoresTipo[$tipoId] ?? ['nome' => 'Ocorrência', 'bg' => '#6c757d', 'color' => '#fff'];

    $dadosJsonLoc = !empty($local['dados_json']) ? json_decode($local['dados_json'], true) : [];
    
    // Obter Delays e Duplicidades da Ocorrência
    $delays = $detalheSel['delays'] ?? vds_calcular_delays_ocorrencia($local, [], $notas);
    $duplicidades = $detalheSel['duplicidades'] ?? vds_get_duplicidades_ocorrencia($local['id']);

    // Verificar status de leitura relacional específico para este conselheiro
    $linkL = DBConnect();
    vds_ensure_leitura_table_exists($linkL);
    $stmtCheckL = mysqli_prepare($linkL, "SELECT lido FROM ocorrencia_leitura_conselheiro WHERE conselheiro_id = ? AND ocorrencia_id = ? LIMIT 1");
    $isLidaConselheiro = false;
    if ($stmtCheckL) {
        $locId = (int)$local['id'];
        mysqli_stmt_bind_param($stmtCheckL, "ii", $usuarioIdConselho, $locId);
        mysqli_stmt_execute($stmtCheckL);
        $resCheckL = mysqli_stmt_get_result($stmtCheckL);
        $rowCheckL = mysqli_fetch_assoc($resCheckL);
        if ($rowCheckL) {
            $isLidaConselheiro = ((int)$rowCheckL['lido'] === 1);
        } else {
            $isLidaConselheiro = !empty($dadosJsonLoc['lida']) || !empty($dadosJsonLoc['isLida']);
        }
        mysqli_stmt_close($stmtCheckL);
    }
    DBClose($linkL);

    $isLidaVds = $isLidaConselheiro;

    ob_start();
    ?>
    <!-- Header do Chat -->
    <div class="chat-header">
        <div style="display:flex; align-items:center; gap:10px;">
            <a href="javascript:void(0)" onclick="voltarParaListaMobile()" class="btn-flat btn-small hide-on-large-only" style="padding:0 10px; height:36px; line-height:36px; display:inline-flex; align-items:center; justify-content:center; border:1px solid #dadce0; border-radius:4px; margin-right:2px;" title="Voltar à lista">
                <i class="material-icons" style="font-size:1.4rem;">arrow_back</i>
            </a>

            <div>
                <span class="badge-tipo" style="background-color: <?= $infoTipo['bg'] ?>; color: <?= $infoTipo['color'] ?>; margin-bottom:3px;">
                    <?= htmlspecialchars($infoTipo['nome']) ?>
                </span>
                <h6 style="margin: 2px 0; font-weight:600;">
                    Bloco <?= htmlspecialchars($local['bloco']) ?> - Unidade <?= htmlspecialchars($local['unidade']) ?> 
                    <small style="color:#666;">(Protocolo: <?= htmlspecialchars($local['protocolo_vds'] ?? $local['id']) ?>)</small>
                </h6>
                <div style="display:flex; align-items:center; gap:8px; margin-top:3px; flex-wrap:wrap;">
                    <span style="font-size: 0.78rem; color: #666;">
                        Abertura: <?= htmlspecialchars($local['abertura']) ?>
                    </span>

                    <?php if (!empty($delays['is_resolvido'])): ?>
                        <!-- Chamado Resolvido: Indicador Único da Abertura até a Última Interação -->
                        <span style="display:inline-flex; align-items:center; gap:4px; font-size:0.75rem; font-weight:600; padding:2px 8px; border-radius:12px; background:#e8f5e9; color:#1b5e20; border:1px solid #c8e6c9;" title="Tempo total do atendimento: da abertura (<?= $delays['data_abertura_formatada'] ?>) até a última resposta (<?= $delays['data_ultima_interacao_formatada'] ?>)">
                            <i class="material-icons tiny" style="font-size:0.95rem;">check_circle</i>
                            <span><?= htmlspecialchars($delays['texto_resolucao']) ?></span>
                        </span>
                    <?php else: ?>
                        <!-- Chamado Aberto/Pendente: Dias desde a abertura até hoje E dias desde a última interação até hoje -->
                        <span style="display:inline-flex; align-items:center; gap:4px; font-size:0.75rem; font-weight:600; padding:2px 8px; border-radius:12px; background:#e3f2fd; color:#0d47a1; border:1px solid #bbdefb;" title="Abertura do chamado: <?= $delays['data_abertura_formatada'] ?>">
                            <i class="material-icons tiny" style="font-size:0.95rem;">schedule</i>
                            <span><?= htmlspecialchars($delays['texto_abertura']) ?></span>
                        </span>
                        <span style="display:inline-flex; align-items:center; gap:4px; font-size:0.75rem; font-weight:600; padding:2px 8px; border-radius:12px; background:<?= $delays['bg_interacao'] ?>; color:<?= $delays['cor_interacao'] ?>; border:1px solid rgba(0,0,0,0.12);" title="Última interação registrada: <?= $delays['data_ultima_interacao_formatada'] ?>">
                            <i class="material-icons tiny" style="font-size:0.95rem;">forum</i>
                            <span><?= htmlspecialchars($delays['texto_interacao']) ?></span>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Botões Práticos com Ações AJAX Silenciosas (Sem Reload e Sem Skeleton) -->
        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <!-- Botão Linkar Duplicidade -->
            <button type="button" id="btn-linkar-duplicidade" class="btn-small waves-effect waves-light white grey-text text-darken-3" style="height:30px; line-height:30px; padding:0 8px; font-size:0.8rem; border:1px solid #dadce0; box-shadow:none; display:inline-flex; align-items:center; gap:4px;" title="Linkar como Duplicidade de outro chamado" onclick="abrirModalLinkarDuplicidade(<?= (int)$local['id'] ?>, '<?= htmlspecialchars($local['protocolo_vds'] ?? $local['id']) ?>')">
                <i class="material-icons tiny deep-orange-text text-darken-2" style="font-size:1.1rem; margin:0;">content_copy</i>
                <span>Linkar Duplicado</span>
            </button>

            <!-- Botão Encaminhar (VDS Remoto) - Discreto antes dos botões de responsabilidade -->
            <button type="button" id="btn-encaminhar-vds" class="btn-small waves-effect waves-light white grey-text text-darken-3" style="height:30px; line-height:30px; padding:0 8px; font-size:0.8rem; border:1px solid #dadce0; box-shadow:none; display:inline-flex; align-items:center; gap:4px;" title="Encaminhar Ocorrência para Grupo ou Funcionário na VDS" onclick="abrirModalEncaminharVds('<?= htmlspecialchars($local['uuid_remoto'] ?? '') ?>', <?= (int)$local['id'] ?>)">
                <i class="material-icons tiny indigo-text text-darken-2" style="font-size:1.1rem; margin:0;">shortcut</i>
                <span>Encaminhar</span>
            </button>

            <!-- Grupo de Ícones para Classificação de Responsabilidade -->
            <div style="display:flex; align-items:center; gap:4px; background:#f8f9fa; padding:2px 6px; border-radius:6px; border:1px solid #dee2e6;">
                <span style="font-weight:600; font-size:0.75rem; color:#555; margin-right:2px;">Resp:</span>

                <!-- Botão Não Atribuído -->
                <button type="button" id="btn-resp-none" class="btn-flat btn-small btn-resp-icon <?= empty($local['responsabilidade']) ? 'active' : '' ?>" title="Não Atribuído / Pendente" onclick="executarAcaoAjaxResponsabilidade(<?= $local['id'] ?>, '')">
                    <i class="material-icons tiny">person_off</i>
                </button>

                <!-- Botão Síndico -->
                <button type="button" id="btn-resp-sindico" class="btn-flat btn-small btn-resp-icon <?= $local['responsabilidade'] === 'sindico' ? 'active-sindico' : '' ?>" title="Síndico" onclick="executarAcaoAjaxResponsabilidade(<?= $local['id'] ?>, 'sindico')">
                    <i class="material-icons tiny">gavel</i>
                </button>

                <!-- Botão Subsíndico -->
                <button type="button" id="btn-resp-sub" class="btn-flat btn-small btn-resp-icon <?= $local['responsabilidade'] === 'sub' ? 'active-sub' : '' ?>" title="Subsíndico" onclick="executarAcaoAjaxResponsabilidade(<?= $local['id'] ?>, 'sub')">
                    <i class="material-icons tiny">badge</i>
                </button>
            </div>

            <!-- Marcar/Desmarcar Auditoria / Pendente via AJAX (Ícone Rápido com Tooltip) -->
            <?php $isAuditoria = !empty($local['auditoria']); ?>
            <button type="button" id="btn-ajax-auditoria" class="btn-small waves-effect waves-light <?= $isAuditoria ? 'amber darken-2 white-text' : 'white grey-text text-darken-3' ?>" style="height:30px; line-height:30px; width:34px; padding:0; display:inline-flex; align-items:center; justify-content:center; border:1px solid <?= $isAuditoria ? '#f57c00' : '#dadce0' ?>; box-shadow:none;" title="<?= $isAuditoria ? 'Em Auditoria / Pendência marcada (Clique para desmarcar)' : 'Marcar chamado em Auditoria / Pendente' ?>" onclick="executarAcaoAjaxAuditoria(<?= (int)$local['id'] ?>, <?= $isAuditoria ? 0 : 1 ?>)">
                <i class="material-icons tiny" id="icon-ajax-auditoria" style="color:<?= $isAuditoria ? '#fff' : '#f57c00' ?>; font-size:1.15rem; margin:0;">rate_review</i>
            </button>

            <!-- Marcar/Desmarcar Resolvido (Local) via AJAX -->
            <button type="button" id="btn-ajax-resolvido" class="btn-small waves-effect waves-light <?= $local['resolvido'] ? 'grey' : 'green darken-1' ?>" style="height:30px; line-height:30px; padding:0 10px; font-size:0.8rem;" title="<?= $local['resolvido'] ? 'Reabrir Chamado (Local)' : 'Marcar como Resolvido (Local)' ?>" onclick="executarAcaoAjaxResolvido(<?= $local['id'] ?>, <?= $local['resolvido'] ? 0 : 1 ?>)">
                <i class="material-icons left tiny" id="icon-ajax-resolvido"><?= $local['resolvido'] ? 'undo' : 'check_circle' ?></i>
                <span id="lbl-ajax-resolvido"><?= $local['resolvido'] ? 'Reabrir (Local)' : 'Marcar Resolvido (Local)' ?></span>
            </button>

            <!-- Marcar como Lido / Não Lido (VDS Remoto - Icon Button Sugestivo via AJAX) -->
            <button type="button" id="btn-ajax-lido" class="btn-small waves-effect waves-light <?= $isLidaVds ? 'orange darken-3' : 'teal' ?>" style="height:30px; line-height:30px; padding:0 10px; font-size:0.8rem;" title="<?= $isLidaVds ? 'Marcar como NÃO Lido na VDS' : 'Marcar como LIDO na VDS' ?>" onclick="executarAcaoAjaxLido(<?= $local['id'] ?>, '<?= htmlspecialchars($local['uuid_remoto'] ?? '') ?>', <?= $isLidaVds ? 0 : 1 ?>)">
                <i class="material-icons left tiny" id="icon-ajax-lido"><?= $isLidaVds ? 'mark_email_unread' : 'mark_email_read' ?></i>
                <span id="lbl-ajax-lido"><?= $isLidaVds ? 'Marcar NÃO Lido' : 'Marcar Lido' ?></span>
            </button>
        </div>
    </div>

    <!-- Tags Vinculadas (Entrada Inteligente + Remoção via AJAX, Sem Reload) -->
    <div style="background:#fff; padding:8px 20px; border-bottom:1px solid #e0e0e0; font-size:0.85rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
        <div style="display:flex; align-items:center; flex-wrap:wrap; gap:6px;">
            <strong>Tags / Vínculos:</strong>
            <span id="tags-container" data-ocorrencia-id="<?= (int)$local['id'] ?>" style="display:inline-flex; align-items:center; flex-wrap:wrap; gap:6px;">
                <?php if (empty($tags)): ?>
                    <span id="tags-vazio" style="color:#999;">Nenhuma tag vinculada</span>
                <?php else: ?>
                    <?php foreach ($tags as $t): ?>
                        <?php if ($t['bloco'] === 'NOTIF'): ?>
                            <span class="tag-badge badge orange lighten-4 orange-text text-darken-4" data-tag-id="<?= (int)$t['id'] ?>" title="Clique direito para remover" style="float:none; padding:2px 8px; margin:0; border-radius:4px; font-weight:600; position:relative; cursor:context-menu;">
                                📋 Notificação <?= htmlspecialchars($t['unidade']) ?><span class="tag-remove-btn" title="Remover tag" style="display:none; cursor:pointer; margin-left:6px; color:#d32f2f; font-weight:bold;">×</span>
                            </span>
                        <?php elseif ($t['bloco'] === 'TAG'): ?>
                            <span class="tag-badge badge grey lighten-3 grey-text text-darken-3" data-tag-id="<?= (int)$t['id'] ?>" title="Clique direito para remover" style="float:none; padding:2px 8px; margin:0; border-radius:4px; font-weight:600; position:relative; cursor:context-menu;">
                                🏷️ <?= htmlspecialchars($t['unidade']) ?><span class="tag-remove-btn" title="Remover tag" style="display:none; cursor:pointer; margin-left:6px; color:#d32f2f; font-weight:bold;">×</span>
                            </span>
                        <?php else: ?>
                            <span class="tag-badge badge blue lighten-4 blue-text text-darken-4" data-tag-id="<?= (int)$t['id'] ?>" title="Clique direito para remover" style="float:none; padding:2px 8px; margin:0; border-radius:4px; font-weight:600; position:relative; cursor:context-menu;">
                                🏢 <?= htmlspecialchars(strtoupper($t['bloco']) . $t['unidade']) ?><span class="tag-remove-btn" title="Remover tag" style="display:none; cursor:pointer; margin-left:6px; color:#d32f2f; font-weight:bold;">×</span>
                            </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </span>
        </div>

        <!-- Input Livre Inteligente (+ Tag) via AJAX -->
        <div style="display:flex; gap:6px; align-items:center; margin:0;">
            <input type="text" id="input-adicionar-tag" placeholder="Digite Unidade (B1108) ou Notificação (123/2026)..." autocomplete="off" onkeydown="if(event.key==='Enter'){event.preventDefault(); executarAcaoAjaxAdicionarTag(<?= (int)$local['id'] ?>);}" style="height:28px; line-height:28px; margin:0; font-size:0.8rem; width:260px; padding:0 8px; border:1px solid #ccc; border-radius:4px; background:#fff;">
            <button type="button" id="btn-adicionar-tag" onclick="executarAcaoAjaxAdicionarTag(<?= (int)$local['id'] ?>)" class="btn-small waves-effect waves-light blue darken-1" style="height:28px; line-height:28px; padding:0 8px; font-size:0.75rem;">
                <i class="material-icons left tiny" style="margin-right:2px;">add</i> Tag
            </button>
        </div>
    </div>

    <!-- Alertas e Vínculos de Duplicidade -->
    <?php if (!empty($duplicidades['eh_duplicada']) && !empty($duplicidades['principal'])): ?>
        <?php $p = $duplicidades['principal']; ?>
        <div class="card-panel orange lighten-5 orange-text text-darken-4 z-depth-1" style="margin: 8px 20px; padding: 10px 14px; border-left: 5px solid #ff9800; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <i class="material-icons" style="font-size: 1.8rem; color: #e65100;">content_copy</i>
                <div>
                    <strong style="font-size: 0.9rem; color: #bf360c; display:flex; align-items:center; gap:4px;">
                        <span>⚠️ PEDIDO DUPLICADO</span>
                        <span style="font-weight:normal; font-size:0.8rem; color:#666;">(Marcado como cópia)</span>
                    </strong>
                    <span style="font-size: 0.82rem; color: #444;">
                        Esta ocorrência é duplicada do chamado <strong>#<?= htmlspecialchars($p['protocolo_vds'] ?? $p['outro_id']) ?></strong>
                        (Bloco <?= htmlspecialchars($p['bloco']) ?> - Apt <?= htmlspecialchars($p['unidade']) ?>)
                        <?php if (!empty($p['motivo']) && $p['motivo'] !== 'Pedido duplicado'): ?>
                            - <em><?= htmlspecialchars($p['motivo']) ?></em>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            <div style="display: flex; gap: 6px; align-items: center;">
                <button type="button" class="btn-small waves-effect waves-light orange darken-2 white-text" style="font-size: 0.78rem; height: 28px; line-height: 28px; padding: 0 10px; text-transform:none; border-radius:4px;" onclick="selecionarOcorrencia(<?= (int)$p['outro_id'] ?>)">
                    <i class="material-icons left tiny" style="margin-right:3px;">open_in_new</i> Ver Chamado Original
                </button>
                <button type="button" onclick="desvincularDuplicidadeAjax(<?= (int)$p['link_id'] ?>, <?= (int)$local['id'] ?>)" class="btn-small btn-flat grey lighten-3 red-text text-darken-3" style="font-size: 0.78rem; height: 28px; line-height: 28px; padding: 0 8px; border:1px solid #ffccbc; border-radius:4px;" title="Remover este vínculo de duplicidade">
                    <i class="material-icons tiny left" style="margin-right:2px;">link_off</i> Desvincular
                </button>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($duplicidades['possui_duplicadas']) && !empty($duplicidades['duplicadas'])): ?>
        <?php foreach ($duplicidades['duplicadas'] as $dupItem): ?>
            <div class="card-panel blue lighten-5 blue-text text-darken-4 z-depth-1" style="margin: 8px 20px; padding: 10px 14px; border-left: 5px solid #2196f3; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <i class="material-icons" style="font-size: 1.8rem; color: #1565c0;">call_split</i>
                    <div>
                        <strong style="font-size: 0.9rem; color: #0d47a1; display:flex; align-items:center; gap:4px;">
                            <span>ℹ️ POSSUI DUPLICIDADE VINCULADA</span>
                        </strong>
                        <span style="font-size: 0.82rem; color: #333;">
                            O chamado <strong>#<?= htmlspecialchars($dupItem['protocolo_vds'] ?? $dupItem['outro_id']) ?></strong>
                            (Bloco <?= htmlspecialchars($dupItem['bloco']) ?> - Apt <?= htmlspecialchars($dupItem['unidade']) ?>) foi marcado como duplicado deste.
                        </span>
                    </div>
                </div>
                <div style="display: flex; gap: 6px; align-items: center;">
                    <button type="button" class="btn-small waves-effect waves-light blue darken-2 white-text" style="font-size: 0.78rem; height: 28px; line-height: 28px; padding: 0 10px; text-transform:none; border-radius:4px;" onclick="selecionarOcorrencia(<?= (int)$dupItem['outro_id'] ?>)">
                        <i class="material-icons left tiny" style="margin-right:3px;">open_in_new</i> Ver Chamado Duplicado
                    </button>
                    <button type="button" onclick="desvincularDuplicidadeAjax(<?= (int)$dupItem['link_id'] ?>, <?= (int)$local['id'] ?>)" class="btn-small btn-flat grey lighten-3 red-text text-darken-3" style="font-size: 0.78rem; height: 28px; line-height: 28px; padding: 0 8px; border:1px solid #bbdefb; border-radius:4px;" title="Remover vínculo de duplicidade">
                        <i class="material-icons tiny left" style="margin-right:2px;">link_off</i> Desvincular
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php
    // Identificar protocolo para busca no Gmail (habilitado para todos os tipos com protocolo)
    $protocoloBusca = trim((string)($local['protocolo_vds'] ?? $local['id'] ?? ''));
    $isMonitoramento = ($tipoId === 247 || stripos($infoTipo['nome'] ?? '', 'Monitoramento') !== false);
    ?>
    <!-- Container Dinâmico para Card de E-mail do Gmail -->
    <div id="gmail-card-container" data-protocolo="<?= htmlspecialchars($protocoloBusca) ?>" data-is-monitoramento="<?= $isMonitoramento ? '1' : '0' ?>" style="display:none;"></div>

    <!-- Feed do Chat WhatsApp -->
    <div class="chat-body">
        <!-- Mensagens da VDS (Morador / Remoto) -->
        <?php
        $eventosRemotos = [];
        if (!empty($remote)) {
            if (isset($remote['eventos']) && is_array($remote['eventos'])) {
                $eventosRemotos = $remote['eventos'];
            } elseif (isset($remote['regs']) && is_array($remote['regs'])) {
                $eventosRemotos = $remote['regs'];
            } elseif (isset($remote['data']['eventos']) && is_array($remote['data']['eventos'])) {
                $eventosRemotos = $remote['data']['eventos'];
            } elseif (is_array($remote) && isset($remote[0])) {
                $eventosRemotos = $remote;
            }
        }

        // Fallback: Se não houver lista de eventos na resposta remota, extrai a mensagem inicial do dados_json armazenado localmente
        if (empty($eventosRemotos) && !empty($local['dados_json'])) {
            $dadosJsonLocal = json_decode($local['dados_json'], true);
            if (!empty($dadosJsonLocal)) {
                if (isset($dadosJsonLocal['eventos']) && is_array($dadosJsonLocal['eventos'])) {
                    $eventosRemotos = $dadosJsonLocal['eventos'];
                } elseif (!empty($dadosJsonLocal['mensagem']) || !empty($dadosJsonLocal['titulo'])) {
                    $eventosRemotos[] = [
                        'por' => $dadosJsonLocal['por'] ?? ($dadosJsonLocal['autor']['nome'] ?? 'Morador/Solicitante'),
                        'cargo' => $dadosJsonLocal['cargo'] ?? 'Morador',
                        'mensagem' => $dadosJsonLocal['mensagem'] ?? ($dadosJsonLocal['titulo'] ?? ''),
                        'dtHora' => $dadosJsonLocal['dtExibicao'] ?? ($dadosJsonLocal['dthora'] ?? ($dadosJsonLocal['abertura'] ?? '')),
                        'foto' => $dadosJsonLocal['foto'] ?? '',
                        'listaAnexo' => $dadosJsonLocal['listaAnexo'] ?? []
                    ];
                }
            }
        }

        // Mapear IDs de eventos VDS publicados pelo Conselho => dados do conselheiro (nome, avatar, id)
        $publishedEventMap = [];
        foreach ($notas as $n) {
            if (!empty($n['vds_evento_uuid'])) {
                $publishedEventMap[(string)$n['vds_evento_uuid']] = [
                    'nome' => $n['conselheiro_nome'] ?? 'Conselheiro',
                    'avatar' => $n['conselheiro_avatar'] ?? null,
                    'id' => $n['conselheiro_id'] ?? null
                ];
            }
        }
        ?>

        <?php if (!empty($eventosRemotos)): ?>
            <?php foreach ($eventosRemotos as $ev): ?>
                <?php
                $evId = (string)($ev['ocorrencia'] ?? ($ev['ocorrenciaId'] ?? ($ev['id'] ?? '')));
                $conselheiroAutor = ($evId && isset($publishedEventMap[$evId])) ? $publishedEventMap[$evId] : null;

                $porNome = $ev['por'] ?? ($ev['autor']['nome'] ?? 'Morador/Solicitante');
                $cargo = $ev['cargo'] ?? 'Morador';
                $mensagemTexto = $ev['mensagem'] ?? '';
                $dthoraStr = $ev['dtHora'] ?? ($ev['dthora'] ?? ($ev['data'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}T/', $dthoraStr)) {
                    $dthoraStr = date('d/m/Y H:i', strtotime($dthoraStr));
                }
                
                $foto = $ev['foto'] ?? ($ev['fotoUrl'] ?? '');
                if ($foto && strpos($foto, '/') === 0) {
                    $foto = 'https://app.vidadesindico.com.br' . $foto;
                }
                ?>
                <div class="msg-bubble msg-left">
                    <div class="msg-author">
                        <span style="display:flex; align-items:center; gap:6px;">
                            <?php if ($foto): ?>
                                <img src="<?= htmlspecialchars($foto) ?>" style="width:24px; height:24px; border-radius:50%; object-fit:cover;">
                            <?php endif; ?>
                            <b><?= htmlspecialchars($porNome) ?></b> 
                            <small style="color:#666;">(<?= htmlspecialchars($cargo) ?>)</small>
                        </span>
                    </div>
                    
                    <div style="margin-top:4px;"><?= vds_format_mensagem_text($mensagemTexto) ?></div>

                    <?php if (!empty($ev['listaAnexo'])): ?>
                        <div style="margin-top: 8px; display:flex; flex-direction:column; gap:6px;">
                            <?php foreach ($ev['listaAnexo'] as $anx): ?>
                                <?php
                                $anxUrl = $anx['url'] ?? '';
                                if ($anxUrl && strpos($anxUrl, '/') === 0) {
                                    $anxUrl = 'https://app.vidadesindico.com.br' . $anxUrl;
                                }
                                $nomeAnx = $anx['nome'] ?? 'anexo';
                                $ext = strtolower(pathinfo($nomeAnx, PATHINFO_EXTENSION));
                                ?>
                                <?php if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])): ?>
                                    <div>
                                        <img src="<?= htmlspecialchars($anxUrl) ?>" class="responsive-img materialboxed z-depth-1" style="max-width:280px; max-height:200px; border-radius:8px; cursor:pointer;" alt="<?= htmlspecialchars($nomeAnx) ?>">
                                    </div>
                                <?php elseif (in_array($ext, ['mp4', 'webm', 'ogg', 'mov'])): ?>
                                    <div>
                                        <video controls preload="metadata" style="max-width:300px; max-height:220px; border-radius:8px;">
                                            <source src="<?= htmlspecialchars($anxUrl) ?>" type="video/<?= $ext === 'mov' ? 'mp4' : $ext ?>">
                                            Seu navegador não suporta a exibição deste vídeo.
                                        </video>
                                    </div>
                                <?php else: ?>
                                    <a href="<?= htmlspecialchars($anxUrl) ?>" target="_blank" class="blue-text" style="font-size:0.85rem; display:inline-flex; align-items:center; gap:4px;">
                                        <i class="material-icons tiny">attach_file</i> <?= htmlspecialchars($nomeAnx) ?>
                                    </a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="msg-time" style="display:flex; justify-content:space-between; align-items:center;">
                        <span><?= htmlspecialchars($dthoraStr) ?></span>
                        <?php if ($conselheiroAutor): ?>
                            <span style="background:#e8f5e9; color:#2e7d32; padding:2px 8px; border-radius:12px; font-size:0.75rem; font-weight:600; display:inline-flex; align-items:center; gap:4px;">
                                <?php if (!empty($conselheiroAutor['avatar'])): ?>
                                    <img src="<?= htmlspecialchars($conselheiroAutor['avatar']) ?>" style="width:16px; height:16px; border-radius:50%; object-fit:cover;">
                                <?php else: ?>
                                    <i class="material-icons tiny" style="font-size:1rem;">person</i>
                                <?php endif; ?>
                                Publicado por <?= htmlspecialchars($conselheiroAutor['nome']) ?> (ID: <?= htmlspecialchars($conselheiroAutor['id']) ?>)
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Notas Internas do Conselho (somente as NÃO publicadas no remoto) -->
        <?php foreach ($notas as $n): ?>
            <?php if ($n['enviado_remoto']) continue; ?>
            <?php
            $avatarUser = !empty($n['conselheiro_avatar']) ? $n['conselheiro_avatar'] : '';
            if (empty($avatarUser) && isset($_SESSION['avatar']) && $n['conselheiro_id'] == $usuarioIdConselho) {
                $avatarUser = $_SESSION['avatar'];
            }
            if ($avatarUser && strpos($avatarUser, 'http') !== 0 && strpos($avatarUser, '/') !== 0) {
                $avatarUser = '/' . $avatarUser;
            }
            $isMinhaNota = ((int)($n['conselheiro_id'] ?? 0) === (int)$usuarioIdConselho);
            ?>
            <div class="msg-bubble msg-internal" id="nota-interna-item-<?= $n['id'] ?>">
                <div class="msg-author">
                    <span style="display:flex; align-items:center; gap:6px;">
                        <?php if ($avatarUser): ?>
                            <img src="<?= htmlspecialchars($avatarUser) ?>" style="width:24px; height:24px; border-radius:50%; object-fit:cover; border:1px solid #e0c068;">
                        <?php else: ?>
                            <i class="material-icons tiny" style="vertical-align:middle; color:#856404;">lock_outline</i>
                        <?php endif; ?>
                        <b><?= htmlspecialchars($n['conselheiro_nome']) ?></b> 
                        <small style="color:#856404;">(ID: <?= htmlspecialchars($n['conselheiro_id'] ?? '1') ?> - Nota Interna)</small>
                    </span>
                </div>
                <div style="margin-top:4px; font-size:0.95rem;"><?= nl2br(htmlspecialchars($n['texto'])) ?></div>
                <?php if (!empty($n['anexo_caminho'])): ?>
                    <?php
                    $anxCaminho = $n['anexo_caminho'];
                    $extAnx = strtolower(pathinfo($anxCaminho, PATHINFO_EXTENSION));
                    $isImgAnx = in_array($extAnx, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                    $isPdfAnx = ($extAnx === 'pdf');
                    ?>
                    <div style="margin-top:6px;">
                        <?php if ($isImgAnx): ?>
                            <div>
                                <img src="<?= htmlspecialchars($anxCaminho) ?>" class="responsive-img materialboxed z-depth-1" style="max-width:280px; max-height:200px; border-radius:6px; border:1px solid #dcdcdc; object-fit:cover; display:block; cursor:pointer; margin-top:4px;" alt="Anexo Nota Interna">
                            </div>
                        <?php elseif ($isPdfAnx): ?>
                            <a href="<?= htmlspecialchars($anxCaminho) ?>" target="_blank" class="btn-small red darken-1 white-text waves-effect waves-light" style="display:inline-flex; align-items:center; gap:6px; text-transform:none; border-radius:6px; font-weight:500; height:30px; line-height:30px; padding:0 12px; margin-top:4px;" title="Clique para visualizar o arquivo PDF">
                                <i class="material-icons tiny">picture_as_pdf</i> Documento PDF anexado
                            </a>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($anxCaminho) ?>" target="_blank" class="blue-text" style="font-size:0.85rem; display:inline-flex; align-items:center; gap:4px; margin-top:4px;">
                                <i class="material-icons tiny">attach_file</i> <?= htmlspecialchars(basename($anxCaminho)) ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <div class="msg-time" style="display:flex; justify-content:space-between; align-items:center; margin-top:8px;">
                    <span style="font-size:0.75rem; color:#856404;"><?= htmlspecialchars($n['created_at']) ?></span>
                    
                    <?php if ($isMinhaNota): ?>
                        <?php if ($hasUltraLogin): ?>
                            <button type="button" class="btn-small orange white-text font-weight-bold btn-publicar-nota" onclick="publicarNotaRemotoAjax(<?= $n['id'] ?>, <?= $local['id'] ?>)" style="height:26px; line-height:26px; padding:0 10px; font-size:0.75rem; border-radius:4px;">
                                Publicar no Remoto (VDS) <i class="material-icons right tiny" style="margin-left:4px;">send</i>
                            </button>
                        <?php else: ?>
                            <a href="index.php?pag=configVds" class="btn-small grey lighten-1 black-text font-weight-bold" style="height:26px; line-height:26px; padding:0 10px; font-size:0.72rem; border-radius:4px; text-transform:none;" title="Ative seu Ultra-Login para publicar diretamente na VDS">
                                <i class="material-icons left tiny" style="margin-right:2px;">vpn_key</i> Requer Ultra-Login p/ Publicar VDS
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="font-size:0.72rem; color:#856404; font-style:italic; background:#fff3cd; padding:2px 8px; border-radius:4px; border:1px solid #ffeeba; display:inline-flex; align-items:center; gap:3px;">
                            <i class="material-icons tiny" style="vertical-align:middle; font-size:0.85rem;">lock</i> Apenas Leitura (Somente o autor pode publicar)
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Footer: Adicionar Nota Interna (1º Fator) -->
    <div class="chat-footer" style="padding-top:4px;">
        <!-- Preview do Anexo (Imagem ou PDF Selecionado/Colado) -->
        <div id="preview-anexo-nota-container" style="display:none; padding:6px 12px; background:#f5f5f5; border:1px solid #ddd; border-radius:6px; margin-bottom:8px; align-items:center; gap:10px;">
            <img id="preview-anexo-nota-img" src="" style="height:48px; max-width:80px; object-fit:cover; border-radius:4px; border:1px solid #ccc; display:none;">
            <div id="preview-anexo-nota-pdf-icon" style="display:none; width:48px; height:48px; background:#ffebee; border:1px solid #ffcdd2; border-radius:4px; align-items:center; justify-content:center; color:#d32f2f;">
                <i class="material-icons">picture_as_pdf</i>
            </div>
            <span id="preview-anexo-nota-info" style="font-size:0.8rem; color:#555; flex:1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"></span>
            <button type="button" class="btn-flat btn-small" onclick="removerAnexoNotaPreview()" title="Remover anexo" style="padding:0 6px; color:#d32f2f;">
                <i class="material-icons tiny">close</i>
            </button>
        </div>

        <?php
        $moradorNome = $dadosJsonLoc['por'] ?? ($dadosJsonLoc['autor']['nome'] ?? '');
        if (empty($moradorNome) && !empty($eventosRemotos[0]['por'])) {
            $moradorNome = $eventosRemotos[0]['por'];
        }
        if (empty($moradorNome)) {
            $moradorNome = 'Morador(a)';
        }
        ?>
        <form id="form-adicionar-nota-interna" onsubmit="submeterNotaInternaAjax(event, <?= $local['id'] ?>)" 
              data-bloco="<?= htmlspecialchars($local['bloco'] ?? '') ?>" 
              data-unidade="<?= htmlspecialchars($local['unidade'] ?? '') ?>" 
              data-protocolo="<?= htmlspecialchars($local['protocolo_vds'] ?? $local['id']) ?>" 
              data-morador="<?= htmlspecialchars($moradorNome) ?>" 
              style="margin:0;" enctype="multipart/form-data">
            <input type="hidden" name="action" value="adicionar_nota_interna">
            <input type="hidden" name="ocorrencia_id" value="<?= $local['id'] ?>">
            <input type="hidden" name="anexo_base64" id="input-anexo-base64" value="">
            <input type="file" name="anexo" id="input-anexo-nota" accept="image/*,application/pdf,.pdf" style="display:none;" onchange="tratarAnexoNotaArquivo(this)">
            
            <div style="display:flex; gap:8px; align-items:center;">
                <label for="input-anexo-nota" id="btn-clip-anexo" class="btn-flat waves-effect" title="Anexar Imagem ou PDF" style="padding:0 10px; margin:0; height:50px; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; color:#555; border:1px solid #ccc; border-radius:6px; background:#fff;">
                    <i class="material-icons" style="font-size:1.4rem;">attach_file</i>
                </label>
                <button type="button" id="btn-respostas-rapidas" class="btn-flat waves-effect" title="Respostas Rápidas (Modelos Prontos)" onclick="abrirModalRespostasRapidas()" style="padding:0 10px; margin:0; height:50px; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; color:#e65100; border:1px solid #ffcc80; border-radius:6px; background:#fff8e1;">
                    <i class="material-icons" style="font-size:1.4rem;">bolt</i>
                </button>
                <textarea name="texto" id="input-texto-nota-interna" placeholder="Digite uma Nota Interna do Conselho... (Cole Ctrl+V ou anexe PDF/imagem)" style="flex:1; border:1px solid #ccc; border-radius:6px; padding:8px; height:50px; resize:none; font-family:inherit;"></textarea>
                <button type="submit" id="btn-salvar-nota-interna" class="btn waves-effect waves-light amber darken-3" style="height:50px;">
                    Salvar Nota Interna <i class="material-icons right">note_add</i>
                </button>
            </div>
        </form>
    </div>
    <?php
    return ob_get_clean();
}

// Endpoint AJAX: Carregar Detalhes do Chat
if (!empty($_REQUEST['is_ajax']) && ($_REQUEST['action'] ?? '') === 'carregar_detalhe') {
    $selId = $_REQUEST['id'] ?? null;
    $detalheSel = null;
    if ($selId) {
        $detalheSel = vds_get_ocorrencia_detalhe($selId, $usuarioIdConselho);
    }
    $htmlChat = vds_render_chat_detalhe_conteudo($detalheSel, $visao, $usuarioIdConselho, $hasUltraLogin, $mapaCoresTipo);

    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => !empty($detalheSel),
        'ocorrencia_id' => $selId,
        'html' => $htmlChat,
        'local' => $detalheSel['local'] ?? null,
        'duplicidades' => $detalheSel['duplicidades'] ?? null,
        'delays' => $detalheSel['delays'] ?? null
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Endpoint AJAX: Buscar E-mail no Gmail por Protocolo
if (!empty($_REQUEST['is_ajax']) && ($_REQUEST['action'] ?? '') === 'buscar_gmail_protocolo') {
    $protocolo = trim($_REQUEST['protocolo'] ?? '');
    $resGmail = MailHelper::searchMessagesByProtocolo($protocolo);

    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($resGmail, JSON_UNESCAPED_UNICODE);
    exit;
}

// Endpoint AJAX: Obter Conteúdo Completo do E-mail do Gmail para Modal
if (!empty($_REQUEST['is_ajax']) && ($_REQUEST['action'] ?? '') === 'obter_conteudo_email_gmail') {
    $messageId = trim($_REQUEST['message_id'] ?? '');
    $resMsg = MailHelper::getMessageContent($messageId);

    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($resMsg, JSON_UNESCAPED_UNICODE);
    exit;
}

// Endpoint AJAX: Listar Respostas Rápidas
if (!empty($_REQUEST['is_ajax']) && ($_REQUEST['action'] ?? '') === 'listar_respostas_rapidas') {
    $lista = vds_listar_respostas_rapidas(true);
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'respostas' => $lista], JSON_UNESCAPED_UNICODE);
    exit;
}

// Endpoint AJAX: Salvar / Editar Resposta Rápida
if (!empty($_REQUEST['is_ajax']) && ($_REQUEST['action'] ?? '') === 'salvar_resposta_rapida') {
    $id = (int)($_POST['id'] ?? 0);
    $titulo = trim($_POST['titulo'] ?? '');
    $categoria = trim($_POST['categoria'] ?? '');
    $texto = trim($_POST['texto'] ?? '');
    $ordem = (int)($_POST['ordem'] ?? 0);

    $resSave = vds_salvar_resposta_rapida($id, $titulo, $categoria, $texto, $usuarioIdConselho, $ordem);
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($resSave, JSON_UNESCAPED_UNICODE);
    exit;
}

// Endpoint AJAX: Excluir Resposta Rápida
if (!empty($_REQUEST['is_ajax']) && ($_REQUEST['action'] ?? '') === 'excluir_resposta_rapida') {
    $id = (int)($_POST['id'] ?? 0);
    $resDel = vds_excluir_resposta_rapida($id);
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($resDel, JSON_UNESCAPED_UNICODE);
    exit;
}

// Processar Ações POST
$msg = null;
$msgType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'sync_agora') {
        $resSync = vds_sync_ocorrencias(null, $usuarioIdConselho);
        if ($resSync['success']) {
            $msg = "Sincronização concluída com sucesso! " . $resSync['count'] . " ocorrências atualizadas.";
            $msgType = "success";
        } else {
            $msg = "Erro ao sincronizar: " . ($resSync['message'] ?? 'Falha desconhecida');
            $msgType = "danger";
        }
    } elseif ($action === 'adicionar_nota_interna') {
        $ocorrenciaId = (int)$_POST['ocorrencia_id'];
        $texto = trim($_POST['texto'] ?? '');
        $conselheiroNome = $_SESSION['user_nome'] ?? ($_SESSION['nome'] ?? ($_SESSION['usuario_nome'] ?? 'Conselheiro'));
        
        $anexoData = null;
        if (!empty($_FILES['anexo']) && $_FILES['anexo']['error'] === UPLOAD_ERR_OK) {
            $anexoData = $_FILES['anexo'];
        } elseif (!empty($_POST['anexo_base64'])) {
            $anexoData = $_POST['anexo_base64'];
        }

        $resNota = ['success' => false, 'message' => 'Digite uma mensagem ou anexe uma imagem.'];
        if (!empty($texto) || !empty($anexoData)) {
            $resNota = vds_adicionar_nota_interna($ocorrenciaId, $usuarioIdConselho, $conselheiroNome, $texto, $anexoData);
        }

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => $resNota['success'] ?? false,
                'action' => 'adicionar_nota_interna',
                'ocorrencia_id' => $ocorrenciaId,
                'message' => $resNota['success'] ? "Nota interna salva no Conselho com sucesso." : ($resNota['message'] ?? 'Falha ao salvar nota.')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($resNota['success']) {
            $msg = "Nota interna salva no Conselho com sucesso.";
            $msgType = "success";
        }
    } elseif ($action === 'publicar_remoto') {
        $notaId = (int)$_POST['nota_id'];
        $resPub = vds_publicar_nota_remoto($notaId, $usuarioIdConselho);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => $resPub['success'] ?? false,
                'action' => 'publicar_remoto',
                'nota_id' => $notaId,
                'blockedByLock' => !empty($resPub['blockedByLock']),
                'message' => $resPub['message'] ?? ''
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($resPub['success']) {
            $msg = $resPub['message'];
            $msgType = "success";
        } else {
            $msg = $resPub['message'];
            $msgType = $resPub['blockedByLock'] ? "warning" : "danger";
        }
    } elseif ($action === 'atualizar_responsabilidade') {
        $ocorrenciaId = (int)$_POST['ocorrencia_id'];
        $resp = $_POST['responsabilidade'] ?? null;
        if (empty($resp)) $resp = null;
        
        $link = DBConnect();
        $stmt = mysqli_prepare($link, "UPDATE ocorrencias SET responsabilidade = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $resp, $ocorrenciaId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        DBClose($link);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'action' => 'atualizar_responsabilidade',
                'ocorrencia_id' => $ocorrenciaId,
                'responsabilidade' => $resp,
                'message' => "Responsabilidade atualizada com sucesso!"
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = "Responsabilidade atualizada com sucesso!";
        $msgType = "success";
    } elseif ($action === 'marcar_resolvido') {
        $ocorrenciaId = (int)$_POST['ocorrencia_id'];
        $resolvidoVal = (int)($_POST['resolvido_val'] ?? 1);
        
        $link = DBConnect();
        $stmt = mysqli_prepare($link, "UPDATE ocorrencias SET resolvido = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $resolvidoVal, $ocorrenciaId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        DBClose($link);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'action' => 'marcar_resolvido',
                'ocorrencia_id' => $ocorrenciaId,
                'resolvido' => $resolvidoVal,
                'message' => $resolvidoVal ? "Chamado marcado como RESOLVIDO no Conselho!" : "Chamado reaberto no Conselho!"
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = $resolvidoVal ? "Chamado marcado como RESOLVIDO no Conselho!" : "Chamado reaberto no Conselho!";
        $msgType = "success";
    } elseif ($action === 'marcar_auditoria') {
        $ocorrenciaId = (int)$_POST['ocorrencia_id'];
        $auditoriaVal = (int)($_POST['auditoria_val'] ?? 1);

        $link = DBConnect();
        $stmt = mysqli_prepare($link, "UPDATE ocorrencias SET auditoria = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $auditoriaVal, $ocorrenciaId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        DBClose($link);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'action' => 'marcar_auditoria',
                'ocorrencia_id' => $ocorrenciaId,
                'auditoria' => $auditoriaVal,
                'message' => $auditoriaVal ? "Chamado marcado em Auditoria / Pendente!" : "Marcação de Auditoria / Pendente removida."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = $auditoriaVal ? "Chamado marcado em Auditoria / Pendente!" : "Marcação de Auditoria / Pendente removida.";
        $msgType = "success";
    } elseif ($action === 'marcar_como_lido') {
        $ocorrenciaId = (int)($_POST['ocorrencia_id'] ?? 0);
        $uuidRemoto = $_POST['uuid_remoto'] ?? null;
        $novoStatusLido = isset($_POST['novo_status_lido']) ? (bool)(int)$_POST['novo_status_lido'] : true;
        
        $resLido = vds_marcar_como_lido($uuidRemoto, $usuarioIdConselho, $ocorrenciaId, $novoStatusLido);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => $resLido['success'] ?? true,
                'action' => 'marcar_como_lido',
                'ocorrencia_id' => $ocorrenciaId,
                'uuid_remoto' => $uuidRemoto,
                'isLidaVds' => $novoStatusLido,
                'message' => $resLido['message'] ?? 'Status de leitura atualizado na VDS.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = $resLido['message'] ?? 'Status de leitura atualizado na VDS.';
        $msgType = "success";

        // No modo Prático, ao marcar como lido, redireciona para o feed unread atualizado
        if ($visao === 'pratico' && $novoStatusLido) {
            header("Location: index.php?pag=livroDeOcorrencias&visao=pratico");
            exit;
        }
    } elseif ($action === 'adicionar_tag_livre') {
        $ocorrenciaId = (int)$_POST['ocorrencia_id'];
        $tagInput = trim($_POST['tag_input'] ?? '');
        $resTag = ['success' => false, 'message' => 'Tag vazia.'];
        if (!empty($tagInput)) {
            $resTag = vds_adicionar_tag_livre($ocorrenciaId, $tagInput);
        }

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_merge([
                'action' => 'adicionar_tag_livre',
                'ocorrencia_id' => $ocorrenciaId,
                'tag_input' => $tagInput
            ], $resTag), JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($resTag['success']) {
            $msg = $resTag['message'] ?? ($resTag['already_exists'] ? "Tag já vinculada a esta ocorrência." : "Tag adicionada com sucesso!");
            $msgType = !empty($resTag['already_exists']) ? "warning" : "success";
        } else {
            $msg = $resTag['message'] ?? "Falha ao adicionar a tag.";
            $msgType = "danger";
        }
    } elseif ($action === 'remover_tag') {
        $tagId = (int)$_POST['tag_id'];
        $ocorrenciaId = (int)$_POST['ocorrencia_id'];
        $resRem = vds_remover_tag($tagId, $ocorrenciaId);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_merge([
                'action' => 'remover_tag',
                'ocorrencia_id' => $ocorrenciaId,
                'tag_id' => $tagId
            ], $resRem), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = $resRem['success'] ? $resRem['message'] : ($resRem['message'] ?? 'Falha ao remover a tag.');
        $msgType = $resRem['success'] ? "success" : "danger";
    } elseif ($action === 'get_destinos_encaminhamento') {
        $uuidRemoto = trim($_POST['uuid_remoto'] ?? '');
        $destinoTipo = trim($_POST['destino_tipo'] ?? 'G');

        $resDest = ['success' => false, 'message' => 'UUID remoto ou tipo de destino inválido.'];
        if (!empty($uuidRemoto)) {
            if ($destinoTipo === 'F') {
                $resDest = vds_get_encaminhar_funcionarios($uuidRemoto, null, $usuarioIdConselho);
            } else {
                $resDest = vds_get_encaminhar_grupos($uuidRemoto, null, $usuarioIdConselho);
            }
        }

        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($resDest, JSON_UNESCAPED_UNICODE);
        exit;
    } elseif ($action === 'encaminhar_ocorrencia_vds') {
        $uuidRemoto = trim($_POST['uuid_remoto'] ?? '');
        $destinoTipo = trim($_POST['destino_tipo'] ?? 'G');
        $destinoIdOrUuid = trim($_POST['destino_id_or_uuid'] ?? '');
        $comentario = trim($_POST['comentario'] ?? '');
        $dataPrevista = trim($_POST['data_prevista'] ?? '');

        if (empty($comentario)) $comentario = null;
        if (empty($dataPrevista)) $dataPrevista = null;

        $resEnc = ['success' => false, 'message' => 'Selecione um destino válido para encaminhar.'];
        if (!empty($uuidRemoto) && !empty($destinoIdOrUuid)) {
            $resEnc = vds_encaminhar_ocorrencia($uuidRemoto, $destinoTipo, $destinoIdOrUuid, $comentario, $dataPrevista, null, $usuarioIdConselho);
        }

        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($resEnc, JSON_UNESCAPED_UNICODE);
        exit;
    } elseif ($action === 'linkar_duplicidade') {
        $ocorrenciaId = (int)($_POST['ocorrencia_id'] ?? 0);
        $alvoProtocolo = trim($_POST['alvo_protocolo'] ?? '');
        $tipoRelacao = trim($_POST['tipo_relacao'] ?? 'atual_duplicada');
        $motivo = trim($_POST['motivo'] ?? 'Pedido duplicado');

        $resLinkDup = vds_linkar_ocorrencias_duplicadas($ocorrenciaId, $alvoProtocolo, $usuarioIdConselho, $tipoRelacao, $motivo);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_merge([
                'action' => 'linkar_duplicidade',
                'ocorrencia_id' => $ocorrenciaId
            ], $resLinkDup), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = $resLinkDup['message'] ?? 'Ação de duplicidade executada.';
        $msgType = $resLinkDup['success'] ? 'success' : 'danger';
    } elseif ($action === 'desvincular_duplicidade') {
        $linkId = (int)($_POST['link_id'] ?? 0);
        $ocorrenciaId = (int)($_POST['ocorrencia_id'] ?? 0);

        $resDesv = vds_desvincular_ocorrencia_duplicada($linkId, $ocorrenciaId);

        if (!empty($_REQUEST['is_ajax'])) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_merge([
                'action' => 'desvincular_duplicidade',
                'link_id' => $linkId,
                'ocorrencia_id' => $ocorrenciaId
            ], $resDesv), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $msg = $resDesv['message'] ?? 'Vínculo removido.';
        $msgType = $resDesv['success'] ? 'success' : 'danger';
    }
}

// Filtros de busca
$blocoFiltro = $_GET['bloco'] ?? '';
$unidadeFiltro = $_GET['unidade'] ?? '';
$protoFiltro = $_GET['protocolo'] ?? '';
$respFiltro = $_GET['responsabilidade'] ?? '';
$statusFiltro = $_GET['status'] ?? 'abertas';
$tipoFiltro = $_GET['oco_tipo'] ?? '';
$auditoriaFiltro = $_GET['auditoria'] ?? '';

$listaBlocos = [];
$ocorrenciasAgrupadas = [];

// Obter Lista de Ocorrências por Visão
$ocorrencias = [];

if ($visao === 'pratico') {
    // Na Visão Prática, se o conselheiro não tiver Ultra-Login pessoal, bloqueia e solicita ativação
    if (!$hasUltraLogin) {
        $msg = "Ultra-Login necessário: Para acessar a Visão Prática (chamados não lidos na VDS), você precisa conectar seu usuário pessoal nas Configurações VDS.";
        $msgType = "warning";
        $ocorrencias = [];
    } else {
        $resPratico = vds_get_ocorrencias_pratico($usuarioIdConselho, 20, 1);
        $debugPratico = $resPratico['debug'] ?? [];
        $totalRegsPratico = (int)($resPratico['totalRegs'] ?? 0);
        $hasMorePratico = !empty($resPratico['hasMore']);

        if ($resPratico['success']) {
            $ocorrencias = $resPratico['items'];
            foreach ($ocorrencias as $row) {
                $tKey = (int)($row['oco_tipo'] ?? 0);
                $ocorrenciasAgrupadas[$tKey][] = $row;
            }
        } else {
            $msg = $resPratico['message'] ?? "Falha ao consultar não lidos da VDS.";
            $msgType = "warning";
        }
    }
} else {
    // Visão Analítica: Ocorrências do banco local
    $link = DBConnect();

    // Buscar lista distinta de blocos para o filtro
    $resBlocos = mysqli_query($link, "SELECT DISTINCT bloco FROM ocorrencias WHERE bloco IS NOT NULL AND bloco != '' ORDER BY bloco ASC");
    if ($resBlocos) {
        while ($rB = mysqli_fetch_assoc($resBlocos)) {
            $listaBlocos[] = $rB['bloco'];
        }
    }

    $sqlWhere = " WHERE 1=1 ";
    $params = [];
    $types = "";

    if ($statusFiltro === 'abertas') {
        $sqlWhere .= " AND (resolvido IS NULL OR resolvido = 0)";
    } elseif ($statusFiltro === 'resolvidas') {
        $sqlWhere .= " AND resolvido = 1";
    }

    if ($blocoFiltro !== '') { $sqlWhere .= " AND bloco = ?"; $params[] = $blocoFiltro; $types .= "s"; }
    if ($unidadeFiltro !== '') { $sqlWhere .= " AND unidade = ?"; $params[] = $unidadeFiltro; $types .= "s"; }
    if ($protoFiltro !== '') { $sqlWhere .= " AND (protocolo_vds = ? OR id = ?)"; $params[] = $protoFiltro; $params[] = (int)$protoFiltro; $types .= "si"; }
    if ($respFiltro !== '') { $sqlWhere .= " AND responsabilidade = ?"; $params[] = $respFiltro; $types .= "s"; }
    if ($tipoFiltro !== '') { $sqlWhere .= " AND oco_tipo = ?"; $params[] = (int)$tipoFiltro; $types .= "i"; }
    if ($auditoriaFiltro === '1') {
        $sqlWhere .= " AND auditoria = 1";
    } elseif ($auditoriaFiltro === '0') {
        $sqlWhere .= " AND (auditoria IS NULL OR auditoria = 0)";
    }

    // Pré-carregar em lote a data da última nota interna por ocorrência para precisão de delay na sidebar
    $mapaNotasLote = [];
    $resNotasLote = @mysqli_query($link, "SELECT ocorrencia_id, MAX(created_at) as max_nota FROM ocorrencia_notas_internas GROUP BY ocorrencia_id");
    if ($resNotasLote) {
        while ($rN = mysqli_fetch_assoc($resNotasLote)) {
            $mapaNotasLote[(int)$rN['ocorrencia_id']] = $rN['max_nota'];
        }
    }

    $sqlList = "SELECT * FROM ocorrencias {$sqlWhere} ORDER BY abertura DESC LIMIT 1000";
    $stmtList = mysqli_prepare($link, $sqlList);
    if ($types && !empty($params)) {
        mysqli_stmt_bind_param($stmtList, $types, ...$params);
    }
    mysqli_stmt_execute($stmtList);
    $resList = mysqli_stmt_get_result($stmtList);

    while ($row = mysqli_fetch_assoc($resList)) {
        if (isset($mapaNotasLote[(int)$row['id']])) {
            $row['max_nota_interna'] = $mapaNotasLote[(int)$row['id']];
        }
        $ocorrencias[] = $row;
        $tKey = (int)($row['oco_tipo'] ?? 0);
        $ocorrenciasAgrupadas[$tKey][] = $row;
    }
    mysqli_stmt_close($stmtList);
    DBClose($link);
}

// Ocorrência selecionada para visualização
$selId = $_GET['id'] ?? null;

// Se um protocolo foi digitado no filtro ou passado via URL (?protocolo=259564), resolve e seleciona diretamente
$detalheSel = null;
if (!empty($protoFiltro)) {
    $detalhePorProto = vds_get_ocorrencia_detalhe($protoFiltro, $usuarioIdConselho);
    $detalheSel = $detalhePorProto;
    if ($detalhePorProto && isset($detalhePorProto['local']['id'])) {
        $selId = $detalhePorProto['local']['id'];
    }
}

// Em telas grandes (desktop), se nenhuma foi especificada na URL, seleciona a primeira por padrão
$isMobileView = isset($_SERVER['HTTP_USER_AGENT']) && preg_match('/Mobile|Android|iPhone/i', $_SERVER['HTTP_USER_AGENT']);
if (!$selId && !$isMobileView && !empty($ocorrencias)) {
    $selId = $ocorrencias[0]['id'];
}

if (!$detalheSel && $selId) {
    $detalheSel = vds_get_ocorrencia_detalhe($selId, $usuarioIdConselho);
}

// Garantir que a ocorrência selecionada esteja presente na lista e agrupamento da sidebar no SSR
if (!empty($detalheSel['local']['id'])) {
    $selLocalId = (int)$detalheSel['local']['id'];
    $jaNaLista = false;
    foreach ($ocorrencias as $ocoItem) {
        if ((int)$ocoItem['id'] === $selLocalId) {
            $jaNaLista = true;
            break;
        }
    }
    if (!$jaNaLista) {
        array_unshift($ocorrencias, $detalheSel['local']);
        $tKeySel = (int)($detalheSel['local']['oco_tipo'] ?? 0);
        if (!isset($ocorrenciasAgrupadas[$tKeySel])) {
            $ocorrenciasAgrupadas[$tKeySel] = [];
        }
        $jaNoGrupo = false;
        foreach ($ocorrenciasAgrupadas[$tKeySel] as $gItem) {
            if ((int)$gItem['id'] === $selLocalId) {
                $jaNoGrupo = true;
                break;
            }
        }
        if (!$jaNoGrupo) {
            array_unshift($ocorrenciasAgrupadas[$tKeySel], $detalheSel['local']);
        }
    }
}

// Mapa de delays pré-calculados para garantir paridade 100% imediata entre a sidebar e o chat no SSR
$mapaDelaysPrecalculados = [];
if (!empty($detalheSel['local']['id']) && !empty($detalheSel['delays'])) {
    $mapaDelaysPrecalculados[(int)$detalheSel['local']['id']] = $detalheSel['delays'];
}
?>

<style>
    .sidebar-feed { background: #ffffff; border-right: 1px solid #e0e0e0; height: calc(100vh - 120px); overflow-y: auto; }
    .chat-container { background: #efeae2; height: calc(100vh - 120px); display: flex; flex-direction: column; }
    .chat-header { background: #ffffff; padding: 12px 20px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    .chat-body { flex: 1; overflow-y: auto; padding: 20px; }
    .chat-footer { background: #ffffff; padding: 15px; border-top: 1px solid #e0e0e0; }

    /* Estilo Balões Chat WhatsApp */
    .msg-bubble { max-width: 75%; margin-bottom: 15px; padding: 12px 16px; border-radius: 12px; font-size: 0.95rem; line-height: 1.4; position: relative; box-shadow: 0 1px 2px rgba(0,0,0,0.1); }
    .msg-left { background: #ffffff; border-top-left-radius: 2px; align-self: flex-start; margin-right: auto; }
    .msg-internal { background: #fff3cd; border: 1px solid #ffeba0; border-top-right-radius: 2px; margin-left: auto; color: #856404; }
    .msg-right { background: #dcf8c6; border-top-right-radius: 2px; margin-left: auto; color: #111; }
    .msg-author { font-weight: bold; font-size: 0.85rem; margin-bottom: 4px; display: flex; justify-content: space-between; gap: 10px; }
    .msg-time { font-size: 0.75rem; color: #888; text-align: right; margin-top: 6px; }

    .item-oco { padding: 12px 15px; border-bottom: 1px solid #f0f0f0; cursor: pointer; transition: background 0.2s; }
    .item-oco:hover, .item-oco.active { background: #e8f0fe; }
    .badge-tipo { font-size: 0.75rem; padding: 3px 8px; border-radius: 12px; font-weight: 500; display: inline-block; }

    /* Responsividade Mobile (Telas até 992px) - Controle Dinâmico por Classe de Estado */
    @media (max-width: 992px) {
        .sidebar-feed {
            width: 100% !important;
            height: auto !important;
        }
        .chat-container {
            width: 100% !important;
            height: calc(100vh - 120px) !important;
        }
        /* Quando no modo lista: exibe sidebar e esconde chat */
        .vds-main-row.show-list .sidebar-feed {
            display: block !important;
        }
        .vds-main-row.show-list .chat-container {
            display: none !important;
        }
        /* Quando no modo chat: esconde sidebar e exibe chat */
        .vds-main-row.show-chat .sidebar-feed {
            display: none !important;
        }
        .vds-main-row.show-chat .chat-container {
            display: flex !important;
        }
    }

    /* Top Progress Bar (Vercel / GitHub Premium Style) */
    #vds-top-loader {
        position: fixed;
        top: 0;
        left: 0;
        height: 4px;
        width: 0%;
        background: linear-gradient(90deg, #0d6efd, #0dcaf0, #6f42c1, #0d6efd);
        background-size: 200% 100%;
        z-index: 999999;
        box-shadow: 0 0 14px rgba(13, 110, 253, 0.9);
        transition: width 0.35s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.4s ease;
        pointer-events: none;
    }

    /* Skeleton Screen Shimmer Animation Effect (Modern UX) */
    @keyframes vds-shimmer-pulse {
        0% { background-position: -200% 0; }
        100% { background-position: 200% 0; }
    }

    .vds-skeleton-shimmer {
        background: linear-gradient(90deg, #eef0f3 25%, #dbe0e6 37%, #eef0f3 63%) !important;
        background-size: 200% 100% !important;
        animation: vds-shimmer-pulse 1.4s ease-in-out infinite !important;
        border-color: transparent !important;
        color: transparent !important;
        user-select: none !important;
        pointer-events: none !important;
    }

    .vds-skeleton-box {
        border-radius: 6px;
        display: inline-block;
    }

    /* Container Skeleton do Chat */
    #vds-skeleton-chat-container {
        display: none;
        flex-direction: column;
        height: 100%;
        width: 100%;
        background: #efeae2;
    }

    #vds-skeleton-chat-container.active {
        display: flex !important;
    }
</style>

<!-- Top Bar: Título, Seleção de Visão (Prático vs Analítico) e Ações Globais -->
<div style="padding: 10px 20px; background: #ffffff; border-bottom: 1px solid #e0e0e0;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <!-- Seletor de Visão: Prático x Analítico -->
        <div style="display:flex; align-items:center; gap:8px; background:#f1f3f5; padding:4px; border-radius:6px; border:1px solid #dee2e6;">
            <a href="index.php?pag=livroDeOcorrencias&visao=pratico<?= !empty($protoFiltro) ? '&protocolo='.urlencode($protoFiltro) : '' ?>"
               class="btn-small waves-effect <?= $visao === 'pratico' ? 'blue darken-2 white-text font-weight-bold' : 'btn-flat grey-text text-darken-3' ?>"
               style="height:32px; line-height:32px; padding:0 14px; font-size:0.85rem; border-radius:4px; text-transform:none;">
                <i class="material-icons left tiny" style="margin-right:4px;">flash_on</i>
                Visão Prática (VDS Não Lidos)
            </a>

            <a href="index.php?pag=livroDeOcorrencias&visao=analitico<?= !empty($protoFiltro) ? '&protocolo='.urlencode($protoFiltro) : '' ?>"
               class="btn-small waves-effect <?= $visao === 'analitico' ? 'indigo darken-2 white-text font-weight-bold' : 'btn-flat grey-text text-darken-3' ?>"
               style="height:32px; line-height:32px; padding:0 14px; font-size:0.85rem; border-radius:4px; text-transform:none;">
                <i class="material-icons left tiny" style="margin-right:4px;">analytics</i>
                Visão Analítica (Banco Local)
            </a>
        </div>

        <!-- Form de Busca Direta por Protocolo -->
        <form method="GET" action="index.php" style="display:flex; gap:6px; align-items:center; margin:0;">
            <input type="hidden" name="pag" value="livroDeOcorrencias">
            <input type="hidden" name="visao" value="<?= htmlspecialchars($visao) ?>">
            <input type="text" name="protocolo" placeholder="Nº do Protocolo (ex: 259564)" value="<?= htmlspecialchars($protoFiltro) ?>" style="height:32px; font-size:0.85rem; width:200px; margin:0; padding:0 8px; border:1px solid #ccc; border-radius:4px; background:#fff;">
            <button type="submit" class="btn-small waves-effect waves-light blue darken-2" style="height:32px; line-height:32px; padding:0 10px;">
                <i class="material-icons left tiny">search</i> Ir p/ Protocolo
            </button>
        </form>

        <!-- Ações Globais: Auditoria, Roleta de Legados e Sincronizar Agora -->
        <div style="display: flex; gap: 8px; align-items: center;">
            <a href="index.php?pag=auditoriaOcorrencias" class="btn-small waves-effect waves-light purple darken-3 white-text" style="height:32px; line-height:32px; padding:0 12px; font-size:0.82rem; border-radius:4px; text-transform:none; display:inline-flex; align-items:center; gap:4px;" title="Auditoria de Prazos (Art. 12 do Regimento)">
                <i class="material-icons tiny left" style="margin-right:2px;">gavel</i>
                <span>Auditoria (Art. 12)</span>
            </a>

            <a href="cron_vds_enrich_legadas.php?limit=100&filtro=vds" target="_blank" class="btn-small waves-effect waves-light amber darken-3 white-text" style="height:32px; line-height:32px; padding:0 12px; font-size:0.82rem; border-radius:4px; text-transform:none; display:inline-flex; align-items:center; gap:4px;" title="Roleta de Atualização: busca UUIDs e tipos na VDS para chamados antigos / Outros">
                <i class="material-icons tiny left" style="margin-right:2px;">autorenew</i>
                <span>Atualizar Legados (VDS)</span>
            </a>

            <form method="POST" style="margin:0;">
                <input type="hidden" name="action" value="sync_agora">
                <button type="submit" class="btn waves-effect waves-light blue btn-small" style="height:32px; line-height:32px;">
                    <i class="material-icons left">sync</i> Sincronizar Agora
                </button>
            </form>
        </div>
    </div>

    <!-- Painel de Filtros Avançados / Premium (Exibido na Visão Analítica) -->
    <?php if ($visao === 'analitico'): ?>
        <div class="card-panel white z-depth-1" style="margin: 12px 0 4px 0; padding: 12px 16px; border-radius: 8px; border: 1px solid #e0e0e0; background: #fafafa;">
            <form method="GET" action="index.php" id="form-filtros-analitico" style="margin:0;">
                <input type="hidden" name="pag" value="livroDeOcorrencias">
                <input type="hidden" name="visao" value="analitico">

                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
                    <!-- Filtro por Bloco -->
                    <div style="flex: 1; min-width: 120px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">BLOCO</label>
                        <select name="bloco" class="browser-default" onchange="this.form.submit()" style="height:32px; padding:2px 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; width:100%;">
                            <option value="">Todos os Blocos</option>
                            <?php foreach ($listaBlocos as $bVal): ?>
                                <option value="<?= htmlspecialchars($bVal) ?>" <?= $blocoFiltro === $bVal ? 'selected' : '' ?>>Bloco <?= htmlspecialchars($bVal) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Filtro por Unidade -->
                    <div style="flex: 1; min-width: 110px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">UNIDADE</label>
                        <input type="text" name="unidade" placeholder="Ex: 1108" value="<?= htmlspecialchars($unidadeFiltro) ?>" onchange="this.form.submit()" style="height:32px; line-height:32px; padding:0 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; margin:0; width:100%; box-sizing:border-box;">
                    </div>

                    <!-- Filtro por Status (Resolvido) -->
                    <div style="flex: 1; min-width: 140px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">STATUS</label>
                        <select name="status" class="browser-default" onchange="this.form.submit()" style="height:32px; padding:2px 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; width:100%;">
                            <option value="abertas" <?= $statusFiltro === 'abertas' ? 'selected' : '' ?>>Abertas / Pendentes</option>
                            <option value="resolvidas" <?= $statusFiltro === 'resolvidas' ? 'selected' : '' ?>>Resolvidas</option>
                            <option value="todas" <?= $statusFiltro === 'todas' ? 'selected' : '' ?>>Todas as Ocorrências</option>
                        </select>
                    </div>

                    <!-- Filtro por Tipo de Ocorrência -->
                    <div style="flex: 1.2; min-width: 160px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">TIPO / CATEGORIA</label>
                        <select name="oco_tipo" class="browser-default" onchange="this.form.submit()" style="height:32px; padding:2px 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; width:100%;">
                            <option value="">Todos os Tipos</option>
                            <?php foreach ($mapaCoresTipo as $tId => $tInfo): ?>
                                <option value="<?= $tId ?>" <?= $tipoFiltro == $tId ? 'selected' : '' ?>><?= htmlspecialchars($tInfo['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Filtro por Responsabilidade -->
                    <div style="flex: 1.2; min-width: 140px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">RESPONSABILIDADE</label>
                        <select name="responsabilidade" class="browser-default" onchange="this.form.submit()" style="height:32px; padding:2px 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; width:100%;">
                            <option value="">Todas</option>
                            <option value="conselho" <?= $respFiltro === 'conselho' ? 'selected' : '' ?>>Conselho</option>
                            <option value="sindico" <?= $respFiltro === 'sindico' ? 'selected' : '' ?>>Síndico</option>
                            <option value="sub" <?= $respFiltro === 'sub' ? 'selected' : '' ?>>Subsíndico</option>
                            <option value="adm" <?= $respFiltro === 'adm' ? 'selected' : '' ?>>Administradora</option>
                            <option value="operacional" <?= $respFiltro === 'operacional' ? 'selected' : '' ?>>Operacional</option>
                            <option value="juridico" <?= $respFiltro === 'juridico' ? 'selected' : '' ?>>Jurídico</option>
                        </select>
                    </div>

                    <!-- Filtro por Auditoria / Pendência -->
                    <div style="flex: 1.1; min-width: 140px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">AUDITORIA / PENDÊNCIA</label>
                        <select name="auditoria" class="browser-default" onchange="this.form.submit()" style="height:32px; padding:2px 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; width:100%;">
                            <option value="">Todas</option>
                            <option value="1" <?= $auditoriaFiltro === '1' ? 'selected' : '' ?>>🔍 Em Auditoria</option>
                            <option value="0" <?= $auditoriaFiltro === '0' ? 'selected' : '' ?>>Sem Auditoria</option>
                        </select>
                    </div>

                    <!-- Busca Rápida no Cliente -->
                    <div style="flex: 1.8; min-width: 180px;">
                        <label style="font-weight:bold; font-size:0.75rem; color:#495057; display:block; margin-bottom:2px;">BUSCA RÁPIDA (TEXTO)</label>
                        <input type="text" id="input-busca-rapida-oco" placeholder="Digite para filtrar instantaneamente..." style="height:32px; line-height:32px; padding:0 8px; font-size:0.82rem; border:1px solid #ced4da; border-radius:6px; background:#fff; margin:0; width:100%; box-sizing:border-box;">
                    </div>

                    <!-- Botão Limpar Filtros -->
                    <div style="margin-top: 14px;">
                        <a href="index.php?pag=livroDeOcorrencias&visao=analitico" class="btn-small waves-effect waves-light grey lighten-1" title="Limpar Filtros" style="height:32px; line-height:32px; padding:0 10px;">
                            <i class="material-icons tiny left">filter_alt_off</i> Limpar
                        </a>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Alertas Toast / Banner -->
    <?php if ($toastAlert): ?>
        <div style="margin-top: 10px; padding: 10px 15px; background-color: <?= $toastAlert['type'] === 'danger' ? '#f8d7da' : '#fff3cd' ?>; color: <?= $toastAlert['type'] === 'danger' ? '#721c24' : '#856404' ?>; border-radius: 4px; font-size: 0.9rem;">
            <i class="material-icons tiny">warning</i> <?= htmlspecialchars($toastAlert['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($msg): ?>
        <div style="margin-top: 10px; padding: 10px 15px; background-color: <?= $msgType === 'success' ? '#d4edda' : ($msgType === 'warning' ? '#fff3cd' : '#f8d7da') ?>; color: <?= $msgType === 'success' ? '#155724' : ($msgType === 'warning' ? '#856404' : '#721c24') ?>; border-radius: 4px;">
            <?= htmlspecialchars($msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($visao === 'pratico' && !empty($debugPratico)): ?>
        <!-- Painel de Diagnóstico & Debug VDS (Visão Prática) -->
        <div style="margin-top: 10px; background: #212529; color: #f8f9fa; border-radius: 6px; padding: 10px 14px; font-family: monospace; font-size: 0.8rem; border-left: 4px solid #0d6efd;">
            <div style="display:flex; justify-content:space-between; align-items:center; cursor:pointer;" onclick="$('#vds-debug-details').slideToggle(150);">
                <span>
                    <strong><i class="material-icons tiny" style="vertical-align:middle; color:#0d6efd;">bug_report</i> DIAGNÓSTICO VDS (PRÁTICO):</strong>
                    HTTP <span id="dbg-pratico-http"><?= htmlspecialchars($debugPratico['http_code'] ?? 'N/A') ?></span> |
                    Total Regs: <span id="dbg-pratico-total-regs"><?= (int)($totalRegsPratico ?? 0) ?></span> |
                    Carregados: <span id="dbg-pratico-loaded"><?= count($ocorrencias) ?></span> |
                    Ultra-Login: <?= !empty($debugPratico['token_found']) ? 'SIM (Ativo)' : 'NÃO (Ausente)' ?> |
                    Sync: <span id="dbg-pratico-last-sync"><?= date('H:i:s') ?></span>
                </span>
                <i class="material-icons tiny">expand_more</i>
            </div>
            <div id="vds-debug-details" style="display:none; margin-top:8px; padding-top:8px; border-top:1px solid #343a40; word-break:break-all;">
                <div><strong>Conselheiro ID:</strong> <?= (int)($debugPratico['usuario_id_conselho'] ?? 0) ?></div>
                <div><strong>URL VDS Chamada:</strong> <?= htmlspecialchars($debugPratico['url'] ?? 'N/A') ?></div>
                <div><strong>Erro cURL:</strong> <?= htmlspecialchars($debugPratico['curl_error'] ?? 'Nenhum') ?></div>
                <div><strong>Has More Pages:</strong> <?= !empty($hasMorePratico) ? 'SIM' : 'NÃO' ?></div>
                <div style="margin-top:4px;"><strong>Response Preview:</strong></div>
                <pre style="background:#111; color:#00ff66; padding:6px; border-radius:4px; max-height:120px; overflow:auto; margin:4px 0 0 0; font-size:0.75rem;"><?= htmlspecialchars($debugPratico['response_preview'] ?? 'N/A') ?></pre>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php $mobileInitialClass = (!empty($selId) || !empty($detalheSel)) ? 'show-chat' : 'show-list'; ?>
<div class="row vds-main-row <?= $mobileInitialClass ?>" style="margin: 0;">
    <!-- Sidebar Left: Feed de Ocorrências Agrupadas por Categoria/Tipo -->
    <div class="col s12 m4 l3 sidebar-feed">
        <!-- Subcabeçalho de Contexto da Lista com Master Toggle -->
        <div style="padding: 10px 15px; background: #f8f9fa; border-bottom: 1px solid #e0e0e0; font-size:0.8rem; color:#555; display:flex; justify-content:space-between; align-items:center; gap:6px;">
            <span style="display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap;">
                <span>
                    <strong>Modo <?= $visao === 'pratico' ? 'Prático' : 'Analítico' ?>:</strong> 
                    <span id="cnt-visivel-ocorrencias"><?= count($ocorrencias) ?></span> item(ns)
                </span>
                <?php if ($visao === 'pratico' && $hasUltraLogin): ?>
                    <span id="badge-live-sync-pratico" title="Sincronização automática em background ativa a cada 1 minuto com a tela aberta" style="display:inline-flex; align-items:center; gap:3px; font-size:0.7rem; background:#e7f1ff; color:#0d6efd; border:1px solid #b6d4fe; padding:1px 6px; border-radius:10px; font-weight:600;">
                        <i class="material-icons tiny" id="icon-live-sync-pratico" style="font-size:0.85rem;">sync</i>
                        <span id="lbl-live-sync-pratico"><?= !empty($hasMorePratico) ? 'Carregando...' : 'Auto 1m' ?></span>
                    </span>
                <?php endif; ?>
            </span>
            <button type="button" id="btn-toggle-todos-grupos" class="btn-flat btn-small" style="display:<?= (!empty($ocorrenciasAgrupadas) && count($ocorrenciasAgrupadas) > 1) ? 'inline-flex' : 'none' ?>; align-items:center; padding:0 4px; height:24px; line-height:24px; font-size:0.75rem; color:#0d6efd;" title="Alternar recolhimento de todas as categorias">
                <i class="material-icons tiny left" style="margin-right:2px;">unfold_less</i> <span id="lbl-toggle-grupos">Recolher Todos</span>
            </button>
        </div>

        <?php if (empty($ocorrencias)): ?>
            <div id="sidebar-empty-placeholder" style="padding: 25px 15px; text-align: center; color: #888; font-size:0.9rem;">
                <?php if ($visao === 'pratico' && !$hasUltraLogin): ?>
                    <i class="material-icons medium" style="color:#d84315;">vpn_key</i><br>
                    <strong style="color:#d84315;">Ultra-Login Necessário</strong><br>
                    <span style="font-size:0.82rem; color:#666; display:inline-block; margin-top:6px;">Conecte seu usuário pessoal nas Configurações VDS para acessar os chamados não lidos.</span><br><br>
                    <a href="index.php?pag=configVds" class="btn-small purple waves-effect waves-light" style="border-radius:4px; text-transform:none;">Ativar Ultra-Login</a>
                <?php else: ?>
                    <i class="material-icons medium" style="color:#ccc;">check_circle_outline</i><br>
                    <?= $visao === 'pratico' ? 'Nenhuma ocorrência não lida no momento na VDS!' : 'Nenhuma ocorrência encontrada para os filtros selecionados.' ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php
            // Carregar mapa de duplicidades para badges na sidebar
            $mapaDuplicadasSidebar = [];
            $linkDupS = DBConnect();
            vds_ensure_duplicadas_table_exists($linkDupS);
            $resDupS = mysqli_query($linkDupS, "SELECT ocorrencia_id_principal, ocorrencia_id_duplicada FROM ocorrencia_duplicadas");
            if ($resDupS) {
                while ($rD = mysqli_fetch_assoc($resDupS)) {
                    $mapaDuplicadasSidebar[(int)$rD['ocorrencia_id_duplicada']]['eh_duplicada'] = true;
                    $mapaDuplicadasSidebar[(int)$rD['ocorrencia_id_principal']]['possui_duplicadas'] = true;
                }
            }
            DBClose($linkDupS);
            ?>
            <!-- Lista Agrupada por Tipo/Categoria de Ocorrência -->
            <?php foreach ($ocorrenciasAgrupadas as $tId => $groupItems): ?>
                <?php
                $infoTipo = $mapaCoresTipo[$tId] ?? ['nome' => 'Outros / Diversos', 'bg' => '#6c757d', 'color' => '#ffffff'];
                $groupId = "grupo-tipo-" . $tId;
                ?>
                <div class="grupo-oco-wrapper" data-tipo-id="<?= $tId ?>" style="margin-bottom: 2px;">
                    <!-- Cabeçalho Colapsável da Categoria -->
                    <div class="grupo-oco-header" data-target="<?= $groupId ?>" style="padding: 8px 12px; background: #e9ecef; border-bottom: 1px solid #dee2e6; cursor: pointer; display: flex; justify-content: space-between; align-items: center; user-select: none; transition: background 0.15s;">
                        <div style="display:flex; align-items:center; gap:6px;">
                            <i class="material-icons tiny grupo-icon-toggle" style="color:#495057; font-size: 1.1rem; transition: transform 0.2s;">expand_less</i>
                            <span class="badge-tipo" style="background-color: <?= $infoTipo['bg'] ?>; color: <?= $infoTipo['color'] ?>; font-size: 0.75rem; padding: 2px 8px; border-radius: 10px; font-weight: 600;">
                                <?= htmlspecialchars($infoTipo['nome']) ?>
                            </span>
                        </div>
                        <span class="badge grey lighten-1 black-text cnt-grupo-badge" style="border-radius: 10px; font-weight: bold; font-size:0.75rem; padding: 1px 7px; float:none; margin:0;">
                            <?= count($groupItems) ?>
                        </span>
                    </div>

                    <!-- Corpo com as Ocorrências da Categoria -->
                    <div class="grupo-oco-body" id="<?= $groupId ?>">
                        <?php foreach ($groupItems as $oco): ?>
                            <?php
                            $isSel = ($selId == $oco['id']);
                            $dadosJsonItem = !empty($oco['dados_json']) ? json_decode($oco['dados_json'], true) : [];
                            $isAuditoriaItem = !empty($oco['auditoria']);
                            $hasDupSidebar = !empty($mapaDuplicadasSidebar[$oco['id']]);
                            $delaysSidebar = $mapaDelaysPrecalculados[(int)$oco['id']] ?? vds_calcular_delays_ocorrencia($oco);
                            $searchAuditoria = $isAuditoriaItem ? ' auditoria pendente' : '';
                            $searchDup = $hasDupSidebar ? ' duplicada duplicidade' : '';
                            $searchContext = strtolower($oco['bloco'] . ' ' . $oco['unidade'] . ' ' . ($oco['protocolo_vds'] ?? '') . ' ' . ($oco['responsabilidade'] ?? '') . $searchAuditoria . $searchDup . ' ' . ($dadosJsonItem['mensagem'] ?? '') . ' ' . ($dadosJsonItem['titulo'] ?? ''));
                            ?>
                            <div class="item-oco <?= $isSel ? 'active' : '' ?>" id="item-oco-<?= $oco['id'] ?>" data-id="<?= $oco['id'] ?>" data-search="<?= htmlspecialchars($searchContext) ?>" onclick="selecionarOcorrencia(<?= $oco['id'] ?>, this, event)">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                    <span class="badge-tipo" style="background-color: <?= $infoTipo['bg'] ?>; color: <?= $infoTipo['color'] ?>;">
                                        <?= htmlspecialchars($infoTipo['nome']) ?>
                                    </span>
                                    <div style="display:flex; align-items:center; gap:4px;">
                                        <?php if ($hasDupSidebar): ?>
                                            <span class="badge-dup-sidebar" style="background:#fff3e0; color:#e65100; font-size:0.7rem; font-weight:700; padding:1px 5px; border-radius:3px; border:1px solid #ffe0b2;" title="<?= !empty($mapaDuplicadasSidebar[$oco['id']]['eh_duplicada']) ? 'Chamado marcado como duplicidade' : 'Chamado possui duplicidade vinculada' ?>">
                                                🔗 DUP
                                            </span>
                                        <?php endif; ?>
                                        <span class="badge-auditoria-sidebar" style="display:<?= $isAuditoriaItem ? 'inline-block' : 'none' ?>; background:#fff3cd; color:#856404; font-size:0.7rem; font-weight:700; padding:1px 5px; border-radius:3px; border:1px solid #ffeeba;" title="Chamado sob Auditoria / Pendência">
                                            🔍 AUDITORIA
                                        </span>
                                        <span style="font-size: 0.75rem; color: #888;">
                                            Prot: <?= htmlspecialchars($oco['protocolo_vds'] ?? $oco['id']) ?>
                                        </span>
                                    </div>
                                </div>

                                <div style="font-weight: 600; font-size: 0.95rem; color: #333;">
                                    Bloco <?= htmlspecialchars($oco['bloco']) ?> - Apt <?= htmlspecialchars($oco['unidade']) ?>
                                </div>

                                <div style="display:flex; justify-content:space-between; align-items:center; margin-top: 6px; font-size:0.8rem; color:#666;">
                                    <span style="display:inline-flex; align-items:center; gap:4px;">
                                        <span>Resp: <strong class="resp-text-label"><?= strtoupper($oco['responsabilidade'] ?? 'Pendente') ?></strong></span>
                                        <?php if (!empty($delaysSidebar['is_resolvido'])): ?>
                                            <span class="badge-delay-sidebar" style="font-size:0.7rem; color:#2e7d32; background:#e8f5e9; padding:1px 5px; border-radius:4px; font-weight:600;" title="Tempo total: <?= htmlspecialchars($delaysSidebar['texto_resolucao']) ?>">
                                                🏁 <?= $delaysSidebar['dias_resolucao'] ?>d
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-delay-sidebar" style="font-size:0.7rem; color:<?= $delaysSidebar['cor_interacao'] ?>; background:<?= $delaysSidebar['bg_interacao'] ?>; padding:1px 5px; border-radius:4px; font-weight:600;" title="<?= htmlspecialchars($delaysSidebar['texto_abertura']) ?> • <?= htmlspecialchars($delaysSidebar['texto_interacao']) ?>">
                                                ⏱️ <?= $delaysSidebar['dias_abertura'] ?>d • 💬 <?= $delaysSidebar['dias_ultima_interacao'] ?>d
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="status-resolvido-label" style="color: <?= $oco['resolvido'] ? '#28a745' : '#dc3545' ?>;">
                                        <?= $oco['resolvido'] ? '✓ Resolvido' : '• Aberto' ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Main Chat & Details -->
    <div class="col s12 m8 l9 chat-container" style="padding:0;">
        <!-- Skeleton Placeholder (Exibido Instantaneamente ao Clicar em Qualquer Ocorrência ou Filtro) -->
        <div id="vds-skeleton-chat-container">
            <!-- Header do Chat Skeleton -->
            <div class="chat-header" style="background:#ffffff; padding:12px 20px; border-bottom:1px solid #e0e0e0; display:flex; justify-content:space-between; align-items:center;">
                <div style="display:flex; align-items:center; gap:12px; width:55%;">
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="width:40px; height:40px; border-radius:50%;"></div>
                    <div style="flex:1;">
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:16px; width:45%; margin-bottom:6px;"></div>
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:12px; width:75%;"></div>
                    </div>
                </div>
                <div style="display:flex; gap:8px;">
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:30px; width:90px; border-radius:4px;"></div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:30px; width:130px; border-radius:4px;"></div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:30px; width:130px; border-radius:4px;"></div>
                </div>
            </div>

            <!-- Body do Chat Skeleton (Balões de Conversa Shimmer Estilo WhatsApp) -->
            <div class="chat-body" style="padding:20px; display:flex; flex-direction:column; gap:18px; background:#efeae2; flex:1; overflow-y:auto;">
                <!-- Balão 1: Morador (Esquerda - Branco) -->
                <div class="msg-bubble msg-left" style="width:68%; background:#ffffff; box-shadow:0 1px 2px rgba(0,0,0,0.08); padding:14px 16px;">
                    <div style="display:flex; justify-content:space-between; margin-bottom:10px;">
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:14px; width:30%;"></div>
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:12px; width:20%;"></div>
                    </div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:92%; margin-bottom:6px;"></div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:80%; margin-bottom:6px;"></div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:60%;"></div>
                </div>

                <!-- Balão 2: Resposta do Conselho (Direita - Verde) -->
                <div class="msg-bubble msg-right" style="width:62%; background:#dcf8c6; margin-left:auto; box-shadow:0 1px 2px rgba(0,0,0,0.08); padding:14px 16px;">
                    <div style="display:flex; justify-content:space-between; margin-bottom:10px;">
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:14px; width:35%;"></div>
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:12px; width:22%;"></div>
                    </div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:88%; margin-bottom:6px;"></div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:70%;"></div>
                </div>

                <!-- Balão 3: Nota Interna (Direita - Amarelo) -->
                <div class="msg-bubble msg-internal" style="width:58%; background:#fff3cd; border:1px solid #ffeba0; margin-left:auto; box-shadow:0 1px 2px rgba(0,0,0,0.08); padding:14px 16px;">
                    <div style="display:flex; justify-content:space-between; margin-bottom:10px;">
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:14px; width:45%;"></div>
                        <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:12px; width:20%;"></div>
                    </div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:85%; margin-bottom:6px;"></div>
                    <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:13px; width:50%;"></div>
                </div>
            </div>

            <!-- Footer Input Skeleton -->
            <div class="chat-footer" style="background:#ffffff; padding:15px; border-top:1px solid #e0e0e0; display:flex; gap:10px; align-items:center;">
                <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:42px; flex:1; border-radius:6px;"></div>
                <div class="vds-skeleton-box vds-skeleton-shimmer" style="height:42px; width:110px; border-radius:6px;"></div>
            </div>
        </div>

        <div id="chat-real-content" style="height:100%; display:flex; flex-direction:column;">
            <?= vds_render_chat_detalhe_conteudo($detalheSel, $visao, $usuarioIdConselho, $hasUltraLogin, $mapaCoresTipo) ?>
        </div>
    </div>
</div>

<!-- Console de Diagnóstico & Debug VDS (Visível com debug=1 ou se não carregou ocorrência/eventos) -->
<?php if (!empty($_GET['debug']) ): ?>
    <div style="background:#1e1e1e; color:#00ff66; padding:15px; border-radius:6px; font-family:monospace; font-size:0.8rem; margin:15px; overflow-x:auto;">
        <strong style="color:#fff; font-size:0.9rem;"><i class="material-icons tiny">bug_report</i> Console de Diagnóstico & Debug VDS (Visão: <?= strtoupper($visao) ?>)</strong>
        <hr style="border-color:#444; margin:8px 0;">
        
        <?php 
        $dbg = !empty($debugPratico) ? $debugPratico : ($detalheSel['debug'] ?? []);
        $tokenFoundPratico = !empty($debugPratico['token_found']) || ($dbg['token_found'] ?? false) || $hasUltraLogin;
        ?>
        <div><strong>ConselheiroID em Sessão:</strong> <?= htmlspecialchars($usuarioIdConselho) ?></div>
        <div><strong>Input Pesquisado:</strong> <?= htmlspecialchars($protoFiltro ?: ($selId ?: 'Nenhum')) ?></div>
        <div><strong>Token Encontrado (Conselheiro <?= htmlspecialchars($usuarioIdConselho) ?>):</strong> <?= $tokenFoundPratico ? 'SIM (Ativo)' : '<span style="color:#ff4444;">NÃO (Ausente no vds_tokens para ConselheiroID ' . htmlspecialchars($usuarioIdConselho) . ')</span>' ?></div>
        <div><strong>Registro Local Encontrado:</strong> <?= ($dbg['local_found'] ?? false) ? 'SIM (ID: ' . ($dbg['local_record']['id'] ?? '') . ', UUID: ' . ($dbg['local_record']['uuid_remoto'] ?? 'Vazio') . ', Prot: ' . ($dbg['local_record']['protocolo_vds'] ?? 'Vazio') . ')' : 'NÃO (Registro Inexistente)' ?></div>
        
        <?php if (!empty($debugPratico['url'])): ?>
            <div style="margin-top:8px;">
                <strong>Consulta Não Lidos VDS (/ocorrencia?Lida=0):</strong> Executada<br>
                URL: <code><?= htmlspecialchars($debugPratico['url']) ?></code> | HTTP Code: <strong><?= htmlspecialchars($debugPratico['http_code'] ?? 'N/A') ?></strong>
                <?php if (!empty($debugPratico['curl_error'])): ?>
                    | <span style="color:#ff4444;"><strong>Erro cURL:</strong> <?= htmlspecialchars($debugPratico['curl_error']) ?></span>
                <?php endif; ?>
                <br>
                Response Preview: <pre style="background:#2d2d2d; color:#ce9178; padding:5px; margin:4px 0; max-height:140px; overflow-y:auto; font-size:0.75rem;"><?= htmlspecialchars(substr($debugPratico['response_preview'] ?? 'Sem Resposta', 0, 1000)) ?></pre>
            </div>
        <?php endif; ?>

        <div style="margin-top:8px;">
            <strong>Busca por Protocolo na VDS:</strong> <?= ($dbg['search_api_called'] ?? false) ? 'SIM' : 'NÃO Executada' ?><br>
            <?php if (!empty($dbg['search_url'])): ?>
                URL: <code><?= htmlspecialchars($dbg['search_url']) ?></code> | HTTP Code: <strong><?= htmlspecialchars($dbg['search_http_code'] ?? 'N/A') ?></strong> | Registros Retornados: <?= htmlspecialchars($dbg['search_regs_count'] ?? 0) ?><br>
                Response Preview: <pre style="background:#2d2d2d; color:#ce9178; padding:5px; margin:4px 0; max-height:140px; overflow-y:auto; font-size:0.75rem;"><?= htmlspecialchars(substr($dbg['search_raw_response'] ?? 'Sem Resposta', 0, 1000)) ?></pre>
            <?php endif; ?>
        </div>

        <div style="margin-top:8px;">
            <strong>Consulta de Detalhes da Ocorrência (/ocorrencia/{uuid}):</strong> <?= ($dbg['detail_api_called'] ?? false) ? 'SIM' : 'NÃO Executada' ?><br>
            <?php if (!empty($dbg['detail_url'])): ?>
                URL: <code><?= htmlspecialchars($dbg['detail_url']) ?></code> | HTTP Code: <strong><?= htmlspecialchars($dbg['detail_http_code'] ?? 'N/A') ?></strong><br>
                Response Preview: <pre style="background:#2d2d2d; color:#ce9178; padding:5px; margin:4px 0; max-height:140px; overflow-y:auto; font-size:0.75rem;"><?= htmlspecialchars(substr($dbg['detail_raw_response'] ?? 'Sem Resposta', 0, 1000)) ?></pre>
            <?php endif; ?>
        </div>

        <!-- Estatísticas da tabela vds_tokens -->
        <?php $tokenStats = vds_get_tokens_debug_stats(); ?>
        <div style="margin-top:10px; background:#111; padding:10px; border-radius:4px; border:1px solid #333;">
            <strong style="color:#e0e0e0;">Estatísticas da tabela `vds_tokens`:</strong> 
            Tabela existe: <strong><?= $tokenStats['table_exists'] ? 'SIM' : 'NÃO' ?></strong> | 
            Total Registros: <strong><?= $tokenStats['total_rows'] ?></strong>
            <?php if (!empty($tokenStats['db_error'])): ?>
                | <span style="color:#ff4444;">Erro MySQL: <?= htmlspecialchars($tokenStats['db_error']) ?></span>
            <?php endif; ?>
            <?php if (!empty($tokenStats['rows'])): ?>
                <table style="width:100%; margin-top:6px; color:#ccc; font-size:0.75rem; border-collapse:collapse;" border="1" cellpadding="3">
                    <tr style="background:#222; color:#fff;">
                        <th>ID</th><th>Tipo</th><th>ConselheiroID</th><th>Username</th><th>Token Length</th><th>Status</th><th>Updated At</th>
                    </tr>
                    <?php foreach ($tokenStats['rows'] as $tr): ?>
                        <tr>
                            <td><?= $tr['id'] ?></td>
                            <td><?= htmlspecialchars($tr['tipo']) ?></td>
                            <td><?= htmlspecialchars($tr['usuario_id_conselho'] ?? 'NULL') ?></td>
                            <td><?= htmlspecialchars($tr['vds_username'] ?? 'N/A') ?></td>
                            <td><?= $tr['token_len'] ?> chars</td>
                            <td><?= htmlspecialchars($tr['status']) ?></td>
                            <td><?= htmlspecialchars($tr['updated_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </div>

        <?php if (!empty($dbg['error_log'])): ?>
            <div style="margin-top:8px; color:#ff4444;">
                <strong>Logs de Alertas/Erros:</strong>
                <ul>
                    <?php foreach ($dbg['error_log'] as $err): ?>
                        <li>• <?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script>
// Gerenciamento de Persistência de Grupos Colapsados (LocalStorage)
const STORAGE_KEY_GRUPOS = 'vds_grupos_colapsados';

function getGruposColapsados() {
    try {
        return JSON.parse(localStorage.getItem(STORAGE_KEY_GRUPOS)) || {};
    } catch(e) {
        return {};
    }
}

function setGrupoColapsado(groupId, isCollapsed) {
    try {
        const state = getGruposColapsados();
        state[groupId] = isCollapsed;
        localStorage.setItem(STORAGE_KEY_GRUPOS, JSON.stringify(state));
    } catch(e) {}
}

function aplicarEstadoGruposSalvo() {
    const state = getGruposColapsados();
    for (let groupId in state) {
        if (state.hasOwnProperty(groupId)) {
            const isCollapsed = !!state[groupId];
            const $body = $('#' + groupId);
            const $icon = $('.grupo-oco-header[data-target="' + groupId + '"]').find('.grupo-icon-toggle');
            if (isCollapsed) {
                $body.hide();
                $icon.text('expand_more');
            } else {
                $body.show();
                $icon.text('expand_less');
            }
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // 1. Restaurar o estado dos grupos colapsados pelo conselheiro
    aplicarEstadoGruposSalvo();

    // 2. Finalizar barra de progresso e overlay inicial
    let $loader = $('#vds-top-loader');
    if ($loader.length) {
        $loader.css('width', '100%');
        setTimeout(function() {
            $loader.css('opacity', 0);
            setTimeout(() => $loader.css('width', '0%'), 400);
        }, 200);
    }
    $('#vds-content-skeleton-overlay, #vds-full-page-skeleton-overlay').fadeOut(250);

    // Controller de Skeleton Screen & Progress Bar (Vercel Style)
    window.triggerVdsSkeleton = function(onlyChat = true) {
        let $loader = $('#vds-top-loader');
        if (!$loader.length) {
            $('body').append('<div id="vds-top-loader"></div>');
            $loader = $('#vds-top-loader');
        }
        $loader.css({ width: '25%', opacity: 1 });
        setTimeout(() => $loader.css('width', '65%'), 120);
        setTimeout(() => $loader.css('width', '88%'), 300);

        if (onlyChat) {
            // Apenas o painel da direita pisca/shimmer de forma limpa e discreta
            $('#chat-real-content').hide();
            $('#vds-skeleton-chat-container').addClass('active').show();
        } else {
            $('#chat-real-content').hide();
            $('#vds-skeleton-chat-container').addClass('active').show();
            $('.sidebar-feed').css('opacity', '0.65');
        }
    };

    // Toggle individual de cabeçalho de categoria/grupo com persistência
    $(document).on('click', '.grupo-oco-header', function() {
        const targetId = $(this).data('target');
        const $body = $('#' + targetId);
        const $icon = $(this).find('.grupo-icon-toggle');
        
        $body.slideToggle(150, function() {
            const isVisible = $body.is(':visible');
            $icon.text(isVisible ? 'expand_less' : 'expand_more');
            setGrupoColapsado(targetId, !isVisible);
        });
    });

    // Master Toggle: Recolher / Expandir Todos os Grupos com persistência
    let todosExpandidos = true;
    $('#btn-toggle-todos-grupos').on('click', function(e) {
        e.preventDefault();
        todosExpandidos = !todosExpandidos;
        const state = getGruposColapsados();
        if (todosExpandidos) {
            $('.grupo-oco-body').slideDown(150);
            $('.grupo-icon-toggle').text('expand_less');
            $('#lbl-toggle-grupos').text('Recolher Todos');
            $('.grupo-oco-body').each(function() {
                state[$(this).attr('id')] = false;
            });
        } else {
            $('.grupo-oco-body').slideUp(150);
            $('.grupo-icon-toggle').text('expand_more');
            $('#lbl-toggle-grupos').text('Expandir Todos');
            $('.grupo-oco-body').each(function() {
                state[$(this).attr('id')] = true;
            });
        }
        localStorage.setItem(STORAGE_KEY_GRUPOS, JSON.stringify(state));
    });

    // Busca Rápida Dinâmica no Cliente (Navegador) — usa classe explícita (.oco-oculto-filtro) para não conflitar com grupos colapsados
    $('#input-busca-rapida-oco').on('keyup input', function() {
        const term = $(this).val().toLowerCase().trim();

        $('.grupo-oco-wrapper').each(function() {
            let ativosNoGrupo = 0;
            $(this).find('.item-oco').each(function() {
                if ($(this).hasClass('oco-removido-lido')) {
                    return;
                }
                const itemData = $(this).data('search') || $(this).text().toLowerCase();
                if (!term || itemData.indexOf(term) !== -1) {
                    $(this).removeClass('oco-oculto-filtro').show();
                    ativosNoGrupo++;
                } else {
                    $(this).addClass('oco-oculto-filtro').hide();
                }
            });

            if (ativosNoGrupo > 0) {
                $(this).show();
                if (term) {
                    $(this).find('.grupo-oco-body').show();
                    $(this).find('.grupo-icon-toggle').text('expand_less');
                }
            } else {
                $(this).hide();
            }
        });

        if (!term) {
            aplicarEstadoGruposSalvo();
        }
        atualizarContadoresSidebar();
    });

    // Carregamento Progressivo via AJAX da API VDS (Páginas 2, 3, etc.) + Polling Automático (60s)
    const mapaCoresTipoJS = <?= json_encode($mapaCoresTipo, JSON_UNESCAPED_UNICODE) ?>;
    const visaoJS = <?= json_encode($visao) ?>;
    const hasUltraLoginJS = <?= $hasUltraLogin ? 'true' : 'false' ?>;
    let selectedOcorrenciaId = <?= json_encode(!empty($selId) ? (int)$selId : null) ?>;
    let vdsCurrentPage = 1;
    let vdsPageRetries = 0;
    let vdsHasMore = <?= !empty($hasMorePratico) ? 'true' : 'false' ?>;
    let vdsIsLoadingPage = false;
    let vdsIsPolling = false;
    let vdsLastSyncTs = Date.now();
    const isVisaoPratico = <?= ($visao === 'pratico') ? 'true' : 'false' ?>;

    function buildDelayBadgeHtml(delays) {
        if (!delays) {
            return `<span class="badge-delay-sidebar" style="display:none;"></span>`;
        }
        if (delays.is_resolvido) {
            return `<span class="badge-delay-sidebar" style="font-size:0.7rem; color:#2e7d32; background:#e8f5e9; padding:1px 5px; border-radius:4px; font-weight:600;" title="Tempo total: ${delays.texto_resolucao || ''}">🏁 ${delays.dias_resolucao}d</span>`;
        }
        return `<span class="badge-delay-sidebar" style="font-size:0.7rem; color:${delays.cor_interacao}; background:${delays.bg_interacao}; padding:1px 5px; border-radius:4px; font-weight:600;" title="${delays.texto_abertura} • ${delays.texto_interacao}">⏱️ ${delays.dias_abertura}d • 💬 ${delays.dias_ultima_interacao}d</span>`;
    }

    // Atualiza contadores sem usar :visible (pois grupos colapsados ou sidebar mobile oculta zerariam :visible!)
    window.atualizarContadoresSidebar = function() {
        let totalAtivos = 0;
        let gruposComItens = 0;

        $('.grupo-oco-wrapper').each(function() {
            const qtdGrupo = $(this).find('.item-oco:not(.oco-removido-lido):not(.oco-oculto-filtro)').length;
            $(this).find('.cnt-grupo-badge').text(qtdGrupo);
            if (qtdGrupo > 0) {
                $(this).show();
                gruposComItens++;
            } else {
                $(this).hide();
            }
            totalAtivos += qtdGrupo;
        });

        $('#cnt-visivel-ocorrencias').text(totalAtivos);
        $('#dbg-pratico-loaded').text($('.sidebar-feed .item-oco:not(.oco-removido-lido)').length);

        if (gruposComItens > 1) {
            $('#btn-toggle-todos-grupos').css('display', 'inline-flex');
        } else {
            $('#btn-toggle-todos-grupos').hide();
        }
    };

    function atualizarStatusBadgeSync(emAndamento, textoCustom) {
        const $icon = $('#icon-live-sync-pratico');
        const $lbl = $('#lbl-live-sync-pratico');
        if (!$icon.length) return;

        if (emAndamento) {
            $icon.addClass('spin-icon');
            $lbl.text(textoCustom || 'Sincronizando...');
        } else {
            $icon.removeClass('spin-icon');
            $lbl.text(textoCustom || 'Auto 1m');
            const horaStr = new Date().toLocaleTimeString('pt-BR');
            $('#badge-live-sync-pratico').attr('title', 'Sincronização automática em background a cada 1 min (Última checagem: ' + horaStr + ')');
        }
    }

    function injetarNovosItensDOM(items, options) {
        if (!items || !items.length) return 0;
        const opts = options || {};
        const prepend = !!opts.prepend;
        const savedCollapsed = getGruposColapsados();
        let novosCount = 0;

        // Se for prepend (polling de novos onde items vem do mais recente pro mais antigo),
        // iterar de trás pra frente mantém o item #0 no topo absoluto do grupo.
        const listaIteracao = prepend ? items.slice().reverse() : items;

        listaIteracao.forEach(function(oco) {
            const $existente = $('#item-oco-' + oco.id);
            if ($existente.length > 0) {
                // Só reexibe e contabiliza como novo se havia sido marcado como lido (.oco-removido-lido) e voltou na fila Lida=0 da VDS
                if (prepend && $existente.hasClass('oco-removido-lido')) {
                    $existente.removeClass('oco-removido-lido').show();
                    if (oco.delays) {
                        $existente.find('.badge-delay-sidebar').replaceWith(buildDelayBadgeHtml(oco.delays));
                    }
                    const $grpBody = $existente.closest('.grupo-oco-body');
                    if ($grpBody.length) {
                        $grpBody.prepend($existente);
                    }
                    novosCount++;
                } else if (oco.delays) {
                    $existente.find('.badge-delay-sidebar').replaceWith(buildDelayBadgeHtml(oco.delays));
                }
                return;
            }

            $('#sidebar-empty-placeholder').remove();

            const tId = parseInt(oco.oco_tipo || 115);
            const infoTipo = mapaCoresTipoJS[tId] || { nome: 'Outros / Diversos', bg: '#6c757d', color: '#ffffff' };
            const groupId = "grupo-tipo-" + tId;
            const isCollapsed = !!savedCollapsed[groupId];

            let $groupWrapper = $('.grupo-oco-wrapper[data-tipo-id="' + tId + '"]');
            if ($groupWrapper.length === 0) {
                const groupHtml = `
                    <div class="grupo-oco-wrapper" data-tipo-id="${tId}" style="margin-bottom: 2px;">
                        <div class="grupo-oco-header" data-target="${groupId}" style="padding: 8px 12px; background: #e9ecef; border-bottom: 1px solid #dee2e6; cursor: pointer; display: flex; justify-content: space-between; align-items: center; user-select: none;">
                            <div style="display:flex; align-items:center; gap:6px;">
                                <i class="material-icons tiny grupo-icon-toggle" style="color:#495057; font-size: 1.1rem;">${isCollapsed ? 'expand_more' : 'expand_less'}</i>
                                <span class="badge-tipo" style="background-color: ${infoTipo.bg}; color: ${infoTipo.color}; font-size: 0.75rem; padding: 2px 8px; border-radius: 10px; font-weight: 600;">
                                    ${infoTipo.nome}
                                </span>
                            </div>
                            <span class="badge grey lighten-1 black-text cnt-grupo-badge" style="border-radius: 10px; font-weight: bold; font-size:0.75rem; padding: 1px 7px; float:none; margin:0;">
                                0
                            </span>
                        </div>
                        <div class="grupo-oco-body" id="${groupId}" style="${isCollapsed ? 'display:none;' : ''}"></div>
                    </div>
                `;
                $('.sidebar-feed').append(groupHtml);
                $groupWrapper = $('.grupo-oco-wrapper[data-tipo-id="' + tId + '"]');
            }

            const respText = oco.responsabilidade ? oco.responsabilidade.toUpperCase() : 'PENDENTE';
            const resolvidoText = oco.resolvido ? '✓ Resolvido' : '• Aberto';
            const resolvidoColor = oco.resolvido ? '#28a745' : '#dc3545';
            const protText = oco.protocolo_vds || oco.id;
            const isAuditoria = parseInt(oco.auditoria || 0) === 1;
            const hasDup = !!oco.has_dup;
            const dupTitle = oco.eh_duplicada ? 'Chamado marcado como duplicidade' : 'Chamado possui duplicidade vinculada';
            const searchAuditoria = isAuditoria ? ' auditoria pendente' : '';
            const searchDup = hasDup ? ' duplicada duplicidade' : '';
            const searchStr = `${oco.bloco} ${oco.unidade} ${protText} ${oco.responsabilidade || ''}${searchAuditoria}${searchDup}`.toLowerCase();
            const isItemSel = (selectedOcorrenciaId && parseInt(selectedOcorrenciaId) === parseInt(oco.id));
            const delayBadgeHtml = buildDelayBadgeHtml(oco.delays);
            const dupBadgeHtml = hasDup
                ? `<span class="badge-dup-sidebar" style="background:#fff3e0; color:#e65100; font-size:0.7rem; font-weight:700; padding:1px 5px; border-radius:3px; border:1px solid #ffe0b2;" title="${dupTitle}">🔗 DUP</span>`
                : '';

            const itemHtml = `
                <div class="item-oco ${isItemSel ? 'active' : ''}" id="item-oco-${oco.id}" data-id="${oco.id}" data-search="${searchStr}" onclick="selecionarOcorrencia(${oco.id}, this, event)">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                        <span class="badge-tipo" style="background-color: ${infoTipo.bg}; color: ${infoTipo.color};">
                            ${infoTipo.nome}
                        </span>
                        <div style="display:flex; align-items:center; gap:4px;">
                            ${dupBadgeHtml}
                            <span class="badge-auditoria-sidebar" style="display:${isAuditoria ? 'inline-block' : 'none'}; background:#fff3cd; color:#856404; font-size:0.7rem; font-weight:700; padding:1px 5px; border-radius:3px; border:1px solid #ffeeba;" title="Chamado sob Auditoria / Pendência">
                                🔍 AUDITORIA
                            </span>
                            <span style="font-size: 0.75rem; color: #888;">
                                Prot: ${protText}
                            </span>
                        </div>
                    </div>

                    <div style="font-weight: 600; font-size: 0.95rem; color: #333;">
                        Bloco ${oco.bloco} - Apt ${oco.unidade}
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top: 6px; font-size:0.8rem; color:#666;">
                        <span style="display:inline-flex; align-items:center; gap:4px;">
                            <span>Resp: <strong class="resp-text-label">${respText}</strong></span>
                            ${delayBadgeHtml}
                        </span>
                        <span class="status-resolvido-label" style="color: ${resolvidoColor};">
                            ${resolvidoText}
                        </span>
                    </div>
                </div>
            `;

            if (prepend) {
                $groupWrapper.find('.grupo-oco-body').prepend(itemHtml);
            } else {
                $groupWrapper.find('.grupo-oco-body').append(itemHtml);
            }
            novosCount++;
        });

        atualizarContadoresSidebar();
        return novosCount;
    }

    function carregarProximaPaginaPratico() {
        if (!isVisaoPratico || !hasUltraLoginJS || !vdsHasMore || vdsIsLoadingPage) return;
        vdsIsLoadingPage = true;
        const nextPage = vdsCurrentPage + 1;
        atualizarStatusBadgeSync(true, 'Pág ' + nextPage + '...');

        $.ajax({
            url: 'vds_sync_async.php',
            type: 'GET',
            cache: false,
            data: { mode: 'page', page: nextPage, limit: 20, _t: Date.now() },
            dataType: 'json',
            timeout: 22000,
            success: function(data) {
                if (data && data.success) {
                    vdsPageRetries = 0;
                    vdsLastSyncTs = Date.now();
                    if (data.totalRegs !== undefined) {
                        $('#dbg-pratico-total-regs').text(data.totalRegs);
                    }
                    $('#dbg-pratico-last-sync').text(new Date().toLocaleTimeString('pt-BR'));

                    if (data.items && data.items.length > 0) {
                        vdsCurrentPage = data.page || nextPage;
                        vdsHasMore = !!data.hasMore;
                        injetarNovosItensDOM(data.items, { prepend: false });
                    } else {
                        vdsHasMore = false;
                    }
                } else {
                    vdsPageRetries++;
                    if (vdsPageRetries >= 3) {
                        console.warn('[VDS Progressive Sync] Limite de retentativas atingido na página ' + nextPage);
                        vdsHasMore = false;
                    }
                }
            },
            error: function(xhr, status, err) {
                vdsPageRetries++;
                console.warn('[VDS Progressive Sync] Erro ao buscar página ' + nextPage + ' (tentativa ' + vdsPageRetries + ')', status);
                if (vdsPageRetries >= 3) {
                    vdsHasMore = false;
                }
            },
            complete: function() {
                vdsIsLoadingPage = false;
                if (vdsHasMore) {
                    const delayNext = (vdsPageRetries > 0) ? 5000 : 1200;
                    setTimeout(carregarProximaPaginaPratico, delayNext);
                } else {
                    atualizarStatusBadgeSync(false, 'Auto 1m');
                }
            }
        });
    }

    // Verificação periódica automática a cada 60 segundos na Visão Prática com a tela aberta
    let vdsPollTimer = null;
    function agendarProximoPoll60s(ms) {
        if (vdsPollTimer) clearTimeout(vdsPollTimer);
        vdsPollTimer = setTimeout(verificarNovosPratico60s, ms || 60000);
    }

    function verificarNovosPratico60s() {
        if (!isVisaoPratico || !hasUltraLoginJS) return;
        if (vdsIsLoadingPage || vdsIsPolling) {
            agendarProximoPoll60s(15000);
            return;
        }

        vdsIsPolling = true;
        atualizarStatusBadgeSync(true, 'Verificando...');

        $.ajax({
            url: 'vds_sync_async.php',
            type: 'GET',
            cache: false,
            data: { mode: 'poll', page: 1, limit: 20, _t: Date.now() },
            dataType: 'json',
            timeout: 22000,
            success: function(data) {
                if (data && data.success) {
                    vdsLastSyncTs = Date.now();
                    if (data.debug && data.debug.http_code) {
                        $('#dbg-pratico-http').text(data.debug.http_code);
                    }
                    if (data.totalRegs !== undefined) {
                        $('#dbg-pratico-total-regs').text(data.totalRegs);
                    }
                    $('#dbg-pratico-last-sync').text(new Date().toLocaleTimeString('pt-BR'));

                    if (data.items && data.items.length > 0) {
                        const inseridos = injetarNovosItensDOM(data.items, { prepend: true });
                        if (inseridos > 0 && typeof M !== 'undefined' && M.toast) {
                            M.toast({
                                html: `<i class="material-icons left tiny">notifications_active</i> ${inseridos} novo(s) chamado(s) não lido(s) na VDS!`,
                                displayLength: 8000,
                                classes: 'blue darken-2 white-text font-weight-bold rounded'
                            });
                        }
                    }

                    // Se não há mais de 1 página (<= 20 não lidos no total), remover da lista itens lidos externamente na VDS
                    if (!data.hasMore && Array.isArray(data.items)) {
                        const idsRemotosNaoLidos = new Set(data.items.map(it => parseInt(it.id)));
                        let removeuExterno = false;
                        $('.sidebar-feed .item-oco:not(.oco-removido-lido)').each(function() {
                            const itemId = parseInt($(this).attr('data-id'));
                            if (itemId && !idsRemotosNaoLidos.has(itemId) && itemId !== parseInt(selectedOcorrenciaId || 0)) {
                                $(this).addClass('oco-removido-lido').fadeOut(250);
                                removeuExterno = true;
                            }
                        });
                        if (removeuExterno) {
                            setTimeout(atualizarContadoresSidebar, 280);
                        }
                    }
                }
            },
            error: function(xhr, status) {
                console.warn('[VDS Auto-Poll 60s] Falha temporária ao verificar novos não lidos:', status);
            },
            complete: function() {
                vdsIsPolling = false;
                atualizarStatusBadgeSync(false, 'Auto 1m');
                agendarProximoPoll60s(60000);
            }
        });
    }

    if (isVisaoPratico && hasUltraLoginJS) {
        if (vdsHasMore) {
            atualizarStatusBadgeSync(true, 'Carregando...');
            setTimeout(carregarProximaPaginaPratico, 1200);
        } else {
            atualizarStatusBadgeSync(false, 'Auto 1m');
        }
        // Inicia o ciclo recorrente de 1 minuto (60.000ms) com a tela aberta
        agendarProximoPoll60s(60000);

        // Se a aba ficou em segundo plano por mais de 60s, dispara verificação imediata ao voltar à aba
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden && (Date.now() - vdsLastSyncTs) >= 60000) {
                verificarNovosPratico60s();
            }
        });
    }

    // Inicializar Modais
    if ($.fn.modal) {
        $('#modal-visualizar-email-gmail').modal();
        $('#modal-encaminhar-vds').modal();
        $('#modal-selecionar-resposta-rapida').modal();
        $('#modal-gerenciar-respostas-rapidas').modal();
        $('#modal-linkar-duplicidade').modal();
    }

    // Disparar busca de e-mail no Gmail se já houver ocorrência carregada inicialmente
    verificarEIniciarBuscaGmail();
});

// Função Central de Seleção Discreta por AJAX (Sem Recarregar a Sidebar e Sem Piscar a Tela)
window.selecionarOcorrencia = function(ocorrenciaId, elem, ev, pushState = true) {
    if (ev) {
        ev.preventDefault();
        ev.stopPropagation();
    }

    selectedOcorrenciaId = ocorrenciaId;

    // 1. Atualizar visualmente o item ativo na lista sem recriar nenhum nó do DOM
    $('.item-oco').removeClass('active');
    $('#item-oco-' + ocorrenciaId).addClass('active');

    // 2. Em visualização mobile, alternar da lista para o chat via classe de estado
    $('.vds-main-row').removeClass('show-list').addClass('show-chat');
    window.scrollTo({ top: 0, behavior: 'instant' });

    // 3. Exibir skeleton shimmer de carregamento apenas no chat da direita
    triggerVdsSkeleton(true);

    const visaoJS = <?= json_encode($visao) ?>;

    // 4. Carregar detalhes do chat via AJAX
    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'GET',
        data: {
            is_ajax: 1,
            action: 'carregar_detalhe',
            id: ocorrenciaId,
            visao: visaoJS
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.success && res.html) {
                $('#chat-real-content').html(res.html).show();
                $('#vds-skeleton-chat-container').removeClass('active').hide();

                // Inicializar visualizadores de imagens estilo feed
                if (typeof initMaterialboxed === 'function') {
                    initMaterialboxed('#chat-real-content .materialboxed');
                }

                // Sincronizar instantaneamente o badge de delay na sidebar com os dados reais calculados
                if (res.delays) {
                    let $cardDelay = $(`#item-oco-${ocorrenciaId} .badge-delay-sidebar`);
                    if ($cardDelay.length) {
                        if (res.delays.is_resolvido) {
                            $cardDelay.attr('style', 'font-size:0.7rem; color:#2e7d32; background:#e8f5e9; padding:1px 5px; border-radius:4px; font-weight:600;');
                            $cardDelay.attr('title', 'Tempo total: ' + (res.delays.texto_resolucao || ''));
                            $cardDelay.html('🏁 ' + res.delays.dias_resolucao + 'd');
                        } else {
                            $cardDelay.attr('style', `font-size:0.7rem; color:${res.delays.cor_interacao}; background:${res.delays.bg_interacao}; padding:1px 5px; border-radius:4px; font-weight:600;`);
                            $cardDelay.attr('title', `${res.delays.texto_abertura} • ${res.delays.texto_interacao}`);
                            $cardDelay.html(`⏱️ ${res.delays.dias_abertura}d • 💬 ${res.delays.dias_ultima_interacao}d`);
                        }
                    }
                }

                // Iniciar verificação assíncrona de e-mail no Gmail
                verificarEIniciarBuscaGmail();

                // Finalizar barra de progresso no topo
                let $loader = $('#vds-top-loader');
                if ($loader.length) {
                    $loader.css('width', '100%');
                    setTimeout(function() {
                        $loader.css('opacity', 0);
                        setTimeout(() => $loader.css('width', '0%'), 400);
                    }, 150);
                }

                // Atualizar histórico da URL no navegador de forma limpa (SPA)
                if (pushState && window.history && window.history.pushState) {
                    const urlAtual = new URL(window.location.href);
                    urlAtual.searchParams.set('id', ocorrenciaId);
                    window.history.pushState({ id: ocorrenciaId, visao: visaoJS }, '', urlAtual.toString());
                }
            } else {
                $('#vds-skeleton-chat-container').removeClass('active').hide();
                $('#chat-real-content').html('<div style="padding:40px; text-align:center; color:#d32f2f;">Não foi possível carregar os dados desta ocorrência.</div>').show();
            }
        },
        error: function(xhr, status, err) {
            console.error('[VDS Chat AJAX] Erro ao carregar ocorrência ' + ocorrenciaId, err);
            $('#vds-skeleton-chat-container').removeClass('active').hide();
            $('#chat-real-content').html('<div style="padding:40px; text-align:center; color:#d32f2f;">Erro de conexão ao carregar chamado.</div>').show();
        }
    });
};

// Voltar para a lista no mobile (com remoção do id da URL e sincronização de histórico)
window.voltarParaListaMobile = function() {
    $('.vds-main-row').removeClass('show-chat').addClass('show-list');
    window.scrollTo({ top: 0, behavior: 'instant' });

    const visaoJS = <?= json_encode($visao) ?>;
    if (window.history && window.history.pushState) {
        const urlAtual = new URL(window.location.href);
        urlAtual.searchParams.delete('id');
        window.history.pushState({ id: null, visao: visaoJS }, '', urlAtual.toString());
    }
};

// Sincronizar botões Voltar / Avançar do navegador (Mobile Back / Popstate)
window.addEventListener('popstate', function(e) {
    const urlParams = new URLSearchParams(window.location.search);
    const idParam = urlParams.get('id');
    if (idParam) {
        selecionarOcorrencia(idParam, null, null, false);
    } else {
        $('.vds-main-row').removeClass('show-chat').addClass('show-list');
        window.scrollTo({ top: 0, behavior: 'instant' });
    }
});

// Trata visualização do arquivo de anexo selecionado via botão
window.tratarAnexoNotaArquivo = function(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const isPdf = (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'));
        const reader = new FileReader();
        reader.onload = function(e) {
            $('#input-anexo-base64').val(''); // Limpa o base64 se veio via upload de arquivo
            if (isPdf) {
                $('#preview-anexo-nota-img').hide().attr('src', '');
                $('#preview-anexo-nota-pdf-icon').css('display', 'flex');
                $('#preview-anexo-nota-info').text('Documento PDF: ' + file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)');
            } else {
                $('#preview-anexo-nota-pdf-icon').hide();
                $('#preview-anexo-nota-img').show().attr('src', e.target.result);
                $('#preview-anexo-nota-info').text('Arquivo selecionado: ' + file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)');
            }
            $('#preview-anexo-nota-container').css('display', 'flex');
        };
        reader.readAsDataURL(file);
    }
};

// Limpa preview de anexo
window.removerAnexoNotaPreview = function() {
    $('#input-anexo-nota').val('');
    $('#input-anexo-base64').val('');
    $('#preview-anexo-nota-img').hide().attr('src', '');
    $('#preview-anexo-nota-pdf-icon').hide();
    $('#preview-anexo-nota-info').text('');
    $('#preview-anexo-nota-container').css('display', 'none');
};

// Handler de Paste (Ctrl+V) no campo de texto para capturar imagens da área de transferência
$(document).off('paste', '#input-texto-nota-interna').on('paste', '#input-texto-nota-interna', function(e) {
    const clipboardData = (e.originalEvent || e).clipboardData;
    if (!clipboardData || !clipboardData.items) return;

    for (let i = 0; i < clipboardData.items.length; i++) {
        const item = clipboardData.items[i];
        if (item.type.indexOf('image') !== -1) {
            const file = item.getAsFile();
            if (file) {
                const reader = new FileReader();
                reader.onload = function(evt) {
                    $('#input-anexo-base64').val(evt.target.result);
                    $('#input-anexo-nota').val(''); // Limpa arquivo do input file
                    $('#preview-anexo-nota-pdf-icon').hide();
                    $('#preview-anexo-nota-img').show().attr('src', evt.target.result);
                    $('#preview-anexo-nota-info').text('Imagem colada da área de transferência (' + file.type + ')');
                    $('#preview-anexo-nota-container').css('display', 'flex');
                };
                reader.readAsDataURL(file);
                e.preventDefault();
                break;
            }
        }
    }
});

// Submissão de Nota Interna via AJAX sem Reload
window.submeterNotaInternaAjax = function(e, ocorrenciaId) {
    e.preventDefault();
    const form = document.getElementById('form-adicionar-nota-interna');
    const $textarea = $('#input-texto-nota-interna');
    const $btn = $('#btn-salvar-nota-interna');
    const texto = $textarea.val().trim();
    const hasBase64 = $('#input-anexo-base64').val();
    const hasFile = $('#input-anexo-nota')[0] && $('#input-anexo-nota')[0].files.length > 0;

    if (!texto && !hasBase64 && !hasFile) {
        M.toast({ html: 'Digite uma mensagem ou anexe uma imagem/documento.', classes: 'rounded orange' });
        return;
    }

    $btn.prop('disabled', true).css('opacity', '0.7');

    const formData = new FormData(form);
    formData.append('is_ajax', '1');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: formData,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function(res) {
            if (res && res.success) {
                M.toast({ html: res.message || 'Nota interna salva no Conselho!', classes: 'rounded green' });
                removerAnexoNotaPreview();
                // Recarrega apenas o chat silenciosamente
                selecionarOcorrencia(ocorrenciaId, null, null, false);
            } else {
                M.toast({ html: (res && res.message) ? res.message : 'Falha ao salvar nota.', classes: 'rounded red' });
                $btn.prop('disabled', false).css('opacity', '1');
            }
        },
        error: function(err) {
            console.error('[AJAX Nota Interna] Erro', err);
            M.toast({ html: 'Erro de conexão ao salvar nota.', classes: 'rounded red' });
            $btn.prop('disabled', false).css('opacity', '1');
        }
    });
};

// Publicação Remota de Nota via AJAX sem Reload
window.publicarNotaRemotoAjax = function(notaId, ocorrenciaId) {
    if (!confirm('Deseja publicar esta nota como comentário oficial na VDS?')) return;

    const $btn = $('.btn-publicar-nota');
    $btn.prop('disabled', true).css('opacity', '0.7');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'publicar_remoto',
            nota_id: notaId
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.success) {
                M.toast({ html: res.message || 'Nota publicada na VDS com sucesso!', classes: 'rounded green' });
                selecionarOcorrencia(ocorrenciaId, null, null, false);
            } else {
                const msgErr = (res && res.message) ? res.message : 'Falha ao publicar nota na VDS.';
                const toastCls = (res && res.blockedByLock) ? 'orange' : 'red';
                M.toast({ html: msgErr, classes: 'rounded ' + toastCls });
                $btn.prop('disabled', false).css('opacity', '1');
            }
        },
        error: function(err) {
            console.error('[AJAX Publicar Nota] Erro', err);
            M.toast({ html: 'Erro de conexão ao publicar nota na VDS.', classes: 'rounded red' });
            $btn.prop('disabled', false).css('opacity', '1');
        }
    });
};

// Funções de Ação Silenciosa por AJAX sem Reload e sem Skeleton Overlay
function executarAcaoAjaxResponsabilidade(ocorrenciaId, respVal) {
    $('.btn-resp-icon').css('opacity', '0.6');
    
    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'atualizar_responsabilidade',
            ocorrencia_id: ocorrenciaId,
            responsabilidade: respVal
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                $('.btn-resp-icon').removeClass('active active-sindico active-sub').css('opacity', '1');
                if (!respVal) {
                    $('#btn-resp-none').addClass('active');
                } else if (respVal === 'sindico') {
                    $('#btn-resp-sindico').addClass('active-sindico');
                } else if (respVal === 'sub') {
                    $('#btn-resp-sub').addClass('active-sub');
                }

                const respText = respVal ? respVal.toUpperCase() : 'PENDENTE';
                $('#item-oco-' + ocorrenciaId + ' .resp-text-label').text(respText);
            }
        },
        error: function(err) {
            console.error('[AJAX Responsabilidade] Erro ao atualizar', err);
            $('.btn-resp-icon').css('opacity', '1');
        }
    });
}

function executarAcaoAjaxAuditoria(ocorrenciaId, novoAuditoriaVal) {
    const $btn = $('#btn-ajax-auditoria');
    const $icon = $('#icon-ajax-auditoria');

    $btn.css('opacity', '0.7');
    $icon.text('sync').addClass('spin-icon');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'marcar_auditoria',
            ocorrencia_id: ocorrenciaId,
            auditoria_val: novoAuditoriaVal
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.success) {
                const isAud = !!res.auditoria;
                const $sideItem = $('#item-oco-' + ocorrenciaId);
                let $badgeSide = $sideItem.find('.badge-auditoria-sidebar');

                if (isAud) {
                    $btn.removeClass('white grey-text text-darken-3')
                        .addClass('amber darken-2 white-text')
                        .css('border-color', '#f57c00')
                        .attr('title', 'Em Auditoria / Pendência marcada (Clique para desmarcar)')
                        .attr('onclick', 'executarAcaoAjaxAuditoria(' + ocorrenciaId + ', 0)');
                    $icon.css('color', '#fff').text('rate_review');

                    if ($badgeSide.length) {
                        $badgeSide.show();
                    } else {
                        const $protSpan = $sideItem.find('span:contains("Prot:")');
                        if ($protSpan.length) {
                            $('<span class="badge-auditoria-sidebar" style="background:#fff3cd; color:#856404; font-size:0.7rem; font-weight:700; padding:1px 5px; border-radius:3px; border:1px solid #ffeeba; margin-right:4px;" title="Chamado sob Auditoria / Pendência">🔍 AUDITORIA</span>').insertBefore($protSpan);
                        }
                    }

                    let currentSearch = ($sideItem.attr('data-search') || '');
                    if (currentSearch.indexOf('auditoria') === -1) {
                        $sideItem.attr('data-search', currentSearch + ' auditoria pendente');
                    }
                } else {
                    $btn.removeClass('amber darken-2 white-text')
                        .addClass('white grey-text text-darken-3')
                        .css('border-color', '#dadce0')
                        .attr('title', 'Marcar chamado em Auditoria / Pendente')
                        .attr('onclick', 'executarAcaoAjaxAuditoria(' + ocorrenciaId + ', 1)');
                    $icon.css('color', '#f57c00').text('rate_review');

                    if ($badgeSide.length) {
                        $badgeSide.hide();
                    }

                    let currentSearch = ($sideItem.attr('data-search') || '');
                    $sideItem.attr('data-search', currentSearch.replace(/\bauditoria\b|\bpendente\b/g, '').replace(/\s+/g, ' ').trim());
                }
            }
        },
        error: function(err) {
            console.error('[AJAX Auditoria] Erro ao atualizar', err);
        },
        complete: function() {
            $btn.css('opacity', '1');
            $icon.removeClass('spin-icon');
        }
    });
}

function executarAcaoAjaxResolvido(ocorrenciaId, novoResolvidoVal) {
    const $btn = $('#btn-ajax-resolvido');
    const $icon = $('#icon-ajax-resolvido');
    const $lbl = $('#lbl-ajax-resolvido');

    $btn.css('opacity', '0.7');
    $icon.text('sync').addClass('spin-icon');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'marcar_resolvido',
            ocorrencia_id: ocorrenciaId,
            resolvido_val: novoResolvidoVal
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                const isResolvido = !!res.resolvido;
                if (isResolvido) {
                    $btn.removeClass('green darken-1').addClass('grey').attr('title', 'Reabrir Chamado (Local)');
                    $icon.removeClass('spin-icon').text('undo');
                    $lbl.text('Reabrir (Local)');
                    $btn.attr('onclick', 'executarAcaoAjaxResolvido(' + ocorrenciaId + ', 0)');
                    $('#item-oco-' + ocorrenciaId + ' .status-resolvido-label').css('color', '#28a745').text('✓ Resolvido');
                } else {
                    $btn.removeClass('grey').addClass('green darken-1').attr('title', 'Marcar como Resolvido (Local)');
                    $icon.removeClass('spin-icon').text('check_circle');
                    $lbl.text('Marcar Resolvido (Local)');
                    $btn.attr('onclick', 'executarAcaoAjaxResolvido(' + ocorrenciaId + ', 1)');
                    $('#item-oco-' + ocorrenciaId + ' .status-resolvido-label').css('color', '#dc3545').text('• Aberto');
                }
            }
        },
        error: function(err) {
            console.error('[AJAX Resolvido] Erro ao atualizar', err);
        },
        complete: function() {
            $btn.css('opacity', '1');
            $icon.removeClass('spin-icon');
        }
    });
}

function executarAcaoAjaxLido(ocorrenciaId, uuidRemoto, novoStatusLidoVal) {
    const $btn = $('#btn-ajax-lido');
    const $icon = $('#icon-ajax-lido');
    const $lbl = $('#lbl-ajax-lido');

    $btn.css('opacity', '0.7');
    $icon.text('sync').addClass('spin-icon');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'marcar_como_lido',
            ocorrencia_id: ocorrenciaId,
            uuid_remoto: uuidRemoto,
            novo_status_lido: novoStatusLidoVal
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                const isLida = !!res.isLidaVds;
                const isVisaoPratico = <?= ($visao === 'pratico') ? 'true' : 'false' ?>;
                if (isLida) {
                    $btn.removeClass('teal').addClass('orange darken-3').attr('title', 'Marcar como NÃO Lido na VDS');
                    $icon.removeClass('spin-icon').text('mark_email_unread');
                    $lbl.text('Marcar NÃO Lido');
                    $btn.attr('onclick', 'executarAcaoAjaxLido(' + ocorrenciaId + ', "' + uuidRemoto + '", 0)');

                    if (isVisaoPratico) {
                        const $itemEl = $('#item-oco-' + ocorrenciaId);
                        $itemEl.addClass('oco-removido-lido').fadeOut(300, function() {
                            if (typeof atualizarContadoresSidebar === 'function') {
                                atualizarContadoresSidebar();
                            }
                            const curTotal = parseInt($('#dbg-pratico-total-regs').text()) || 0;
                            if (curTotal > 0) {
                                $('#dbg-pratico-total-regs').text(curTotal - 1);
                            }
                        });
                    }
                } else {
                    $btn.removeClass('orange darken-3').addClass('teal').attr('title', 'Marcar como LIDO na VDS');
                    $icon.removeClass('spin-icon').text('mark_email_read');
                    $lbl.text('Marcar Lido');
                    $btn.attr('onclick', 'executarAcaoAjaxLido(' + ocorrenciaId + ', "' + uuidRemoto + '", 1)');

                    if (isVisaoPratico) {
                        const $itemEl = $('#item-oco-' + ocorrenciaId);
                        const $grp = $itemEl.closest('.grupo-oco-wrapper');
                        $grp.show();
                        $itemEl.removeClass('oco-removido-lido').fadeIn(300, function() {
                            if (typeof atualizarContadoresSidebar === 'function') {
                                atualizarContadoresSidebar();
                            }
                            const curTotal = parseInt($('#dbg-pratico-total-regs').text()) || 0;
                            $('#dbg-pratico-total-regs').text(curTotal + 1);
                        });
                    }
                }
            }
        },
        error: function(err) {
            console.error('[AJAX Lido] Erro ao atualizar', err);
        },
        complete: function() {
            $btn.css('opacity', '1');
            $icon.removeClass('spin-icon');
        }
    });
}

/* ================= Tags via AJAX (Sem Reload) ================= */

function renderTagBadge(tag) {
    let label, cls;
    if (tag.bloco === 'NOTIF') {
        label = '📋 Notificação ' + tag.unidade;
        cls = 'badge orange lighten-4 orange-text text-darken-4';
    } else if (tag.bloco === 'TAG') {
        label = '🏷️ ' + tag.unidade;
        cls = 'badge grey lighten-3 grey-text text-darken-3';
    } else {
        label = '🏢 ' + String(tag.bloco).toUpperCase() + tag.unidade;
        cls = 'badge blue lighten-4 blue-text text-darken-4';
    }

    return $('<span>')
        .addClass('tag-badge ' + cls)
        .attr('data-tag-id', tag.id)
        .attr('title', 'Clique direito para remover')
        .css({ float: 'none', padding: '2px 8px', margin: '0', borderRadius: '4px', fontWeight: '600', position: 'relative', cursor: 'context-menu' })
        .html(label + '<span class="tag-remove-btn" title="Remover tag" style="display:none; cursor:pointer; margin-left:6px; color:#d32f2f; font-weight:bold;">×</span>');
}

function executarAcaoAjaxAdicionarTag(ocorrenciaId) {
    const $input = $('#input-adicionar-tag');
    const $btn = $('#btn-adicionar-tag');
    const tagInput = $input.val().trim();
    if (!tagInput) return;

    $btn.css('opacity', '0.7').prop('disabled', true);

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'adicionar_tag_livre',
            ocorrencia_id: ocorrenciaId,
            tag_input: tagInput
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                $('#tags-vazio').remove();
                if (res.already_exists) {
                    M.toast({ html: res.message || 'Tag já vinculada a esta ocorrência.', classes: 'rounded orange' });
                } else if (res.tag) {
                    const $badge = renderTagBadge(res.tag);
                    $('#tags-container').append($badge);
                    $badge.hide().fadeIn(200);
                    M.toast({ html: res.message || 'Tag adicionada!', classes: 'rounded green' });
                } else {
                    M.toast({ html: res.message || 'Tag vinculada!', classes: 'rounded green' });
                }
                $input.val('').focus();
            } else {
                M.toast({ html: res.message || 'Falha ao adicionar tag.', classes: 'rounded red' });
            }
        },
        error: function(err) {
            console.error('[AJAX Tag] Erro ao adicionar', err);
            M.toast({ html: 'Erro de conexão ao adicionar tag.', classes: 'rounded red' });
        },
        complete: function() {
            $btn.css('opacity', '1').prop('disabled', false);
        }
    });
}

function removerTag(tagId, ocorrenciaId) {
    if (!confirm('Remover esta tag da ocorrência?')) return;

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'remover_tag',
            tag_id: tagId,
            ocorrencia_id: ocorrenciaId
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                $('[data-tag-id="' + tagId + '"]').fadeOut(200, function() {
                    $(this).remove();
                    if ($('#tags-container').find('.tag-badge').length === 0) {
                        $('#tags-container').html('<span id="tags-vazio" style="color:#999;">Nenhuma tag vinculada</span>');
                    }
                });
                M.toast({ html: res.message || 'Tag removida!', classes: 'rounded green' });
            } else {
                M.toast({ html: res.message || 'Falha ao remover tag.', classes: 'rounded red' });
            }
        },
        error: function(err) {
            console.error('[AJAX Tag] Erro ao remover', err);
            M.toast({ html: 'Erro de conexão ao remover tag.', classes: 'rounded red' });
        }
    });
}

$(document).on('mouseenter', '.tag-badge', function() {
    $(this).find('.tag-remove-btn').css('display', 'inline');
});
$(document).on('mouseleave', '.tag-badge', function() {
    $(this).find('.tag-remove-btn').css('display', 'none');
});
$(document).on('click', '.tag-remove-btn', function(e) {
    e.stopPropagation();
    const $badge = $(this).closest('.tag-badge');
    const ocorrenciaId = $('#tags-container').data('ocorrencia-id');
    removerTag($badge.data('tag-id'), ocorrenciaId);
});
$(document).on('contextmenu', '.tag-badge', function(e) {
    e.preventDefault();
    const $badge = $(this);
    const ocorrenciaId = $('#tags-container').data('ocorrencia-id');
    removerTag($badge.data('tag-id'), ocorrenciaId);
});

// Funções de Integração do Gmail (Monitoramento)
function escapeHtmlGmail(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function verificarEIniciarBuscaGmail() {
    const $container = $('#gmail-card-container');
    if (!$container.length) return;

    const protocolo = ($container.data('protocolo') || '').toString().trim();
    const isMonitoramento = parseInt($container.data('is-monitoramento')) === 1;

    // Dispara a busca assíncrona para qualquer ocorrência que possua protocolo válido
    if (!protocolo) return;

    $container.hide().html('');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'GET',
        data: {
            is_ajax: 1,
            action: 'buscar_gmail_protocolo',
            protocolo: protocolo
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.found) {
                const subject = res.subject || ('E-mail com protocolo ' + protocolo);
                const from = res.from || 'Remetente Desconhecido';
                const date = res.date || '';
                const mailId = res.id || '';
                const webLink = res.webLink || ('https://mail.google.com/mail/#inbox/' + mailId);
                const badgeTitulo = isMonitoramento 
                    ? 'E-mail do Alarme / Monitoramento' 
                    : ('E-mail Vinculado ao Chamado (Protocolo ' + escapeHtmlGmail(protocolo) + ')');

                const cardHtml = `
                    <div class="gmail-monitoramento-card" style="background:#fff9f8; border:1px solid #ffccba; border-left:4px solid #ea4335; border-radius:6px; padding:10px 16px; margin:10px 20px 0 20px; box-shadow:0 1px 3px rgba(0,0,0,0.05); display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                        <div style="display:flex; align-items:center; gap:10px; flex:1; min-width:240px;">
                            <div style="background:#ea4335; color:#fff; border-radius:50%; width:34px; height:34px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                                <i class="material-icons" style="font-size:19px;">mail</i>
                            </div>
                            <div style="line-height:1.35; overflow:hidden;">
                                <div style="font-size:0.75rem; font-weight:700; color:#d93025; text-transform:uppercase; letter-spacing:0.5px; display:flex; align-items:center; gap:4px;">
                                    <span>${badgeTitulo}</span>
                                </div>
                                <div style="font-size:0.88rem; font-weight:600; color:#202124; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${escapeHtmlGmail(subject)}">
                                    ${escapeHtmlGmail(subject)}
                                </div>
                                <div style="font-size:0.75rem; color:#5f6368;">
                                    <strong>De:</strong> ${escapeHtmlGmail(from)} ${date ? '&bull; ' + escapeHtmlGmail(date) : ''}
                                </div>
                            </div>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center; flex-shrink:0;">
                            <button type="button" class="btn-small waves-effect waves-light white grey-text text-darken-3" style="border:1px solid #dadce0; height:30px; line-height:30px; padding:0 10px; font-size:0.8rem; text-transform:none; font-weight:500; box-shadow:none;" onclick="abrirModalVisualizarEmailGmail('${mailId}')">
                                <i class="material-icons left tiny" style="margin-right:4px; color:#5f6368;">visibility</i> Ler E-mail
                            </button>
                            <a href="${webLink}" target="_blank" class="btn-small waves-effect waves-light red darken-1" style="height:30px; line-height:30px; padding:0 10px; font-size:0.8rem; text-transform:none; font-weight:500; box-shadow:none;" title="Abrir diretamente na caixa de entrada do Gmail">
                                <i class="material-icons right tiny" style="margin-left:4px;">open_in_new</i> Ver no Gmail
                            </a>
                        </div>
                    </div>
                `;
                $container.html(cardHtml).slideDown(200);
            }
        },
        error: function(err) {
            console.warn('[Gmail Protocolo] Erro ao buscar e-mail em segundo plano:', err);
        }
    });
}

function abrirModalVisualizarEmailGmail(messageId) {
    if (!messageId) return;

    const $modal = $('#modal-visualizar-email-gmail');
    if (!$modal.length) return;

    // Resetar campos
    $('#modal-email-subject').text('Carregando e-mail...');
    $('#modal-email-from').text('-');
    $('#modal-email-to').text('-');
    $('#modal-email-date').text('-');
    $('#modal-email-body').html('');
    $('#modal-email-body-wrapper').hide();
    $('#modal-email-loading').show();
    $('#modal-email-external-link').attr('href', 'https://mail.google.com/mail/#inbox/' + messageId);

    // Abrir Modal
    const instance = M.Modal.getInstance($modal[0]) || M.Modal.init($modal[0]);
    instance.open();

    // Carregar dados via AJAX
    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'GET',
        data: {
            is_ajax: 1,
            action: 'obter_conteudo_email_gmail',
            message_id: messageId
        },
        dataType: 'json',
        success: function(res) {
            $('#modal-email-loading').hide();
            if (res && res.success) {
                $('#modal-email-subject').text(res.subject || '(Sem Assunto)');
                $('#modal-email-from').text(res.from || '-');
                $('#modal-email-to').text(res.to || '-');
                $('#modal-email-date').text(res.date || '-');
                $('#modal-email-body').html(res.body || '<em>(Mensagem sem conteúdo legível)</em>');
                $('#modal-email-body-wrapper').fadeIn(150);
                if (res.webLink) {
                    $('#modal-email-external-link').attr('href', res.webLink);
                }
            } else {
                $('#modal-email-subject').text('Erro ao carregar e-mail');
                $('#modal-email-body').html('<div style="color:#d32f2f; padding:20px; text-align:center;">' + (res.error || 'Não foi possível carregar o conteúdo do e-mail.') + '</div>');
                $('#modal-email-body-wrapper').show();
            }
        },
        error: function(err) {
            console.error('[Gmail Modal] Erro ao carregar corpo do e-mail', err);
            $('#modal-email-loading').hide();
            $('#modal-email-subject').text('Falha na requisição');
            $('#modal-email-body').html('<div style="color:#d32f2f; padding:20px; text-align:center;">Erro de conexão ao buscar o e-mail no servidor.</div>');
            $('#modal-email-body-wrapper').show();
        }
    });
}
</script>

<!-- Modal de Visualização de E-mail do Gmail -->
<div id="modal-visualizar-email-gmail" class="modal modal-fixed-footer" style="max-height:85%; height:80%; width:75%; max-width:900px; border-radius:8px;">
    <div class="modal-content" style="padding:20px; display:flex; flex-direction:column; height:calc(100% - 56px);">
        <!-- Cabeçalho do E-mail -->
        <div id="modal-email-header" style="border-bottom:1px solid #e0e0e0; padding-bottom:12px; margin-bottom:12px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
                <h5 id="modal-email-subject" style="margin:0 0 6px 0; font-size:1.15rem; font-weight:600; color:#202124;">Carregando e-mail...</h5>
                <span class="badge red white-text" style="border-radius:4px; font-size:0.75rem; float:none; margin:0;">Gmail</span>
            </div>
            <div id="modal-email-meta" style="font-size:0.85rem; color:#5f6368; line-height:1.4;">
                <div><strong>De:</strong> <span id="modal-email-from">-</span></div>
                <div><strong>Para:</strong> <span id="modal-email-to">-</span></div>
                <div><strong>Data:</strong> <span id="modal-email-date">-</span></div>
            </div>
        </div>

        <!-- Preloader / Loading -->
        <div id="modal-email-loading" style="text-align:center; padding:40px 0;">
            <div class="preloader-wrapper small active">
                <div class="spinner-layer spinner-red-only">
                    <div class="circle-clipper left"><div class="circle"></div></div>
                    <div class="gap-patch"><div class="circle"></div></div>
                    <div class="circle-clipper right"><div class="circle"></div></div>
                </div>
            </div>
            <div style="margin-top:10px; color:#666; font-size:0.9rem;">Carregando mensagem do Gmail...</div>
        </div>

        <!-- Corpo do E-mail -->
        <div id="modal-email-body-wrapper" style="flex:1; overflow-y:auto; background:#ffffff; border:1px solid #e0e0e0; border-radius:6px; padding:15px; display:none;">
            <div id="modal-email-body" style="font-family:inherit; font-size:0.95rem; color:#202124; line-height:1.5; word-break:break-word;"></div>
        </div>
    </div>
    <div class="modal-footer" style="display:flex; justify-content:space-between; align-items:center; padding:0 20px;">
        <a id="modal-email-external-link" href="#" target="_blank" class="btn-flat red-text waves-effect" style="font-weight:600;">
            <i class="material-icons left tiny">open_in_new</i> Abrir no Gmail Web
        </a>
        <button type="button" class="modal-close btn-flat waves-effect">Fechar</button>
    </div>
</div>

<!-- Modal de Encaminhamento VDS -->
<div id="modal-encaminhar-vds" class="modal" style="max-width:540px; border-radius:10px; overflow:visible;">
    <div class="modal-content" style="padding:20px 24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:12px; margin-bottom:16px;">
            <h5 style="margin:0; font-size:1.15rem; font-weight:600; color:#1a73e8; display:flex; align-items:center; gap:8px;">
                <i class="material-icons">shortcut</i>
                <span>Encaminhar Ocorrência (VDS)</span>
            </h5>
            <button type="button" class="modal-close btn-flat circle waves-effect" style="padding:4px; margin:0;"><i class="material-icons">close</i></button>
        </div>

        <input type="hidden" id="encaminhar-oco-uuid" value="" />
        <input type="hidden" id="encaminhar-oco-id" value="" />

        <!-- Seleção do Tipo de Destino (Grupo vs Funcionário) -->
        <div style="margin-bottom:16px;">
            <label style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:6px;">Encaminhar para:</label>
            <div style="display:flex; gap:20px; align-items:center;">
                <label style="margin:0; cursor:pointer; display:inline-flex; align-items:center; gap:4px;">
                    <input name="destino_tipo" type="radio" value="G" checked onclick="alternarTipoDestinoVds('G')" />
                    <span style="font-size:0.9rem; color:#333;">Grupo / Setor</span>
                </label>
                <label style="margin:0; cursor:pointer; display:inline-flex; align-items:center; gap:4px;">
                    <input name="destino_tipo" type="radio" value="F" onclick="alternarTipoDestinoVds('F')" />
                    <span style="font-size:0.9rem; color:#333;">Funcionário</span>
                </label>
            </div>
        </div>

        <!-- Seletor de Destino (Dropdown Dinâmico) -->
        <div style="margin-bottom:16px;">
            <label id="lbl-destino-select" style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:4px;">Selecione o Grupo / Setor:</label>
            <div id="wrapper-destino-loading" style="display:none; padding:8px 0; color:#666; font-size:0.85rem;">
                <i class="material-icons tiny spin-icon left">sync</i> Carregando lista da VDS...
            </div>
            <select id="select-destino-id" class="browser-default" style="width:100%; height:38px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.9rem; background:#fff;">
                <option value="">Selecione...</option>
            </select>
        </div>

        <!-- Comentário / Orientação -->
        <div style="margin-bottom:16px;">
            <label style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:4px;">Comentário / Orientação (Opcional):</label>
            <textarea id="txt-encaminhar-comentario" class="materialize-textarea" placeholder="Digite uma observação para o encaminhamento..." style="min-height:65px; padding:8px; border:1px solid #ced4da; border-radius:6px; font-size:0.88rem; width:100%; box-sizing:border-box; margin:0;"></textarea>
        </div>

        <!-- Data Prevista -->
        <div style="margin-bottom:8px;">
            <label style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:4px;">Data Prevista para Conclusão (Opcional):</label>
            <input type="date" id="date-encaminhar-prevista" style="height:36px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.88rem; width:100%; box-sizing:border-box; background:#fff;" />
        </div>
    </div>

    <div class="modal-footer" style="padding:12px 24px; background:#f8f9fa; border-top:1px solid #eee; display:flex; justify-content:flex-end; gap:10px;">
        <button type="button" class="modal-close btn-flat waves-effect" style="color:#666;">Cancelar</button>
        <button type="button" id="btn-executar-encaminhar" class="btn waves-effect waves-light indigo darken-1" style="border-radius:6px; font-size:0.85rem; display:inline-flex; align-items:center; gap:6px;" onclick="submeterEncaminharVds()">
            <i class="material-icons tiny">send</i>
            <span>Encaminhar Chamado</span>
        </button>
    </div>
</div>

<!-- Modal 1: Selecionar e Inserir Resposta Rápida -->
<div id="modal-selecionar-resposta-rapida" class="modal modal-fixed-footer" style="max-height:85%; height:80%; width:80%; max-width:850px; border-radius:10px;">
    <div class="modal-content" style="padding:20px 24px; display:flex; flex-direction:column; height:calc(100% - 56px);">
        <!-- Cabeçalho -->
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:12px; margin-bottom:12px;">
            <div style="display:flex; align-items:center; gap:8px;">
                <span style="background:#fff3e0; color:#e65100; width:34px; height:34px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center;">
                    <i class="material-icons" style="font-size:1.3rem;">bolt</i>
                </span>
                <div>
                    <h5 style="margin:0; font-size:1.15rem; font-weight:700; color:#212529;">Respostas Rápidas</h5>
                    <div style="font-size:0.78rem; color:#6c757d;">Selecione um modelo para colar na área de texto. Tags como {unidade}, {bloco}, {morador} e {protocolo} serão preenchidas automaticamente.</div>
                </div>
            </div>
            <button type="button" class="modal-close btn-flat circle waves-effect" style="padding:4px; margin:0;"><i class="material-icons">close</i></button>
        </div>

        <!-- Filtros: Campo de Busca e Categorias (Chips) -->
        <div style="margin-bottom:12px;">
            <div style="position:relative; margin-bottom:8px;">
                <i class="material-icons" style="position:absolute; left:10px; top:8px; color:#888; font-size:1.2rem;">search</i>
                <input type="text" id="filtro-busca-respostas-rapidas" placeholder="Filtrar respostas por título, conteúdo ou categoria..." oninput="filtrarRespostasRapidasUI()" style="height:36px; border:1px solid #ced4da; border-radius:6px; padding-left:34px; padding-right:10px; font-size:0.88rem; width:100%; box-sizing:border-box; background:#fff; margin:0;">
            </div>
            <!-- Categorias (Chips) -->
            <div id="chips-categorias-respostas" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <!-- Preenchido dinamicamente via JS -->
            </div>
        </div>

        <!-- Preloader / Loading -->
        <div id="loading-respostas-rapidas" style="text-align:center; padding:30px 0; display:none;">
            <div class="preloader-wrapper small active">
                <div class="spinner-layer spinner-yellow-only">
                    <div class="circle-clipper left"><div class="circle"></div></div>
                    <div class="gap-patch"><div class="circle"></div></div>
                    <div class="circle-clipper right"><div class="circle"></div></div>
                </div>
            </div>
            <div style="color:#666; font-size:0.85rem; margin-top:8px;">Carregando respostas rápidas...</div>
        </div>

        <!-- Lista de Cards de Respostas -->
        <div id="container-cards-respostas-rapidas" style="flex:1; overflow-y:auto; padding-right:4px; display:flex; flex-direction:column; gap:10px;">
            <!-- Preenchido dinamicamente via JS -->
        </div>
    </div>

    <!-- Rodapé -->
    <div class="modal-footer" style="padding:0 24px; background:#f8f9fa; border-top:1px solid #eee; display:flex; justify-content:space-between; align-items:center; height:56px;">
        <button type="button" class="btn-flat orange-text text-darken-3 waves-effect" onclick="abrirModalGerenciarRespostas()" style="font-weight:600; display:inline-flex; align-items:center; gap:4px; text-transform:none;">
            <i class="material-icons tiny">settings</i> Gerenciar Modelos
        </button>
        <button type="button" class="modal-close btn-flat waves-effect" style="color:#666;">Fechar</button>
    </div>
</div>

<!-- Modal 2: Gerenciar Respostas Rápidas (CRUD) -->
<div id="modal-gerenciar-respostas-rapidas" class="modal modal-fixed-footer" style="max-height:90%; height:85%; width:85%; max-width:920px; border-radius:10px;">
    <div class="modal-content" style="padding:20px 24px; display:flex; flex-direction:column; height:calc(100% - 56px);">
        <!-- Cabeçalho -->
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:12px; margin-bottom:14px;">
            <div style="display:flex; align-items:center; gap:8px;">
                <span style="background:#e8eaf6; color:#3949ab; width:34px; height:34px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center;">
                    <i class="material-icons" style="font-size:1.3rem;">tune</i>
                </span>
                <div>
                    <h5 style="margin:0; font-size:1.15rem; font-weight:700; color:#212529;">Gerenciar Respostas Rápidas</h5>
                    <div style="font-size:0.78rem; color:#6c757d;">Cadastre, edite ou remova os modelos compartilhados com todos os conselheiros.</div>
                </div>
            </div>
            <button type="button" class="modal-close btn-flat circle waves-effect" style="padding:4px; margin:0;"><i class="material-icons">close</i></button>
        </div>

        <div style="flex:1; overflow-y:auto; padding-right:4px;">
            <!-- Formulário de Criação/Edição -->
            <div style="background:#f8f9fa; border:1px solid #dee2e6; border-radius:8px; padding:14px 16px; margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                    <span id="form-resp-titulo-acao" style="font-weight:700; font-size:0.92rem; color:#212529; display:inline-flex; align-items:center; gap:6px;">
                        <i class="material-icons tiny orange-text text-darken-3">add_circle</i> Cadastrar Novo Modelo
                    </span>
                    <button type="button" id="btn-limpar-form-resp" class="btn-flat btn-small" onclick="limparFormRespostaRapida()" style="display:none; font-size:0.78rem; text-transform:none; color:#666;">
                        <i class="material-icons tiny left">clear</i> Cancelar Edição
                    </button>
                </div>

                <form id="form-crud-resposta-rapida" onsubmit="salvarRespostaRapidaAjax(event)">
                    <input type="hidden" id="crud-resp-id" value="0">
                    
                    <div style="display:flex; gap:12px; margin-bottom:10px; flex-wrap:wrap;">
                        <div style="flex:2; min-width:240px;">
                            <label style="font-size:0.8rem; font-weight:600; color:#495057;">Título do Modelo: *</label>
                            <input type="text" id="crud-resp-titulo" placeholder="Ex: Barulho após 22h, Notificação de Mudança..." required style="height:36px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.88rem; width:100%; box-sizing:border-box; background:#fff; margin:4px 0 0 0;">
                        </div>
                        <div style="flex:1; min-width:160px;">
                            <label style="font-size:0.8rem; font-weight:600; color:#495057;">Categoria: *</label>
                            <input type="text" id="crud-resp-categoria" placeholder="Ex: Convivência, Operacional, Pets..." list="dl-categorias-sugeridas" required style="height:36px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.88rem; width:100%; box-sizing:border-box; background:#fff; margin:4px 0 0 0;">
                            <datalist id="dl-categorias-sugeridas">
                                <option value="Convivência">
                                <option value="Operacional">
                                <option value="Esclarecimento">
                                <option value="Áreas Comuns">
                                <option value="Encaminhamento">
                                <option value="Encerramento">
                                <option value="Geral">
                            </datalist>
                        </div>
                        <div style="width:90px;">
                            <label style="font-size:0.8rem; font-weight:600; color:#495057;">Ordem:</label>
                            <input type="number" id="crud-resp-ordem" value="10" step="5" style="height:36px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.88rem; width:100%; box-sizing:border-box; background:#fff; margin:4px 0 0 0;">
                        </div>
                    </div>

                    <div style="margin-bottom:8px;">
                        <label style="font-size:0.8rem; font-weight:600; color:#495057;">Texto da Mensagem: *</label>
                        <textarea id="crud-resp-texto" placeholder="Digite o texto da resposta padrão..." required style="min-height:95px; border:1px solid #ced4da; border-radius:6px; padding:10px; font-size:0.88rem; width:100%; box-sizing:border-box; background:#fff; margin:4px 0 0 0; font-family:inherit; resize:vertical;"></textarea>
                        
                        <!-- Variáveis Suportadas -->
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:6px; font-size:0.75rem; color:#6c757d;">
                            <span>Tags automáticas (clique para inserir no texto):</span>
                            <span class="chip-tag-var" onclick="inserirTagNoTextoCrud('{unidade}')" style="cursor:pointer; background:#e9ecef; padding:2px 6px; border-radius:4px; font-family:monospace; color:#0d6efd;" title="Número da Unidade">{unidade}</span>
                            <span class="chip-tag-var" onclick="inserirTagNoTextoCrud('{bloco}')" style="cursor:pointer; background:#e9ecef; padding:2px 6px; border-radius:4px; font-family:monospace; color:#0d6efd;" title="Bloco">{bloco}</span>
                            <span class="chip-tag-var" onclick="inserirTagNoTextoCrud('{protocolo}')" style="cursor:pointer; background:#e9ecef; padding:2px 6px; border-radius:4px; font-family:monospace; color:#0d6efd;" title="Número do Protocolo">{protocolo}</span>
                            <span class="chip-tag-var" onclick="inserirTagNoTextoCrud('{morador}')" style="cursor:pointer; background:#e9ecef; padding:2px 6px; border-radius:4px; font-family:monospace; color:#0d6efd;" title="Nome do Morador">{morador}</span>
                            <span class="chip-tag-var" onclick="inserirTagNoTextoCrud('{data}')" style="cursor:pointer; background:#e9ecef; padding:2px 6px; border-radius:4px; font-family:monospace; color:#0d6efd;" title="Data Atual">{data}</span>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:10px;">
                        <button type="submit" id="btn-salvar-crud-resp" class="btn-small waves-effect waves-light orange darken-3" style="border-radius:4px; font-size:0.82rem; text-transform:none; display:inline-flex; align-items:center; gap:4px; height:32px; line-height:32px;">
                            <i class="material-icons tiny">save</i> <span id="lbl-btn-salvar-resp">Salvar Modelo</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Tabela de Modelos Cadastrados -->
            <div style="margin-top:10px;">
                <h6 style="margin:0 0 8px 0; font-size:0.88rem; font-weight:700; color:#495057;">Modelos Existentes</h6>
                <div style="border:1px solid #dee2e6; border-radius:6px; overflow:hidden;">
                    <table class="striped responsive-table" style="margin:0; font-size:0.85rem;">
                        <thead style="background:#f1f3f5;">
                            <tr>
                                <th style="padding:8px 12px; width:45px; text-align:center;">Ord</th>
                                <th style="padding:8px 12px;">Título</th>
                                <th style="padding:8px 12px; width:130px;">Categoria</th>
                                <th style="padding:8px 12px;">Prévia do Texto</th>
                                <th style="padding:8px 12px; width:100px; text-align:center;">Ações</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-tabela-respostas-rapidas">
                            <!-- Preenchido dinamicamente via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Rodapé -->
    <div class="modal-footer" style="padding:0 24px; background:#f8f9fa; border-top:1px solid #eee; display:flex; justify-content:space-between; align-items:center; height:56px;">
        <button type="button" class="btn-flat waves-effect" onclick="voltarParaSelecaoRespostas()" style="color:#1a73e8; display:inline-flex; align-items:center; gap:4px; text-transform:none;">
            <i class="material-icons tiny">arrow_back</i> Voltar às Respostas Rápidas
        </button>
        <button type="button" class="modal-close btn-flat waves-effect" style="color:#666;">Fechar</button>
    </div>
</div>

<!-- Modal Linkar Ocorrência Duplicada -->
<div id="modal-linkar-duplicidade" class="modal" style="max-width:520px; border-radius:10px; overflow:visible;">
    <div class="modal-content" style="padding:20px 24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:12px; margin-bottom:16px;">
            <h5 style="margin:0; font-size:1.15rem; font-weight:600; color:#e65100; display:flex; align-items:center; gap:8px;">
                <i class="material-icons">content_copy</i>
                <span>Linkar Ocorrência Duplicada</span>
            </h5>
            <button type="button" class="modal-close btn-flat circle waves-effect" style="padding:4px; margin:0;"><i class="material-icons">close</i></button>
        </div>

        <input type="hidden" id="dup-oco-id" value="" />

        <div style="background:#fff3e0; border:1px solid #ffe0b2; border-radius:6px; padding:10px 14px; margin-bottom:16px; font-size:0.85rem; color:#bf360c;">
            Chamado selecionado: <strong id="dup-oco-info-proto">-</strong>
        </div>

        <!-- Protocolo ou ID da outra Ocorrência -->
        <div style="margin-bottom:16px;">
            <label style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:4px;">Número do Protocolo ou ID da outra Ocorrência:</label>
            <input type="text" id="dup-alvo-protocolo" placeholder="Ex: 259564 ou 105" autocomplete="off" style="height:38px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.9rem; width:100%; box-sizing:border-box; background:#fff; margin:0;" />
            <small style="color:#777; font-size:0.75rem; display:block; margin-top:3px;">Digite o número do protocolo VDS ou o ID local do chamado.</small>
        </div>

        <!-- Tipo de Relação (Esta é a duplicada vs Esta é a principal) -->
        <div style="margin-bottom:16px;">
            <label style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:6px;">Definição do Vínculo:</label>
            <div style="display:flex; flex-direction:column; gap:8px;">
                <label style="margin:0; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                    <input name="dup_tipo_relacao" type="radio" value="atual_duplicada" checked />
                    <span style="font-size:0.88rem; color:#333;">O chamado atual <strong>é o DUPLICADO</strong> (cópia de um chamado anterior)</span>
                </label>
                <label style="margin:0; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                    <input name="dup_tipo_relacao" type="radio" value="atual_principal" />
                    <span style="font-size:0.88rem; color:#333;">O chamado atual <strong>é o ORIGINAL</strong> (o outro chamado é duplicata deste)</span>
                </label>
            </div>
        </div>

        <!-- Motivo Opcional -->
        <div style="margin-bottom:8px;">
            <label style="font-weight:600; color:#444; font-size:0.85rem; display:block; margin-bottom:4px;">Motivo / Observação:</label>
            <input type="text" id="dup-motivo" value="Pedido duplicado" placeholder="Ex: Pedido duplicado, morador abriu 2 vezes..." style="height:36px; border:1px solid #ced4da; border-radius:6px; padding:0 10px; font-size:0.85rem; width:100%; box-sizing:border-box; background:#fff; margin:0;" />
        </div>
    </div>

    <div class="modal-footer" style="padding:12px 24px; background:#f8f9fa; border-top:1px solid #eee; display:flex; justify-content:flex-end; gap:10px;">
        <button type="button" class="modal-close btn-flat waves-effect" style="color:#666;">Cancelar</button>
        <button type="button" id="btn-executar-linkar-dup" class="btn waves-effect waves-light orange darken-3" style="border-radius:6px; font-size:0.85rem; display:inline-flex; align-items:center; gap:6px;" onclick="submeterLinkarDuplicidade()">
            <i class="material-icons tiny">link</i>
            <span>Linkar Duplicidade</span>
        </button>
    </div>
</div>

<script>
// Abrir Modal de Encaminhamento VDS
window.abrirModalEncaminharVds = function(uuidRemoto, ocorrenciaId) {
    if (!uuidRemoto) {
        M.toast({ html: 'Ocorrência ainda não sincronizada com a VDS remota.', classes: 'orange' });
        return;
    }

    $('#encaminhar-oco-uuid').val(uuidRemoto);
    $('#encaminhar-oco-id').val(ocorrenciaId);
    $('#txt-encaminhar-comentario').val('');
    $('#date-encaminhar-prevista').val('');

    // Garantir Grupo marcado como padrão
    $('input[name="destino_tipo"][value="G"]').prop('checked', true);

    const $modal = $('#modal-encaminhar-vds');
    if ($modal.length) {
        const instance = M.Modal.getInstance($modal[0]) || M.Modal.init($modal[0]);
        instance.open();
        carregarDestinosVds('G', uuidRemoto);
    }
};

// Alternar tipo de destino entre Grupo (G) e Funcionário (F)
window.alternarTipoDestinoVds = function(tipo) {
    const uuidRemoto = $('#encaminhar-oco-uuid').val();
    if (tipo === 'F') {
        $('#lbl-destino-select').text('Selecione o Funcionário:');
    } else {
        $('#lbl-destino-select').text('Selecione o Grupo / Setor:');
    }
    carregarDestinosVds(tipo, uuidRemoto);
};

// Carregar destinos via AJAX
window.carregarDestinosVds = function(tipo, uuidRemoto) {
    const $select = $('#select-destino-id');
    const $loading = $('#wrapper-destino-loading');

    $select.hide().html('<option value="">Carregando...</option>');
    $loading.show();

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'get_destinos_encaminhamento',
            uuid_remoto: uuidRemoto,
            destino_tipo: tipo
        },
        dataType: 'json',
        success: function(res) {
            $loading.hide();
            $select.show().html('<option value="">Selecione...</option>');

            if (res && res.success) {
                if (tipo === 'G') {
                    const grupos = res.data || [];
                    if (grupos.length === 0) {
                        $select.append('<option value="" disabled>Nenhum grupo encontrado</option>');
                    } else {
                        grupos.forEach(function(g) {
                            const desc = g.descricao ? ` (${g.descricao})` : '';
                            $select.append(`<option value="${g.ocoTipo}">${g.nome}${desc}</option>`);
                        });
                    }
                } else {
                    const funcs = res.regs || res.data || [];
                    if (funcs.length === 0) {
                        $select.append('<option value="" disabled>Nenhum funcionário encontrado</option>');
                    } else {
                        funcs.forEach(function(f) {
                            const cargo = (f.tipo && f.tipo.nome) ? ` - ${f.tipo.nome}` : '';
                            $select.append(`<option value="${f.uuid}">${f.nome}${cargo}</option>`);
                        });
                    }
                }
            } else {
                M.toast({ html: res.message || 'Erro ao carregar destinos da VDS.', classes: 'red' });
            }
        },
        error: function(err) {
            $loading.hide();
            $select.show().html('<option value="">Erro ao carregar</option>');
            M.toast({ html: 'Erro de conexão ao consultar VDS.', classes: 'red' });
        }
    });
};

// Executar Encaminhamento via AJAX
window.submeterEncaminharVds = function() {
    const uuidRemoto = $('#encaminhar-oco-uuid').val();
    const ocorrenciaId = $('#encaminhar-oco-id').val();
    const destinoTipo = $('input[name="destino_tipo"]:checked').val() || 'G';
    const destinoIdOrUuid = $('#select-destino-id').val();
    const comentario = $('#txt-encaminhar-comentario').val();
    const dataPrevista = $('#date-encaminhar-prevista').val();
    const $btn = $('#btn-executar-encaminhar');

    if (!destinoIdOrUuid) {
        M.toast({ html: 'Por favor, selecione o grupo ou funcionário de destino.', classes: 'orange' });
        return;
    }

    $btn.prop('disabled', true).css('opacity', '0.7').html('<i class="material-icons tiny spin-icon left">sync</i> Encaminhando...');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'encaminhar_ocorrencia_vds',
            uuid_remoto: uuidRemoto,
            destino_tipo: destinoTipo,
            destino_id_or_uuid: destinoIdOrUuid,
            comentario: comentario,
            data_prevista: dataPrevista
        },
        dataType: 'json',
        success: function(res) {
            $btn.prop('disabled', false).css('opacity', '1').html('<i class="material-icons tiny">send</i> <span>Encaminhar Chamado</span>');

            if (res && res.success) {
                M.toast({ html: res.msg || 'Encaminhado com sucesso!', classes: 'green' });
                const $modal = $('#modal-encaminhar-vds');
                if ($modal.length) {
                    const instance = M.Modal.getInstance($modal[0]);
                    if (instance) instance.close();
                }
                if (typeof selecionarOcorrencia === 'function' && ocorrenciaId) {
                    selecionarOcorrencia(ocorrenciaId, null, null, false);
                }
            } else {
                M.toast({ html: res.message || 'Falha ao encaminhar ocorrência.', classes: 'red' });
            }
        },
        error: function(err) {
            $btn.prop('disabled', false).css('opacity', '1').html('<i class="material-icons tiny">send</i> <span>Encaminhar Chamado</span>');
            M.toast({ html: 'Erro de conexão ao encaminhar ocorrência.', classes: 'red' });
        }
    });
};

// ==========================================
// RESPOSTAS RÁPIDAS (LIVRO DE OCORRÊNCIAS)
// ==========================================
let cacheRespostasRapidas = [];
let categoriaFiltroAtiva = 'todas';

// 1. Abrir Modal de Seleção
window.abrirModalRespostasRapidas = function() {
    const modalEl = document.getElementById('modal-selecionar-resposta-rapida');
    if (!modalEl) return;
    const instance = M.Modal.getInstance(modalEl) || M.Modal.init(modalEl);
    instance.open();

    $('#filtro-busca-respostas-rapidas').val('');
    categoriaFiltroAtiva = 'todas';

    carregarRespostasRapidasAjax(function() {
        renderizarListaRespostasRapidas();
    });
};

// 2. Carregar dados via AJAX
window.carregarRespostasRapidasAjax = function(callback) {
    $('#loading-respostas-rapidas').show();
    $('#container-cards-respostas-rapidas').hide();

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'GET',
        data: {
            is_ajax: 1,
            action: 'listar_respostas_rapidas'
        },
        dataType: 'json',
        success: function(res) {
            $('#loading-respostas-rapidas').hide();
            $('#container-cards-respostas-rapidas').show();
            if (res && res.success && Array.isArray(res.respostas)) {
                cacheRespostasRapidas = res.respostas;
                if (typeof callback === 'function') callback();
            } else {
                M.toast({ html: 'Erro ao carregar respostas rápidas.', classes: 'red' });
            }
        },
        error: function(err) {
            $('#loading-respostas-rapidas').hide();
            $('#container-cards-respostas-rapidas').show();
            console.error('[Respostas Rápidas] Erro ao carregar', err);
            M.toast({ html: 'Erro de conexão ao carregar respostas rápidas.', classes: 'red' });
        }
    });
};

// 3. Renderizar Lista e Chips de Categoria
window.renderizarListaRespostasRapidas = function() {
    const $container = $('#container-cards-respostas-rapidas');
    const $chips = $('#chips-categorias-respostas');
    const termo = ($('#filtro-busca-respostas-rapidas').val() || '').toLowerCase().trim();

    // Extrair categorias únicas
    const categorias = ['todas'];
    cacheRespostasRapidas.forEach(function(r) {
        const cat = (r.categoria || 'Geral').trim();
        if (cat && !categorias.includes(cat)) {
            categorias.push(cat);
        }
    });

    // Renderizar Chips
    let chipsHtml = '';
    categorias.forEach(function(cat) {
        const isSel = (categoriaFiltroAtiva.toLowerCase() === cat.toLowerCase());
        const label = (cat === 'todas') ? 'Todas as Categorias' : cat;
        const bg = isSel ? '#e65100' : '#f1f3f5';
        const color = isSel ? '#ffffff' : '#495057';
        chipsHtml += `<span onclick="filtrarCategoriaRespostas('${cat.replace(/'/g, "\\'")}')" style="cursor:pointer; background:${bg}; color:${color}; padding:4px 12px; border-radius:14px; font-size:0.75rem; font-weight:${isSel ? '700' : '500'}; transition:all 0.15s ease;">${label}</span>`;
    });
    $chips.html(chipsHtml);

    // Filtrar respostas
    const filtradas = cacheRespostasRapidas.filter(function(r) {
        const matchCat = (categoriaFiltroAtiva === 'todas' || (r.categoria || '').toLowerCase() === categoriaFiltroAtiva.toLowerCase());
        const matchTermo = !termo || 
            (r.titulo || '').toLowerCase().includes(termo) || 
            (r.texto || '').toLowerCase().includes(termo) || 
            (r.categoria || '').toLowerCase().includes(termo);
        return matchCat && matchTermo;
    });

    if (filtradas.length === 0) {
        $container.html('<div style="text-align:center; padding:35px 20px; color:#888; font-size:0.9rem;"><i class="material-icons" style="font-size:2.8rem; color:#ccc; display:block; margin-bottom:8px;">find_in_page</i>Nenhum modelo encontrado com os filtros atuais.</div>');
        return;
    }

    let cardsHtml = '';
    filtradas.forEach(function(r) {
        const cat = r.categoria || 'Geral';
        const tituloEscapado = (r.titulo || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const textoEscapado = (r.texto || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        cardsHtml += `
            <div class="card-resp-item" data-id="${r.id}" style="border:1px solid #e9ecef; border-radius:8px; padding:12px 14px; background:#ffffff; transition:all 0.15s ease; cursor:pointer;" onclick="selecionarEColarRespostaRapida(${r.id})">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:6px;">
                    <div style="font-weight:700; font-size:0.95rem; color:#212529; display:flex; align-items:center; gap:6px;">
                        <i class="material-icons tiny orange-text text-darken-3">chat_bubble_outline</i>
                        <span>${tituloEscapado}</span>
                    </div>
                    <span style="background:#fff3e0; color:#e65100; font-size:0.72rem; font-weight:700; padding:2px 8px; border-radius:4px; border:1px solid #ffe0b2;">
                        ${cat}
                    </span>
                </div>
                <div style="font-size:0.83rem; color:#555; line-height:1.45; max-height:48px; overflow:hidden; text-overflow:ellipsis; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; margin-bottom:8px;">
                    ${textoEscapado}
                </div>
                <div style="display:flex; justify-content:flex-end;">
                    <button type="button" class="btn-small waves-effect waves-light orange darken-3" onclick="event.stopPropagation(); selecionarEColarRespostaRapida(${r.id})" style="height:26px; line-height:26px; padding:0 10px; font-size:0.74rem; text-transform:none; border-radius:4px; display:inline-flex; align-items:center; gap:4px; border:none; cursor:pointer;">
                        <i class="material-icons tiny" style="font-size:0.95rem;">content_paste</i> Inserir no Texto
                    </button>
                </div>
            </div>
        `;
    });
    $container.html(cardsHtml);
};

// 4. Filtrar por Categoria e Input
window.filtrarCategoriaRespostas = function(cat) {
    categoriaFiltroAtiva = cat;
    renderizarListaRespostasRapidas();
};

window.filtrarRespostasRapidasUI = function() {
    renderizarListaRespostasRapidas();
};

// 5. Inserir Resposta Rápida e Interpolar Tags
window.selecionarEColarRespostaRapida = function(id, textoBase) {
    if (!textoBase) {
        const item = cacheRespostasRapidas.find(r => parseInt(r.id) === parseInt(id));
        if (item) {
            textoBase = item.texto;
        }
    }
    if (!textoBase) {
        M.toast({ html: 'Modelo não encontrado.', classes: 'orange' });
        return;
    }

    const $form = $('#form-adicionar-nota-interna');
    let bloco = $form.attr('data-bloco') || '';
    let unidade = $form.attr('data-unidade') || '';
    let protocolo = $form.attr('data-protocolo') || '';
    let morador = $form.attr('data-morador') || 'Morador(a)';
    const hoje = new Date().toLocaleDateString('pt-BR');

    // Fallback: se o form não tiver atributos (ex: caso seja selecionado pelo item-oco)
    if (!bloco || !unidade) {
        const $itemAtivo = $('.item-oco.active');
        if ($itemAtivo.length) {
            const txt = $itemAtivo.text();
            const matchBloco = txt.match(/Bloco\s+([A-Za-z0-9]+)/i);
            const matchUnidade = txt.match(/Apt\s+([A-Za-z0-9]+)/i);
            const matchProt = txt.match(/Prot:\s*([A-Za-z0-9]+)/i);
            if (matchBloco) bloco = matchBloco[1];
            if (matchUnidade) unidade = matchUnidade[1];
            if (matchProt) protocolo = matchProt[1];
        }
    }

    // Substituir tags dinâmicas
    let textoFinal = textoBase
        .replace(/\{bloco\}/gi, bloco)
        .replace(/\{unidade\}/gi, unidade)
        .replace(/\{protocolo\}/gi, protocolo)
        .replace(/\{morador\}/gi, morador)
        .replace(/\{data\}/gi, hoje);

    const $textarea = $('#input-texto-nota-interna');
    if ($textarea.length) {
        const textoAtual = $textarea.val().trim();
        if (textoAtual.length > 0) {
            $textarea.val(textoAtual + "\n\n" + textoFinal);
        } else {
            $textarea.val(textoFinal);
        }

        // Fechar Modal de Seleção
        const modalEl = document.getElementById('modal-selecionar-resposta-rapida');
        if (modalEl) {
            const inst = M.Modal.getInstance(modalEl);
            if (inst) inst.close();
        }

        // Ajustar visual e focar
        $textarea.trigger('change').focus();
        if (typeof M !== 'undefined' && M.textareaAutoResize) {
            M.textareaAutoResize($textarea);
        }
        M.toast({ html: '⚡ Resposta rápida inserida no campo de texto!', classes: 'rounded green' });
    } else {
        M.toast({ html: 'Selecione uma ocorrência para colar a resposta rápida.', classes: 'rounded orange' });
    }
};

// 6. Gerenciamento de Modelos (CRUD)
window.abrirModalGerenciarRespostas = function() {
    const modalSel = document.getElementById('modal-selecionar-resposta-rapida');
    if (modalSel) {
        const instSel = M.Modal.getInstance(modalSel);
        if (instSel) instSel.close();
    }

    const modalGer = document.getElementById('modal-gerenciar-respostas-rapidas');
    if (!modalGer) return;
    const instGer = M.Modal.getInstance(modalGer) || M.Modal.init(modalGer);
    instGer.open();

    limparFormRespostaRapida();
    renderizarTabelaGerenciarRespostas();
};

window.voltarParaSelecaoRespostas = function() {
    const modalGer = document.getElementById('modal-gerenciar-respostas-rapidas');
    if (modalGer) {
        const instGer = M.Modal.getInstance(modalGer);
        if (instGer) instGer.close();
    }
    abrirModalRespostasRapidas();
};

window.renderizarTabelaGerenciarRespostas = function() {
    const $tbody = $('#tbody-tabela-respostas-rapidas');
    if (!cacheRespostasRapidas || cacheRespostasRapidas.length === 0) {
        $tbody.html('<tr><td colspan="5" style="text-align:center; color:#888; padding:20px;">Nenhum modelo cadastrado.</td></tr>');
        return;
    }

    let rowsHtml = '';
    cacheRespostasRapidas.forEach(function(r) {
        const previa = (r.texto || '').replace(/</g, '&lt;').replace(/>/g, '&gt;').substring(0, 80) + ((r.texto || '').length > 80 ? '...' : '');
        rowsHtml += `
            <tr>
                <td style="text-align:center; font-weight:600; color:#666;">${r.ordem || 0}</td>
                <td style="font-weight:600; color:#212529;">${r.titulo}</td>
                <td><span style="background:#e9ecef; color:#495057; padding:2px 8px; border-radius:4px; font-size:0.75rem; font-weight:600;">${r.categoria || 'Geral'}</span></td>
                <td style="color:#555; font-size:0.8rem;">${previa}</td>
                <td style="text-align:center; white-space:nowrap;">
                    <button type="button" class="btn-flat btn-small" onclick="editarRespostaRapidaModal(${r.id})" title="Editar modelo" style="padding:0 4px; color:#1a73e8;">
                        <i class="material-icons tiny">edit</i>
                    </button>
                    <button type="button" class="btn-flat btn-small" onclick="excluirRespostaRapidaAjax(${r.id})" title="Excluir modelo" style="padding:0 4px; color:#d32f2f;">
                        <i class="material-icons tiny">delete</i>
                    </button>
                </td>
            </tr>
        `;
    });
    $tbody.html(rowsHtml);
};

window.limparFormRespostaRapida = function() {
    $('#crud-resp-id').val('0');
    $('#crud-resp-titulo').val('');
    $('#crud-resp-categoria').val('');
    $('#crud-resp-ordem').val('10');
    $('#crud-resp-texto').val('');
    $('#lbl-btn-salvar-resp').text('Salvar Modelo');
    $('#form-resp-titulo-acao').html('<i class="material-icons tiny orange-text text-darken-3">add_circle</i> Cadastrar Novo Modelo');
    $('#btn-limpar-form-resp').hide();
};

window.editarRespostaRapidaModal = function(id) {
    const item = cacheRespostasRapidas.find(r => parseInt(r.id) === parseInt(id));
    if (!item) return;

    $('#crud-resp-id').val(item.id);
    $('#crud-resp-titulo').val(item.titulo);
    $('#crud-resp-categoria').val(item.categoria);
    $('#crud-resp-ordem').val(item.ordem || 10);
    $('#crud-resp-texto').val(item.texto);

    $('#lbl-btn-salvar-resp').text('Atualizar Modelo');
    $('#form-resp-titulo-acao').html('<i class="material-icons tiny blue-text">edit</i> Editando Modelo: ' + item.titulo);
    $('#btn-limpar-form-resp').show();

    // Scroll suave até o topo do formulário
    $('#modal-gerenciar-respostas-rapidas .modal-content').scrollTop(0);
};

window.inserirTagNoTextoCrud = function(tag) {
    const textarea = document.getElementById('crud-resp-texto');
    if (!textarea) return;
    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const val = textarea.value;
    textarea.value = val.substring(0, start) + tag + val.substring(end);
    textarea.focus();
    textarea.selectionStart = textarea.selectionEnd = start + tag.length;
};

window.salvarRespostaRapidaAjax = function(e) {
    e.preventDefault();
    const id = parseInt($('#crud-resp-id').val()) || 0;
    const titulo = $('#crud-resp-titulo').val().trim();
    const categoria = $('#crud-resp-categoria').val().trim();
    const ordem = parseInt($('#crud-resp-ordem').val()) || 0;
    const texto = $('#crud-resp-texto').val().trim();
    const $btn = $('#btn-salvar-crud-resp');

    if (!titulo || !texto) {
        M.toast({ html: 'Preencha o título e o texto do modelo.', classes: 'orange' });
        return;
    }

    $btn.prop('disabled', true).css('opacity', '0.7');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'salvar_resposta_rapida',
            id: id,
            titulo: titulo,
            categoria: categoria,
            ordem: ordem,
            texto: texto
        },
        dataType: 'json',
        success: function(res) {
            $btn.prop('disabled', false).css('opacity', '1');
            if (res && res.success) {
                M.toast({ html: res.message || 'Modelo salvo com sucesso!', classes: 'green' });
                limparFormRespostaRapida();
                carregarRespostasRapidasAjax(function() {
                    renderizarTabelaGerenciarRespostas();
                });
            } else {
                M.toast({ html: (res && res.message) ? res.message : 'Falha ao salvar modelo.', classes: 'red' });
            }
        },
        error: function(err) {
            $btn.prop('disabled', false).css('opacity', '1');
            console.error('[Respostas Rápidas] Erro ao salvar', err);
            M.toast({ html: 'Erro de conexão ao salvar modelo.', classes: 'red' });
        }
    });
};

window.excluirRespostaRapidaAjax = function(id) {
    const item = cacheRespostasRapidas.find(r => parseInt(r.id) === parseInt(id));
    const titulo = item ? item.titulo : 'este modelo';
    if (!confirm('Deseja realmente excluir o modelo "' + titulo + '"?')) return;

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'excluir_resposta_rapida',
            id: id
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.success) {
                M.toast({ html: 'Modelo excluído com sucesso!', classes: 'green' });
                carregarRespostasRapidasAjax(function() {
                    renderizarTabelaGerenciarRespostas();
                });
            } else {
                M.toast({ html: (res && res.message) ? res.message : 'Falha ao excluir modelo.', classes: 'red' });
            }
        },
        error: function(err) {
            console.error('[Respostas Rápidas] Erro ao excluir', err);
            M.toast({ html: 'Erro de conexão ao excluir modelo.', classes: 'red' });
        }
    });
};

// ==========================================
// VÍNCULO DE DUPLICIDADE (VDS)
// ==========================================

// Abrir Modal de Linkar Duplicidade
window.abrirModalLinkarDuplicidade = function(ocorrenciaId, protocolo) {
    if (!ocorrenciaId) {
        M.toast({ html: 'Nenhuma ocorrência selecionada.', classes: 'orange' });
        return;
    }

    $('#dup-oco-id').val(ocorrenciaId);
    $('#dup-oco-info-proto').text('#' + (protocolo || ocorrenciaId));
    $('#dup-alvo-protocolo').val('');
    $('#dup-motivo').val('Pedido duplicado');
    $('input[name="dup_tipo_relacao"][value="atual_duplicada"]').prop('checked', true);

    const $modal = $('#modal-linkar-duplicidade');
    if ($modal.length) {
        const instance = M.Modal.getInstance($modal[0]) || M.Modal.init($modal[0]);
        instance.open();
        setTimeout(function() {
            $('#dup-alvo-protocolo').focus();
        }, 200);
    }
};

// Submeter vínculo de duplicidade via AJAX
window.submeterLinkarDuplicidade = function() {
    const ocorrenciaId = parseInt($('#dup-oco-id').val());
    const alvoProtocolo = $.trim($('#dup-alvo-protocolo').val());
    const tipoRelacao = $('input[name="dup_tipo_relacao"]:checked').val() || 'atual_duplicada';
    const motivo = $.trim($('#dup-motivo').val()) || 'Pedido duplicado';
    const $btn = $('#btn-executar-linkar-dup');

    if (!alvoProtocolo) {
        M.toast({ html: 'Informe o protocolo ou ID da outra ocorrência.', classes: 'orange' });
        $('#dup-alvo-protocolo').focus();
        return;
    }

    $btn.prop('disabled', true).css('opacity', '0.7').html('<i class="material-icons tiny spin-icon left">sync</i> Salvando...');

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'linkar_duplicidade',
            ocorrencia_id: ocorrenciaId,
            alvo_protocolo: alvoProtocolo,
            tipo_relacao: tipoRelacao,
            motivo: motivo
        },
        dataType: 'json',
        success: function(res) {
            $btn.prop('disabled', false).css('opacity', '1').html('<i class="material-icons tiny">link</i> <span>Linkar Duplicidade</span>');

            if (res && res.success) {
                M.toast({ html: res.message || 'Duplicidade linkada com sucesso!', classes: 'green' });
                const $modal = $('#modal-linkar-duplicidade');
                if ($modal.length) {
                    const instance = M.Modal.getInstance($modal[0]);
                    if (instance) instance.close();
                }

                // Atualizar badge DUP na sidebar no item atual
                const $itemSide = $('#item-oco-' + ocorrenciaId);
                if ($itemSide.length && !$itemSide.find('.badge-dup-sidebar').length) {
                    $itemSide.find('.badge-tipo').after(' <span class="badge-dup-sidebar" style="background:#fff3e0; color:#e65100; font-size:0.7rem; font-weight:700; padding:1px 5px; border-radius:3px; border:1px solid #ffe0b2;" title="Chamado possui vínculo de duplicidade">🔗 DUP</span>');
                }

                // Recarregar o chat para exibir o alerta de duplicidade imediatamente
                if (typeof selecionarOcorrencia === 'function') {
                    selecionarOcorrencia(ocorrenciaId, null, null, false);
                }
            } else {
                M.toast({ html: (res && res.message) ? res.message : 'Falha ao linkar duplicidade.', classes: 'red' });
            }
        },
        error: function(err) {
            $btn.prop('disabled', false).css('opacity', '1').html('<i class="material-icons tiny">link</i> <span>Linkar Duplicidade</span>');
            M.toast({ html: 'Erro de conexão ao linkar duplicidade.', classes: 'red' });
        }
    });
};

// Desvincular duplicidade via AJAX
window.desvincularDuplicidadeAjax = function(linkId, ocorrenciaId) {
    if (!linkId) return;

    if (!confirm('Deseja realmente remover o vínculo de duplicidade desta ocorrência?')) {
        return;
    }

    $.ajax({
        url: 'index.php?pag=livroDeOcorrencias',
        type: 'POST',
        data: {
            is_ajax: 1,
            action: 'desvincular_duplicidade',
            link_id: linkId,
            ocorrencia_id: ocorrenciaId
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.success) {
                M.toast({ html: res.message || 'Vínculo de duplicidade removido com sucesso!', classes: 'green' });
                if (typeof selecionarOcorrencia === 'function' && ocorrenciaId) {
                    selecionarOcorrencia(ocorrenciaId, null, null, false);
                }
            } else {
                M.toast({ html: (res && res.message) ? res.message : 'Falha ao desvincular duplicidade.', classes: 'red' });
            }
        },
        error: function(err) {
            M.toast({ html: 'Erro de conexão ao desvincular duplicidade.', classes: 'red' });
        }
    });
};
</script>

<style>
.card-resp-item:hover {
    border-color: #ff9800 !important;
    box-shadow: 0 2px 8px rgba(255,152,0,0.18) !important;
    background: #fffdfa !important;
}
.chip-tag-var {
    transition: all 0.15s ease;
}
.chip-tag-var:hover {
    background: #0d6efd !important;
    color: #fff !important;
}
.tag-badge {
    transition: box-shadow 0.15s ease;
}
.tag-badge:hover {
    box-shadow: 0 0 0 1px rgba(0,0,0,0.18);
}
.btn-resp-icon {
    padding: 0 6px !important;
    height: 28px !important;
    line-height: 28px !important;
    border-radius: 4px !important;
    border: 1px solid #ced4da !important;
    background: #fff !important;
    color: #6c757d !important;
    transition: all 0.2s ease !important;
}
.btn-resp-icon:hover {
    background: #e9ecef !important;
}
.btn-resp-icon.active {
    background: #6c757d !important;
    color: #fff !important;
    border-color: #6c757d !important;
}
.btn-resp-icon.active-sindico {
    background: #dc3545 !important;
    color: #fff !important;
    border-color: #dc3545 !important;
}
.btn-resp-icon.active-sub {
    background: #6f42c1 !important;
    color: #fff !important;
    border-color: #6f42c1 !important;
}
.spin-icon {
    animation: spin 0.8s linear infinite;
}
@keyframes spin {
    100% { transform: rotate(360deg); }
}
</style>
