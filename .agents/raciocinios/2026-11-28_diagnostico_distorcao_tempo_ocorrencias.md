# Diagnóstico: Distorção no Tempo de Resolução e Abertura de Ocorrências

**Data:** 28/11/2026  
**Contexto:** Ocorrência Protocolo 012175 exibindo "Resolvido em 55 dias" e "Abertura: 2026-10-02 12:39:45", enquanto os eventos reais no chat ocorreram entre 26/11/2026 20:28 e 27/11/2026 11:01 (menos de 1 dia).

---

## 1. Evidências do Payload e Imagem

1. **Payload JSON fornecido:**
   - `ocorrencia_id`: `"55348767"`
   - `local.id`: `55348767`
   - `local.abertura`: `"2026-10-02 12:39:45"`
   - `local.mes`: `10`
   - `local.resolvido`: `1`
   - `local.protocolo_vds`: `"012175"`
   - `local.uuid_remoto`: `"2dec19ef-d91b-4792-8052-291b5ecf0b1b"`
   - `dados_json`:
     ```json
     {
       "ocorrenciaId": 58287019,
       "uuid": "2dec19ef-d91b-4792-8052-291b5ecf0b1b",
       "protocolo": "012175",
       "dthora": "26/11/2026 20:28:45",
       "dtUpdate": "27/11/2026 11:01:07",
       "dtExibicao": "27/11/2026 11:01:07",
       "mensagem": "Informo que as 20:03 o morador da unidade 812-F Udisnei Moreira de Andrade passou a sua facial para um visitante..."
     }
     ```
   - `delays`:
     - `ts_abertura`: `1790955585` (02/10/2026 12:39)
     - `ts_ultima_interacao`: `1795788067` (27/11/2026 11:01)
     - `dias_resolucao`: `55`
     - `texto_resolucao`: `"Resolvido em 55 dias"`

2. **Mensagens reais no Feed do Chat (Screenshot):**
   - 1ª Interação (Porteiro Marcelo Gonçalves): `26/11/2026 20:28`
   - 2ª Interação (TV Condomínio Marcos Carlos): `27/11/2026 11:01`
   - E-mail associado: `27 Nov 2026 14:00:18 +0000`
   - Tempo decorrido real: **14 horas e 33 minutos** (< 1 dia).

---

## 2. Investigação da Causa Raiz

### Causa Raiz 1: Associação Indevida de Registro Legado por Falta de Validação de Protocolo
No arquivo `classes/vds_ocorrencia_service.php`, função `vds_get_ocorrencia_detalhe()`:
- Quando uma requisição busca uma ocorrência local sem `uuid_remoto`, ela faz uma busca remota na API VDS:
  `GET /ocorrencia?page=1&limit=20&sortBy=dtExibicao&order=desc&Lida=9&Caixa=0&Protocolo={protoSearch}`
- Caso `$protoSearch` seja um ID legado (ex: `55348767`) ou inválido na VDS, o endpoint da VDS não encontra o protocolo e retorna a lista das ocorrências recentes do condomínio ordenadas por `dtExibicao DESC`.
- O código PHP executava:
  ```php
  if (!empty($regsSearch[0])) {
      $item = $regsSearch[0];
      ...
      if ($ocorrencia) {
          $stmtUp = mysqli_prepare($link, "UPDATE ocorrencias SET uuid_remoto = ?, protocolo_vds = ?, oco_tipo = ?, bloco = IFNULL(?, bloco), unidade = IFNULL(?, unidade), dados_json = ? WHERE id = ?");
          mysqli_stmt_bind_param($stmtUp, "ssisssi", $realUuid, $realProtocolo, $ocoTipo, $blocoReal, $unidadeReal, $jsonEnc, $ocorrencia['id']);
      }
  }
  ```
- **O defeito:** O código **não validava** se `$item['protocolo']` era estritamente igual ao `$protoSearch` buscado.
- **Consequência:** A linha `id = 55348767` (criada em 02/10/2026) foi sobrescrita com o `uuid_remoto` e `protocolo_vds` da ocorrência mais recente da VDS (`012175`, `ocorrenciaId: 58287019`), mas o campo `abertura` permaneceu `2026-10-02 12:39:45`.

### Causa Raiz 2: Campo `abertura` Não é Atualizado nas Rotinas de UPSERT / Sincronização
Em `vds_persist_item_local()`:
- O comando `UPDATE ocorrencias` atualiza `uuid_remoto`, `protocolo_vds`, `status`, `dados_json`, `data_ultima_mensagem`, etc., porém **omite** o campo `abertura`.
- Se um registro existente tiver sido criado com a data incorreta ou vinculado incorretamente, o campo `abertura` nunca é corrigido a partir do `dthora` da VDS.

### Causa Raiz 3: Falha no Algoritmo de Cálculo de Delay (`vds_calcular_delays_ocorrencia`)
Em `classes/vds_ocorrencia_service.php`:
```php
// 1. Timestamp de Abertura
$tsAbertura = null;
if (!empty($local['abertura'])) {
    $tsAbertura = vds_parse_datetime_to_timestamp($local['abertura']);
}

$dadosJson = !empty($local['dados_json']) ? ... : [];

if (!$tsAbertura && !empty($dadosJson['abertura'])) {
    $tsAbertura = vds_parse_datetime_to_timestamp($dadosJson['abertura']);
}
if (!$tsAbertura && !empty($dadosJson['dtExibicao'])) {
    $tsAbertura = vds_parse_datetime_to_timestamp($dadosJson['dtExibicao']);
}
```
1. Confia cegamente em `$local['abertura']`, mesmo se o registro tiver sido corrompido ou destoar completamente dos eventos reais.
2. No fallback de `dadosJson`, busca `dadosJson['abertura']` (que não existe na VDS) e pula para `dtExibicao` (que é a última mensagem). A VDS armazena a abertura em **`dthora`** (ou `dtini`).
3. Não checa a data do primeiro evento da ocorrência (`eventosRemotos`).

---

## 3. Plano de Correção

1. **Corrigir `vds_get_ocorrencia_detalhe`:**
   Adicionar validação mandatória comparando se `$item['protocolo']` ou `$item['ocorrenciaId']` coincide com o protocolo/ID pesquisado antes de atualizar o registro local.
2. **Corrigir `vds_calcular_delays_ocorrencia`:**
   - Checar `dadosJson['dthora']` e `dadosJson['dtini']`.
   - Se houver `dthora` no payload remoto ou nos eventos e a data `$local['abertura']` for flagrantemente anterior à criação real da VDS ou ao primeiro evento, priorizar a data real de criação (`dthora` ou primeiro evento).
3. **Auto-cura no `vds_persist_item_local`:**
   Ao encontrar a ocorrência correspondente, sincronizar o campo `abertura` com o `dthora` do payload da VDS se este estiver preenchido e diferir do local.
4. **Instruções para o Usuário:**
   Explicar detalhadamente o motivo da distorção e apresentar como solucionar tanto no código quanto no registro pontual afetado no banco.
