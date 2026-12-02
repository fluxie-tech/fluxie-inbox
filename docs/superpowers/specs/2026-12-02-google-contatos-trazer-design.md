# Google Contatos: trazer o cadastro do Google para a ficha — design

Pedido do dono (02/12/2026), no mesmo PR #184 do cadastro automático. O celular da production era operado no WhatsApp do
próprio aparelho: a grande maioria dos clientes não tem cadastro na agenda (aparece só o número), e os poucos cadastrados podem
ter na agenda um nome diferente do push name. O cadastro automático (spec `2026-12-01-google-contatos-auto-design.md`) alimenta a
agenda com os que faltam; esta parte fecha a outra ponta: quem **já** está no Google tem o cadastro de lá trazido para o app.

## Como é hoje

- Só de ida (app → Google). Quando o cliente que chega já existe no Google, o app **só liga** (guarda `google_resource_name`) e não
  lê nada de lá. `SyncContactToGoogle::push` / `findExisting`.
- O nome do contato vem do push name (`ResolveContact`, regravado a cada mensagem enquanto ninguém edita) ou do nome salvo na agenda
  do celular via WAHA (`FillContactName`, marca `name_source = 'agenda'` e protege do push name). Edição manual (`edited_at`) nunca
  é desfeita.
- A leitura do Google traz hoje só `names,phoneNumbers,emailAddresses,metadata` (`PeopleClient::READ_FIELDS`) e o `GooglePerson`
  guarda só telefones e e-mails.

## Pesquisa (referências ficam aqui e no ledger, nunca em commit/PR)

- Nenhum produto verificado adota "o Google sempre vence": HubSpot e Zoho fazem o usuário escolher o lado que vence; Pipedrive não
  documenta regra e gera duplicados; o Copper (sync de mão única) sobrescreveu contatos e apagou telefones — a lição é definir a
  fonte da verdade por campo e nunca apagar.
- Projetos abertos (Krayin, Twenty, Monica, EspoCRM, Chatwoot) não importam do Google; não há receita pronta.
- O WhatsApp mostra o nome salvo na agenda no lugar do push name (fontes de fórum) — mesma regra que o dono quer.
- People API: ler um contato ligado é uma chamada (`people.get`) e até 200 de uma vez (`people:batchGet`); acompanhar mudanças
  exige `connections.list` com `syncToken` (vence em 7 dias, ressincroniza do zero, apagados chegam marcados, atraso de minutos) —
  descartado pela escolha do dono (botão em vez de acompanhar sempre).

## Decisões do dono (perguntas interativas de 02/12)

1. **Campos:** o **nome** do Google substitui o do WhatsApp; os **outros campos compatíveis** só preenchem o que está **vazio** no app.
2. **Quando:** lê **na hora de ligar** o cliente ao contato do Google, e a ficha ganha um botão **"Atualizar do Google"**. Mudanças
   feitas depois no Google não chegam sozinhas.
3. **Editado à mão:** o nome digitado no app vale; o Google só substitui o nome do WhatsApp (push name ou agenda do celular).
4. **Quem:** os clientes novos (com a chave ligada) e, **uma vez**, os contatos que **já estão ligados** ao Google.
5. **Botão:** "Google por cima, com confirmação": mostra o que vai mudar e, confirmado, os valores do Google substituem os do app,
   inclusive o que foi digitado; campo vazio no Google não apaga o do app.
6. **Chave:** a mesma chave do cadastro automático; ela passa a fazer as duas coisas.
7. **Já ligados:** a passada roda em segundo plano depois que a chave é ligada, em lotes.
8. **Cliente novo sem nome** (sem push name): com a chave ligada, também é procurado no Google pelo telefone. Achou: liga e traz o
   nome e os dados. Não achou: nada é criado no Google (a regra "sem nome não cadastra" continua).

## Approaches

1. **Ler na hora de ligar + passada em lote + botão (escolhida).** A busca que o envio já faz passa a pedir mais campos; ao ligar,
   aplica as regras sem chamada extra. Os já ligados são lidos em lote pela varredura de 10 em 10 min (`people:batchGet`, 200 por
   chamada). O botão lê o contato ligado direto (`people.get`). Reusa o caminho que existe.
2. Leitura num job separado depois de ligar: mais desacoplado, mas uma chamada a mais por cliente e o nome demora mais a trocar.
3. Sincronização contínua por `syncToken`: fora pela escolha do dono (decisão 2).

## Desenho

### O que se lê do Google

`PeopleClient::READ_FIELDS` passa a `names,phoneNumbers,emailAddresses,organizations,addresses,biographies,birthdays,urls,metadata`
(vale para busca, leitura, criação e atualização). `GooglePerson` ganha os valores lidos: nome (`displayName`, senão
`unstructuredName`), e-mail, empresa e cargo, endereço (`formattedValue`), observações (`biographies`), aniversário (só com dia, mês
e **ano**) e sites. Com mais de um valor no campo: o marcado como principal (`metadata.primary`), senão o primeiro.

