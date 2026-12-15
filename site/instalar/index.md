# Instalação no Coolify

O Fluxie Inbox roda como um único *Service* de Docker Compose no Coolify. Dentro dele ficam o app, o worker, o scheduler, o Reverb (tempo real), o WAHA (WhatsApp), o PostgreSQL, o Redis e o RustFS (mídia e backups). Os segredos e as senhas internas o Coolify gera sozinho.

![Tela de instalação do Fluxie Inbox pedindo o código de instalação](/imagens/instalar-claro.webp)

## Requisitos

- Coolify v4 em um servidor com Docker.
- Um domínio (ou subdomínio) apontando para o servidor, para o HTTPS funcionar.
- Cerca de 4 GB de memória ou mais no servidor, somando o Fluxie e o que mais rodar nele.

## Passo a passo

1. No Coolify, crie um projeto e, dentro dele, um recurso do tipo **Service**, escolhendo **Docker Compose Empty**.
2. Abra a página de [Releases](https://github.com/fluxie-tech/fluxie-inbox/releases), baixe o `docker-compose.yml` anexado à Release mais recente e cole o conteúdo no editor do Service.

   ::: danger Use sempre o compose da Release
   O arquivo da Release já traz a versão certa da imagem. O arquivo da branch `main` aponta para uma versão de desenvolvimento, que não é para uso em produção.
   :::

3. No serviço `app`, informe o domínio (`https://seu.dominio`).

   ::: warning Domínio só no `app`
   Só o `app` recebe domínio. O tempo real (websocket) sai pelo mesmo domínio, no caminho `/app`, pelo nginx do próprio app. Não crie rota própria para os outros serviços no Coolify.
   :::

4. Deixe **Connect to Predefined Network** desligado. Assim cada recurso fica com a rede própria.
5. Faça o deploy e espere todos os serviços ficarem saudáveis. O `app` roda as migrações do banco ao subir.
6. Abra `https://seu.dominio`. Se aparecer a tela que pede o código de instalação, siga para os [primeiros passos](/instalar/primeiros-passos).

## Conferir se está saudável

No Coolify, abra o Service e veja se todos os serviços aparecem como saudáveis (`app`, `worker`, `scheduler`, `reverb`, `waha`, `postgres`, `redis` e `rustfs`). Se algum ficar parado, olhe o log dele na própria tela do Coolify. O [diagnóstico](/instalar/diagnostico) lista os problemas mais comuns.

## Onde ficam os dados

Os dados ficam em volumes nomeados: banco, Redis, mídia e a sessão do WhatsApp.

::: warning Não apague o volume de sessão do WhatsApp
É o volume de sessão do WAHA que faz o QR sobreviver às atualizações. Se ele for apagado, será preciso ler o QR de novo.
:::

## Ajustes opcionais

- **Fuso de exibição:** vem de `APP_DISPLAY_TIMEZONE` (padrão `America/Sao_Paulo`).
- **Não escale o `worker`:** ele já roda vários processos de fila no mesmo container. Com mais de uma réplica, a ordem das mensagens se perde.

::: danger Não troque o `APP_NAME` depois de instalar
Ele é a base dos prefixos de cache, do Redis e do cookie de sessão. Trocar desloga todo mundo e deixa o cache órfão. Se precisar trocar, fixe antes `CACHE_PREFIX`, `REDIS_PREFIX` e `SESSION_COOKIE` com os valores atuais.
:::

### PostgreSQL

O `postgres` do compose sobe com parâmetros ajustados por variáveis `PG_*`, todas opcionais. Sem nenhuma, valem os padrões abaixo, pensados para servidores de 4 GB ou mais. Mude só se a máquina for diferente. Elas ficam nas variáveis do Service no Coolify, sobrevivem às atualizações e, depois de mudar uma, é preciso reiniciar o Service.

| Variável | Padrão | Para quê |
|---|---|---|
| `PG_SHARED_BUFFERS` | `256MB` | Cache do próprio PostgreSQL |
| `PG_EFFECTIVE_CACHE_SIZE` | `1GB` | Dica do tamanho do cache para o planejador (não aloca nada) |
| `PG_WORK_MEM` | `8MB` | Memória por ordenação ou junção, por conexão |
| `PG_MAINTENANCE_WORK_MEM` | `128MB` | Criação de índice e limpeza |
| `PG_RANDOM_PAGE_COST` | `1.1` | `1.1` para SSD ou NVMe, `4` para HDD |
| `PG_SLOW_MS` | `500` | Consulta mais lenta que isso (em ms) vai para o log |

Valores sugeridos conforme a memória livre para o PostgreSQL (o que sobra depois do app, do worker, do WAHA e do Redis):

| Memória livre | `PG_SHARED_BUFFERS` | `PG_EFFECTIVE_CACHE_SIZE` | `PG_WORK_MEM` | `PG_MAINTENANCE_WORK_MEM` |
|---|---|---|---|---|
| 1 GB (padrão) | `256MB` | `1GB` | `8MB` | `128MB` |
| 2 GB | `512MB` | `1536MB` | `8MB` | `256MB` |
| 4 GB | `1GB` | `3GB` | `16MB` | `256MB` |
| 8 GB ou mais | `2GB` | `6GB` | `16MB` | `512MB` |

::: danger Valor inválido impede o sistema de subir
Escreva memória com a unidade em maiúsculas e sem espaço (`512MB`, não `512mb` nem `512 M`) e decimais com ponto (`1.1`, não `1,1`). Com um valor inválido o `postgres` não sobe e, sem ele, o app, o worker e o scheduler também não. Para recuperar, corrija ou apague a variável `PG_*` no Coolify, reinicie o Service e leia o motivo no log do `postgres`.
:::

## Próximo passo

[Primeiros passos](/instalar/primeiros-passos): código de instalação, administrador, empresa e canal.
