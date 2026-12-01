# Raciocínio de Diagnóstico: Visão Prática (`visao=pratico`) Aparentando Cache Congelado e Ausência do Polling de 1 Minuto

- **Data:** 2026-12-01
- **Tópico:** Investigação e correção da listagem de não lidos na Visão Prática (`livroDeOcorrencias.php?visao=pratico`) e restauração do ciclo AJAX de 60 segundos (`vds_sync_async.php`).

---

## 1. Sintomas Relatados pelo Usuário
1. Ao abrir `index.php?pag=livroDeOcorrencias&visao=pratico`, a lista lateral aparentava ser um **cache congelado**, não exibindo os novos chamados não lidos recém-abertos na VDS.
2. Os chamados novos apareciam normalmente na **Visão Analítica** (`visao=analitico`) e também quando pesquisados diretamente pelo número de protocolo (`?protocolo=...`).
3. Na aba Network do navegador, não era mais vista a requisição AJAX periódica de **1 em 1 minuto** que verificava novos chamados não lidos.
4. Na inspeção real do app oficial da VDS, a requisição atual executada pelo frontend deles é:
   ```
   GET https://apiv8.vds.app.br/ocorrencia?page=1&limit=20&sortBy=dtExibicao&order=desc&Caixa=0&Lida=0&Tipo=&Condominio.Uuid={condominioUuid}
   ```
   retornando `"totalRegs": 41, "page": 1, "limit": 20`.

---

## 2. Causas Raiz Identificadas (Código + Histórico Git)

### Causa Raiz 1: Ordenação Invertida (`order=asc` + `limit=10`) em `vds_get_ocorrencias_pratico()`
- Em `classes/vds_ocorrencia_service.php`, a função `vds_get_ocorrencias_pratico()` montava a URL:
  `/ocorrencia?page={$page}&limit=10&sortBy=dtExibicao&order=asc&Lida=0&Caixa=0`
- Com `totalRegs = 41`, pedir `order=asc` com `limit=10` fazia com que a **Página 1 (SSR)** trouxesse **sempre os 10 chamados não lidos MAIS ANTIGOS** da conta na VDS, enquanto os chamados **novos** ficavam nas últimas páginas (páginas 4 e 5).
- Enquanto isso, o app oficial da VDS utiliza **`order=desc`**, **`limit=20`**, `Tipo=` e **`Condominio.Uuid={uuid}`**, trazendo os mais recentes imediatamente na Página 1.

### Causa Raiz 2: Remoção Acidental do Loop de 60s no Commit `0935edd4` + Interrupção Silenciosa de Páginas
- No commit `a433a63b`, havia a rotina `dispararVdsBackgroundSync()` com `setTimeout(..., 60000)` que consultava `vds_sync_async.php` a cada 1 minuto.
- No commit `0935edd4` (*"reverte a lista pratica para consulta direto na API"*), `dispararVdsBackgroundSync()` foi substituída por `carregarProximaPaginaPratico()`, que **apenas paginava `page=2..N` uma única vez na abertura da tela e encerrava definitivamente quando `vdsHasMore = false`**. Por isso não havia mais nenhum AJAX recorrente de 1 minuto na aba Network.
- Além disso, em `carregarProximaPaginaPratico()`, qualquer oscilação/timeout da VDS na página 2 ou 3 retornava `data.success = false` (com HTTP 200 do PHP), caindo em `else { vdsHasMore = false; }` e abortando silenciosamente o restante das páginas — travando a tela apenas nos 10 itens mais antigos da Página 1 (efeito idêntico a um cache estático).

### Causa Raiz 3: Lock de Sessão PHP em `vds_sync_async.php` e Timeout Curto no Toggle de Leitura
- `vds_sync_async.php` chamava `session_start()` sem executar `session_write_close()` antes das requisições cURL externas, retendo o lock de sessão durante chamadas à VDS e competindo com cliques do usuário na interface, além de não enviar headers `Cache-Control: no-store`.
- Em `vds_marcar_como_lido()`, o `PUT /ocorrencia/leitura/{uuid}` usava `CURLOPT_TIMEOUT => 5`. Como esse endpoint na VDS é um **toggle**, um falso timeout de 5s deixava `sincronizado_remoto = 0` localmente enquanto a VDS efetivava a leitura em segundo plano, fazendo o `vds_flush_pending_reads()` posterior disparar novo `PUT` e **desmarcar** o chamado de volta para não lido.

---

## 3. Solução Aplicada
1. **`classes/vds_ocorrencia_service.php`**:
   - Atualizado `vds_get_ocorrencias_pratico()` para `limit = 20`, `sortBy=dtExibicao&order=desc&Caixa=0&Lida=0&Tipo=&Condominio.Uuid={uuid}`, além de headers `Referer` e `Cache-Control: no-cache`.
   - Reforçada a query de localização em `vds_persist_item_local()` para nunca colidir com `id = 0` ou `uuid_remoto = ''`, e sanitizado o campo `bloco` contra o `ENUM('A','B','C','D','E','F','Z')`.
   - Ampliado o timeout de `vds_marcar_como_lido()` de `5s` para `12s`.
2. **`vds_sync_async.php`**:
   - Adicionado `session_write_close()` imediato após leitura de `$_SESSION`.
   - Adicionados headers HTTP anti-cache (`Cache-Control: no-store, no-cache, must-revalidate`) e suporte explícito aos modos `page` e `poll` (`limit=20`), enriquecendo cada item com `delays` (incluindo `max_nota_interna`) e `has_dup`.
3. **`livroDeOcorrencias.php`**:
   - Página 1 SSR na Visão Prática passa a carregar `limit = 20` com `order = desc` (os 20 não lidos mais recentes aparecem instantaneamente).
   - Paginação progressiva (`carregarProximaPaginaPratico`) ajustada para `limit = 20`, `cache: false`, e até 3 retentativas com backoff de 5s antes de desistir de uma página.
   - **Restaurado o loop automático de 60 segundos (`verificarNovosPratico60s`)** consultando `vds_sync_async.php?mode=poll&page=1&limit=20` (inclusive ao retornar à aba após >60s via `visibilitychange`): injeta novos chamados não lidos no topo de cada grupo (`prepend: true`), reexibe itens caso recebam nova interação na VDS, atualiza contadores/barra de diagnóstico em tempo real e notifica via Toast.
   - **Correção de Contadores com Grupos Colapsados**: substituído o seletor jQuery `:visible` (que zerava os badges de categorias recolhidas via `localStorage` ou ocultas no mobile) por classes explícitas de estado (`.oco-removido-lido` e `.oco-oculto-filtro`), mantendo a contagem exata em todas as categorias abertas ou fechadas e exibindo o badge de status vivo (`Auto 1m` / `Sincronizando...`).
