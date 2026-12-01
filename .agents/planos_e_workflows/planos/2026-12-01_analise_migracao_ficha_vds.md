# Análise: migrar para `/ficha` da VDS v8?

## O que usamos hoje (tela de recurso / aceleradores)
| Função (`classes/vds_acesso_service.php`) | Endpoint | Chamadores |
|---|---|---|
| `vds_resolve_bloco_unidade_uuid` | cache `vds_uuid_mapping`; miss → `GET /bloco` + `GET /unidade?bloco.uuid=` | todas as funções por unidade |
| `vds_get_moradores_unidade` | `GET /morador?Unidade.Uuid=&Combo=true...` | `metodo.php:1121`, `ajax_aceleradores.php:40` |
| `vds_get_veiculos_unidade` | `GET /veiculo?Unidade.Uuid=` | `metodo.php:1126`, `ajax_aceleradores.php:45` |
| `vds_get_morador_detalhe` | `GET /morador/{uuid}` | `metodo.php:1485`, `vds_buscar_unidades_por_email` (1 chamada por resultado de busca) |
| `vds_busca_generica` | `GET /registros` | busca por e-mail/placa |

Cada função resolve UUID (cache local, 0 chamadas HTTP no caso comum) e faz **1 cURL sequencial**. Em `detalheRecurso` (metodo.php) moradores + veículos = 2 chamadas sequenciais, entre várias outras (boletos, visitantes, liberações, eventos...).

## O que a `/ficha` entrega
`GET /ficha/APARTAMENTO/{unidadeUuid}` retorna numa chamada: unidade, garagens, moradores (nome, foto, categoria), pets, automóveis (placa/marca/modelo/cor/`moradorUuid`) e `acoes`.

## Comparação
| Item | Atual | `/ficha` | Veredito |
|---|---|---|---|
| Moradores (nome, foto, tipo) | ✅ `/morador` | ✅ (`categoria`) | equivalente |
| **Inadimplência** (`unidade.inadimplente`) | ✅ | ❌ **não vem** | **bloqueia substituição** |
| Veículos: placa/marca/modelo/cor | ✅ | ✅ | equivalente |
| Veículos: `status` ativo, `dthora`, `proprietario`, `observacao`, `portadorNecessidade`, `integrado` | ✅ (usados na UI) | ❌ (vêm `null`) | **perde dados** |
| Garagens | ❌ | ✅ | **novo** |
| Pets | ❌ | ✅ | **novo** |
| Atestado de saúde | ❌ | só boolean (foco MORADOR) | marginal |
| CPF/RG/contato/endereço (`/morador/{uuid}`) | ✅ | ❌ | não substitui |
| Payload | enxuto | + `acoes` (inútil p/ nós) | neutro |

## Conclusão
- **Substituir não compensa:** a `/ficha` perde inadimplência e metadados de veículo, que já usamos. Como o cache de UUID já elimina o custo de resolução, a economia seria de 1 cURL (~100-300ms) por carga da tela — e teríamos que manter `/morador` para a inadimplência. Ganho de velocidade ≈ nulo.
- **Vale como complemento (novos dados):** garagens e pets da unidade (hoje inexistentes no sistema) com 1 chamada — bom candidato a card "Ficha da unidade" nos aceleradores, carregado sob demanda via AJAX (não bloqueia o carregamento da tela).
- **Onde `/ficha` pode acelerar:** nada atual. Em `vds_buscar_unidades_por_email`, o gargalo é N × `/morador/{uuid}`; `/ficha` não ajuda (não devolve unidade/bloco do morador de forma estruturada no foco MORADOR... na verdade devolve `registros[APARTAMENTO]` com bloco+nome, o que **permite obter bloco/unidade sem PII**, mas continua 1 chamada por morador — sem ganho de contagem).
- **Maior ganho de performance real (fora do escopo `/ficha`):** paralelizar os cURLs de `detalheRecurso` com `curl_multi` e/ou carregar blocos (moradores, veículos, visitantes...) via AJAX lazy, já que são independentes.

## Pendências / próximos passos sugeridos
1. (Opcional) Card de garagens/pets via `GET /ficha/APARTAMENTO/{unidadeUuid}` sob demanda.
2. Investigar `RECURSO` e `locadoPara/locadoDe` (garagem alugada) e o `status`/`dthora` do veículo.
3. Avaliar `curl_multi` em `detalheRecurso`.
