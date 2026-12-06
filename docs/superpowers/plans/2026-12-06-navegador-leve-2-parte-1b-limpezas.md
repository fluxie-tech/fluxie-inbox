# Navegador leve, 2ª leva, parte 1b: limpezas — Plano de implementação

> **Para agentes:** SUB-SKILL OBRIGATÓRIA: `superpowers:subagent-driven-development` (recomendada) ou `superpowers:executing-plans`,
> tarefa por tarefa. Os passos usam caixas (`- [ ]`) para o acompanhamento.

**Objetivo:** fechar as seis limpezas da parte 4 da 1ª spec: o cartão do canal sem poll quando conectado, o sino sem relógio no
navegador, o CSS sem as stubs do `flux:card`, um aviso só de WhatsApp desconectado (a faixa), os Relatórios no `x-panel` e a ficha
do contato em dois arquivos, com a regra do link dos atendimentos anteriores no `ContactCardData`.

**Arquitetura:** só limpeza, sem comportamento novo de tempo real. Blade, um pouco de PHP (`ContactCardData`, `SidebarState`) e
uma linha de CSS. Cada item é uma tarefa com o seu teste RED; a conferência visual nas resoluções fecha a parte.

**Stack:** Laravel 13, Livewire 4.4.10, Flux 2.22, Tailwind 4.3, PHPUnit, Postgres 18 e Redis 8 nos testes.

**Spec:** `docs/superpowers/specs/2026-12-06-navegador-leve-2-design.md` (seção "Parte 1b"); a origem dos itens está na
`docs/superpowers/specs/2026-12-04-navegador-leve-design.md` (seção "Parte 4: limpezas").

**Branch:** `perf/navegador-leve-2-limpezas`, saindo de `perf/navegador-leve-2-menores` depois que a parte 1a estiver completa
nele. Ledger: `.superpowers/sdd/2026-12-06-navegador-leve-2-parte-1b-limpezas/progress.md`.

## O que esta parte herda da parte 1a

Ancorar sempre por símbolo ou por conteúdo; os números de linha mudam com a 1a.

- `App\Support\SidebarState::counts()` — a 1a troca o `breached` por `AlertRecipients::breachedFor($user)->count()` (item 14).
  A Tarefa 4 apaga `whatsappDown()` do mesmo arquivo e não mexe em `counts()`.
- `App\Livewire\Contacts\ContactCard::refresh()` e `render()` — a 1a (item 6, B3) faz o `refresh` pular pelo `contact_id` do
  payload e tira o `find` repetido entre `refresh` e `render`. A Tarefa 6 só muda a chamada a `ContactCardData::for(...)` dentro
  do `render()` que a 1a deixar.
- `tests/Feature/Livewire/ContactLiveTest.php` — reescrito na 1a (prova do `skipRender`); a Tarefa 6 não o toca.
- `app:refresh-channel-status` com `->runInBackground()` (1a, item 11) — é a rede de segurança que a Tarefa 1 passa a usar para
  o cartão conectado, junto com o evento `channel.status`.
- `wire:key` em `settings.holidays` e `settings.auto-close` (1a, item 1) — sem relação direta, mas a parte 2 conta com eles.

## Global Constraints

- Livewire nativo, lendo o vendor instalado (v4.4.10). Nada de React nem de renderizador JS paralelo.
- Sem atalhos de teclado novos. O acesso por Tab continua.
- Implementadores um por vez; testes no Postgres e no Redis do `CLAUDE.md`.
- Não pode acontecer: perder presença, "digitando", tempo real, rascunho, onda do áudio, reações, citar, editar, apagar, reenviar,
  notas com @menção, animação da bolha nova; esconder conversa da Fila; ficar mais lento na máquina rápida.
- Aviso de WhatsApp desconectado: **vale a regra da faixa** (`ConnectionState::down()`, canal a canal), não a de
  `SidebarState::whatsappDown()` (nenhum canal ativo `WORKING`).
- Correção ou teste que muda o que o `DESIGN.md` descreve atualiza o `DESIGN.md` no mesmo commit.
- Commits em português com prefixo (`feat:`, `fix:`, `perf:`, `refactor:`, `test:`, `docs:`), terminando com a linha
  `Co-Authored-By:` do modelo que commita (a que o harness do agente indica: Haiku, Sonnet ou Opus). Nos blocos de commit
  abaixo ela aparece como `<Co-Authored-By do agente>`: substituir pela linha real, nunca copiar o marcador.
- Editar com a ferramenta `Edit`. PHP indexado se lê com `codegraph_explore`; Blade, CSS, vendor e docs com `Read`/`Grep`.
- Teste com Redis nunca usa `travel()`; expiração se simula com `Cache::forget`.
- Production nunca. Staging só no fim da leva, pelo dono.

## Review Focus

1. **Canal conectado que cai com a tela de Canais aberta:** o cartão sem poll precisa voltar a consultar o WAHA sem recarregar.
   O `ChannelAlerts::channelChanged` despacha `ChannelStatusChanged` em toda troca de estado, e o `ChannelCard::onChannelStatus`
   redesenha o cartão do canal certo; o redesenho traz de volta o `div` do poll. Teste na Tarefa 1.
2. **Recuperação pedida num canal conectado:** o resultado ainda chega pelo poll de 3 s do `checkRecoverResult`, que fica onde
   está (no `<p role="status">` do aviso). Teste na Tarefa 1.
