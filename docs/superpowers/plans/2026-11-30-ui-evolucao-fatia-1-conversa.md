# Evolução da interface, fatia 1: conversa e tipografia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Na conversa, saber quem falou e quando nos dois temas e em 720p/1080p/2K; JetBrains Mono só para código.

**Architecture:** Um serviço puro (`TranscriptTimeline`) monta a linha do tempo da conversa (separadores de dia, grupos e linha de
autor) e a view `transcript.blade.php` só desenha. Cores novas só como token em `app.css`, medidas em `ThemeTokensTest`. A troca de
fonte é mecânica, guardada por uma lista de arquivos permitidos em `ViewConventionsTest`.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 grátis, Tailwind 4, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 1"). Ler a spec inteira antes da primeira tarefa.

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo (`feat:`, `fix:`, `test:`, `docs:`).
- Nenhum menor fica para trás (pedido do dono): todo achado de revisão, inclusive Minor, é corrigido na própria tarefa ou fatia,
  com RED antes; nada vai para `docs/superpowers/menores-pendentes.md`.
- Cor nova só como token `--color-*` em `resources/css/app.css`, com valor no claro e no `.dark`; todo par de texto/fundo novo
  medido em `tests/Unit/ThemeTokensTest.php` (texto 4,5:1; tique e ícone 3:1).
- Nada abaixo de 12 px; alvo de clique ≥ 24 px; `prefers-reduced-motion` respeitado.
- Fuso de exibição `config('app.display_timezone')` (`America/Sao_Paulo` nos testes); o banco guarda em `app.timezone` (UTC).
- Postgres de teste nesta máquina na porta 5433 (a 5432 está ocupada por outro projeto): subir com
  `docker run -d --name pg-test -e POSTGRES_USER=fluxie -e POSTGRES_PASSWORD=secret -e POSTGRES_DB=fluxie_test -p 5433:5432 postgres:18-alpine`
  e rodar os testes com `DB_PORT=5433` no ambiente (o `<env>` do `phpunit.xml` não sobrescreve variável já definida).
- Testes afetados: `git status --porcelain | cut -c4- | codegraph affected --stdin -d 2 --quiet | xargs -r php artisan test`
  (com `DB_PORT=5433`); mudança só em Blade dá zero afetados: rodar o teste do componente.

## Review Focus

1. Mensagem às 23h30 de Brasília (02h30 UTC do dia seguinte) fica no dia de Brasília, não no do UTC (teste na Tarefa 2).
2. Mensagem enviada pelo painel sem autor (`author_user_id` nulo, histórico antigo) ou de usuário apagado: linha de autor "Equipe",
   sem erro (Tarefa 2).
3. Contato sem nome: a linha de autor usa `Contact::label()` (o telefone), nunca vazio (Tarefa 2).
4. No Histórico (somente leitura, sem notas) quem abre não é o autor: mostra o nome do colega, nunca "Você" para outra pessoa
   (Tarefa 3).
5. Nota interna entre duas mensagens do mesmo autor quebra o grupo: a mensagem depois da nota abre grupo novo com linha de autor
   (Tarefa 2).

---

### Task 1: Bolha da equipe com token próprio, cliente vazado no escuro, largura de leitura

**Files:**
- Modify: `resources/css/app.css` (bloco `@theme` e `.dark`)
- Modify: `resources/views/livewire/inbox/transcript.blade.php:80-86` (classes da bolha)
- Modify: `resources/views/livewire/inbox/inbox.blade.php` (hora do card selecionado, `data-testid="card-time"`)
- Modify: `DESIGN.md` (frontmatter `colors`, seção Colors e Components → Conversa)
- Test: `tests/Unit/ThemeTokensTest.php`, `tests/Feature/Livewire/InboxTranscriptTest.php`

**Interfaces:**
- Produces: token `--color-bubble-out` (claro `#e4e4e7`, escuro `#52525b`) e o utilitário `bg-bubble-out`.

- [ ] **Step 1: Testes que falham**

Em `ThemeTokensTest`: incluir `'bubble-out'` em `TOKENS`; incluir `'bubble-out' => $t['bubble-out']` em `bubbleGrounds()` (os testes
existentes de `ink-2` e `read` sobre bolha passam a cobri-lo) e:

```php
public function test_bolha_da_equipe_tem_token_proprio_e_texto_legivel(): void
{
    $themes = $this->themes();
    $this->assertSame('#e4e4e7', $themes['light']['bubble-out'] ?? null);
    $this->assertSame('#52525b', $themes['dark']['bubble-out'] ?? null);

    foreach ($themes as $theme => $t) {
        $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink'], $t['bubble-out']), "{$theme}: ink sobre bubble-out");
    }
}

public function test_hora_do_card_selecionado_passa_sobre_muted(): void
{
    foreach ($this->themes() as $theme => $t) {
        $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink-2'], $t['muted']), "{$theme}: ink-2 sobre muted");
    }
}
```

Em `InboxTranscriptTest`, renderizando um ticket com uma mensagem do cliente e uma da equipe (seguir o padrão de montagem do
próprio arquivo):

```php
public function test_bolha_da_equipe_usa_o_token_e_a_do_cliente_fica_vazada_no_escuro(): void
{
    // ... ticket com uma mensagem IN e uma OUT (PAINEL)
    $html = /* render do Transcript */;
    $this->assertStringContainsString('[--bubble-bg:var(--color-bubble-out)]', $html);
    $this->assertStringContainsString('dark:[--bubble-bg:var(--color-canvas)]', $html);
    $this->assertStringContainsString('max-w-[min(75%,68ch)]', $html);
    $this->assertStringNotContainsString('max-w-[75%]', $html);
}
```

E no teste do card da fila (o arquivo de testes do `Inbox` que já confere `card-time`, achar com `codegraph_explore card-time`):
o card selecionado (`ticketId` igual ao do card) tem `card-time` com `text-ink-2`; os outros continuam `text-ink-3`.

- [ ] **Step 2: Rodar e ver falhar** — `DB_PORT=5433 php artisan test --filter='ThemeTokensTest|InboxTranscriptTest'`. Esperado: FAIL
  (token ausente, classes antigas).

- [ ] **Step 3: Implementar.** `--color-bubble-out: #e4e4e7;` no `@theme` e `--color-bubble-out: #52525b;` no `.dark`. Na bolha
  `$out` (equipe, não Automação, não celular): `[--bubble-bg:var(--color-bubble-out)]` no lugar de `accent-soft`. Na bolha do
  cliente (`default`): acrescentar `dark:[--bubble-bg:var(--color-canvas)]` (a coluna da conversa é `bg-canvas`, então fica vazada
  com a borda). `max-w-[75%]` → `max-w-[min(75%,68ch)]`. No `card-time`: `text-ink-2` quando `$ticketId === $item->id`, senão
  `text-ink-3`. No `DESIGN.md`: token `bubble-out` (e `bubble-out-dark`) no frontmatter, a bolha da equipe e a do cliente vazada
  no escuro na seção Conversa, a largura de 68 caracteres.

- [ ] **Step 4: Rodar e ver passar** — mesmo comando, mais os afetados. Esperado: PASS.

- [ ] **Step 5: Commit** — `feat: bolha da equipe com token próprio e largura de leitura na conversa`

---

### Task 2: `TranscriptTimeline`, a linha do tempo com dias e grupos

**Files:**
- Create: `app/Services/Inbox/TranscriptTimeline.php`
- Create: `app/Services/Inbox/TimelineRow.php`
- Test: `tests/Unit/Inbox/TranscriptTimelineTest.php` (usa `Tests\TestCase` com `RefreshDatabase` e factories, como os outros
  testes de serviço)

**Interfaces:**
- Produces:
  - `final readonly class TimelineRow { public function __construct(public string $kind, public Message|TicketNote|null $item = null, public ?string $dayLabel = null, public bool $continues = false, public ?string $author = null) {} }`
    com `$kind` em `'day' | 'message' | 'note'`.
  - `final class TranscriptTimeline { /** @param Collection<int, Message> $messages @param Collection<int, TicketNote> $notes @return list<TimelineRow> */ public function build(Collection $messages, Collection $notes, string $tz, CarbonInterface $now, ?int $viewerId): array }`

Regras (da spec):
- Ordem: mensagens por `sent_at` e notas por `created_at`, juntas, estável.
- Antes do primeiro item de cada dia (no fuso `$tz`) uma linha `day` com o rótulo: `Hoje`, `Ontem`, senão
  `<dia da semana>., dd/mm` com os nomes `dom. seg. ter. qua. qui. sex. sáb.`; de outro ano que o de `$now`, `dd/mm/aaaa`.
