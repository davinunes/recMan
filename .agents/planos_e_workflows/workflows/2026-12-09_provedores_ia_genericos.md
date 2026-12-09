# Workflow: Provedores de IA genéricos (sugestão de parecer)

## Fluxo de chamada (`metodo.php` → `sugerirParecerIA`)
```mermaid
flowchart TD
    A[sugerirParecerIA] --> B[Monta prompt: recurso, artigo, comentários, voto]
    B --> C{Há provedor ativo em ia_provedor?}
    C -- não --> L[Fluxo legado Gemini: gemini_api_key / gemini_modelo]
    C -- sim --> D[iaGerarComFallback]
    D --> E[iaOrdenarProvedores: estratégia fallback ou balanceado]
    E --> F[Provedores aptos; em cooldown ficam por último]
    F --> G[iaGerarJson: adaptador openai / anthropic / gemini]
    G --> H{JSON válido com 5 campos?}
    H -- sim --> I[iaRegistrarResultado ok: zera falhas] --> R[Retorna suggestions + provedor + modelo]
    H -- não --> J[iaRegistrarResultado falha: cooldown] --> K{Há próximo provedor?}
    K -- sim --> G
    K -- não --> X[Retorna erros agregados]
```

## Adaptadores
| tipo_api | Modelos | Geração | Autenticação |
|---|---|---|---|
| openai | GET `{base}/models` | POST `{base}/chat/completions` (retry sem `response_format` se HTTP 400) | `Authorization: Bearer` |
| anthropic | GET `{base}/v1/models` | POST `{base}/v1/messages` | `x-api-key` + `anthropic-version` |
| gemini | GET `{base}/models` | POST `{base}/models/{m}:generateContent` (responseSchema) | `x-goog-api-key` |

## Cadastro (UI `palco/configuracoes_ia.php`)
1. Novo provedor → nome, tipo, URL base (https), chave, modelo, prioridade, peso, timeout, ativo.
2. "Buscar modelos" → `iaProbeProvedor` (usa a chave digitada ou a salva) → preenche datalist.
3. Salvar → `iaSalvarProvedor`: valida URL (SSRF), criptografa chave (AES-256-GCM), prepared statements.
4. Estratégia global: `ia_estrategia` em `config_sistema` (`fallback` | `balanceado`).

## Cooldown
- Falha: `min(600, 60 * (falhas_anteriores + 1))` s; 401/403: 600 s. Sucesso zera.

## Implantação
1. `php migrates/migrate_ia_provedor.php` (cria tabela, importa Gemini legado, define estratégia).
2. Definir `IA_ENC_KEY` em `classes/key.php` (fora do Git).
3. Cadastrar provedores (ex.: Coarena OpenAI `https://coarena.ai/api/v1`, Coarena Anthropic `https://coarena.ai/api`).

## Pendências / fase 2
- Anonimização do prompt para provedores de terceiros (LGPD).
- Integração com `POST /feedback` da Coarena (avaliar respostas).