3. **QR em leitura (`SCAN_QR_CODE`):** o poll de 5 s continua, para o QR se renovar e a conexão aparecer. Teste na Tarefa 1.
4. **WhatsApp fora com o menu recolhido ou numa tela de Configurações:** o aviso some do menu e a faixa do topo (`role="alert"`,
   para todos os papéis) segue em todas as telas que têm o menu. Teste na Tarefa 4.
5. **Ficha de contato nos três lugares** (Inbox compacta, Histórico compacta e somente leitura, gaveta de Contatos completa) e
   ticket que o usuário não pode abrir: o link de cada atendimento anterior não muda. Matriz na Tarefa 6.

---

### Task 0: Pré-voo (controlador, só leitura)

O plano foi escrito antes da parte 1a existir. Antes de despachar a Tarefa 1, o controlador confere o branch e corrige o plano
onde ele divergir (no próprio arquivo, sem código).

- [ ] **Passo 1:** confirmar que a parte 1a está completa em `perf/navegador-leve-2-menores` (ledger da 1a fechado) e que a
  árvore está limpa fora os arquivos de plano ainda não versionados (`git status --porcelain`).
- [ ] **Passo 2:** `codegraph_explore` com `ChannelCard refreshStatus onChannelStatus RecoversHistory checkRecoverResult
  SidebarState counts whatsappDown WhatsappWarning ConnectionState down Banner ContactCard render refresh ContactCardData for`.
  Conferir: `whatsappDown()` ainda existe e só tem os chamadores listados na Tarefa 4; `ContactCardData::for` ainda tem a
  assinatura `for(Contact $contact, ?int $currentTicketId, User $user): array` e devolve `openable`; o `render()` do
  `ContactCard` ainda chama `$data->for(...)`.
- [ ] **Passo 3:** conferir por `Grep` que os trechos citados existem como descritos:
  `wire:poll.5s="refreshStatus"` no `x-panel` de `resources/views/livewire/settings/channel-card.blade.php`;
  `x-data="relativeTime(` em `resources/views/livewire/alerts/bell.blade.php`; as duas linhas `@source` de `flux-pro` e de
  `flux/stubs` em `resources/css/app.css`; `<livewire:navigation.whatsapp-warning />` em
  `resources/views/layouts/app/sidebar.blade.php`; os cinco `<div data-panel class="overflow-hidden rounded-xl` de
  `resources/views/livewire/reports/index.blade.php`; os dois `@php($href = ...)` de
  `resources/views/livewire/contacts/contact-card.blade.php`.
- [ ] **Passo 4:** conferir que os testes citados existem com os nomes do plano:
  `ChannelsScreenTest::test_cartao_do_canal_mantem_os_estados`, `RealtimeRefreshTest::test_sino_mostra_o_horario_para_o_navegador_atualizar_sozinho`,
  `WhatsappWarningTest`, `InactiveChannelTest::test_canal_desativado_nao_conta_para_o_aviso_de_whatsapp_fora`,
  `ChannelDownGraceTest::test_queda_confirma_depois_de_60s`, `SidebarTest::test_aviso_quando_nenhum_canal_esta_conectado`,
  `SidebarTest::test_aviso_de_whatsapp_tem_texto_e_icone_com_rotulo_para_a_sidebar_fechada`,
  `ReportsMarkupTest::test_titulos_dos_paineis_tem_16px`.
- [ ] **Passo 5:** conferir com `docker ps` a porta do `pg-test`. No pré-voo de 06/12 era 5432, igual ao `phpunit.xml`, e os
  comandos deste plano não passam `DB_PORT`. Só use `DB_PORT=5433` se o contêiner estiver nessa porta (o 5433 da memória vem de
  um contêiner antigo). Anotar no ledger a porta que vale.
- [ ] **Passo 6:** anotar no ledger o resultado do pré-voo (o que confere e o que foi ajustado no plano).

Depois do pré-voo, fora dele (escreve no git): criar o branch e gravar o plano, para o hook `require-plan.js` não perguntar a
cada edição.

```bash
git switch -c perf/navegador-leve-2-limpezas
git add docs/superpowers/plans/2026-12-06-navegador-leve-2-parte-1b-limpezas.md
git commit -m "docs: plano da parte 1b do navegador leve 2 (limpezas)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 1: Cartão do canal só consulta o WAHA quando não está conectado

Implementador: `haiku` (o plano traz o trecho; 2 arquivos).

**Files:**
- Modify: `resources/views/livewire/settings/channel-card.blade.php` (a tag `<x-panel ...>` da raiz)
- Test: `tests/Feature/Livewire/ChannelsScreenTest.php`

**Interfaces:**
- Consumes: `ChannelCard::refreshStatus(ChannelLink $link): void` e `ChannelCard::onChannelStatus(array $payload = []): void`,
  sem mudança; `RecoversHistory::recover()` e o `wire:poll.3s="checkRecoverResult"` que já existe, sem mudança.
- Produces: um `div` vazio `data-channel-poll` com `wire:poll.5s="refreshStatus"`, primeiro filho do slot do `x-panel`, presente
  só quando `$channel->status !== ChannelStatus::WORKING`.

**Efeito aceito (a spec tira o poll do conectado):** com o canal `WORKING`, o cartão não se redesenha mais a cada 5 s. "Último
evento" (`last_event_at`) e o aviso "Número alterado" (`previous_phone`/`phone_changed_at`) só mudam com um evento
`channel.status`, outra ação no cartão ou recarga da tela. Número novo exige ler outro QR, e nessa hora o canal não está
`WORKING` (o cartão ainda consulta); o `ChannelPhone::sync` também roda pelo webhook `session.status`. Anotar no ledger e
conferir na Tarefa 7.

- [ ] **Passo 1: escrever os testes que falham** em `ChannelsScreenTest`:

```php
public function test_cartao_conectado_nao_consulta_o_waha_a_cada_5s(): void
{
    $channel = Channel::factory()->connected()->create(['name' => 'Comercial']);

    Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
        ->assertDontSeeHtml('wire:poll.5s');
}

