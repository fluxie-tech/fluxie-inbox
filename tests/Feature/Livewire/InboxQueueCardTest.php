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
    private function part(string $html, string $testid, bool $tag = false): string
    {
        if ($tag) {
            $this->assertSame(1, preg_match('/<span[^>]*data-testid="'.$testid.'"[^>]*>/', $html, $m), "{$testid} ausente");

            return $m[0];
        }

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

    public function test_lista_da_fila_e_relative_para_o_sr_only_nao_escapar_do_corte(): void
    {
        $this->ticket();

        $this->assertStringContainsString('relative min-h-0 flex-1 overflow-y-auto', $this->html());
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

    /** O tempo na linha do nome; setor na linha das etiquetas, não lidas na da mensagem e só o atendente na linha do selo. */
    public function test_tempo_na_linha_do_nome_setor_nas_etiquetas_nao_lidas_na_mensagem_e_atendente_em_linha_propria(): void
    {
        $vendas = Sector::factory()->create(['name' => 'Vendas']);
        $suporte = Sector::factory()->create(['name' => 'Suporte']);
        $ticket = $this->ticket([
            'contact_id' => Contact::factory()->create(['name' => 'Rosana Prado'])->id,
            'sector_id' => $vendas->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id,
        ]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinutes(3)]);
        $this->ticket(['sector_id' => $suporte->id, 'contact_id' => Contact::factory()->create(['name' => 'Outro'])->id]);

        $xpath = $this->xpath($this->html());
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertSame(1, $xpath->query($card.'//*[@data-testid="card-time"]/parent::*/span[normalize-space()="Rosana Prado"]')->length, 'o tempo divide a linha com o nome');
        $row = $card.'//*[@data-testid="card-assignee-name"]/parent::*';
        $this->assertSame(1, $xpath->query($row)->length, 'o atendente tem linha própria');
        $this->assertSame(0, $xpath->query($row.'//*[@data-testid="card-sector" or @data-testid="card-unread"]')->length, 'setor e não lidas ficam fora da linha do atendente');
        $tags = $card.'//*[@data-testid="card-time"]/parent::*/following-sibling::*[1]';
        $this->assertSame(1, $xpath->query($tags.'/*[@data-testid="card-sector"]')->length, 'setor na linha das etiquetas');
        $this->assertSame(1, $xpath->query($card.'//*[@data-testid="card-preview"]/*[@data-testid="card-unread"]')->length, 'não lidas na linha da mensagem');
    }

    /** Sem atendente, o grupo da direita não existe, mesmo com setor e não lidas (nada de espaço vazio na linha do selo). */
    public function test_sem_atendente_o_card_nao_tem_a_linha_do_atendente(): void
    {
        $ticket = $this->ticket(['sector_id' => Sector::factory()->create()->id]);
        $this->ticket(['sector_id' => Sector::factory()->create()->id]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinutes(3)]);

        $xpath = $this->xpath($this->html());

        $this->assertSame(2, $xpath->query('//*[@data-testid="card-status"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-testid="card-assignee-name"]')->length, 'sem atendente não há a linha do atendente');
    }

    public function test_leitura_vai_de_hora_setor_mensagem_nao_lidas_a_atendente(): void
    {
        $vendas = Sector::factory()->create(['name' => 'Vendas']);
        $suporte = Sector::factory()->create(['name' => 'Suporte']);
        $ticket = $this->ticket(['sector_id' => $vendas->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id]);
        $this->ticket(['sector_id' => $suporte->id]); // a lista mistura setores: só então o setor aparece no card
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinutes(3)]);

        $html = $this->html();

        $positions = array_map(fn (string $testid): int|false => strpos($html, 'data-testid="'.$testid.'"'), ['card-time', 'card-sector', 'card-preview', 'card-unread', 'card-assignee-name']);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'a leitura vai de hora, setor, mensagem, não lidas a atendente');
        $this->assertStringNotContainsString('data-testid="card-meta"', $html, 'com um só canal a linha de baixo some');
    }

    public function test_com_dois_canais_a_linha_de_baixo_tem_so_o_canal(): void
    {
        Channel::factory()->create(['name' => 'Segundo Canal', 'waha_session' => 'segundo']);
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id]);

        $xpath = $this->xpath($this->html());

        $this->assertSame(1, $xpath->query('//*[@data-testid="card-meta"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-testid="card-meta"]//*[@data-testid="card-assignee-name"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-testid="card-assignee-name"]')->length);
    }

    public function test_atendente_mostra_so_o_primeiro_nome_truncado_e_o_nome_completo_no_title(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza Albuquerque'])->id]);

        $node = $this->xpath($this->html())->query('//*[@data-testid="card-assignee-name"]')->item(0);

        $this->assertSame('Marina', trim((string) $node?->textContent));
        $this->assertSame('Marina Souza Albuquerque', $node?->getAttribute('title'));
        $this->assertStringContainsString('truncate', (string) $node?->getAttribute('class'));
    }

    /**
     * Em 1280 a coluna da fila tem 320px e a linha do selo não quebra: o nome do atendente é o único item que encolhe
     * (`min-w-0 truncate`, à direita) e não há foto nem protocolo para estourar a coluna.
     */
    public function test_linha_do_atendente_so_tem_o_nome_que_encolhe(): void
    {
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id]);

        $xpath = $this->xpath($this->html());
        $classes = explode(' ', (string) $xpath->query('//*[@data-testid="card-assignee-name"]')->item(0)?->getAttribute('class'));

        $this->assertContains('min-w-0', $classes);
        $this->assertContains('truncate', $classes);
        $this->assertSame(0, $xpath->query('//*[@data-testid="card-protocol"]')->length, 'sem protocolo no card da fila');
        $this->assertSame(2, $xpath->query('//*[@data-testid="card-assignee-name"]/parent::*/*')->length, 'só o rótulo de leitor de tela e o nome (sem foto)');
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

        $label = $this->xpath($this->html())->query('//*[@data-testid="card-assignee-name"]/preceding-sibling::*[contains(@class, "sr-only")]')->item(0);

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

    public function test_sem_atendente_etiqueta_nem_espera_nao_tem_linha_3(): void
    {
        $this->ticket();

        $this->assertStringNotContainsString('data-testid="card-meta"', $this->html());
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
        $this->assertMatchesRegularExpression('/<span[^>]*data-testid="card-chip-contact"[^>]*>/', $html);
        $this->assertStringContainsString('bg-[var(--tag-bg)]', $this->part($html, 'card-chip-contact', true));
        $this->assertStringContainsString('bg-[var(--tag-line)]/15', $this->part($html, 'card-chip-ticket', true));
    }

    /** `opacity-70` no número da aba dava 3,4:1 sobre o fundo do seletor; o número usa a cor de texto, sem opacidade. */
    public function test_contador_das_abas_nao_usa_opacidade_no_texto(): void
    {
        $this->ticket(['status' => TicketStatus::AGUARDANDO]);

        $html = $this->html();

        $this->assertStringContainsString('data-testid="tab-aguardando"', $html);
        $this->assertStringNotContainsString('font-mono opacity-70', $html);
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
        // O "lido" é posto à mão no clique: um `x-bind` seria apagado pelo redesenho junto com o que o servidor manda.
        $this->assertStringContainsString('$store.openTicket.open(', $html);
        $this->assertStringNotContainsString('x-bind:data-read', $html);
        $this->assertStringNotContainsString(':data-read', $html);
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

    public function test_icone_do_canal_aparece_sobre_o_avatar(): void
    {
        $this->ticket();

        $this->assertStringContainsString('data-testid="card-channel-icon"', $this->html());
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

        $this->assertMatchesRegularExpression('/class="sr-only">[^<]*Gama, Hotel/', $this->html());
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
        $this->assertStringContainsString('x-data="relativeTime(', $html);
    }

    public function test_hora_do_card_selecionado_usa_ink_2_e_a_dos_outros_ink_3(): void
    {
        $selected = $this->ticket();
        $this->ticket();

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['openTicketId' => $selected->id])->html();

        // O destaque do card aberto é do navegador (`aria-current` no botão): a hora de todo card traz as duas cores, o servidor não escolhe.
        $times = $this->xpath($html)->query('//*[@data-testid="card-time"]');
        $this->assertSame(2, $times->length);
        foreach ($times as $time) {
            $tokens = preg_split('/\s+/', trim($time->getAttribute('class')));
            $this->assertContains('queue-time', $tokens);
            foreach (['text-ink-3', 'text-ink-2', 'group-aria-[current=true]:text-ink-2'] as $gone) {
                $this->assertNotContains($gone, $tokens);
            }
        }
    }

    public function test_so_o_tempo_nao_cria_a_linha_de_meta(): void
    {
        $this->ticket(['waiting_since' => now()->subMinutes(5)]);

        $html = $this->html();

        $this->assertStringContainsString('data-testid="card-time"', $html);
        $this->assertStringNotContainsString('data-testid="card-meta"', $html);
    }

    /** O rótulo fixo da seção já diz o estado; no card ele fica só para o leitor de tela, que lê o card como um botão só. */
    public function test_cartao_diz_o_status_so_ao_leitor_de_tela_e_nao_mostra_o_protocolo(): void
    {
        $ticket = $this->ticket();

        $html = $this->html();

        $this->assertContains('sr-only', $this->classes($this->node($html, '//*[@data-testid="card-status"]')));
        $this->assertSame('Aguardando', trim($this->node($html, '//*[@data-testid="card-status"]')->textContent));
        $this->assertSame(0, $this->xpath($html)->query('//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]//*[@data-status-tone]')->length, 'sem selo visível no card');
        $this->assertStringNotContainsString('data-testid="card-protocol"', $html, 'o número do ticket já aparece em outros lugares da tela');
    }

    /** Nada some: sem espaço ao lado do selo, o protocolo desce de linha em vez de ser cortado (só o card do histórico recente, Mais > Encerrados). */
    public function test_protocolo_desce_de_linha_em_vez_de_ser_cortado(): void
    {
        $this->ticket();
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);
        $user = User::factory()->create(['role' => UserRole::ADMIN]);

        foreach (['encerrados'] as $tab) {
            $protocol = $this->node(Livewire::actingAs($user)->test(Queue::class, ['tab' => $tab])->html(), '//*[@data-testid="card-protocol"]');
            $tokens = fn (\DOMElement $el): array => preg_split('/\s+/', trim($el->getAttribute('class')));

            $this->assertNotContains('truncate', $tokens($protocol), $tab);
            $this->assertContains('shrink-0', $tokens($protocol), $tab);
            $this->assertInstanceOf(\DOMElement::class, $protocol->parentNode);
            $this->assertContains('flex-wrap', $tokens($protocol->parentNode), $tab);
        }
    }

    /** Fila ativa: a linha do selo nunca quebra (setor e não lidas moraram em outras linhas); o card encerrado segue quebrando. */
    public function test_linha_do_selo_da_fila_ativa_nao_quebra(): void
    {
        $this->ticket();

        $row = $this->node($this->html(), '//*[@data-testid="card-status"]')->parentNode;

        $this->assertInstanceOf(\DOMElement::class, $row);
        $this->assertNotContains('flex-wrap', explode(' ', $row->getAttribute('class')));
    }

    public function test_cartao_selecionado_usa_muted(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Outro'])->id]);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['openTicketId' => $ticket->id])->html();
        $card = fn (Ticket $t): \DOMElement => $this->node($html, '//button[@*[name()="wire:key"]="ticket-'.$t->id.'"]');
        $classes = fn (Ticket $t): array => preg_split('/\s+/', trim($card($t)->getAttribute('class')));

        // O destaque do card aberto é do navegador (store `openTicket`, `aria-current`): o servidor não põe `bg-muted` fixo em nenhum card.
        foreach ([$ticket, $other] as $t) {
            $this->assertNotContains('bg-muted', $classes($t));
            $this->assertSame('$store.openTicket.is('.$t->id.')', $card($t)->getAttribute('x-bind:aria-current'));
        }
    }

    public function test_titulo_do_grupo_em_caixa_alta(): void
    {
        $this->ticket();

        $this->assertMatchesRegularExpression('/<h2 class="[^"]*font-bold[^"]*tracking-wider[^"]*text-ink-2[^"]*uppercase[^"]*">\s*Aguardando · 1/', $this->html());
    }

    /** O histórico recente (Mais > Encerrados) também mostra o selo, aqui o de Encerrado. */
    public function test_cartao_do_historico_recente_mostra_selo_de_encerrado(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['tab' => 'encerrados'])->html();

        $this->assertSame('Encerrado', trim($this->node($html, '//*[@data-testid="card-status"]')->textContent));
        $this->assertSame($ticket->protocol, trim($this->part($html, 'card-protocol')));
    }

    /** Nome longo encolhe com reticências; a hora do encerramento fica sempre numa linha só. */
    public function test_cartao_encerrado_mantem_a_hora_numa_linha_e_trunca_o_nome(): void
    {
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['tab' => 'encerrados'])->html();
        $time = $this->node($html, '//*[@data-testid="closed-card-time"]');
        $name = $this->node($html, '//*[@data-testid="closed-card-name"]');

        $this->assertContains('shrink-0', explode(' ', $time->getAttribute('class')));
        $this->assertContains('whitespace-nowrap', explode(' ', $time->getAttribute('class')));
        foreach (['min-w-0', 'flex-1', 'truncate'] as $class) {
            $this->assertContains($class, explode(' ', $name->getAttribute('class')));
        }
    }

    /** Um sinal só: o tempo de espera em vermelho (sem ponto no avatar), com o texto para o leitor de tela ao lado. */
    public function test_sla_estourado_fica_no_tempo_em_vermelho_com_texto_para_leitor_de_tela(): void
    {
        $ticket = $this->ticket(['waiting_since' => now()->subHour(), 'sla_warn_at' => now()->subMinutes(30), 'sla_due_at' => now()->subMinute()]);

        $html = $this->html();
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertSame('SLA estourado', trim($this->node($html, $card.'//*[@data-testid="card-sla"]')->textContent));
        $this->assertContains('sr-only', $this->classes($this->node($html, $card.'//*[@data-testid="card-sla"]')));
        $this->assertContains('text-danger', $this->classes($this->node($html, $card.'//*[@data-testid="card-time"]')));
        $this->assertSame(0, $this->xpath($html)->query($card.'//*[contains(concat(" ", @class, " "), " bg-danger ")]')->length, 'sem ponto vermelho no avatar');
        $this->assertStringNotContainsString('Responder até', $html);
    }

    private function compactUser(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN, 'queue_density' => QueueDensity::COMPACTO]);
    }

    /** @return list<string> */
    private function classes(\DOMElement $el): array
    {
        return preg_split('/\s+/', trim($el->getAttribute('class')));
    }

    public function test_compacto_tira_a_previa_e_poe_o_selo_na_linha_do_nome(): void
    {
        $ticket = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Rosana Prado'])->id]);
        Message::factory()->for($ticket)->count(120)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinute()]);

        $html = Livewire::actingAs($this->compactUser())->test(Queue::class)->html();
        $xpath = $this->xpath($html);
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertSame(0, $xpath->query($card.'//*[@data-testid="card-preview"]')->length);
        $this->assertSame(1, $xpath->query($card.'//*[@data-testid="card-time"]/following-sibling::*[@data-testid="card-unread"]')->length, 'selo na linha do nome, depois da hora');
        $this->assertStringContainsString('99+', $this->part($html, 'card-unread'));
        $this->assertNotContains('size-7', $this->classes($this->node($html, $card.'//*[@data-testid="card-avatar"]')), 'a foto não encolhe no Compacto');
        $this->assertContains('queue-card--compact', $this->classes($this->node($html, $card)));
        $this->assertSame(1, $xpath->query($card.'//*[@data-testid="card-time"]/preceding-sibling::*[@data-testid="card-typing"]')->length, 'digitando no lugar da hora, na linha do nome');
        $this->assertStringContainsString('clientPresence.label('.$ticket->id.')', $this->node($html, $card.'//*[@data-testid="card-typing"]')->getAttribute('x-text'));
    }

    /** Pedido do dono (01/12): no Compacto a foto do contato não encolhe; o Compacto só aperta o espaço e tira a prévia. */
    public function test_compacto_mantem_foto_selo_do_canal_e_ponto_de_sla_do_confortavel(): void
    {
        $ticket = $this->ticket(['waiting_since' => now()->subHour(), 'sla_warn_at' => now()->subMinutes(30), 'sla_due_at' => now()->subMinute()]);
        $html = Livewire::actingAs($this->compactUser())->test(Queue::class)->html();
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertContains('queue-avatar', $this->classes($this->node($html, $card.'//*[@data-testid="card-avatar"]')));
        $badge = $this->classes($this->node($html, $card.'//*[@data-testid="card-channel-icon"]'));
        $this->assertContains('size-4', $badge);
        $this->assertContains('ring-2', $badge);
        $this->assertContains('-bottom-1', $badge);
    }

    public function test_confortavel_mantem_monograma_selo_e_ponto_de_sla_de_antes(): void
    {
        $ticket = $this->ticket(['waiting_since' => now()->subHour(), 'sla_warn_at' => now()->subMinutes(30), 'sla_due_at' => now()->subMinute()]);
        $html = $this->html();
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $this->assertContains('queue-avatar', $this->classes($this->node($html, $card.'//*[@data-testid="card-avatar"]')));
        $this->assertContains('size-4', $this->classes($this->node($html, $card.'//*[@data-testid="card-channel-icon"]')));
    }

    public function test_compacto_vale_tambem_para_o_card_de_encerrados(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        $html = Livewire::actingAs($this->compactUser())->test(Queue::class, ['tab' => 'encerrados'])->html();
        $card = '//button[@*[name()="wire:key"]="closed-'.$ticket->id.'"]';

        $this->assertNotContains('size-7', $this->classes($this->node($html, $card.'//*[@data-testid="card-avatar"]')), 'a foto não encolhe no Compacto');
        $this->assertContains('queue-card--compact', $this->classes($this->node($html, $card)));
    }

    public function test_confortavel_segue_com_previa_avatar_grande_e_py_3(): void
    {
        $ticket = $this->ticket();
        $card = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]';

        $html = $this->html();

        $this->assertSame(1, $this->xpath($html)->query($card.'//*[@data-testid="card-preview"]')->length);
        $this->assertNotContains('size-7', $this->classes($this->node($html, $card.'//*[@data-testid="card-avatar"]')));
        $this->assertNotContains('queue-card--compact', $this->classes($this->node($html, $card)));
    }

    public function test_raiz_do_card_so_tem_as_classes_nomeadas(): void
    {
        $open = $this->ticket();
        $closed = $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);
        $openCard = '//button[@*[name()="wire:key"]="ticket-'.$open->id.'"]';
        $closedCard = '//button[@*[name()="wire:key"]="closed-'.$closed->id.'"]';

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class)->html();
        $this->assertSame(['queue-card'], $this->classes($this->node($html, $openCard)));

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['tab' => 'encerrados'])->html();
        $this->assertSame(['queue-card'], $this->classes($this->node($html, $closedCard)));

        $html = Livewire::actingAs($this->compactUser())->test(Queue::class)->html();
        $this->assertSame(['queue-card', 'queue-card--compact'], $this->classes($this->node($html, $openCard)));

        $html = Livewire::actingAs($this->compactUser())->test(Queue::class, ['tab' => 'encerrados'])->html();
        $this->assertSame(['queue-card', 'queue-card--compact'], $this->classes($this->node($html, $closedCard)));
    }

    public function test_css_do_card_cobre_o_que_saiu_do_html(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/@media \(hover: hover\)\s*\{\s*\.queue-card:hover/', $css);
        foreach (['.queue-card[aria-current="true"]', '.queue-card--compact', '.queue-time'] as $selector) {
            $this->assertStringContainsString($selector, $css);
        }
        $this->assertMatchesRegularExpression('/\.queue-card:not\(\[data-card="closed"\]\)\s*\{[^}]*scroll-margin-top: 2\.25rem/', $css);
        $this->assertMatchesRegularExpression('/\.queue-card\[aria-current="true"\] \.queue-time\s*\{[^}]*var\(--color-ink-2\)/', $css);
    }

    public function test_selo_de_nao_lidas_leva_data_unread_badge_alem_do_testid(): void
    {
        $this->unreadTicket();

        $this->assertMatchesRegularExpression('/<span data-testid="card-unread"[^>]*data-unread-badge|<span data-unread-badge[^>]*data-testid="card-unread"/', $this->html());
    }

    /** O cartão aberto ganha barra de destaque; o texto cinza (hora, meta, "+N", protocolo) sobe para `ink-2` no hover e no aberto, onde o fundo `muted` tira o contraste do `ink-3`. */
    public function test_css_do_card_aberto_tem_barra_e_texto_cinza_passa_a_ink_2(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/\.queue-card\[aria-current="true"\]\s*\{[^}]*box-shadow:\s*inset [^;}]*var\(--color-accent\)/', $css);
        $this->assertMatchesRegularExpression('/@media \(hover: hover\)\s*\{(?:(?!\r?\n\}).)*\.queue-card:hover \.text-ink-3[^{]*\{[^}]*var\(--color-ink-2\)/s', $css);
        $this->assertMatchesRegularExpression('/\.queue-card\[aria-current="true"\] \.text-ink-3[^{]*\{[^}]*var\(--color-ink-2\)/', $css);
        $this->assertMatchesRegularExpression('/@media \(hover: hover\)\s*\{(?:(?!\r?\n\}).)*\.queue-card:hover \.queue-time[^{]*\{[^}]*var\(--color-ink-2\)/s', $css);
        $this->assertMatchesRegularExpression('/\[data-unread-badge\]\s*\{\s*display: none/', $css);
        $this->assertStringNotContainsString('[data-testid="card-unread"]', $css);
    }

    public function test_card_nao_imprime_atributo_sem_escape(): void
    {
        // A tag de abertura do botão (o ícone do canal, dentro dele, é SVG fixo do enum e pode sair cru).
        $blade = (string) file_get_contents(resource_path('views/livewire/inbox/queue-card.blade.php'));
        $this->assertSame(1, preg_match('/<button\b.*?\n>/s', $blade, $tag));
        $this->assertStringNotContainsString('{!!', $tag[0]);
    }

    public function test_card_nao_usa_o_avatar_do_flux(): void
    {
        $this->ticket();
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subHour()]);

        foreach ([$this->html(), Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class, ['tab' => 'encerrados'])->html()] as $html) {
            $this->assertStringNotContainsString('data-flux-avatar', $html);
            $this->assertStringContainsString('data-testid="card-avatar"', $html);
        }
    }

    public function test_avatar_com_foto_tem_fallback_e_sem_foto_nao_liga_o_alpine(): void
    {
        $com = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Com Foto', 'avatar_url' => 'https://pps.whatsapp.net/a.jpg'])->id]);
        $sem = $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Maria Souza', 'avatar_url' => null])->id]);
        $html = $this->html();

        $comAvatar = $this->node($html, '//button[@*[name()="wire:key"]="ticket-'.$com->id.'"]//*[@data-testid="card-avatar"]');
        $this->assertTrue($comAvatar->hasAttribute('x-data'));
        $this->assertSame(1, $this->xpath($html)->query('//button[@*[name()="wire:key"]="ticket-'.$com->id.'"]//*[@data-testid="card-avatar"]//img[@*[name()="x-on:error"]]')->length);

        $semAvatar = $this->node($html, '//button[@*[name()="wire:key"]="ticket-'.$sem->id.'"]//*[@data-testid="card-avatar"]');
        $this->assertFalse($semAvatar->hasAttribute('x-data'));
        $this->assertSame('MS', trim($semAvatar->textContent));
    }

    /** Sem marcadores de morph, o avatar que ganha `x-data` depois de o Alpine ligar precisa ser trocado, não remendado. */
    public function test_chave_do_avatar_muda_com_a_foto(): void
    {
        $contact = Contact::factory()->create(['name' => 'Com Foto', 'avatar_url' => 'https://pps.whatsapp.net/a.jpg']);
        $ticket = $this->ticket(['contact_id' => $contact->id]);
        $xp = '//button[@*[name()="wire:key"]="ticket-'.$ticket->id.'"]//*[@data-testid="card-avatar"]';

        $page = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Queue::class);
        $this->assertStringEndsWith('-f', $this->node($page->html(), $xp)->getAttribute('wire:key'));

        $contact->forceFill(['avatar_url' => null])->save();
        $page->call('refresh');

        $this->assertStringEndsWith('-i', $this->node($page->html(), $xp)->getAttribute('wire:key'));
    }

    public function test_evento_de_densidade_re_renderiza_a_fila_no_modo_novo(): void
    {
        $user = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->ticket();
        $component = Livewire::actingAs($user)->test(Queue::class)->assertSeeHtml('data-testid="card-preview"');

        // Outra instância grava e a sessão passa a ver o usuário recarregado, como a próxima requisição real.
        $fresh = User::findOrFail($user->id);
        $fresh->forceFill(['queue_density' => QueueDensity::COMPACTO])->save();
        $this->actingAs($fresh);
        $component->dispatch('queue-density-changed', density: 'compacto')->assertDontSeeHtml('data-testid="card-preview"');
    }

    /** Hora e "digitando" têm identidade própria: sem ela o morph casa por posição ao trocar a densidade e avalia o x-text antes do x-data. */
    public function test_hora_e_digitando_tem_wire_key_estavel_nos_dois_modos(): void
    {
        $ticket = $this->ticket();
        $time = '//*[@data-testid="card-time"][@*[name()="wire:key"]="card-time-'.$ticket->id.'"]';

        $compact = $this->xpath(Livewire::actingAs($this->compactUser())->test(Queue::class)->html());
        $this->assertSame(1, $compact->query($time)->length, 'hora com wire key no compacto');
        $this->assertSame(1, $compact->query('//*[@data-testid="card-typing"][@*[name()="wire:key"]="card-typing-'.$ticket->id.'"]')->length);

        $comfortable = $this->xpath($this->html());
        $this->assertSame(1, $comfortable->query($time)->length, 'mesma chave da hora no confortável');
    }

    public function test_cadeado_aparece_ao_lado_da_hora_nos_dois_modos_so_com_o_ticket_marcado(): void
    {
        $marked = $this->ticket(['auto_close_paused_at' => now()]);
        $this->ticket(['contact_id' => Contact::factory()->create()->id]);
        $lock = '//*[@data-testid="keep-open-lock"][@title="Não fecha sozinho"][@aria-label="Não fecha sozinho"]';

        foreach ([$this->html(), Livewire::actingAs($this->compactUser())->test(Queue::class)->html()] as $html) {
            $xpath = $this->xpath($html);
            $this->assertSame(1, $xpath->query($lock)->length, 'um cadeado só, no ticket marcado');
            $this->assertSame(1, $xpath->query($lock.'/following-sibling::*[@data-testid="card-time"][@*[name()="wire:key"]="card-time-'.$marked->id.'"]')->length, 'logo antes da hora');
            $this->assertSame(0, $xpath->query($lock.'/text()[normalize-space()]')->length);
        }
    }

    public function test_avatar_fica_no_meio_da_altura_do_card_da_fila_e_de_encerrados_nos_dois_modos(): void
    {
        $this->ticket();
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'contact_id' => Contact::factory()->create()->id]);

        foreach ([$this->compactUser(), User::factory()->create(['role' => UserRole::ADMIN])] as $user) {
            foreach ([[], ['tab' => 'encerrados']] as $props) {
                $xpath = $this->xpath(Livewire::actingAs($user)->test(Queue::class, $props)->html());
                $first = $xpath->query('//div[contains(@class,"vt-queue-list")]/button/*[1]');

                $this->assertSame(1, $first->length);
                $this->assertStringContainsString('self-center', $first->item(0)->getAttribute('class'));
            }
        }
    }

    /** A linha do título guarda a ordem dos sinais: compacto `digitando, cadeado, alarme, SLA, hora, não lidas`; confortável o mesmo sem "digitando" e sem as não lidas (que ficam na prévia). */
    public function test_linha_do_titulo_do_cartao_tem_a_mesma_ordem_de_sinais_nos_dois_modos(): void
    {
        $this->travelTo(now()->startOfMinute());
        $ticket = $this->ticket([
            'auto_close_paused_at' => now(),
            'waiting_since' => now()->subMinutes(30),
            'sla_warn_at' => now()->subMinutes(20),
            'sla_due_at' => now()->subMinutes(10),
            'sla_alarm_muted_at' => now(),
        ]);
        Message::factory()->for($ticket)->count(2)->create(['direction' => MessageDirection::IN, 'sent_at' => now()->subMinutes(3)]);
        $quiet = $this->ticket(['contact_id' => Contact::factory()->create()->id]);
        $rowOf = fn (Ticket $t): string => '//*[@data-testid="card-time"][@*[name()="wire:key"]="card-time-'.$t->id.'"]/parent::*';
        $row = $rowOf($ticket);
        $order = fn (string $html, string $row): array => array_map(
            fn (\DOMElement $n): string => $n->getAttribute('data-testid'),
            iterator_to_array($this->xpath($html)->query($row.'/*[@data-testid]')),
        );

        $compact = Livewire::actingAs($this->compactUser())->test(Queue::class)->html();
        $comfortable = $this->html();

        $this->assertSame(['card-typing', 'keep-open-lock', 'sla-alarm-muted', 'card-sla', 'card-time', 'card-unread'], $order($compact, $row));
        $this->assertSame(['keep-open-lock', 'sla-alarm-muted', 'card-sla', 'card-time'], $order($comfortable, $row));
        $this->assertSame(1, $this->xpath($comfortable)->query('//*[@data-testid="card-preview"]/*[@data-testid="card-unread"]')->length);
        $this->assertSame(1, $this->xpath($compact)->query($row.'/*[@x-show][@data-testid="card-time"]')->length, 'só o compacto esconde a hora enquanto digita');
        $this->assertSame(0, $this->xpath($comfortable)->query($row.'/*[@x-show][@data-testid="card-time"]')->length);

        // Sem sinal nenhum: só a hora (no compacto, com o `digitando` que sempre existe), e sem `title`.
        foreach ([[$compact, ['card-typing', 'card-time']], [$comfortable, ['card-time']]] as [$html, $expected]) {
            $this->assertSame($expected, $order($html, $rowOf($quiet)));
            $this->assertFalse($this->xpath($html)->query($rowOf($quiet).'/*[@data-testid="card-time"]')->item(0)->hasAttribute('title'));
        }
    }
}
