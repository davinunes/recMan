# Workflow: Provedores de IA genéricos (sugestão de parecer)

## Fluxo de chamada (`metodo.php` → `sugerirParecerIA`)
- Contexto montado no prompt: dados do recurso (bloco/unidade, defesa), resultado do voto, artigo da notificação, comentários dos conselheiros (com nomes de anexos, se houver), nomes dos anexos do recurso (`getAnexos`), diligências (`getDiligencias` com data, autor, status enviada/interna, texto e anexos) e, quando `ia_enviar_regimento_completo` != `'0'` (padrão ativo), o JSON minificado de `regimento/database.json` (~114 KB).
- Toggle na UI em `palco/configuracoes_ia.php` (`#iaEnviarRegimentoCompleto`) permite ativar/desativar o envio completo do regimento sem editar código.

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

## Chave mestra de criptografia (`iaChaveMestra`)
Ordem de busca (a primeira encontrada vence; o valor passa por SHA-256):
1. Constante `IA_ENC_KEY` em `classes/key.php` (fora do Git).
2. Variável de ambiente `IA_ENC_KEY` (`getenv` / `$_SERVER`).
3. Arquivo apontado por `IA_ENC_KEY_FILE` (padrão Docker/Kubernetes secrets).
4. Fallback: derivada de `DB_PASSWORD` + `DB_DATABASE` (trocar a senha do banco invalida as chaves salvas).

Definir a chave ANTES de cadastrar provedores; trocá-la depois exige recadastrar as chaves.

### Debian (sem container)
```bash
sudo mkdir -p /etc/recman
openssl rand -base64 48 | sudo tee /etc/recman/ia.key >/dev/null
sudo chown root:www-data /etc/recman/ia.key && sudo chmod 640 /etc/recman/ia.key
```
- php-fpm: `env[IA_ENC_KEY_FILE] = /etc/recman/ia.key` em `/etc/php/<v>/fpm/pool.d/www.conf` + `systemctl reload php<v>-fpm`.
- Apache/mod_php: `SetEnv IA_ENC_KEY_FILE /etc/recman/ia.key` no vhost + `systemctl reload apache2`.
- Cron/CLI: `IA_ENC_KEY_FILE=/etc/recman/ia.key php script.php` (CLI não herda env do fpm/Apache).
- Container (futuro): montar o arquivo como secret e apontar `IA_ENC_KEY_FILE`; sem mudança de código.

## Implantação
1. Definir a chave mestra (acima).
2. `php migrates/migrate_ia_provedor.php` (cria tabela, importa Gemini legado, define estratégia).
3. Cadastrar provedores (ex.: Coarena OpenAI `https://coarena.ai/api/v1`, Coarena Anthropic `https://coarena.ai/api`).

## Feedback visual (`meu.js`, botão `#btnAjudaIA`)
- Resposta de `sugerirParecerIA` inclui `provedor` e `modelo` (legado: `Gemini (legado)` + modelo).
- Toast de sucesso exibe "Provedor/modelo: X · Y" (6 s) e chip persistente `#iaOrigemInfo` ao lado do botão: "Gerado por X · Y".
- Em erro, a mensagem lista cada provedor que falhou e o motivo.

## Observações de segurança
- Backup (`backup.php`) segue usando `DB_PASSWORD` (decisão: manter por ora).
- `gemini_api_key` legada permanece em texto puro em `config_sistema`; remover após validar a importação.

## Pendências / fase 2
- Anonimização do prompt para provedores de terceiros (LGPD).
- Integração com `POST /feedback` da Coarena (avaliar respostas).