public function test_cartao_volta_a_consultar_quando_o_canal_cai(): void
{
    $channel = Channel::factory()->connected()->create(['name' => 'Comercial']);
    $card = Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])->assertDontSeeHtml('wire:poll.5s');

    // Direto no banco, sem o observer (alertas e jobs não importam aqui): o cartão relê o canal no próximo request.
    Channel::query()->whereKey($channel->id)->update(['status' => ChannelStatus::STOPPED->value]);

    $card->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $channel->id, 'status' => 'STOPPED'])
        ->assertSeeHtml('wire:poll.5s="refreshStatus"');
}

public function test_recuperacao_pedida_no_canal_conectado_segue_com_o_poll_do_resultado(): void
{
    Queue::fake();
    $channel = Channel::factory()->connected()->create();

    Livewire::actingAs($this->admin())->test(ChannelCard::class, ['channel' => $channel])
        ->call('recover')
        ->assertSeeHtml('wire:poll.3s="checkRecoverResult"')
        ->assertDontSeeHtml('wire:poll.5s');
}
```

  E em `test_cartao_do_canal_mantem_os_estados` (canal em `SCAN_QR_CODE`): o `$root` deixa de exigir o poll no painel
  (`'//*[@data-panel][./*[@data-panel-header]//h2[normalize-space()="Financeiro"]]'`, mensagem "o painel é a raiz") e ganha
  `$this->assertSame(1, $xpath->query($root.'/*[@data-channel-poll][@*[name()="wire:poll.5s"]="refreshStatus"]')->length, 'QR em leitura consulta a cada 5 s');`
  e `$this->assertSame(0, $xpath->query('//*[@data-panel][@*[name()="wire:poll.5s"]]')->length);`.
  Importar `Illuminate\Support\Facades\Queue` (hoje falta), como o `RecoverMessagesCardTest` faz.

- [ ] **Passo 2: rodar e ver falhar**

Run: `php artisan test tests/Feature/Livewire/ChannelsScreenTest.php`
Expected: FAIL em `test_cartao_conectado_nao_consulta_o_waha_a_cada_5s`, `test_cartao_volta_a_consultar...` (já vê o poll antes
de cair), `test_recuperacao_pedida...` e `test_cartao_do_canal_mantem_os_estados` (o poll está na raiz, não no `data-channel-poll`).

- [ ] **Passo 3: implementar** — tirar `wire:poll.5s="refreshStatus"` da tag `<x-panel>` e pôr, logo depois do
  `</x-slot:actions>`:

```blade
    {{-- Conectado, o estado chega pelo evento `channel.status` e pela reconsulta agendada (`app:refresh-channel-status`); o poll de 5 s fica só para o QR e a conexão. --}}
    @if ($status !== \App\Enums\ChannelStatus::WORKING)
        <div data-channel-poll wire:key="channel-poll-{{ $channel->id }}" wire:poll.5s="refreshStatus" hidden></div>
    @endif
```

  O `wire:poll` do Livewire 4.4.10 não olha visibilidade sem o modificador `.visible` (`livewire.esm.js`, `directive("poll")`),
  então o `hidden` não pausa a consulta; e o `stopWhen(theElementIsDisconnected)` a para quando o morph tira o `div`.
  O `wire:poll.3s="checkRecoverResult"` não muda.

- [ ] **Passo 4: rodar e ver passar**

Run: `php artisan test tests/Feature/Livewire/ChannelsScreenTest.php tests/Feature/Livewire/RecoverMessagesCardTest.php tests/Feature/Livewire/RealtimeRefreshTest.php tests/Feature/Livewire/ImportNowCardTest.php`
Expected: PASS (mudança só em Blade: o `codegraph affected` não acha estes testes, por isso vão nomeados).

- [ ] **Passo 5: commit**

```bash
git add resources/views/livewire/settings/channel-card.blade.php tests/Feature/Livewire/ChannelsScreenTest.php
git commit -m "perf: cartão do canal só consulta o WAHA quando não está conectado

