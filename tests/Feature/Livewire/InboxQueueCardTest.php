<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\QueueDensity;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Livewire;
use Tests\TestCase;

class InboxQueueCardTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
    }

    /** @param  array<string, mixed>  $override */
    private function ticket(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => 'Joaquim'])->id,
            'status' => TicketStatus::AGUARDANDO,
            'waiting_since' => null,
            'sla_warn_at' => null,
            'sla_due_at' => null,
        ], $override));
    }

    /** Ticket sem nenhuma mensagem: a linha da prévia diz isso em vez de ficar vazia (parecia card quebrado). */
    public function test_card_sem_mensagem_diz_sem_mensagens_ainda(): void
    {
        $this->ticket();

        $this->assertSame('Sem mensagens ainda', trim($this->node($this->html(), '//*[@data-testid="card-preview"]//*[@data-testid="card-preview-empty"]')->textContent));
    }

    private function html(): string
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class)->html();
    }

    /** O trecho de um elemento do card com esse data-testid, até o fechamento da tag. */
    private function part(string $html, string $testid): string
    {
        $this->assertSame(1, preg_match('/data-testid="'.$testid.'"[^>]*>(.*?)<\/span>/s', $html, $m), "{$testid} ausente");

        return $m[1];
    }

    /** O único elemento do HTML que casa com o XPath. */
    private function node(string $html, string $xpath): \DOMElement
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $nodes = (new \DOMXPath($dom))->query($xpath);

        $this->assertSame(1, $nodes->length, "{$xpath} deveria casar um elemento");

        return $nodes->item(0);
    }

    public function test_card_mostra_atendente_pelo_primeiro_nome(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id]);

        $assignee = $this->part($this->html(), 'card-assignee-name');

        $this->assertStringContainsString('Marina', $assignee);
        $this->assertStringNotContainsString('Souza', $assignee);
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_atendente_mostra_so_o_primeiro_nome_truncado_e_o_nome_completo_no_title(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza Albuquerque'])->id]);

        $node = $this->xpath($this->html())->query('//*[@data-testid="card-assignee-name"]')->item(0);

        $this->assertSame('Marina', trim((string) $node?->textContent));
        $this->assertSame('Marina Souza Albuquerque', $node?->getAttribute('title'));
    }

    public function test_nome_com_espaco_no_comeco_ainda_mostra_o_primeiro_nome(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => ' Marina Souza'])->id]);

        $node = $this->xpath($this->html())->query('//*[@data-testid="card-assignee-name"]')->item(0);

        $this->assertSame('Marina', trim((string) $node?->textContent));
    }

    public function test_leitor_de_tela_ouve_que_o_nome_e_do_atendente(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id]);

        $label = $this->xpath($this->html())->query('//*[@data-testid="card-assignee-name"]/preceding-sibling::*[1]')->item(0);

        $this->assertSame('Atendente: Marina Souza', trim((string) preg_replace('/\s+/u', ' ', (string) $label?->textContent)));
    }

    public function test_nome_com_espaco_nao_separavel_no_comeco_mostra_o_primeiro_nome(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => "\u{00A0}Marina Souza"])->id]);

        $node = $this->xpath($this->html())->query('//*[@data-testid="card-assignee-name"]')->item(0);

        $this->assertSame('Marina', preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string) $node?->textContent));
    }

    public function test_ticket_sem_atendente_nao_tem_o_atendente_na_coluna(): void
    {
        $this->ticket();

        $this->assertStringNotContainsString('data-testid="card-assignee-name"', $this->html());
    }

    /** O setor só ajuda quando a lista tem mais de um: com dois setores no sistema mas todos os cards do mesmo, repetir só polui. */
    public function test_setor_some_quando_todos_os_cards_sao_do_mesmo_e_aparece_quando_a_lista_mistura(): void
    {
        $vendas = Sector::factory()->create(['name' => 'Vendas']);
        $suporte = Sector::factory()->create(['name' => 'Suporte']);
        $this->ticket(['sector_id' => $vendas->id]);

        $this->assertStringNotContainsString('data-testid="card-sector"', $this->html());

        $this->ticket(['sector_id' => $suporte->id]);

        // Os dois cards têm o mesmo `last_inbound_at`: a ordem entre eles não é definida, então olha os dois chips, não o primeiro.
        preg_match_all('/data-testid="card-sector"[^>]*>(.*?)<\/span>/s', $this->html(), $sectors);
        $names = array_map('trim', $sectors[1]);
        sort($names);

        $this->assertSame(['Suporte', 'Vendas'], $names);
    }

    public function test_um_so_setor_no_sistema_nunca_mostra_o_setor(): void
    {
        $vendas = Sector::factory()->create(['name' => 'Vendas']);
        $this->ticket(['sector_id' => $vendas->id]);
        $this->ticket(['sector_id' => $vendas->id]);

        $this->assertStringNotContainsString('data-testid="card-sector"', $this->html());
    }

    /** Na visão "Meus" o atendente é sempre quem está olhando: repetir o nome em todo card só polui. */
    public function test_na_visao_meus_o_atendente_some_do_card_e_nas_outras_aparece(): void
    {
        $me = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Marina Souza']);
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        $page = Livewire::actingAs($me)->test(Queue::class);

        $this->assertStringContainsString('data-testid="card-assignee-name"', $page->html());
        $this->assertStringNotContainsString('data-testid="card-assignee-name"', $page->set('tab', 'meus')->html());
    }

    /** @return list<string> */
    private function names(int $count): array
    {
        return array_slice(['Alfa', 'Beta', 'Cama', 'Delta', 'Eta', 'Fox', 'Gama', 'Hotel'], 0, $count);
    }

    private function conversationTags(Ticket $ticket, int $count): void
    {
        $ticket->tags()->attach(Tag::factory()->count($count)->sequence(...array_map(fn (string $name): array => ['name' => $name], $this->names($count)))->create());
    }

    public function test_com_exatamente_seis_etiquetas_nao_aparece_o_mais_n(): void
    {
        $ticket = $this->ticket();
        $this->conversationTags($ticket, 6);

        $html = $this->html();

        $this->assertSame(6, substr_count($html, 'data-testid="card-chip-ticket"'));
        $this->assertStringNotContainsString('data-testid="card-tags-more"', $html);
    }

    public function test_com_sete_etiquetas_aparece_mais_1(): void
    {
        $ticket = $this->ticket();
        $this->conversationTags($ticket, 7);

        $html = $this->html();

        $this->assertSame(6, substr_count($html, 'data-testid="card-chip-ticket"'));
        $this->assertStringContainsString('+1', $this->part($html, 'card-tags-more'));
    }

    public function test_mostra_ate_seis_chips_com_o_do_contato_primeiro_e_mais_n(): void
    {
        $ticket = $this->ticket();
        $ticket->contact->tags()->attach(Tag::factory()->contato()->create(['name' => 'Revenda']));
        $this->conversationTags($ticket, 7);

        $html = $this->html();

        $this->assertStringContainsString('+2', $this->part($html, 'card-tags-more'));
        $this->assertSame(1, substr_count($html, 'data-testid="card-chip-contact"'));
        $this->assertSame(5, substr_count($html, 'data-testid="card-chip-ticket"'));
        $this->assertLessThan(strpos($html, 'data-testid="card-chip-ticket"'), strpos($html, 'data-testid="card-chip-contact"'), 'o chip do contato vem primeiro');
    }

    private function unreadTicket(array $override = []): Ticket
    {
        $ticket = $this->ticket($override);
        Message::factory()->for($ticket)->count(2)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinutes(3)]);

        return $ticket;
    }

    public function test_cartao_com_nao_lidas_do_usuario_marca_o_selo_que_o_visto_zera(): void
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->unreadTicket(['assigned_user_id' => $me->id]);
        $this->unreadTicket(['assigned_user_id' => null]);

        $html = Livewire::actingAs($me)->test(Queue::class)->html();

        $this->assertSame(2, substr_count($html, 'data-seen-on-open=""'));
    }

    public function test_cartao_de_outro_atendente_nao_marca_o_selo(): void
    {
        $this->unreadTicket(['assigned_user_id' => User::factory()->create()->id]);

        $this->assertStringContainsString('data-testid="card-unread"', $this->html());
        $this->assertStringNotContainsString('data-seen-on-open=""', $this->html());
    }

    public function test_cartao_sem_nao_lidas_nao_marca_o_selo(): void
    {
        $this->ticket();

        $this->assertStringNotContainsString('data-seen-on-open=""', $this->html());
    }

    public function test_nao_lidas_contam_as_mensagens_do_cliente_e_somem_depois_do_visto(): void
    {
        $ticket = $this->ticket();
        Message::factory()->for($ticket)->count(2)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinutes(3)]);

        $this->assertStringContainsString('aria-hidden="true">2', $this->part($this->html(), 'card-unread'));

        $ticket->forceFill(['agent_seen_at' => now(), 'agent_seen_message_id' => $ticket->messages()->max('id')])->save();

        $this->assertStringNotContainsString('data-testid="card-unread"', $this->html());
    }

    public function test_a_lista_nao_faz_consulta_por_ticket_ao_mostrar_chips_e_nao_lidas(): void
    {
        $count = function (int $tickets): int {
            Ticket::query()->delete();
            Once::flush();
            foreach (range(1, $tickets) as $i) {
                $ticket = $this->ticket();
                $ticket->contact->tags()->attach(Tag::factory()->contato()->create());
                $ticket->tags()->attach(Tag::factory()->create());
                // O grupo "Na automação" é uma segunda leitura: também não pode crescer por ticket.
                $pending = $this->ticket(['status' => TicketStatus::PENDENTE]);
                $pending->contact->tags()->attach(Tag::factory()->contato()->create());
                $pending->tags()->attach(Tag::factory()->create());
            }
            $admin = User::factory()->create(['role' => UserRole::ADMIN]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($admin)->test(Queue::class)->html();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count(2), $count(12));
    }

    public function test_mais_n_diz_os_nomes_das_etiquetas_escondidas_a_quem_nao_ve_o_title(): void
    {
        $ticket = $this->ticket();
        $this->conversationTags($ticket, 8);

        $this->assertStringContainsString('Gama, Hotel', $this->node($this->html(), '//*[@data-testid="card-tags-more"]')->textContent);
    }

    public function test_title_do_mais_n_fica_no_trecho_visual_e_nao_duplica_o_texto_do_leitor_de_tela(): void
    {
        $ticket = $this->ticket();
        $this->conversationTags($ticket, 8);

        $xpath = $this->xpath($this->html());

        $this->assertSame('', $xpath->query('//*[@data-testid="card-tags-more"]')->item(0)?->getAttribute('title'));
        $this->assertSame('Gama, Hotel', $xpath->query('//*[@data-testid="card-tags-more"]/*[@aria-hidden="true"]')->item(0)?->getAttribute('title'));
    }

    public function test_tempo_relativo_vem_da_espera_e_e_recalculado_no_navegador(): void
    {
        $this->travelTo(now()->startOfMinute());
        $this->ticket(['waiting_since' => now()->subMinutes(12)]);

        $html = $this->html();

        $this->assertSame('há 12 min.', trim($this->part($html, 'card-time')));
    }

    /** O rótulo fixo da seção já diz o estado; no card ele fica só para o leitor de tela, que lê o card como um botão só. */
    public function test_cartao_diz_o_status_so_ao_leitor_de_tela_e_nao_mostra_o_protocolo(): void
    {
        $ticket = $this->ticket();

        $html = $this->html();

        $this->assertSame('Aguardando', trim($this->node($html, '//*[@data-testid="card-status"]')->textContent));
        $this->assertStringNotContainsString('data-testid="card-protocol"', $html, 'o número do ticket já aparece em outros lugares da tela');
    }

    /** O histórico recente (Mais > Encerrados) também mostra o selo, aqui o de Encerrado. */
    public function test_cartao_do_historico_recente_mostra_selo_de_encerrado(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['tab' => 'encerrados'])->html();

        $this->assertSame('Encerrado', trim($this->node($html, '//*[@data-testid="card-status"]')->textContent));
        $this->assertSame($ticket->protocol, trim($this->part($html, 'card-protocol')));
    }

    /** Um sinal só: o tempo de espera em vermelho (sem ponto no avatar), com o texto para o leitor de tela ao lado. */
    public function test_sla_estourado_fica_no_tempo_em_vermelho_com_texto_para_leitor_de_tela(): void
    {
        $ticket = $this->ticket(['waiting_since' => now()->subHour(), 'sla_warn_at' => now()->subMinutes(30), 'sla_due_at' => now()->subMinute()]);

        $html = $this->html();
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertSame('SLA estourado', trim($this->node($html, $card.'//*[@data-testid="card-sla"]')->textContent));
        $this->assertStringNotContainsString('Responder até', $html);
    }

    private function compactUser(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN, 'queue_density' => QueueDensity::COMPACTO]);
    }

    public function test_compacto_tira_a_previa_e_poe_o_selo_na_linha_do_nome(): void
    {
        $ticket = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Rosana Prado'])->id]);
        Message::factory()->for($ticket)->count(120)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinute()]);

        $html = Livewire::actingAs($this->compactUser())->test(Queue::class)->html();
        $xpath = $this->xpath($html);
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertSame(0, $xpath->query($card.'//*[@data-testid="card-preview"]')->length);
        $this->assertStringContainsString('99+', $this->part($html, 'card-unread'));
    }

    public function test_avatar_sem_foto_mostra_as_iniciais(): void
    {
        $sem = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Maria Souza', 'avatar_url' => null])->id]);
        $html = $this->html();

        $semAvatar = $this->node($html, '//button[@*[name()="wire:key"]="ticket-'.$sem->id.'"]//*[@data-testid="card-avatar"]');
        $this->assertSame('MS', trim($semAvatar->textContent));
    }

    public function test_cadeado_aparece_nos_dois_modos_so_com_o_ticket_marcado(): void
    {
        $this->ticket(['auto_close_paused_at' => now()]);
        $this->ticket(['contact_id' => Contact::factory()->create()->id]);
        $lock = '//*[@data-testid="keep-open-lock"][@title="Não fecha sozinho"][@aria-label="Não fecha sozinho"]';

        foreach ([$this->html(), Livewire::actingAs($this->compactUser())->test(Queue::class)->html()] as $html) {
            $this->assertSame(1, $this->xpath($html)->query($lock)->length, 'um cadeado só, no ticket marcado');
        }
    }

    public function test_sinais_do_cartao_aparecem_nos_dois_modos_so_no_ticket_que_os_tem(): void
    {
        $ticket = $this->ticket([
            'auto_close_paused_at' => now(),
            'waiting_since' => now()->subMinutes(30),
            'sla_warn_at' => now()->subMinutes(20),
            'sla_due_at' => now()->subMinutes(10),
            'sla_alarm_muted_at' => now(),
        ]);
        $quiet = $this->ticket(['contact_id' => Contact::factory()->create()->id]);
        $card = fn (Ticket $t): string => '//button[@*[name()="wire:key"]="ticket-'.$t->id.'"]';

        foreach ([$this->html(), Livewire::actingAs($this->compactUser())->test(Queue::class)->html()] as $html) {
            $xpath = $this->xpath($html);

            foreach (['keep-open-lock', 'sla-alarm-muted', 'card-sla', 'card-time'] as $signal) {
                $this->assertSame(1, $xpath->query($card($ticket).'//*[@data-testid="'.$signal.'"]')->length, $signal);
            }
            foreach (['keep-open-lock', 'sla-alarm-muted', 'card-sla'] as $signal) {
                $this->assertSame(0, $xpath->query($card($quiet).'//*[@data-testid="'.$signal.'"]')->length, $signal);
            }
            $this->assertSame(1, $xpath->query($card($quiet).'//*[@data-testid="card-time"]')->length);
        }
    }
}
