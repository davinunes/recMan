# Walkthrough: Correção de Distorção no Tempo de Resolução e Busca Inteligente por ID vs Protocolo

**Data:** 28/11/2026  
**Status:** Concluído e verificado

---

## 1. Problema Abordado

Ocorrências como a do Protocolo `012175` apresentavam tempos de atendimento distorcidos (ex: *"Resolvido em 55 dias"* e *"Abertura: 2026-10-02 12:39:45"*), enquanto os eventos reais no chat demonstravam abertura e encerramento em menos de 15 horas (entre 26/11/2026 20:28 e 27/11/2026 11:01).

---

## 2. Implementações Realizadas

### A. Diferenciação Inteligente por Tamanho: ID (>= 8 dígitos) vs Protocolo (<= 7 dígitos)
- **Arquivo modificado:** `classes/vds_ocorrencia_service.php` (`vds_get_ocorrencia_detalhe()` e `vds_atualizar_ocorrencia_por_protocolo()`).
- **Comportamento:**
  - Protocolos na VDS possuem tipicamente entre 4 e 6 dígitos (máximo 7).
  - IDs internos do sistema/VDS possuem 8 ou mais dígitos.
  - Ao receber um identificador de 8+ dígitos numéricos, a consulta busca especificamente pelos endpoints e parâmetros de ID (`/ocorrencia/{id}` e `ocorrenciaId={id}`), não consultando o parâmetro `Protocolo=`.

### B. Validação Estrita de Correspondência (Fim da Contaminação Cruzada)
- Se a API da VDS retornar uma lista geral ao não localizar um identificador, o sistema percorre os registros retornados e **só aceita** aquele cujo `protocolo` ou `ocorrenciaId` coincide estritamente com o buscado.
- Caso não haja correspondência, o resultado é descartado com aviso de log, impedindo que chamados antigos sejam sobrescritos com dados remotos de chamados recentes.

### C. Prioridade do `dthora` no Cálculo de Delays
- **Arquivos modificados:** `classes/vds_ocorrencia_service.php` (`vds_calcular_delays_ocorrencia()`) e `classes/vds_auditoria_service.php` (`vds_auditoria_analisar_chamado()`).
- O timestamp de abertura do chamado passa a priorizar o campo `dthora` (ou `dtini`) gravado no `dados_json` da VDS, que é a data/hora oficial e imutável de criação da ocorrência na API remota.
- Adicionada validação com o primeiro evento remoto registrado.

### D. Auto-cura da Abertura no Banco Local
- Nas rotinas `vds_persist_item_local()`, `vds_atualizar_ocorrencia_por_protocolo()` e ao abrir os detalhes do chamado no chat (`vds_carregar_detalhe_ocorrencia()`), o sistema verifica se a coluna `abertura` no banco difere da abertura real calculada via `dthora` e a corrige automaticamente no MySQL.
