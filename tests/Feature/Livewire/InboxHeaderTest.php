<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\AutoCloseSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Cabeçalho da conversa responsivo à largura da coluna (container queries), não da janela (spec 4a). */
class InboxHeaderTest extends TestCase
{
    use RefreshDatabase;

    private function xpath(TicketStatus $status = TicketStatus::AGUARDANDO, array $override = [], ?User $as = null): \DOMXPath
    {
        $ticket = Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create(['name' => 'João Pereira'])->id,
            'status' => $status,
            'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null,
            'waiting_since' => now()->subHour(),
            'sla_warn_at' => now()->subMinutes(30),
            'sla_due_at' => now()->subMinute(),
        ], $override));

        $html = Livewire::actingAs($as ?? User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $ticket->id)->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_coluna_da_conversa_e_container(): void
    {
        $column = $this->xpath()->query('//*[@data-testid="conversation-column"]')->item(0);

        $this->assertNotNull($column);
        $this->assertStringContainsString('@container', $column->getAttribute('class'));
    }

    /** @return list<string> os itens do menu "Mais ações" do cabeçalho */
    private function menuItems(\DOMXPath $xpath): array
    {
        $items = [];

        foreach ($xpath->query('//header//*[@data-testid="header-more-menu"]//*[@data-flux-menu-item]') as $item) {
            $items[] = trim((string) preg_replace('/\s+/', ' ', $item->textContent));
        }

        return $items;
    }

    public function test_transferir_e_reatribuir_ficam_no_menu_mais_acoes_e_nao_avulsos(): void
    {
        AutoCloseSettings::save(['enabled' => false]); // aqui só importam Transferir e Reatribuir
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $this->assertNotNull($xpath->query('//header//button[@aria-label="Mais ações"]')->item(0));
        $this->assertSame(['Transferir', 'Reatribuir'], $this->menuItems($xpath));
        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Transferir" or @aria-label="Reatribuir"]')->length);
    }

    /** O responsável com a opção "pode transferir" ligada transfere, mas só supervisor e admin reatribuem. */
    public function test_quem_so_pode_transferir_ve_so_transferir_no_menu(): void
    {
        AutoCloseSettings::save(['enabled' => false]); // aqui só importam Transferir e Reatribuir
        $attendant = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => true]);

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $attendant->id], $attendant);

        $this->assertSame(['Transferir'], $this->menuItems($xpath));
    }

    public function test_sem_permissao_de_transferir_nem_reatribuir_nao_ha_menu_mas_o_encerrar_fica(): void
    {
        AutoCloseSettings::save(['enabled' => false]); // aqui só importam Transferir e Reatribuir
        $attendant = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => false]);

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $attendant->id], $attendant);

        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Mais ações"]')->length);
        $this->assertNotNull($xpath->query('//header//button[normalize-space(.)="Encerrar"]')->item(0));
    }

    public function test_assumir_e_encerrar_mantem_o_texto(): void
    {
        $xpath = $this->xpath();

        foreach (['Assumir', 'Encerrar'] as $action) {
            $button = $xpath->query('//header//button[normalize-space(.)="'.$action.'"]')->item(0);

            $this->assertNotNull($button, $action);
            $this->assertStringNotContainsString('hidden', $button->getAttribute('class'), $action);
        }
    }

    /** Com o Transferir avulso, o "…" só sobra em coluna larga se tiver Reatribuir. */
    public function test_transferir_e_botao_na_coluna_larga_e_item_do_menu_na_estreita(): void
    {
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $button = $xpath->query('//header//button[@data-testid="header-transfer"]')->item(0);
        $this->assertNotNull($button);
        $this->assertSame("openPanel('transfer')", $button->getAttribute('wire:click'));
        $this->assertSame('Transferir', trim($button->textContent));
        // `hidden` puro perde para o `inline-flex` de base do flux:button (vem depois no CSS); a variante de container ganha.
        $this->assertStringContainsString('@max-3xl:hidden', $button->getAttribute('class'));
        $this->assertDoesNotMatchRegularExpression('/(^|\s)hidden(\s|$)/', $button->getAttribute('class'));

        $item = $xpath->query('//header//*[@data-testid="header-more-menu"]//*[@data-flux-menu-item][normalize-space(.)="Transferir"]')->item(0);
        $this->assertNotNull($item);
        $this->assertStringContainsString('@3xl:hidden', $item->getAttribute('class'));

        $reassign = $xpath->query('//header//*[@data-testid="header-more-menu"]//*[@data-flux-menu-item][normalize-space(.)="Reatribuir"]')->item(0);
        $this->assertNotNull($reassign);
        $this->assertStringNotContainsString('@3xl:hidden', $reassign->getAttribute('class'));
        // Com Reatribuir, o gatilho do "…" fica em qualquer largura.
        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Mais ações"]/ancestor-or-self::*[contains(@class,"@3xl:hidden")]')->length);
    }

    public function test_menu_mais_some_na_coluna_larga_quando_so_tem_transferir(): void
    {
        AutoCloseSettings::save(['enabled' => false]); // aqui só importam Transferir e Reatribuir
        $attendant = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => true]);

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $attendant->id], $attendant);

        $this->assertNotNull($xpath->query('//header//button[@aria-label="Mais ações"]')->item(0));
        $this->assertSame(1, $xpath->query('//header//button[@aria-label="Mais ações"]/ancestor-or-self::*[contains(@class,"@3xl:hidden")]')->length);
    }

    public function test_ordem_das_acoes_do_cabecalho(): void
    {
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $order = [];
        foreach ($xpath->query('//header//button[@aria-controls="ticket-details"]/../*') as $node) {
            $label = trim((string) preg_replace('/\s+/', ' ', $node->getAttribute('aria-label') ?: $node->textContent));
            $order[] = $node->getAttribute('data-testid') ?: ($node->hasAttribute('data-flux-dropdown') ? 'menu' : $label);
        }

        $this->assertSame(['header-transfer', 'Tomar', 'menu', 'Encerrar'], array_values(array_slice($order, 2)));
    }

    public function test_sla_vai_para_a_linha_de_baixo(): void
    {
        $xpath = $this->xpath();

        $this->assertSame(0, $xpath->query('//*[@data-testid="header-title"]//*[@data-testid="header-sla"]')->length);
        $sla = $xpath->query('//*[@data-testid="header-line"]/preceding-sibling::*[@data-testid="header-sla"]')->item(0);

        $this->assertNotNull($sla);
        $this->assertStringContainsString('SLA estourado: venceu', trim(preg_replace('/\s+/', ' ', $sla->textContent)));
        $this->assertSame('status', $sla->getAttribute('role'));
    }

    /** SLA longo em coluna estreita: o protocolo desce de linha em vez de encolher até sumir, e o SLA não estoura a largura. */
    public function test_linha_do_protocolo_nao_some_com_sla_longo(): void
    {
        $xpath = $this->xpath();
        $line = $xpath->query('//*[@data-testid="header-line"]')->item(0);
        $sla = $xpath->query('//*[@data-testid="header-sla"]')->item(0);

        $this->assertMatchesRegularExpression('/(^|\s)flex-wrap(\s|$)/', $line->parentNode->getAttribute('class'));
        $this->assertStringNotContainsString('truncate', $line->getAttribute('class'));
        $this->assertStringContainsString('min-w-0', $sla->getAttribute('class'));
        $this->assertStringNotContainsString('shrink-0', $sla->getAttribute('class'));
    }

    // O SLA abre a linha de baixo (que já quebra): em coluna estreita o texto quebra em vez de ser cortado.
    public function test_sla_do_cabecalho_quebra_de_linha_em_vez_de_cortar(): void
    {
        $sla = $this->xpath()->query('//*[@data-testid="header-sla"]')->item(0);

        $this->assertNotNull($sla);
        $this->assertStringNotContainsString('whitespace-nowrap', $sla->getAttribute('class'));
        $this->assertStringNotContainsString('truncate', $sla->getAttribute('class'));
    }

    public function test_ticket_encerrado_nao_mostra_acoes_nem_sla(): void
    {
        $xpath = $this->xpath(TicketStatus::ENCERRADO);

        $this->assertSame(0, $xpath->query('//*[@data-testid="header-sla"]')->length);
        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Transferir" or @aria-label="Reatribuir" or @aria-label="Mais ações"]')->length);
    }

    public function test_cabecalho_nao_quebra_linha_em_lg_para_as_acoes_nao_descerem_ao_abrir_detalhes(): void
    {
        $xpath = $this->xpath();
        $header = $xpath->query('//header[.//*[@data-testid="header-title"]]')->item(0);
        $text = $xpath->query('//*[@data-testid="header-title"]/..')->item(0);

        $actions = $xpath->query('.//button[@aria-controls="ticket-details"]/..', $header)->item(0);
        $line = $xpath->query('//*[@data-testid="header-line"]')->item(0);

        $this->assertStringContainsString('xl:flex-nowrap', $header->getAttribute('class'));
        $this->assertStringContainsString('xl:basis-0', $text->getAttribute('class'));
        $this->assertStringContainsString('xl:shrink-0', $actions->getAttribute('class'));
        $title = $xpath->query('//*[@data-testid="header-title"]')->item(0);
        $this->assertMatchesRegularExpression('/(^|\s)xl:flex-nowrap/', $title->getAttribute('class'));
        $this->assertStringContainsString('shrink-0', $xpath->query('//*[@data-testid="header-title"]/*[2]')->item(0)->getAttribute('class'));
        $this->assertStringNotContainsString('break-words', $line->getAttribute('class'));
    }

    /** Detalhes lado a lado só a partir de 2xl; abaixo disso abre por cima da conversa (sheet), como abaixo de lg. */
    public function test_detalhes_so_ficam_lado_a_lado_a_partir_de_2xl(): void
    {
        $xpath = $this->xpath();
        $grid = $xpath->query('//*[@x-data="ticketDetails"]')->item(0)->getAttribute('class');

        $this->assertStringContainsString('lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)]', $grid);
        $this->assertStringContainsString('2xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]', $grid);
        $this->assertStringNotContainsString('lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var', $grid);
        $this->assertDoesNotMatchRegularExpression('/(340|380|360)px/', $grid);
        $this->assertSame(1, $xpath->query('//header//button[@aria-controls="ticket-details"][contains(concat(" ",@class," ")," 2xl:hidden ")]')->length);
        $this->assertSame(1, $xpath->query('//header//button[@aria-controls="ticket-details"][contains(@class,"max-2xl:hidden")]')->length);
    }

    /** Transcrição e composer ficam numa coluna de 860 px centralizada; o cabeçalho segue na largura toda. */
    public function test_transcricao_e_composer_ficam_na_coluna_de_leitura_de_860px(): void
    {
        $xpath = $this->xpath();
        $classes = fn (string $query): string => $xpath->query($query)->item(0)?->getAttribute('class') ?? '';

        foreach (['reading-column', 'composer-column'] as $id) {
            $column = $classes('//*[@data-testid="'.$id.'"]');
            $this->assertStringContainsString('mx-auto w-full max-w-[860px]', $column, $id);
        }
        $this->assertStringNotContainsString('max-w-[860px]', $classes('//*[@data-testid="conversation-column"]//header'));
        $this->assertSame(1, $xpath->query('//footer//*[@data-testid="composer-column"]')->length, 'o composer fica no footer');
        $this->assertSame(1, $xpath->query('//*[@data-testid="reading-column"]/*[@role="status"]')->length, 'o "digitando…" fica dentro da coluna');
        $this->assertSame(1, $xpath->query('//*[@data-testid="reading-column"]/ancestor::div[contains(@class,"overflow-y-auto")]')->length);
    }

    private function lockTicket(User $owner, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $owner->id,
        ], $override));
    }

    private function domOf(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_responsavel_marca_e_desmarca_nao_fecha_sozinho_com_cadeado_no_cabecalho_e_na_fila(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $lock = '//*[@data-testid="keep-open-lock"][@title="Não fecha sozinho"][@aria-label="Não fecha sozinho"]';

        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $xpath = $this->domOf($component->html());
        $this->assertSame(['Não fecha sozinho'], $this->menuItems($xpath));
        $this->assertSame(0, $xpath->query($lock)->length);

        $component->call('toggleAutoClosePause', true);
        $this->assertNotNull($ticket->fresh()->auto_close_paused_at);
        $xpath = $this->domOf($component->html());
        $this->assertSame(1, $xpath->query('//header//*[@data-testid="header-title"]/*[@data-testid="keep-open-lock"]')->length, 'cadeado no cabeçalho, ao lado do selo');
        $this->assertSame(1, $xpath->query('//*[@data-testid="card-time"]/preceding-sibling::*[@data-testid="keep-open-lock"]')->length, 'cadeado no card, antes da hora');
        $this->assertSame(1, $xpath->query('//*[@data-testid="card-time"]/preceding-sibling::*[@data-testid="keep-open-lock"][contains(@class,"self-center")]')->length, 'o cadeado do card se centraliza na linha em vez de ficar na linha de base (4 px acima da hora)');
        $this->assertSame(0, $xpath->query('//*[@data-testid="keep-open-lock"]/text()[normalize-space()]')->length, 'sem texto visível');

        $component->call('toggleAutoClosePause', false);
        $this->assertNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(0, $this->domOf($component->html())->query($lock)->length);
    }

    public function test_quem_nao_e_o_responsavel_nao_marca_o_ticket(): void
    {
        $sector = Sector::factory()->create();
        $ticket = $this->lockTicket(User::factory()->create(['role' => UserRole::ATENDENTE]), ['sector_id' => $sector->id]);
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach($sector);

        Livewire::actingAs($other)->test(Inbox::class)->set('ticketId', $ticket->id)->call('toggleAutoClosePause', true)->assertForbidden();

        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    public function test_tela_velha_pedindo_o_estado_que_ja_vale_nao_desfaz_a_marca_e_recebe_o_aviso(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $first = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $stale = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);

        $first->call('toggleAutoClosePause', true);
        $stale->call('toggleAutoClosePause', true)->assertSet('notice', 'Outra pessoa já tinha mudado esta opção.');

        $this->assertNotNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(1, $ticket->events()->where('type', 'auto_close_paused')->count());
    }

    public function test_ticket_encerrado_no_meio_mostra_o_aviso_de_encerrado_e_nao_o_403(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $component->call('toggleAutoClosePause', true)
            ->assertOk()
            ->assertSet('notice', 'Este ticket já foi encerrado por outra pessoa.');

        $this->assertNull($ticket->fresh()->auto_close_paused_at);
    }

    public function test_item_do_menu_manda_o_estado_pretendido_e_o_diz_aos_leitores_de_tela(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent);
        $item = '//*[@data-flux-menu-item][contains(normalize-space(.),"Não fecha sozinho")]';
        $state = '//*[contains(@class,"sr-only")][normalize-space(.)="(ligado)"]';

        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id);
        $xpath = $this->domOf($component->html());
        $this->assertSame(1, $xpath->query($item.'[@*[name()="wire:click"]="toggleAutoClosePause(true)"]')->length);
        $this->assertSame(0, $xpath->query($item.$state)->length, 'desligado: nada a dizer');
        $this->assertSame(0, $xpath->query($item.'[@aria-checked]')->length, 'aria-checked é inválido em menuitem');

        $component->call('toggleAutoClosePause', true);
        $xpath = $this->domOf($component->html());
        $this->assertSame(1, $xpath->query($item.'[@*[name()="wire:click"]="toggleAutoClosePause(false)"]')->length);
        $this->assertSame(1, $xpath->query($item.$state)->length, 'ligado: o leitor de tela ouve "(ligado)"');
        $this->assertSame(0, $xpath->query($item.'[@aria-checked]')->length);
    }

    public function test_com_a_rotina_desligada_o_item_some_e_o_cadeado_continua(): void
    {
        AutoCloseSettings::save(['enabled' => false]);
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->lockTicket($agent, ['auto_close_paused_at' => now()]);

        $xpath = $this->domOf(Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id)->html());

        $this->assertSame(0, $xpath->query('//header//*[@data-testid="header-more-menu"]')->length);
        $this->assertSame(1, $xpath->query('//header//*[@data-testid="keep-open-lock"]')->length);
    }

    public function test_responsavel_sem_transferir_ve_o_menu_so_com_nao_fecha_sozinho(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => false]);

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $agent->id], $agent);

        $this->assertSame(['Não fecha sozinho'], $this->menuItems($xpath));
        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Mais ações"]/ancestor-or-self::*[contains(@class,"@3xl:hidden")]')->length);
    }

    /** Tooltip no gatilho do menu ⋯ faz o Esc fechar o menu com InvalidStateError (showPopover); o title dá o mesmo aviso sem popover. */
    public function test_gatilho_do_menu_mais_acoes_usa_title_e_nao_tooltip(): void
    {
        AutoCloseSettings::save(['enabled' => false]); // aqui só importa o gatilho do menu
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $trigger = $xpath->query('//header//button[@aria-label="Mais ações"]')->item(0);
        $this->assertNotNull($trigger);
        $this->assertSame(0, $xpath->query('ancestor::*[name()="ui-tooltip"]', $trigger)->length);
        $this->assertSame('Mais ações', $trigger->getAttribute('title'));
    }
}