<Co-Authored-By do agente>"
```

---

### Task 2: Itens do sino sem relógio no navegador

Implementador: `sonnet`, `medium` (4 arquivos pequenos: Blade, JS, teste e `DESIGN.md`).

**Files:**
- Modify: `resources/views/livewire/alerts/bell.blade.php` (o `<time>` de cada item)
- Modify: `resources/js/relative-time.js` (sai o estilo `long`, que só o sino usava)
- Modify: `DESIGN.md` (seção "Navigation", item **Sino**)
- Test: `tests/Feature/Livewire/RealtimeRefreshTest.php`

**Interfaces:**
- Consumes: `Bell::render()` já entrega `time` (`$n->created_at?->diffForHumans()`) e `at` (ISO 8601) por item; sem mudança.
- Produces: `relativeTime(iso, style = 'narrow')` passa a ter só o estilo `narrow` (o card da Fila já o passa explícito).

- [ ] **Passo 1: reescrever o teste para falhar** — `test_sino_mostra_o_horario_para_o_navegador_atualizar_sozinho` vira
  `test_sino_mostra_o_horario_pronto_do_servidor`, com:

```php
$this->assertDoesNotMatchRegularExpression('/x-data="relativeTime\(/', $html);
$this->assertMatchesRegularExpression('/<time datetime="\d{4}-\d{2}-\d{2}T[^"]*"[^>]*>\s*\S[^<]*<\/time>/u', $html);
```

  (o comentário do teste passa a dizer que o texto vem pronto do servidor e só muda quando o sino redesenha: a cada alerta e ao
  navegar, como aceito na 1ª spec).

- [ ] **Passo 2: rodar e ver falhar**

Run: `php artisan test tests/Feature/Livewire/RealtimeRefreshTest.php --filter=test_sino_mostra_o_horario_pronto_do_servidor`
Expected: FAIL na primeira asserção (o `x-data="relativeTime(` ainda está lá).

- [ ] **Passo 3: implementar**
  - `bell.blade.php`: o `<time>` fica `<time datetime="{{ $item['at'] }}" class="block text-xs text-ink-3">{{ $item['time'] }}</time>`.
  - `relative-time.js`: sai `long` do `formatters`, o padrão do `Alpine.data('relativeTime', ...)` vira `'narrow'` e o
    comentário do topo deixa de citar o sino.
  - `DESIGN.md`, item **Sino**: acrescentar "O horário de cada alerta ("há 3 minutos") vem pronto do servidor e só muda quando o
    sino redesenha (novo alerta ou navegação)."

- [ ] **Passo 4: rodar e ver passar**

Run: `php artisan test tests/Feature/Livewire/RealtimeRefreshTest.php tests/Feature/Alertas/BellTest.php tests/Feature/Livewire/InboxQueueCardTest.php && node --test tests/js`
Expected: PASS (o `InboxQueueCardTest` prova que o card da Fila segue com `relativeTime`).

- [ ] **Passo 5: commit**

```bash
git add resources/views/livewire/alerts/bell.blade.php resources/js/relative-time.js DESIGN.md tests/Feature/Livewire/RealtimeRefreshTest.php
git commit -m "perf: itens do sino com o horário pronto do servidor

<Co-Authored-By do agente>"
```

---

### Task 3: CSS sem as stubs do `flux:card`

Implementador: `sonnet`, `medium` (2 arquivos, mas o aceite depende de ler o CSS gerado; o controlador confere a medida).

**Files:**
- Modify: `resources/css/app.css` (as linhas `@source` do topo)
- Create: `tests/Unit/CssSourcesTest.php`

**Interfaces:**
- Consumes: `vendor/livewire/flux/dist/flux.css`, que já tem `@source "../stubs"` (por isso a linha de `flux/stubs` do `app.css`
  é repetida) e `@source "../../flux-pro/stubs"` (pacote que não está instalado).
- Produces: nada que outra tarefa use.

- [ ] **Passo 1: medir antes** — `npm run build` e anotar no ledger o tamanho do `public/build/assets/app-*.css` (cru e gzip:
  `gzip -c arquivo | wc -c`).

- [ ] **Passo 2: escrever o teste que falha** em `tests/Unit/CssSourcesTest.php` (`PHPUnit\Framework\TestCase`, sem banco):

```php
public function test_app_css_nao_repete_o_flux_e_exclui_o_card(): void
{
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    $this->assertStringNotContainsString('flux-pro', $css);
    $this->assertStringNotContainsString("@source '../../vendor/livewire/flux/stubs/**/*.blade.php';", $css);
    $this->assertStringContainsString("@source not '../../vendor/livewire/flux/stubs/resources/views/flux/card';", $css);
}

/** Com as stubs do card fora do CSS, nenhuma tela nem componente do Flux pode usar o card: as classes dele não existiriam. */
public function test_ninguem_usa_o_flux_card(): void
{
    $root = dirname(__DIR__, 2);
    $hits = [];

    foreach (['resources/views', 'vendor/livewire/flux/stubs/resources/views/flux'] as $dir) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! str_ends_with($path, '.blade.php') || str_contains($path, '/flux/card/')) {
                continue;
            }
            if (preg_match('/<flux:card[\s.>\/]|data-flux-card|flux-card-/', (string) file_get_contents($path))) {
                $hits[] = $path;
            }
        }
    }

    $this->assertSame([], $hits);
}
```

  O padrão casa a **tag** `<flux:card`, não o texto: o comentário de `components/panel.blade.php` cita `flux:card` e não conta.

- [ ] **Passo 3: rodar e ver falhar**

Run: `php artisan test tests/Unit/CssSourcesTest.php`
Expected: FAIL em `test_app_css_nao_repete_o_flux_e_exclui_o_card` (o `flux-pro` está lá); `test_ninguem_usa_o_flux_card` já
PASS (é a guarda para a próxima atualização do Flux).

- [ ] **Passo 4: implementar** — em `resources/css/app.css`, apagar as linhas
  `@source '../../vendor/livewire/flux-pro/stubs/**/*.blade.php';` e `@source '../../vendor/livewire/flux/stubs/**/*.blade.php';`
  e pôr no lugar `@source not '../../vendor/livewire/flux/stubs/resources/views/flux/card';` (sintaxe `@source not` do Tailwind
  4.1+, conferida no Context7).