### Regras de aplicação (uma classe só, `GoogleToContact`, dois modos)

- **Modo automático** (ao ligar e na passada):
  - nome: aplica se o contato **não** tem `edited_at` e o Google tem nome; vale por cima do push name e do nome da agenda do
    celular. Marca `name_source = 'google'`.
  - segundo telefone, e-mail, empresa, cargo, endereço, observações, aniversário e sites: só onde o app está vazio. Segundo
    telefone = o primeiro telefone do Google que não é o do WhatsApp (comparando por `PhoneFormat::variants`).
- **Modo botão** (confirmado): todo valor não vazio do Google substitui o do app, inclusive em contato editado; o nome também marca
  `name_source = 'google'`. O apelido interno nunca vem do Google (ele nem vai para lá).
- **Validação na fronteira:** cada valor do Google passa pelas mesmas regras do formulário da ficha (`ContactForm::rules`:
  tamanhos, `NoControlChars`, e-mail válido, site só http(s) sem usuário/senha, até 5 sites). Nome longo é cortado em 120 como o push
  name; os outros campos inválidos ou longos são **ignorados** (não cortados), e o resto segue.
- **Proteção do nome do Google:** `ResolveContact` não troca o nome quando `name_source = 'google'` (como já faz com `agenda`);
  `FillContactName` não troca nem enfileira quando `name_source = 'google'`. Só uma edição manual ou o botão mudam esse nome.
- **Não vira envio ao Google:** gravar o que veio do Google não deixa o contato pendente de envio (mesmo instante em
  `google_synced_at` e `updated_at`, como o `settle` de hoje). O hash não muda.
- **Corrida com a edição na ficha:** a aplicação relê o contato com trava de linha dentro de transação e reconfere `edited_at` antes
  de trocar o nome.
- Coluna nova `contacts.google_pulled_at` (timestamp nulo): marca que o cadastro do Google já foi lido para esse contato.

### Onde roda

- **Ao ligar** (`SyncContactToGoogle`): quando `findExisting` acha o contato no Google — no caminho automático ("só liga") e na
  adoção de um contato editado — e a chave está ligada, aplica o modo automático com a pessoa que a busca trouxe e grava
  `google_pulled_at`. Na adoção do editado, a leitura acontece antes do PATCH (o que veio do Google já vai junto, sem apagar nada).
  Contato **criado** pelo app no Google não lê nada (os dados vieram do app) e ganha `google_pulled_at`.
- **Passada nos já ligados:** com a chave ligada e a conta conectada, a varredura (`SyncPendingContacts`, de 10 em 10 min) enfileira
  na fila `google` um job de leitura em lote para até 200 contatos com `google_resource_name` e sem `google_pulled_at`, ordem por
  `id`. O job chama `people:batchGet` (o parâmetro `resourceNames` se repete na URL, sem colchetes), aplica o modo automático e grava `google_pulled_at` em todos os do lote (inclusive os que
  o Google não achou mais). O que passar de 200 segue na próxima rodada. Desligar a chave para a passada; religar retoma de onde parou.
- **Botão "Atualizar do Google"** na ficha (inbox e Contatos; fora do Histórico, que é só leitura): aparece com a conta conectada e
  o contato ligado, com a chave ligada ou não (é uma ação pedida). Clicar lê o contato (`people.get`) e abre um modal Flux com a
  lista do que muda ("Nome: Ana → Ana Souza"); sem diferença, avisa "Já está igual ao Google." e não abre. "Confirmar" relê o
  Google e aplica o modo botão (não confia em valores guardados no navegador). Contato que sumiu do Google: "Este contato não está
  mais no Google." Falha de rede/token: aviso curto e nada muda.
- **Troca de conta Google** (já zera o espelho): zera também `google_pulled_at`.

### Chave

Mesma chave e mesma configuração (`google.auto_create`). Textos novos:
- rótulo **"Ligar os novos clientes ao Google Contatos"**;
- descrição **"Quem chegar pelo WhatsApp com nome e celular entra na agenda do Google. Se o número já estiver lá, o app traz o nome
  salvo no Google e preenche os campos vazios da ficha."**

A página mostra também "N trazidos do Google" (contatos com `google_pulled_at` e `name_source = 'google'`).

## Decisões de construção (builder check; decisões minhas)

1. **Não apagar edição pendente.** Gravar o que veio do Google só iguala `google_synced_at` a `updated_at` quando o contato já
   estava em dia (`updated_at <= google_synced_at`); se havia edição esperando envio, grava sem mexer em `google_synced_at` e a
   pendência continua.
