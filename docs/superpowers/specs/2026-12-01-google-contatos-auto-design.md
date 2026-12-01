# Google Contatos: cadastro automático e revisão da integração — design

Pedido do dono (01/12/2026): conforme o cliente entra pelo WhatsApp, cadastrá-lo no Google Contatos da empresa, mesmo que só com o
push name e o celular; não cadastrar quando não há nome; ligar/desligar numa configuração do app; e revisar a integração com a People API.

## Como é hoje

Só de ida (app → Google). Vai ao Google só contato **editado à mão** ou criado pela tela (`edited_at`; `ContactToPerson::isEligible`,
`Contact::scopePendingGoogle`). Envio por `SyncContactToGoogleJob` (fila `google`, um processo) e varredura de 10 em 10 min
(`SyncPendingContacts`). Contato que já existe no Google (mesmo telefone/e-mail) é "adotado". O push name vem do `ResolveContact` e é
regravado a cada mensagem enquanto ninguém edita.

## Achados da revisão (Context7 `/websites/developers_google_people` + leitura do código)

1. **Crítico (já hoje):** ao adotar contato existente, `updateContact` vai com a máscara dos campos do app, e a doc diz que todo campo
   da máscara é substituído: o Google perde os outros telefones dele (e o nome é trocado). `SyncContactToGoogle.php:92-93`.
2. **Importante:** o warmup do `searchContacts` existe, mas a busca vem em seguida; a doc pede esperar "alguns segundos". Cache frio →
   não acha → duplica. Um warmup por job. `PeopleClient.php:44-49`.
3. **Importante:** busca por prefixo + comparação por dígitos idênticos: contato salvo no Google sem o 55, com máscara ou sem o 9 não é
   achado → duplicado.
4. **Importante:** desconectar não revoga o token no Google nem limpa `google_*` dos contatos; reconectar com OUTRA conta deixa os
   contatos "em dia" sem nunca irem para a conta nova.
5. **Importante:** a varredura enfileira todos os pendentes de uma vez (risco de 429 em volume).
6. **Menor:** o callback não confere se o escopo `contacts` foi concedido (consentimento granular); push name com marca de direção (bidi)
   é descartado inteiro em vez de limpo.
7. **OK:** escopo mínimo, tokens criptografados, `invalid_grant`, etag da fonte CONTACT, 429 com Retry-After, escrita sequencial.
8. **A conferir pelo dono:** se a tela de consentimento OAuth do Google Cloud estiver em "Testing", o refresh token vence em 7 dias.

## Decisões do dono (perguntas interativas de 01/12)

- Telefone já existe no Google → **só liga** (guarda o `resourceName`), **não muda nada lá**.
- Ao ligar a chave → **só os novos daqui pra frente** (sem envio em massa da base antiga).
- Push name que muda depois → **fica o primeiro**; o Google só muda quando alguém edita o contato no app (regra de hoje).
- Chave "Cadastrar automaticamente os novos clientes" em Configuração > Google Contatos (só admin), **desligada** por padrão.
- Sem nome → não cadastra.

## Approaches

1. **Marca de origem no contato + envio "só criar" (escolhida).** Coluna nova `contacts.google_auto_at` (instante em que o contato
   entrou na regra automática). Quando o `ResolveContact` cria um contato novo com telefone `@c.us` e nome, e a chave está ligada, marca
   `google_auto_at` e enfileira o envio. O envio automático só CRIA (ou só LIGA se já existir); nunca atualiza. A partir daí o contato
   está espelhado (`google_resource_name`) e só uma edição manual (`edited_at`) volta a mandar dados. Barato, não mexe na regra de
   hoje para os editados, e "só os novos" vem de graça (a marca só nasce com a chave ligada).
2. Tirar a exigência de `edited_at` e tratar todo contato com nome como elegível: reenvia a cada troca de push name e pegaria a base
   antiga — contra duas decisões do dono.
3. Importação manual em lote pela tela: resolve a base antiga, que o dono não quer agora.

## Desenho

- **Configuração:** `Setting` `google.auto_create` (bool, padrão falso), chave Flux (`flux:switch`) na página Google Contatos, só
  admin, gravada com auditoria (`AuditAction` novo, como o desconectar). Mostrar a contagem "N cadastrados automaticamente".