- [ ] **Passo 5: rodar e medir depois**

Run: `php artisan test tests/Unit/CssSourcesTest.php tests/Unit/ThemeTokensTest.php && npm run build`
Expected: PASS, e o `app-*.css` menor. **Critério de aceite: o CSS cai perto do medido na 1ª spec (−119 KB, de ~460 KB).**
- Se cair pouco (menos de 50 KB), o `@source not` não pegou: conferir o caminho relativo ao `app.css` e procurar `flux-card` no
  CSS gerado.
- Se cair muito mais (acima de ~180 KB), as stubs do Flux deixaram de ser lidas (o `@source "../stubs"` do `flux.css` não cobre o
  que a linha apagada cobria): conferir no CSS gerado classes de componentes usados (`data-flux-button`, `data-flux-sidebar`).
- Nos dois casos, parar antes do commit e devolver ao controlador. Anotar os tamanhos antes e depois no relatório; o controlador
  confere a medida antes de aprovar a tarefa.

- [ ] **Passo 6: commit**

```bash
git add resources/css/app.css tests/Unit/CssSourcesTest.php
git commit -m "perf: CSS sem as stubs do flux:card e sem o @source repetido

<Co-Authored-By do agente>"
```

---

### Task 4: Um aviso só de WhatsApp desconectado (a faixa)

Implementador: `sonnet`, `medium` (apaga um componente e acerta 4 testes e o `DESIGN.md`).

**Files:**
- Delete: `app/Livewire/Navigation/WhatsappWarning.php`, `resources/views/livewire/navigation/whatsapp-warning.blade.php`,
  `tests/Feature/Navigation/WhatsappWarningTest.php`
- Modify: `resources/views/layouts/app/sidebar.blade.php` (sai `<livewire:navigation.whatsapp-warning />`)
- Modify: `app/Support/SidebarState.php` (sai `whatsappDown()`, e o docblock da classe deixa de citar o WhatsApp; sai o `use`
  de `ChannelStatus`/`Channel` se ficar sem uso)
- Modify: `DESIGN.md` (seção "Navigation", item **Linha de avisos**)
- Test: `tests/Feature/Layout/SidebarTest.php`, `tests/Feature/Livewire/InactiveChannelTest.php`,
  `tests/Feature/Alertas/ChannelDownGraceTest.php`

**Interfaces:**
- Consumes: `ConnectionState::down(): Collection<int, Channel>` (canais ativos com queda confirmada, `Channel::scopeConfirmedDown`)
  e o `Banner`, que já mostra "WhatsApp desconectado: <canais>" com `role="alert"` para todos os papéis, nos dois layouts com menu
  (`layouts/app.blade.php` e `layouts/inbox.blade.php`).
- Produces: `SidebarState` só com `counts(User $user): array{waiting: int, breached: int}` (como a 1a o deixou).

- [ ] **Passo 1: escrever o teste que falha** em `SidebarTest`:

```php
public function test_menu_lateral_nao_repete_o_aviso_da_faixa(): void
{
    Channel::factory()->create(['status' => ChannelStatus::STOPPED]);

    foreach ([[UserRole::ATENDENTE, '/inbox'], [UserRole::ADMIN, '/inbox'], [UserRole::ADMIN, route('profile.edit')]] as [$role, $url]) {
        $xpath = $this->xpath($this->page($role, $url));
        $this->assertSame(0, $xpath->query('//*[@data-test="whatsapp-down"]')->length, $role->value.' '.$url);
        $this->assertGreaterThan(0, $xpath->query('//*[@role="alert"][contains(., "WhatsApp desconectado")]')->length, $role->value.' '.$url);
    }
}
```

  (os auxiliares `page(UserRole $role, string $url = '/inbox')` e `xpath()` já existem no `SidebarTest`).

- [ ] **Passo 2: rodar e ver falhar**

Run: `php artisan test tests/Feature/Layout/SidebarTest.php --filter=test_menu_lateral_nao_repete_o_aviso_da_faixa`
Expected: FAIL (o `data-test="whatsapp-down"` ainda está no menu).

- [ ] **Passo 3: implementar** — apagar os três arquivos e a linha do `sidebar.blade.php`, apagar `SidebarState::whatsappDown()`, e
  acertar os testes que usavam o aviso do menu:
  - `SidebarTest`: apagar `test_aviso_de_whatsapp_tem_texto_e_icone_com_rotulo_para_a_sidebar_fechada` (o aviso do menu não
    existe mais) e `test_aviso_quando_nenhum_canal_esta_conectado` (coberto pelo teste novo); `test_sem_aviso_com_canal_conectado`
    fica como está.
  - `InactiveChannelTest::test_canal_desativado_nao_conta_para_o_aviso_de_whatsapp_fora`: apagar o teste inteiro (com o
    `$state = app(SidebarState::class)`). A regra que vale já está coberta por
    `ConnectionStateTest::test_lista_so_canais_ativos_fora_do_ar_e_some_ao_voltar` (desativado, ativo fora e `WORKING`) e por
    `InactiveChannelTest::test_canal_desativado_nao_alerta_nem_aparece_na_faixa`.
  - `ChannelDownGraceTest::test_queda_confirma_depois_de_60s`: as duas asserções de `whatsappDown()` saem (as de
    `confirmedDown()` ao lado já dizem o mesmo).
  - Nos testes tocados, sai o `use App\Support\SidebarState;` que ficar sem uso (senão o Pint reprova no portão 7).
  - `DESIGN.md`, item **Linha de avisos**: acrescentar "É o único aviso de WhatsApp desconectado: o menu lateral não repete, nem
    recolhido. A regra é canal a canal (canal ativo com queda confirmada)."

