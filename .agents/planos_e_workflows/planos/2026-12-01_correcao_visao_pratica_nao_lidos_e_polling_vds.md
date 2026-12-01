# Plano de Implementação: Correção da Visão Prática (Não Lidos VDS) e Restauração do Polling de 60s

- **Data:** 2026-12-01
- **Objetivo:** Corrigir o carregamento de chamados não lidos na Visão Prática (`index.php?pag=livroDeOcorrencias&visao=pratico`) alinhando os parâmetros de consulta ao app oficial da VDS (`order=desc`, `limit=20`, `Condominio.Uuid`) e restaurar a verificação assíncrona automática a cada 1 minuto.

---

## Arquivos Modificados

1. **[classes/vds_ocorrencia_service.php](file:///d:/dev/github/recMan/classes/vds_ocorrencia_service.php)**
   - Alterar `vds_get_ocorrencias_pratico()` de `order=asc&limit=10` para `order=desc&limit=20&Caixa=0&Lida=0&Tipo=&Condominio.Uuid={uuid}`.
   - Adicionar `Referer` e `Cache-Control: no-cache` nas requisições cURL.
   - Proteger `vds_persist_item_local()` contra colisões em chaves vazias e validar valores do `ENUM` da coluna `bloco`.
   - Elevar o timeout do `PUT /ocorrencia/leitura/{uuid}` de 5s para 12s para evitar re-toggle acidental na fila pendente.

2. **[vds_sync_async.php](file:///d:/dev/github/recMan/vds_sync_async.php)**
   - Liberar imediatamente o lock de sessão com `session_write_close()`.
   - Definir cabeçalhos HTTP `Cache-Control: no-store, no-cache, must-revalidate`.
   - Padronizar `limit=20`, diferenciar `mode=page` e `mode=poll`, e anexar `delays` + `has_dup` aos itens retornados.

3. **[livroDeOcorrencias.php](file:///d:/dev/github/recMan/livroDeOcorrencias.php)**
   - Ajustar carga inicial SSR da Visão Prática para `limit=20`.
   - Tornar `carregarProximaPaginaPratico()` resiliente (até 3 tentativas em caso de timeout na VDS).
   - Implementar `verificarNovosPratico60s()` rodando a cada 60 segundos (`mode=poll`), inserindo novos não lidos no topo da respectiva categoria (`prepend: true`), atualizando contadores e exibindo alerta Toast.
   - Sincronizar os contadores por categoria (`.cnt-grupo-badge`) ao marcar/desmarcar leitura via AJAX.

4. **[.agents/skills/vds_api_v8/SKILL.md](file:///d:/dev/github/recMan/.agents/skills/vds_api_v8/SKILL.md)**
   - Atualizar a assinatura documentada do endpoint de não lidos da VDS.