- Autor de uma mensagem (`author`): `IN` → `$message->contact?->label()` ou `'Cliente'`; `OUT` com origem `PAINEL` →
  `'Você'` se `author_user_id === $viewerId`, senão `$message->author?->name` ou `'Equipe'`; `BOT` e `FORA_DO_PAINEL` → `null`
  (essas bolhas já têm rótulo próprio).
- `continues = true` quando o item anterior é mensagem do mesmo autor-chave (direção, origem e `author_user_id`), do mesmo dia e
  com no máximo 300 s entre os `sent_at`. Nota nunca continua grupo e quebra o grupo seguinte.
- `author` só vem preenchido quando `continues = false` (a linha de autor aparece só na primeira bolha do grupo).

- [ ] **Step 1: Testes que falham** (todos com `$now = CarbonImmutable::parse('2026-11-30 15:00', 'America/Sao_Paulo')`):

```php
test_separa_dias_com_hoje_ontem_e_dia_da_semana()           // msgs em 24/11, 29/11 e 30/11 → labels ['seg., 24/11', 'Ontem', 'Hoje']
test_outro_ano_mostra_a_data_completa()                      // msg em 2025-12-31 → '31/12/2025'
test_dia_segue_o_fuso_de_exibicao_e_nao_o_utc()              // sent_at '2026-11-30 02:30' UTC → fica em 'Ontem' (29/11 23h30 em Brasília)
test_mensagens_seguidas_do_mesmo_autor_formam_grupo()        // 3 IN em 15:00, 15:02, 15:04 → continues [false, true, true]; author só na primeira
test_mais_de_cinco_minutos_abre_grupo_novo()                 // IN 15:00 e IN 15:06 → continues [false, false]
test_nota_quebra_o_grupo()                                   // IN 15:00, nota 15:01, IN 15:02 → a última tem continues false e author preenchido
test_autor_da_equipe_e_voce_o_colega_ou_equipe()             // OUT PAINEL do viewer → 'Você'; de outro usuário → nome dele; author_user_id nulo → 'Equipe'
test_cliente_sem_nome_usa_o_telefone()                       // contato sem name → author igual a $contact->label()
test_automacao_e_celular_nao_tem_linha_de_autor()            // origens BOT e FORA_DO_PAINEL → author null
```

- [ ] **Step 2: Rodar e ver falhar** — `DB_PORT=5433 php artisan test --filter=TranscriptTimelineTest`. Esperado: FAIL (classe
  inexistente).
- [ ] **Step 3: Implementar** `TimelineRow` e `TranscriptTimeline::build` com as regras acima.
- [ ] **Step 4: Rodar e ver passar.** Esperado: PASS.
- [ ] **Step 5: Commit** — `feat: linha do tempo da conversa com separador de dia e grupos por autor`

---

### Task 3: A conversa desenha a linha do tempo

**Files:**
- Modify: `app/Services/Inbox/TranscriptQuery.php:30` (carregar também `author` nas mensagens)
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (trocar o `@php $timeline` pelo serviço; separador; linha de autor;
  bolha que continua grupo)
- Modify: `DESIGN.md` (Components → Conversa: separador de dia e agrupamento)
- Test: `tests/Feature/Livewire/InboxTranscriptTest.php`, teste do Histórico que renderiza a conversa (achar com
  `codegraph_explore History Index transcript`)

**Interfaces:**
- Consumes: `TranscriptTimeline::build(Collection $messages, Collection $notes, string $tz, CarbonInterface $now, ?int $viewerId): array`
  e `TimelineRow` (Tarefa 2).

Desenho (da spec): separador `data-testid="day-separator"`, `role="separator"`, centralizado, texto 12 px `text-ink-2`, pílula
`bg-surface border border-line rounded-full px-2.5`; linha de autor `data-testid="author-line"`, 12 px `text-ink-3`, nome em
`font-semibold text-ink-2`, alinhada ao lado da bolha (esquerda para o cliente, direita para a equipe); bolha que continua grupo
com `data-continues="1"`, espaço de 2 px até a anterior e o canto do lado do autor menor (`rounded-ss-sm` no cliente,
`rounded-se-sm` na equipe). A hora e os tiques continuam em cada bolha.