- [ ] **Passo 4: rodar e ver passar**

Run: `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`, depois
`php artisan test tests/Feature/Layout/SidebarTest.php tests/Feature/Alertas tests/Feature/Livewire/InactiveChannelTest.php`
Expected: o `codegraph affected` recebe também os arquivos apagados (` D` no `git status`); resultado vazio ou erro para eles é
esperado, e o que vale é o segundo comando, com os testes nomeados: PASS. E `git grep -n "whatsappDown\|WhatsappWarning\|whatsapp-warning" -- app resources tests` sem resultado.

- [ ] **Passo 5: commit**

```bash
git add -A app/Livewire/Navigation app/Support/SidebarState.php resources/views/layouts/app/sidebar.blade.php resources/views/livewire/navigation tests/Feature/Navigation tests/Feature/Layout/SidebarTest.php tests/Feature/Livewire/InactiveChannelTest.php tests/Feature/Alertas/ChannelDownGraceTest.php DESIGN.md
git commit -m "refactor: aviso de WhatsApp desconectado só na faixa do topo

<Co-Authored-By do agente>"
```

---

### Task 5: Relatórios no `x-panel`

Implementador: `sonnet`, `medium` (reescreve 5 blocos do Blade sem mudar o que se vê).

**Files:**
- Modify: `resources/views/livewire/reports/index.blade.php` (os cinco `<div data-panel class="overflow-hidden rounded-xl ...">`)
- Test: `tests/Feature/Reports/ReportsMarkupTest.php`

**Interfaces:**
- Consumes: `<x-panel title subtitle>` (`resources/views/components/panel.blade.php`): raiz `data-panel`, cabeçalho
  `data-panel-header` com `<h2>` e `data-panel-subtitle`, e o `$slot` logo depois.
- Produces: nada que outra tarefa use.

- [ ] **Passo 1: escrever o teste que falha** em `ReportsMarkupTest`:

```php
public function test_paineis_dos_relatorios_sao_o_x_panel(): void
{
    $xpath = $this->page();

    $this->assertSame(5, $xpath->query('//*[@data-panel]/*[1][@data-panel-header]//h2')->length);
    $this->assertSame(4, $xpath->query('//*[@data-panel]/*[@data-panel-header]//*[@data-panel-subtitle]')->length);
    $this->assertSame(0, $xpath->query('//*[@data-panel]/*[@data-panel-header]//*[@data-panel-subtitle][normalize-space()=""]')->length);
}
```

  E `test_titulos_dos_paineis_tem_16px` deixa a regex (que exige `<h2 class="text-base` colado) e passa a conferir pelo xpath que
  o `h2` de cada um dos três títulos, dentro de `[@data-panel-header]`, tem `text-base` e `font-semibold` na classe.

- [ ] **Passo 2: rodar e ver falhar**

Run: `php artisan test tests/Feature/Reports/ReportsMarkupTest.php --filter=test_paineis_dos_relatorios_sao_o_x_panel`
Expected: FAIL (0 em vez de 5: não há `data-panel-header`).

- [ ] **Passo 3: implementar** — cada bloco vira `<x-panel title="..." subtitle="...">` com o mesmo corpo; "Volume por setor" sem
  `subtitle`; os subtítulos com variável usam `:subtitle="'Respostas dentro de '.$sla.' min, por dia de abertura. A faixa verde é a meta de '.$target.'%.'"`.
  O comentário dos `px-4!` acima do primeiro painel fica. O texto e a ordem dos painéis não mudam.

- [ ] **Passo 4: rodar e ver passar**

Run: `php artisan test tests/Feature/Reports tests/Feature/Sla/ReportsSlaTest.php tests/Feature/Components/StatusBadgeScreensTest.php`
Expected: PASS.

- [ ] **Passo 5: commit**

```bash
git add resources/views/livewire/reports/index.blade.php tests/Feature/Reports/ReportsMarkupTest.php
git commit -m "refactor: relatórios usam o x-panel

<Co-Authored-By do agente>"
```

---

### Task 6: Ficha do contato em dois arquivos e o link dos atendimentos no `ContactCardData`

Implementador: `sonnet`, `medium` (PHP e Blade; regra que hoje está duplicada no Blade).

**Files:**
- Modify: `app/Services/Contacts/ContactCardData.php` (`for`)
- Modify: `app/Livewire/Contacts/ContactCard.php` (a chamada a `$data->for(...)` no `render()`, como a 1a o deixou)
- Modify: `resources/views/livewire/contacts/contact-card.blade.php`
- Create: `resources/views/livewire/contacts/contact-card-compact.blade.php`, `resources/views/livewire/contacts/contact-card-full.blade.php`
- Test: `tests/Feature/Contacts/ContactCardDataTest.php` (novo)