- **Gatilho:** no `ResolveContact` (ou logo depois, onde se sabe que o contato foi CRIADO agora — `wasRecentlyCreated`), se a chave
  está ligada, a conta está conectada, o `wa_id` é `@c.us` e o nome limpo não é vazio: `google_auto_at = now()` e
  `SyncContactToGoogleJob::dispatchWhenConnected`. Contato que nasce só com `@lid` não entra (sem telefone); se o nome só vier depois
  (FillContactName), não entra (regra "nasce com nome").
- **Elegibilidade:** `isEligible` passa a aceitar `edited_at !== null` (como hoje) **ou** (`google_auto_at !== null` e ainda sem
  `google_resource_name`). `scopePendingGoogle` acompanha (contato auto ainda não espelhado). Depois de espelhado, só `edited_at`.
- **Envio automático:** busca o existente (com os itens 2 e 3 corrigidos); achou → grava `google_resource_name`/`etag` e o hash,
  **sem update**; não achou → `createContact` só com `names` + `phoneNumbers`.
- **Correção do item 1 (vale para os editados):** ao adotar existente, `phoneNumbers` faz merge (os do Google + o do app, sem repetir
  por dígitos) em vez de substituir; os demais campos seguem a regra de hoje (o app manda o que tem).
- **Itens 2–6:** warmup uma vez por conta com validade (cache ~10 min) e espera curta só quando aquece; busca também pelos últimos 8
  dígitos comparando por `PhoneFormat::variants`/sufixo; `disconnect` revoga o token (falha tolerada) e, se a conta reconectada for
  outra, zera `google_*` dos contatos; varredura limitada (lote de 100 por rodada); callback confere o escopo concedido; nome com bidi é
  limpo em vez de descartado.

## Decisões de construção (builder check; decisões minhas, a partir das respostas do dono)

1. **Só mensagem ao vivo.** A marca `google_auto_at` nasce no `IngestMessage` (que conhece o `IngestMode`) e só em LIVE: importar
   histórico, recuperar mensagens e o pós-restauração (`Cutover`) nunca cadastram no Google ("só os novos daqui pra frente").
2. **Telefones sempre somados.** Em TODO `update` (adoção e contato já espelhado), `phoneNumbers` = os do Google + os do app, sem
   repetir por dígitos; o app nunca apaga telefone no Google. O nome e os outros campos seguem a regra de hoje: uma edição feita no app
   manda o que o app tem (o dono: "só uma edição feita à mão no app atualiza o Google").
3. **Ligar não grava hash.** No "só liga" ficam `google_resource_name`/`etag` e `google_synced_at`, mas `google_payload_hash` fica nulo:
   a primeira edição manual depois sempre é enviada.
4. **Busca sem ligar a pessoa errada.** Pode buscar por mais de uma forma (com +55, sem 55, últimos 8–9 dígitos), mas só aceita o
   candidato cujo telefone normalizado bate com uma das `PhoneFormat::variants` do `wa_id` — DDD incluído. Sufixo sozinho nunca liga.
5. **Chave ligada sem conta conectada:** marca mesmo assim; a varredura envia quando a conta voltar (o callback já chama a varredura).
   Assim uma autorização vencida não perde clientes em silêncio.
6. **Chave desligada:** para tudo o que ainda não foi enviado (o escopo de pendentes ignora os automáticos com a chave desligada);
   religar retoma esses pendentes. As contagens da tela seguem o mesmo escopo.
7. **Troca de conta Google:** guardar o e-mail da última conta conectada (`Setting`); ao conectar uma conta DIFERENTE, zerar as
   colunas de espelho (`google_resource_name`, `google_etag`, `google_payload_hash`, `google_synced_at`, `google_error`) e também
   `google_auto_at` dos contatos — os editados voltam a ir para a conta nova pela regra de hoje, os automáticos antigos não (sem envio em
   massa). Reconectar a MESMA conta não zera nada.
8. **`@lid` puro** (cliente que chega sem o telefone no `SenderAlt`): fica fora, como a spec diz; é a exceção, não a regra.

## Não objetivos

Importar a base antiga; atualizar o Google quando o push name muda; trazer dados do Google para o app (continua só de ida); rótulo
próprio no Google (pode vir depois: `contactGroups` + `memberships`).

## Restrições

Escrita sequencial (fila `google`, um processo); testes com `Http::fake` (nada de chamar o Google); `DB_PORT=5433` nos testes;
migração aditiva (coluna nula), compatível com a versão anterior rodando (trava de migração do CI).
