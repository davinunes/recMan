# Walkthrough: Correção da Visão Prática (Não Lidos VDS) e Restauração do Polling de 1 Minuto

- **Data:** 2026-12-01
- **Status:** Concluído

---

## O Que Estava Acontecendo (Causa Raiz)

1. **Ordenação `order=asc` + `limit=10` mascarando chamados novos:**
   - A função `vds_get_ocorrencias_pratico()` consultava `/ocorrencia?page=1&limit=10&sortBy=dtExibicao&order=asc&Lida=0&Caixa=0`.
   - Com **41 chamados não lidos** na VDS, a Página 1 trazia **sempre os mesmos 10 chamados mais antigos**, enquanto os chamados novos ficavam nas últimas páginas (páginas 4 e 5) — dando a impressão exata de um cache travado.
   - O app oficial da VDS utiliza `order=desc`, `limit=20`, `Tipo=` e `Condominio.Uuid`.

2. **Polling de 1 minuto havia sido removido no commit `0935edd4`:**
   - Quando a lista prática voltou a consultar direto a API com paginação progressiva, o `dispararVdsBackgroundSync` (de 60s) foi substituído por `carregarProximaPaginaPratico()`, que rodava **apenas uma vez** ao abrir a página e parava assim que `vdsHasMore` virava `false` (inclusive abortando na primeira oscilação da VDS). Por isso a requisição periódica não aparecia mais no DevTools.

---

## Alterações Realizadas

1. **[classes/vds_ocorrencia_service.php](file:///d:/dev/github/recMan/classes/vds_ocorrencia_service.php)**
   - `vds_get_ocorrencias_pratico()` alinhada ao endpoint oficial da VDS: `page={page}&limit=20&sortBy=dtExibicao&order=desc&Caixa=0&Lida=0&Tipo=&Condominio.Uuid={condominioUuid}`, trazendo os **20 chamados não lidos mais recentes** logo na Página 1.
   - `vds_persist_item_local()` blindada contra colisão por campos vazios e valores fora do `ENUM` de `bloco`.
   - Timeout de `vds_marcar_como_lido()` ajustado para `12s` para evitar falso timeout seguido de toggle reverso por `vds_flush_pending_reads()`.

2. **[vds_sync_async.php](file:///d:/dev/github/recMan/vds_sync_async.php)**
   - Adicionado `session_write_close()` imediato (evita travar a sessão PHP em chamadas simultâneas) e cabeçalhos `Cache-Control: no-store`.
   - Enriquecimento completo dos cards com `delays`, notas internas e badges de duplicidade (`🔗 DUP`).

3. **[livroDeOcorrencias.php](file:///d:/dev/github/recMan/livroDeOcorrencias.php)**
   - Carga inicial SSR em `visao=pratico` atualizada para `20` itens (`order=desc`), seguida do carregamento progressivo das demais páginas com até 3 retentativas automáticas em caso de lentidão da VDS.
   - **Restaurado o polling recorrente de 60 segundos (`verificarNovosPratico60s`)** em `vds_sync_async.php?mode=poll&page=1&limit=20` (com disparo imediato via `visibilitychange` ao voltar para a aba após 1 min): novos chamados não lidos entram automaticamente no topo da categoria correspondente com Toast informativo, badge visual `Auto 1m` no cabeçalho da lista e atualização do horário `Sync: HH:MM:SS`.
   - **Contadores imunes a grupos recolhidos:** trocado `.item-oco:visible` por classes explícitas (`.oco-removido-lido` e `.oco-oculto-filtro`), evitando que categorias colapsadas no `localStorage` ou a visualização mobile zerem os badges de contagem.

---

## Como Validar no Servidor
1. Faça o deploy/push para o servidor remoto e abra `index.php?pag=livroDeOcorrencias&visao=pratico`.
2. Verifique na barra **DIAGNÓSTICO VDS (PRÁTICO)** que os 20 não lidos mais recentes carregam de imediato na Página 1 e o contador `Carregados` avança até alcançar `Total Regs` (ex.: `41`).
3. Na aba **Network (XHR/Fetch)** do navegador, observe:
   - Logo após abrir: chamadas `vds_sync_async.php?mode=page&page=2&limit=20...` carregando o restante da fila.
   - A cada **60 segundos**: chamada `vds_sync_async.php?mode=poll&page=1&limit=20...` verificando novos não lidos sem bloquear a navegação.