- [ ] **Step 1: Testes que falham** (em `InboxTranscriptTest`, com `travelTo('2026-11-30 18:00:00')` UTC só para fixar "hoje"):

```php
test_conversa_de_dois_dias_tem_um_separador_por_dia()         // assertSeeInOrder(['Ontem', 'Hoje']) e 2 ocorrências de data-testid="day-separator"
test_primeira_bolha_do_grupo_tem_linha_de_autor_e_as_seguintes_nao()  // 2 IN seguidas → 1 author-line com o nome; 1 data-continues="1"
test_mensagem_do_proprio_usuario_mostra_voce()                // OUT PAINEL com author_user_id do usuário logado → 'Você'
```

No teste do Histórico: um colega abre o ticket encerrado de outro atendente → a linha de autor mostra o nome do atendente e não
`Você`.

- [ ] **Step 2: Rodar e ver falhar.** Esperado: FAIL.
- [ ] **Step 3: Implementar.** `TranscriptQuery` passa a carregar `author`. Na view, montar
  `app(TranscriptTimeline::class)->build($messages, $notes ?? collect(), $tz, now(), auth()->id())` e iterar as linhas: `day`
  desenha o separador, `note` inclui `livewire.inbox.note` como hoje, `message` desenha a linha de autor (se `$row->author`) e a
  bolha atual com os acréscimos de grupo. O contêiner `space-y-2` continua; a linha que continua grupo usa `mt-0.5!`.
- [ ] **Step 4: Rodar e ver passar**, mais os afetados (`InboxNotesTranscriptTest`, `TranscriptOrderTest`, `TranscriptContextMenuTest`).
- [ ] **Step 5: Commit** — `feat: conversa com separador de dia, linha de autor e bolhas agrupadas`

---

### Task 4: Cabeçalho da conversa com nome em 16 px e selos de setor e responsável

**Files:**
- Modify: `resources/views/livewire/inbox/inbox.blade.php:217-243` (`header-title`, `$line`, `header-line`)
- Test: o teste que hoje confere `header-line`/`data-line` (achar com `codegraph_explore header-line`)

Desenho (da spec): nome em `text-base font-semibold`. `$line` passa a ser só `protocolo · telefone · canal` (mais o número do canal
quando `$showChannel`). Setor (`$ticket->sector?->name ?? 'Fila geral'`) e responsável (`$ticket->assignee?->name ?? 'Não atribuído'`)
viram chips `data-testid="header-sector"` e `data-testid="header-assignee"`, `shrink-0 rounded-sm bg-canvas px-1.5 py-0.5 text-xs
text-ink-2`, antes da linha que trunca. O protocolo continua mono; telefone e canal em Inter.

- [ ] **Step 1: Teste que falha:** ticket com setor "Vendas" e responsável "Ana" → `header-sector` contém `Vendas`,
  `header-assignee` contém `Ana`, `data-line` não contém `Vendas` nem `Ana`; ticket sem setor → chip `Fila geral`; sem responsável
  → chip `Não atribuído`. Ajustar as asserções antigas sobre o conteúdo de `data-line`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais os afetados.
- [ ] **Step 5: Commit** — `feat: cabeçalho da conversa com setor e responsável em selos`

---

### Task 5: Base tipográfica: variantes da Inter e títulos de painel em 16 px

**Files:**
- Modify: `resources/css/app.css` (`@layer base`: `body { font-feature-settings: "cv05", "cv08"; }`)
- Modify: `resources/views/components/panel.blade.php:9` (título `text-sm` → `text-base`)
- Modify: `DESIGN.md` (frontmatter `typography`: papel `title-lg` 16 px/600; Hierarchy; regra "The Mono Counts Rule" reescrita
  como na spec: mono só para código; números em Inter com `tabular-nums`)
- Test: `tests/Unit/ThemeTokensTest.php` (ou o teste de CSS existente), teste do `x-panel` (achar com `codegraph_explore x-panel panel`)

