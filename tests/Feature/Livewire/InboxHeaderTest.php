<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\AutoCloseSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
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

    /** O Assumir só reage ao próprio `claim`: sem o alvo, qualquer requisição do componente desabilitava o botão e ele piscava. */
    public function test_os_dois_assumir_so_reagem_ao_claim(): void
    {
        $xpath = $this->xpath();
        $buttons = $xpath->query('//button[@*[name()="wire:click"]="claim"]');

        $this->assertSame(2, $buttons->length, 'cabeçalho e convite do campo');

        foreach ($buttons as $button) {
            $this->assertSame('claim', $button->getAttribute('wire:target'));
            $this->assertSame('disabled', $button->getAttribute('wire:loading.attr'));
        }
    }

    /** O leitor de tela só anuncia o que muda numa região que já estava no DOM: o invólucro é permanente e o `x-show` fica no filho. */
    public function test_avisos_ao_vivo_ficam_em_involucro_permanente(): void
    {
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $client = $xpath->query('//*[@data-testid="reading-column"]/*[@role="status" and @aria-live="polite"]')->item(0);
        $this->assertNotNull($client, 'digitando do cliente');
        $this->assertFalse($client->hasAttribute('x-show'));
        $this->assertSame(1, $xpath->query('./*[@x-show]//*[contains(@x-text, "clientPresence")]', $client)->length);

        $viewers = $xpath->query('//*[@data-presence-viewers]/*[@role="status" and @aria-live="polite"]')->item(0);
        $this->assertNotNull($viewers, 'presentes');
        $this->assertFalse($viewers->hasAttribute('x-show'));
        $this->assertSame(1, $xpath->query('.//*[@x-text="description"]', $viewers)->length);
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

    /** Transferir é botão avulso e único (setor e pessoa no mesmo painel); o menu não tem "Passar para outra pessoa". */
    public function test_transferir_e_avulso_e_o_menu_nao_tem_passar_para_outra_pessoa(): void
    {
        $owner = ['assigned_user_id' => User::factory()->create()->id, 'sla_due_at' => null, 'sla_warn_at' => null];

        AutoCloseSettings::save(['enabled' => false]);
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, $owner);
        $this->assertNotNull($xpath->query('//header//button[@data-testid="header-transfer"]')->item(0));
        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Mais ações"]')->length);

        AutoCloseSettings::save(['enabled' => true]);
        $this->assertSame(['Não fecha sozinho'], $this->menuItems($this->xpath(TicketStatus::EM_ATENDIMENTO, $owner)));
    }

    /** O responsável com a opção "pode transferir" ligada vê o botão e nenhum menu. */
    public function test_quem_so_pode_transferir_ve_o_botao_e_nenhum_menu(): void
    {
        AutoCloseSettings::save(['enabled' => false]);
        $attendant = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => true]);

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $attendant->id, 'sla_due_at' => null, 'sla_warn_at' => null], $attendant);

        $this->assertNotNull($xpath->query('//header//button[@data-testid="header-transfer"]')->item(0));
        $this->assertSame(0, $xpath->query('//header//button[@aria-label="Mais ações"]')->length);
    }

    public function test_sem_permissao_de_transferir_nao_ha_botao_nem_menu_mas_o_encerrar_fica(): void
    {
        AutoCloseSettings::save(['enabled' => false]);
        $attendant = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => false]);

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $attendant->id, 'sla_due_at' => null, 'sla_warn_at' => null], $attendant);

        $this->assertSame(0, $xpath->query('//header//button[@data-testid="header-transfer"]')->length);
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

    /** O Transferir fica visível em qualquer largura: as ações quebram de linha em vez de esconder a ação central. */
    public function test_transferir_e_botao_visivel_em_qualquer_largura_e_nao_repete_no_menu(): void
    {
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $button = $xpath->query('//header//button[@data-testid="header-transfer"]')->item(0);
        $this->assertNotNull($button);
        $this->assertSame("openPanel('transfer')", $button->getAttribute('wire:click'));
        $this->assertSame('Transferir', trim($button->textContent));
        $this->assertDoesNotMatchRegularExpression('/(^|\s)(@max-[a-z0-9]+:)?hidden(\s|$)/', $button->getAttribute('class'));
        $this->assertSame(0, $xpath->query('//header//*[@data-testid="header-more-menu"]//*[@data-flux-menu-item][normalize-space(.)="Transferir"]')->length);
        $this->assertSame(0, $xpath->query('//header//*[contains(@class,"@3xl:hidden")]')->length);
    }

    /** Trocar de Transferir para Encerrar direto: cada painel tem a própria chave, então o Livewire troca o form e o init() do inboxPanel (foco, quem abriu) roda de novo. */
    public function test_trocar_de_painel_direto_recria_o_form_com_chave_propria(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE, 'can_transfer' => true]);
        $ticket = $this->lockTicket($agent);
        $component = Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id)->call('openPanel', 'transfer');

        $xpath = $this->domOf($component->html());
        $this->assertSame(1, $xpath->query('//form[@*[name()="wire:key"]="panel-transfer"]')->length);

        $component->call('openPanel', 'close');

        $xpath = $this->domOf($component->html());
        $this->assertSame(1, $xpath->query('//form[@*[name()="wire:key"]="panel-close"]')->length);
        $this->assertSame(0, $xpath->query('//form[@*[name()="wire:key"]="panel-transfer"]')->length);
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
        $sla = $xpath->query('//*[@data-testid="header-line"]/preceding-sibling::*[@role="status"]/*[@data-testid="header-sla"]')->item(0);

        $this->assertNotNull($sla);
        $this->assertStringContainsString('SLA estourado: venceu', trim(preg_replace('/\s+/', ' ', $sla->textContent)));
        $this->assertSame(0, $xpath->query('//*[@data-testid="header-sla"][@role]')->length, 'o papel de status fica no invólucro');
    }

    /** O SLA mora numa região viva com chave da conversa: a região fica no DOM e só o texto dentro dela muda. */
    public function test_sla_fica_numa_regiao_viva_com_chave_da_conversa(): void
    {
        $xpath = $this->xpath();
        $region = $xpath->query('//*[@data-testid="header-line"]/preceding-sibling::*[@role="status"]')->item(0);

        $this->assertNotNull($region, 'região viva do SLA');
        $this->assertSame('polite', $region->getAttribute('aria-live'));
        $this->assertSame('header-sla-'.Ticket::query()->latest('id')->value('id'), $region->getAttribute('wire:key'));
        $this->assertNotNull($xpath->query('./*[@data-testid="header-sla"]', $region)->item(0));
    }

    /** Sem SLA (ticket sem prazo ou encerrado) a região continua no DOM, vazia: a primeira mensagem de SLA aparece dentro dela. */
    public function test_regiao_do_sla_existe_sem_sla(): void
    {
        foreach ([$this->xpath(TicketStatus::AGUARDANDO, ['sla_due_at' => null]), $this->xpath(TicketStatus::ENCERRADO)] as $xpath) {
            $region = $xpath->query('//*[@data-testid="header-line"]/preceding-sibling::*[@role="status"][@aria-live="polite"]')->item(0);

            $this->assertNotNull($region);
            $this->assertSame(0, $xpath->query('./*[@data-testid="header-sla"]', $region)->length);
            $this->assertSame('', trim($region->textContent));
        }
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
        $this->assertSame(0, $xpath->query('//header//button[@data-testid="header-transfer" or @aria-label="Mais ações"]')->length);
    }

    /** Em 2xl os Detalhes abrem ao lado e estreitam a conversa: a linha não quebra para as ações não pularem. Abaixo disso (Detalhes por cima) as ações descem e o nome fica com a linha inteira. */
    public function test_cabecalho_so_trava_a_linha_em_2xl_e_abaixo_disso_o_nome_fica_com_a_linha(): void
    {
        $xpath = $this->xpath();
        $header = $xpath->query('//header[.//*[@data-testid="header-title"]]')->item(0);
        $text = $xpath->query('//*[@data-testid="header-title"]/..')->item(0);

        $actions = $xpath->query('.//button[@aria-controls="ticket-details"]/..', $header)->item(0);
        $line = $xpath->query('//*[@data-testid="header-line"]')->item(0);

        $this->assertStringContainsString('2xl:flex-nowrap', $header->getAttribute('class'));
        $this->assertStringContainsString('2xl:basis-0', $text->getAttribute('class'));
        $this->assertStringContainsString('2xl:shrink-0', $actions->getAttribute('class'));
        $title = $xpath->query('//*[@data-testid="header-title"]')->item(0);
        $this->assertMatchesRegularExpression('/(^|\s)flex-nowrap/', $title->getAttribute('class'), 'a linha do nome não quebra: o selo não desce ao assumir');
        $this->assertStringContainsString('shrink-0', $xpath->query('//*[@data-testid="header-title"]/*[2]')->item(0)->getAttribute('class'));
        $this->assertStringNotContainsString('break-words', $line->getAttribute('class'));
        $this->assertDoesNotMatchRegularExpression('/(^|\s)xl:(flex-nowrap|basis-0|shrink-0)/', $header->getAttribute('class').' '.$text->getAttribute('class').' '.$actions->getAttribute('class'));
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

    /** Transcrição e composer acompanham a largura da área da conversa; o cabeçalho segue na largura toda. */
    public function test_transcricao_e_composer_ocupam_a_largura_da_area_da_conversa(): void
    {
        $xpath = $this->xpath();
        $classes = fn (string $query): string => $xpath->query($query)->item(0)?->getAttribute('class') ?? '';

        foreach (['reading-column', 'composer-column'] as $id) {
            $column = $classes('//*[@data-testid="'.$id.'"]');
            $this->assertStringContainsString('w-full', $column, $id);
            $this->assertStringNotContainsString('max-w-', $column, $id);
            $this->assertStringNotContainsString('mx-auto', $column, $id);
        }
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
        $queue = fn (): \DOMXPath => $this->domOf(Livewire::actingAs($agent)->test(Queue::class, ['openTicketId' => $ticket->id])->html());
        $card = $queue();
        $this->assertSame(1, $card->query('//*[@data-testid="card-time"]/preceding-sibling::*[@data-testid="keep-open-lock"]')->length, 'cadeado no card, antes da hora');
        $this->assertSame(1, $card->query('//*[@data-testid="card-time"]/preceding-sibling::*[@data-testid="keep-open-lock"][contains(@class,"self-center")]')->length, 'o cadeado do card se centraliza na linha em vez de ficar na linha de base (4 px acima da hora)');
        $this->assertSame(0, $xpath->query('//*[@data-testid="keep-open-lock"]/text()[normalize-space()]')->length, 'sem texto visível');
        $this->assertSame(0, $card->query('//*[@data-testid="keep-open-lock"]/text()[normalize-space()]')->length, 'sem texto visível');

        $component->call('toggleAutoClosePause', false);
        $this->assertNull($ticket->fresh()->auto_close_paused_at);
        $this->assertSame(0, $this->domOf($component->html())->query($lock)->length);
        $this->assertSame(0, $queue()->query($lock)->length);
    }

    public function test_ticket_aberto_nao_muda_por_fora(): void
    {
        $a = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);
        $b = Ticket::factory()->create(['channel_id' => $a->channel_id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $a->id)->set('ticketId', $b->id);
    }

    public function test_voltar_para_a_lista_fecha_a_conversa(): void
    {
        $a = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::AGUARDANDO]);

        $component = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $a->id);
        $this->assertStringContainsString('wire:click="deselect"', $component->html());

        $component->call('deselect')->assertSet('ticketId', null);
    }

    public function test_quem_nao_e_o_responsavel_nao_marca_o_ticket(): void
    {
        $sector = Sector::factory()->create();
        $ticket = $this->lockTicket(User::factory()->create(['role' => UserRole::ATENDENTE]), ['sector_id' => $sector->id]);
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach($sector);

        Livewire::actingAs($other)->test(Inbox::class)->call('select', $ticket->id)->call('toggleAutoClosePause', true)->assertForbidden();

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

        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $agent->id, 'sla_due_at' => null, 'sla_warn_at' => null], $agent);

        $this->assertSame(['Não fecha sozinho'], $this->menuItems($xpath));
    }

    /** Tooltip no gatilho do menu ⋯ faz o Esc fechar o menu com InvalidStateError (showPopover); o title dá o mesmo aviso sem popover. */
    public function test_gatilho_do_menu_mais_acoes_usa_title_e_nao_tooltip(): void
    {
        AutoCloseSettings::save(['enabled' => true]); // o menu só existe com a rotina ligada
        $xpath = $this->xpath(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => User::factory()->create()->id]);

        $trigger = $xpath->query('//header//button[@aria-label="Mais ações"]')->item(0);
        $this->assertNotNull($trigger);
        $this->assertSame(0, $xpath->query('ancestor::*[name()="ui-tooltip"]', $trigger)->length);
        $this->assertSame('Mais ações', $trigger->getAttribute('title'));
    }
}