**Interfaces:**
- Consumes: `Ticket::query()->readableBy(User $user)`; o `render()` do `ContactCard` depois da 1a (B3).
- Produces: `ContactCardData::for(Contact $contact, ?int $currentTicketId, User $user, bool $compact, bool $readonly): array`.
  A chave `openable` sai e entra `links`: `array<int, array{mine: bool, href: ?string, select: bool}>`, uma entrada por ticket de
  `history`, com a regra única (antes duplicada nos dois ramos do Blade):
  - `mine` = o usuário pode ler o ticket (`readableBy`);
  - `select` = `mine` e não encerrado e `compact` e não `readonly` (o card chama `$parent.select(id)` da Fila);
  - `href` = `route('historico', ['ticketId' => id])` se `mine` e encerrado; `route('inbox', ['ticket' => id])` se `mine`, não
    encerrado e não `select`; senão `null`.
  As outras chaves do retorno não mudam.

- [ ] **Passo 1: escrever o teste que falha** em `tests/Feature/Contacts/ContactCardDataTest.php` (`RefreshDatabase`), com um
  data provider `[compact, readonly, encerrado, href esperado ('historico'|'inbox'|null), select esperado]`:

```php
public static function modos(): array
{
    return [
        'inbox, aberto' => [true, false, false, null, true],
        'inbox, encerrado' => [true, false, true, 'historico', false],
        'histórico, aberto' => [true, true, false, 'inbox', false],
        'histórico, encerrado' => [true, true, true, 'historico', false],
        'contatos, aberto' => [false, false, false, 'inbox', false],
        'contatos, encerrado' => [false, false, true, 'historico', false],
    ];
}

/** @return array{Contact, Channel, Sector, User} contato, canal, setor do atendente e o atendente (só desse setor) */
private function scene(): array
{
    $sector = Sector::factory()->create();
    $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
    $agent->sectors()->attach($sector);

    return [Contact::factory()->create(), Channel::factory()->create(), $sector, $agent];
}

#[DataProvider('modos')]
public function test_link_do_atendimento_anterior_segue_o_modo_da_ficha(bool $compact, bool $readonly, bool $closed, ?string $route, bool $select): void
{
    [$contact, $channel, $sector, $agent] = $this->scene();
    $ticket = fn (array $attributes): Ticket => Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => $sector->id, ...$attributes]);
    // AGUARDANDO só é lido no setor do atendente (`scopeVisibleTo`); ENCERRADO do setor dele entra pelo `inHistoryOf`.
    $past = $ticket($closed ? ['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay()] : ['status' => TicketStatus::AGUARDANDO]);
    // Encerrado: o índice `tickets_one_open_per_contact_channel` barra dois abertos do mesmo contato no mesmo canal.
    $current = $ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

    $link = app(ContactCardData::class)->for($contact, $current->id, $agent, $compact, $readonly)['links'][$past->id];

    $expected = match ($route) {
        'historico' => route('historico', ['ticketId' => $past->id]),
        'inbox' => route('inbox', ['ticket' => $past->id]),
        null => null,
    };
    $this->assertSame(['mine' => true, 'href' => $expected, 'select' => $select], $link);
}

public function test_ticket_que_o_usuario_nao_le_nao_tem_link(): void
{
    [$contact, $channel, , $agent] = $this->scene();
    // Encerrado de outro setor, que o atendente não atendeu: fora do `readableBy` dele.
    $hidden = Ticket::factory()->create([
        'channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => Sector::factory()->create()->id,
        'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay(),
    ]);

    $data = app(ContactCardData::class)->for($contact, null, $agent, false, false);

    $this->assertSame(['mine' => false, 'href' => null, 'select' => false], $data['links'][$hidden->id]);
    $this->assertArrayNotHasKey('openable', $data);
}
```

  (o mesmo cenário de `ContactCardCompactTest::test_anteriores_viram_cartoes_e_so_os_abriveis_tem_seta` e de
  `test_em_contatos_ticket_que_o_usuario_nao_ve_fica_sem_link`). Imports: `App\Enums\TicketStatus`, `App\Enums\UserRole`,
  `App\Models\{Channel, Contact, Sector, Ticket, User}`, `App\Services\Contacts\ContactCardData`,
  `Illuminate\Foundation\Testing\RefreshDatabase`, `PHPUnit\Framework\Attributes\DataProvider`.
  O `assertSame` de array compara também a ordem das chaves: cada entrada de `links` sai na ordem `mine, href, select`.

- [ ] **Passo 2: rodar e ver falhar**

Run: `php artisan test tests/Feature/Contacts/ContactCardDataTest.php`
Expected: FAIL com `Undefined array key "links"` (o PHP aceita argumento a mais em método de usuário; o vermelho vem da chave
`links` ausente).

- [ ] **Passo 3: implementar**
  - `ContactCardData::for` com a nova assinatura e `links` no lugar de `openable` (uma consulta `readableBy` só, como hoje).
  - `ContactCard::render()` passa `$this->compact, $this->readonly`.
  - Blade: o `contact-card.blade.php` **mantém** a raiz, o `@php($tz ...)`, a cadeia `@if ($compact && ! $editing) / @elseif (! $compact && ! $editing) / @else`,
    o formulário no `@else`, o `{{ $slot }}`, o rodapé compacto e o modal do Google. Só o corpo do primeiro ramo vai para
    `contact-card-compact.blade.php` e o do segundo para `contact-card-full.blade.php`, por `@include` (a posição do `{{ $slot }}`
    entre os modos não muda; o comentário dele explica por quê).
  - Nos dois partials, os `@php($mine ...)`, `@php($closed ...)` (o compacto ainda o usa para o texto "também tem ticket aberto"),
    `@php($href ...)` e `@php($select ...)` dão lugar a `@php($link = $links[$past->id])`, com `$link['mine']`, `$link['href']`
    e `$link['select'] ? '$parent.select('.$past->id.')' : null`. O comentário "Só a Fila tem `select`..." vai para o docblock do
    `ContactCardData::for`.