- [ ] **Step 1: Testes que falham:** o CSS contém `font-feature-settings: "cv05", "cv08"`; o título do `x-panel` renderiza com
  `text-base` e não `text-sm`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: variantes da Inter e títulos de painel em 16 px`

---

### Task 6: JetBrains Mono só em código

**Files:**
- Modify: as views com `font-mono` usado para dado (hoje 89 ocorrências; lista com `grep -rn font-mono resources/views`)
- Modify: `resources/js/*.js` só se algum gerar `font-mono` para dado
- Test: `tests/Unit/ViewConventionsTest.php`

Regra (da spec): **fica mono** protocolo, versão, sessão, URL (webhook), IP, identificador técnico (ids, chaves e variáveis do editor
de Automação, nomes de variável de ambiente), nome de arquivo, código de pareamento, códigos de recuperação do 2FA, o atalho
"Ctrl K", o botão "Monoespaçado" da assinatura e os rótulos de autor/estado em caixa-alta dentro da bolha (Automação, nota interna,
enviada pelo celular, falha, "Antes:"). **Sai da mono e ganha `tabular-nums`** hora, data, telefone, contadores (abas, não lidas,
resumo da fila, selos de número), durações, tamanhos, porcentagens, valores de cartão e de tabela (Relatórios, Auditoria, Backups,
Retenção, Sistema, Google Contatos, Alertas), marcadores de passo e o tempo do áudio. Texto que não é dado (por exemplo a mensagem
de teste enviada em `channel-card.blade.php:246`) volta a ser Inter comum. Linha que mistura protocolo e telefone
(`history/index.blade.php:123`) separa em dois `span`.

- [ ] **Step 1: Teste que falha** em `ViewConventionsTest`:

```php
/** Mono só em código (DESIGN.md, "The Mono Counts Rule"): cada view com `font-mono` está aqui com o motivo. */
public function test_font_mono_so_nas_views_aprovadas(): void
{
    $allowed = [
        // 'caminho/relativo.blade.php' => 'motivo (o que é código ali)',
    ];

    foreach ($this->views() as $path => $html) {
        if ($path === 'welcome.blade.php' || ! str_contains($html, 'font-mono')) {
            continue;
        }

        $this->assertArrayHasKey($path, $allowed, "{$path}: font-mono só para código; número e data usam tabular-nums");
    }
}
```

E asserções diretas: `livewire/inbox/message-time.blade.php`, o `card-time`, o `card-unread`, os contadores das abas e o valor do
`x-stat` não contêm `font-mono` e contêm `tabular-nums`.

- [ ] **Step 2: Rodar e ver falhar** — `DB_PORT=5433 php artisan test --filter=ViewConventionsTest`. Esperado: FAIL listando as
  views com mono.
- [ ] **Step 3: Implementar** a troca pela regra acima e preencher `$allowed` só com as views que ficam com mono, cada uma com o
  motivo.
- [ ] **Step 4: Rodar e ver passar**, mais a suíte de Feature das telas tocadas (testes que conferem `font-mono` em markup precisam
  ser ajustados para a regra nova, não apagados).
- [ ] **Step 5: Commit** — `refactor: JetBrains Mono só em código, números em Inter alinhada`

---

### Task 7: Cenário de conferência visual: conversa de dois dias

**Files:**
- Create: `database/seeders/Cenarios/ConversaDeDoisDias.php`
- Modify: `database/seeders/AmbienteDeTesteSeeder.php` (chamar o cenário)
- Test: `tests/Feature/AmbienteDeTesteSeederTest.php` (achar o caminho com `codegraph_explore AmbienteDeTesteSeederTest`)

Cenário: um ticket em atendimento do admin de teste com contato "Maria Souza": ontem 09:12 e 09:12 duas mensagens do cliente,
09:20 uma da equipe (autor o admin); hoje 08:03 uma do cliente, 08:05 duas da equipe (uma do admin, uma do atendente de teste) e
uma resposta da Automação; uma nota interna entre as duas de hoje da equipe. Datas relativas a `now()` no fuso de exibição.

- [ ] **Step 1: Teste que falha:** depois do seeder existe o ticket da "Maria Souza" com mensagens em dois dias diferentes no fuso de
  exibição, pelo menos uma de origem `BOT` e uma nota.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** o cenário no padrão dos outros de `Cenarios/`.
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `test: cenário de conversa de dois dias no ambiente de teste`

---

## Fim da fatia

Depois da Tarefa 7 a controladora roda Pint, Larastan e PHPMD nos arquivos tocados e pede ao `conferente-visual` a conversa do
cenário novo em 1280×720, 1920×1080 e 2560×1440, claro e escuro. O portão 7 completo e a revisão do branch (`revisor-final`) ficam
para o fim da fatia 7.
