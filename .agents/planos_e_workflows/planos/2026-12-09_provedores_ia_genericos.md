# Plano: Provedores de IA genéricos (OpenAI / Anthropic / Gemini) com fallback e balanceamento

## Situação atual
- `metodo.php` (case de sugestão de parecer, ~L600-850): chamada Gemini hardcoded (`generativelanguage.googleapis.com`, `responseSchema`, `thinkingConfig`), fallback apenas entre 2 modelos Gemini.
- `metodo.php` `probeModelosGemini` (~L505): lista modelos do Gemini.
- `palco/configuracoes_ia.php`: UI só com chave/modelo Gemini; config via `getConfigSistema('gemini_*')`.
- Prompts (`gemini_prompt_main`, `gemini_desc_*`) são independentes do provedor e serão reaproveitados.

## Resposta: sim, e a abordagem genérica é a melhor
Coarena (e a maioria dos serviços) expõe 2 formatos: OpenAI (`{base}/chat/completions`, `{base}/models`) e Anthropic (`{base}/v1/messages`). Basta um cadastro de provedores com um "tipo de API" e um adaptador por tipo.

## Modelo de dados (nova tabela `ia_provedor`; confirmar DDL com skill `consultar_estrutura_banco` antes)
| coluna | descrição |
|---|---|
| id | PK |
| nome | rótulo (ex.: Coarena, Gemini principal) |
| tipo_api | `openai` \| `anthropic` \| `gemini` |
| base_url | ex.: `https://coarena.ai/api/v1` (openai) / `https://coarena.ai/api` (anthropic) |
| api_key | chave (nunca exibida completa na UI; idealmente criptografada) |
| modelo | modelo escolhido |
| prioridade | ordem no fallback |
| peso | peso no balanceamento |
| ativo | 0/1 |
| timeout_s | padrão 60 |
| ultimo_erro / falhas_consecutivas / cooldown_ate | saúde (circuit breaker simples) |

Migration em `migrates/` (script PHP, padrão do projeto). Migrar a config atual `gemini_api_key`/`gemini_modelo` para 1 linha `tipo_api=gemini`.

## Camada de código: `classes/ia_service.php`
- `iaListarModelos($provedor)`: GET `{base}/models` (openai; Anthropic usa `{base}/v1/models`, com `x-api-key` e `anthropic-version`; gemini mantém o atual). Substitui/generaliza `probeModelosGemini` -> novo case `probeModelosProvedor`.
- `iaGerarJson($provedor, $prompt, $schema)`: adaptadores:
  - **openai**: POST `/chat/completions`, `Authorization: Bearer`, `response_format: {type: json_object}` (ou json_schema se suportado).
  - **anthropic**: POST `/v1/messages`, `x-api-key`, `anthropic-version: 2023-06-01`, `max_tokens`; JSON garantido via instrução no prompt (+ tool use opcional).
  - **gemini**: código atual extraído.
  - Como nem todo provedor garante JSON estrito: incluir o schema no texto do prompt, extrair JSON tolerante (remover cercas ```), validar as 5 chaves obrigatórias.
- `iaSelecionarOrdem()`: estratégia configurável (`ia_estrategia` em config_sistema):
  - `fallback`: por prioridade.
  - `balanceado`: sorteio ponderado por peso entre ativos fora de cooldown, restante como fallback.
  - Provedor com 429/5xx/timeout: incrementa falhas e entra em cooldown (ex.: 60s, e 5 falhas -> 10min).
- `iaGerarComFallback($prompt, $schema)`: itera na ordem, retorna `{success, suggestions, provedor_usado, modelo, erros[]}`.

## Alterações em arquivos existentes
1. `metodo.php`: o case de sugestão (~L642-850) passa a chamar `iaGerarComFallback`; a montagem do prompt (L668-715) permanece. Se não houver provedores cadastrados, usa o legado Gemini (compatibilidade).
2. `palco/configuracoes_ia.php`: nova seção "Provedores de IA": tabela CRUD (nome, tipo, URL base, chave, botão "Buscar modelos" que preenche o select, prioridade, peso, ativo, botão "Testar"), seletor de estratégia (fallback/balanceado). Escapar saídas com `htmlspecialchars`, prepared statements.
3. Opcional: registrar `provedor_usado`/modelo na resposta e mostrar na UI do parecer ("sugerido por Coarena/modelo X").

## Segurança
- Chaves não são retornadas ao front (mostrar só prefixo); validar `base_url` (https, bloquear IPs internos/localhost para evitar SSRF; hoje o código usa `CURLOPT_SSL_VERIFYPEER=false` - o novo deve manter verificação ativa).
- Dados do recurso (moradores) vão a terceiros: avisar na UI que provedores gratuitos podem reter dados (LGPD) - considerar anonimizar unidade/nomes no prompt para provedores marcados como "não confiável".

## Observações sobre Coarena
- "Free Model API": possíveis limites de taxa, qualidade variável e sem SLA -> bom como fallback, não como primário.
- O endpoint `/feedback` é opcional (avaliar resposta); pode ser fase 2 (botão 👍/👎 na sugestão).

## Fases
1. Migration + `classes/ia_service.php` (adaptadores + fallback), refatorar o case de sugestão.
2. UI de provedores + buscar modelos + testar.
3. Balanceamento ponderado + cooldown/saúde.
4. (Opcional) feedback Coarena e anonimização.