2. **Contatos que o próprio app criou no Google não são relidos.** A passada pula os automáticos criados pelo app (com
   `google_auto_at` e `google_payload_hash` preenchidos) — o nome lá é o push name que o app mandou — e só grava `google_pulled_at`.
   Na prática a passada lê os automáticos que foram **ligados** (hash nulo) e os editados (que só ganham campos vazios). Com isso,
   `name_source = 'google'` só aparece em quem já existia no Google, mesmo que o nome lá seja igual ao atual (é o nome que a empresa
   salvou e passa a ficar protegido).
3. **Só a fonte CONTACT.** Os valores trazidos vêm só dos itens cuja `metadata.source.type` é `CONTACT` (o cadastro da agenda); o
   perfil público da pessoa no Google (fonte PROFILE) nunca vira nome nem dado da ficha.
4. **Segundo telefone como está no Google** (o `value` digitado lá, ex. "(16) 99999-9999"), se couber nas regras do campo.
5. **Falha na passada.** Marca `google_pulled_at` só nos itens que o Google respondeu com 200 (aplicados) ou 404 (sumiu); erro de
   rede, token, 429 ou erro por item deixa sem marca e a próxima rodada tenta de novo. O job de lote é único (`ShouldBeUnique`):
   a varredura não enfileira outro enquanto um está na fila. `SyncPendingContacts` continua devolvendo quantos contatos foram
   enfileirados para envio; o lote de leitura não entra nessa conta.
6. **Adoção de contato editado:** lê e aplica (só campos vazios) antes do PATCH, remapeia o contato e grava o hash do que foi
   enviado de fato. No "só liga" do automático não há PATCH: aplica depois de ligar.
7. **Botão:** quem pode usar o "Editar" da ficha pode usar o botão (hoje, qualquer usuário fora do Histórico). Não marca
   `edited_at` (os dados vieram do Google, não há o que enviar). Com a ficha em edição, o formulário é repreenchido depois de
   confirmar, para um "Salvar" seguinte não desfazer a troca.
9. **Sem nome, como fica no código:** `IngestMessage::markForGoogle` passa a marcar `google_auto_at` em todo cliente novo ao vivo
   com `@c.us` (com ou sem nome). O envio automático de um contato sem nome só procura: achou, liga e aplica o modo automático; não
   achou, limpa `google_auto_at` e grava `google_attempted_at` (sai da fila de pendentes; não é procurado de novo, e um nome que
   chegue depois não o faz entrar — a regra "nasce com nome" continua). `isEligible`/`scopePendingGoogle` aceitam o automático sem
   nome; `ContactToPerson` nunca monta `createContact` sem nome. O status da ficha para esse caso: "Será procurado no Google".
11. **Nenhum campo vai ao Google sem ter mudado.** Hoje, sem hash, a máscara do PATCH é "os campos que o app tem"; depois de trazer
    o cadastro, o app passa a ter e-mail, endereço, empresa, observações e sites, e a primeira edição (de qualquer campo) mandaria
    todos eles — e o Google substitui o campo inteiro (perderia o segundo e-mail, o endereço estruturado, os outros sites). Regra:
    a máscara é a de hoje (`fieldsToSend`) **menos** os campos em que o valor do app já é o que o Google tem (e-mail entre os
    e-mails de lá, cada site entre os sites de lá, endereço igual a um dos endereços, empresa/cargo, observações, aniversário e nome
    iguais). Telefones continuam somados. Vale para todo envio, inclusive a adoção.
12. **"Sem nome" é decidido na chegada (dono, 02/12: "sem push name não vai ao Google, espera a primeira edição").** O cliente
    que chega sem push name é marcado como "só procurar" (`contacts.google_link_only = true`, coluna booleana nova, padrão falso):
    o envio automático dele só procura no Google e liga/traz se achar; **nunca cria**, mesmo que um nome chegue antes do envio.
    Não achado: sai da fila (decisão 9) e vai ao Google só na primeira edição, pela regra de hoje.
13. **Ao ligar, relê o contato.** A busca do Google usa um cache preguiçoso e pode não trazer a fonte de cada campo; ao ligar, o app
    relê o contato achado (`people.get`, uma chamada) e aplica o que veio dessa leitura.
14. **Botão com prazo curto:** a leitura do botão tem prazo de 30 s contado antes de pegar o token (cabe uma renovação, que tem tempo limite de 15 s; sem tempo para renovar, avisa e nada muda).
15. **`FillContactName`** confere `name_source = 'google'` dentro do próprio job (depois da fila), não só ao enfileirar.

## Não objetivos

Acompanhar mudanças feitas no Google depois (só o botão); foto; grupos/rótulos do Google; buscar no Google a base antiga ainda não
ligada; apagar no app o que sumiu do Google (nem desligar o contato); contato sem telefone `@c.us`.

## Restrições

Escrita e leitura no Google pela fila `google` (um processo), exceto a leitura do botão, que é síncrona e curta (uma chamada, tempo
limite do cliente); testes com `Http::fake`; `DB_PORT=5433`; migração aditiva (coluna nula); textos em português; botões no padrão
de `docs/ui-botoes.md`; Flux free.