- [ ] **Passo 4: rodar e ver passar**

Run: `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`, depois
`php artisan test tests/Feature/Contacts tests/Feature/Livewire/ContactCardTest.php tests/Feature/Livewire/ContactCardCompactTest.php tests/Feature/Livewire/ContactCardTagsTest.php tests/Feature/Livewire/ContactLiveTest.php tests/Feature/Livewire/RealtimeRefreshTest.php tests/Feature/Components/StatusBadgeScreensTest.php tests/Feature/History`
Expected: PASS (os testes da ficha provam que nada visível mudou).

- [ ] **Passo 5: commit**

```bash
git add app/Services/Contacts/ContactCardData.php app/Livewire/Contacts/ContactCard.php resources/views/livewire/contacts/contact-card.blade.php resources/views/livewire/contacts/contact-card-compact.blade.php resources/views/livewire/contacts/contact-card-full.blade.php tests/Feature/Contacts/ContactCardDataTest.php
git commit -m "refactor: ficha do contato em dois arquivos e o link dos atendimentos no ContactCardData

<Co-Authored-By do agente>"
```

---

### Task 7: Conferência visual e medição local (controlador)

O controlador despacha o agente `conferente-visual` (`sonnet`, `medium`, chrome-devtools) no **servidor local** com o
`AmbienteDeTesteSeeder` (`php artisan migrate:fresh --seed --seeder=AmbienteDeTesteSeeder`, banco `dimetal_local`, porta 8123).
Sem a suíte rodando ao mesmo tempo. O `conferente-visual` só lê; correção que ele achar volta como tarefa nova com RED.

- [ ] **Passo 1: conferência visual** nas resoluções 720p, 1080p e 2K, e no celular 390x844 e 360x800:
  - Configurações > Canais: cartão conectado (sem POST de `refreshStatus` em 30 s na aba de rede) e cartão fora de `WORKING`
    (POST a cada 5 s; sem WAHA local, o cartão mostra o texto de erro do WAHA, como hoje). Derrubar o canal com o Reverb e a
    fila no ar, por update no model (`tinker`: `Channel::find(id)->update(['status' => ChannelStatus::STOPPED])`, que passa pelo
    observer e despacha o `channel.status`), e ver o cartão voltar a consultar sem recarregar; depois voltar o status.
    Com o canal conectado, conferir que "Último evento" só muda ao recarregar ou num evento de status (efeito aceito da Tarefa 1).
  - Sino aberto com alertas: o horário aparece ("há X min"), sem erro no console.
  - WhatsApp fora: faixa no topo em Inbox, Contatos, Histórico e Configurações; o menu lateral, aberto e recolhido, sem aviso.
  - Relatórios: os cinco painéis iguais ao antes (cabeçalho, subtítulo, borda, tabelas na largura toda).
  - Ficha: compacta na Inbox (selecionar um anterior aberto pelo card), compacta somente leitura no Histórico (link para a Inbox
    e para o Histórico), completa na gaveta de Contatos; editar e cancelar sem bloco trocado.
  - Teclado: Tab passa pelos cards da ficha e pelos itens do sino na mesma ordem de antes.
  - Console e CSP sem erro em todas as telas.
- [ ] **Passo 2: medição local** (spec, "Como medir"), CPU 6x no chrome-devtools:
  - tamanho do CSS antes e depois (da Tarefa 3) e o tempo de carga do `/inbox`;
  - o trace de abrir a conversa longa e uma curta: tarefa mais longa, tempo total e número de elementos (para comparar com a 1a);
  - HTML e 1º byte de `/inbox`, `/relatorios` e `/configuracoes/canais`, de 3 a 5 amostras;
  - componentes Livewire por página (o `whatsapp-warning` saiu de todas) e POSTs em `/livewire/update` em 60 s parado na tela de
    Canais com o canal conectado.
- [ ] **Passo 3:** números e achados no ledger.

---

### Task 8: Portão 7 (controlador)

Ler o código de saída de cada comando, sem `| tail` no meio (ou com `set -o pipefail`).

- [ ] **Passo 1:** `vendor/bin/pint --parallel --test --cache-file=.pint.cache` → saída 0.
- [ ] **Passo 2:** `vendor/bin/phpstan analyse --no-progress` → saída 0.
- [ ] **Passo 3:** `vendor/bin/phpmd analyze app --format text --ruleset phpmd.xml` → saída 0.
- [ ] **Passo 4:** `node --test tests/js` → saída 0.
- [ ] **Passo 5:** `npm run build` → saída 0.
- [ ] **Passo 6:** suíte com Redis (Postgres e Redis de teste no ar, conferidos com `docker ps`):
  `CACHE_STORE=redis QUEUE_CONNECTION=redis SESSION_DRIVER=redis REDIS_CLIENT=predis REDIS_HOST=127.0.0.1 REDIS_PORT=6379 php artisan test --parallel`
  → saída 0.
- [ ] **Passo 7:** ledger com as saídas. A revisão do branch inteiro (portão 6, agente `revisor-final`, `opus` `medium`) roda
  antes deste portão; correção que vier dela repete os passos 1 a 6. Depois, o portão 8 (`finishing-a-development-branch`): o PR
  desta parte só abre contra a `main` depois que o da 1a entrar, e o merge é do dono.
