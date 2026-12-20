<?php

namespace Tests\Feature\History;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\HistorySearch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function array_replace;

class HistorySearchTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->supervisor = User::factory()->supervisor()->create();
    }

    private function reasonId(string $name): int
    {
        return (int) CloseReason::query()->where('name', $name)->value('id');
    }

    private function closed(array $override = [], ?string $contactName = null): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $contactName ?? 'Cliente'])->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now(),
        ], $override));
    }

    private function say(Ticket $ticket, string $body): void
    {
        Message::factory()->for($ticket)->create(['body' => $body]);
    }

    /** @return list<int> */
    private function ids(string $q = '', array $filters = [], ?User $user = null): array
    {
        return (new HistorySearch)->query(
            $user ?? $this->supervisor,
            $q,
            $filters['from'] ?? null,
            $filters['to'] ?? null,
            $filters['sectorId'] ?? null,
            $filters['userId'] ?? null,
            $filters['closeReasonId'] ?? null,
            $filters['contactId'] ?? null,
        )->pluck('tickets.id')->all();
    }

    public function test_responde_se_um_ticket_e_um_contato_estao_no_resultado_filtrado(): void
    {
        $maria = $this->closed(contactName: 'Maria Souza');
        $joao = $this->closed(contactName: 'Joao Lima');
        $aberto = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO]);
        $search = new HistorySearch;
        $filtered = $search->results($this->supervisor, 'maria');

        $this->assertTrue($filtered->hasTicket($maria->id));
        $this->assertFalse($filtered->hasTicket($joao->id));
        $this->assertFalse($search->results($this->supervisor)->hasTicket($aberto->id));
        $this->assertTrue($filtered->hasContact($maria->contact_id));
        $this->assertFalse($filtered->hasContact($joao->contact_id));
    }

    public function test_acha_por_nome_do_contato_e_por_protocolo(): void
    {
        $joaquim = $this->closed(contactName: 'Joaquim Pereira');
        $this->closed(contactName: 'Maria Souza');

        $this->assertSame([$joaquim->id], $this->ids('joaquim'));
        $this->assertSame([$joaquim->id], $this->ids((string) $joaquim->protocol));
    }

    public function test_acha_por_texto_da_mensagem_e_nao_duplica_quando_varias_casam(): void
    {
        $ticket = $this->closed();
        $this->say($ticket, 'preciso de cotacao de chapa');
        $this->say($ticket, 'segue a cotacao de inox');
        $this->say($this->closed(), 'bom dia');

        $this->assertSame([$ticket->id], $this->ids('cotacao'));
    }

    public function test_termo_curto_nao_busca_no_texto(): void
    {
        $this->say($this->closed(), 'ok pode enviar');
        $this->say($this->closed(), 'ação lenta');

        $this->assertSame([], $this->ids('ok'));
        $this->assertSame([], $this->ids('çã'), 'conta letras, não bytes');
    }

    public function test_termo_de_tres_letras_ja_busca_no_texto_e_espacos_nas_pontas_nao_contam(): void
    {
        $ticket = $this->closed();
        $this->say($ticket, 'preciso de cotacao');
        $this->closed();

        $this->assertSame([$ticket->id], $this->ids('cot'));
        $this->assertSame([$ticket->id], $this->ids('  cotacao  '));
        $this->assertCount(2, $this->ids('   '), 'só espaços não filtra');
    }

    public function test_periodo_aberto_nao_corta_o_que_fecha_depois_de_hoje(): void
    {
        $future = $this->closed(['closed_at' => now()->addDays(2)]);

        $this->assertSame([$future->id], $this->ids());
        $this->assertSame([$future->id], $this->ids(filters: ['to' => '']));
        $this->assertSame([$future->id], $this->ids(filters: ['from' => '']));
    }

    public function test_resultado_responde_varias_perguntas_sem_acumular_filtros(): void
    {
        $a = $this->closed(contactName: 'Ana');
        $b = $this->closed(contactName: 'Bruno');
        $results = (new HistorySearch)->results($this->supervisor);

        $this->assertCount(2, $results->page(10)->items());
        $this->assertTrue($results->hasTicket($a->id));
        $this->assertTrue($results->hasTicket($b->id));
        $this->assertTrue($results->hasContact($a->contact_id));
        $this->assertTrue($results->hasContact($b->contact_id));
        $this->assertCount(2, $results->page(10)->items());
    }

    public function test_perguntar_depois_de_abrir_a_segunda_pagina_ainda_acha_o_ticket(): void
    {
        $tickets = [$this->closed(), $this->closed(), $this->closed()];
        request()->merge(['page' => 2]);
        $results = (new HistorySearch)->results($this->supervisor);

        $this->assertCount(1, $results->page(1)->items());
        foreach ($tickets as $ticket) {
            $this->assertTrue($results->hasTicket($ticket->id));
            $this->assertTrue($results->hasContact($ticket->contact_id));
        }
    }

    public function test_opcoes_de_setor_trazem_o_id_e_incluem_o_apagado_que_ja_teve_ticket(): void
    {
        $active = Sector::factory()->create(['name' => 'Ativo']);
        $withTickets = Sector::factory()->create(['name' => 'Antigo']);
        $this->closed(['sector_id' => $withTickets->id]);
        $withTickets->delete();
        Sector::factory()->create(['name' => 'Vazio'])->delete();

        $sectors = (new HistorySearch)->filterChoices()['sectors'];

        $this->assertEqualsCanonicalizing([$active->id, $withTickets->id], $sectors->pluck('id')->all());
    }

    public function test_percent_underscore_e_barra_valem_como_texto(): void
    {
        $percent = $this->closed();
        $this->say($percent, 'desconto de 100% hoje');
        $underscore = $this->closed();
        $this->say($underscore, 'codigo a_b123');
        $backslash = $this->closed();
        $this->say($backslash, 'pasta c:\\dados');
        $this->say($this->closed(), 'cem por cento e axb123');

        $this->assertSame([$percent->id], $this->ids('100%'));
        $this->assertSame([$underscore->id], $this->ids('a_b1'));
        $this->assertSame([$backslash->id], $this->ids('c:\\d'));
        $this->assertSame([], $this->ids("'; drop table messages; --"));
    }

    public function test_periodo_usa_o_dia_de_brasilia(): void
    {
        // 02:30 UTC de 30/10 é 23:30 de 29/10 em Brasília.
        $ticket = $this->closed(['closed_at' => CarbonImmutable::parse('2026-10-30 02:30:00', 'UTC')]);

        $this->assertSame([$ticket->id], $this->ids(filters: ['from' => '2026-10-29', 'to' => '2026-10-29']));
        $this->assertSame([], $this->ids(filters: ['from' => '2026-10-30', 'to' => '2026-10-30']));
        $this->assertSame([$ticket->id], $this->ids(filters: ['from' => '2026-10-29']));
        $this->assertSame([], $this->ids(filters: ['to' => '2026-10-28']));
    }

    public function test_filtros_de_setor_atendente_e_motivo(): void
    {
        $sector = Sector::factory()->create();
        $agent = User::factory()->create();
        $match = $this->closed(['sector_id' => $sector->id, 'assigned_user_id' => $agent->id, 'close_reason_id' => $this->reasonId('Resolvido')]);
        $this->closed(['close_reason_id' => $this->reasonId('Sem resposta')]);

        $this->assertSame([$match->id], $this->ids(filters: ['sectorId' => $sector->id]));
        $this->assertSame([$match->id], $this->ids(filters: ['userId' => $agent->id]));
        $this->assertSame([$match->id], $this->ids(filters: ['closeReasonId' => $this->reasonId('Resolvido')]));
    }

    public function test_filtro_de_atendente_e_ignorado_para_atendente(): void
    {
        $sector = Sector::factory()->create();
        $me = User::factory()->create();
        $me->sectors()->attach($sector);
        $colleague = User::factory()->create();
        $mine = $this->closed(['sector_id' => $sector->id, 'assigned_user_id' => $me->id]);
        $theirs = $this->closed(['sector_id' => $sector->id, 'assigned_user_id' => $colleague->id]);

        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $this->ids(filters: ['userId' => $colleague->id], user: $me));
    }

    public function test_so_devolve_o_que_o_usuario_pode_ver_e_ordena_pelo_encerramento(): void
    {
        $older = $this->closed(['closed_at' => now()->subDays(2)]);
        $newer = $this->closed(['closed_at' => now()->subDay()]);
        Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO]);

        $this->assertSame([$newer->id, $older->id], $this->ids());
    }

    public function test_filtra_pelo_contato(): void
    {
        $a = $this->closed(contactName: 'Ana');
        $this->closed(contactName: 'Bruno');

        $this->assertSame([$a->id], $this->ids(filters: ['contactId' => $a->contact_id]));
    }

    public function test_o_texto_da_mensagem_e_achado_com_e_sem_acento(): void
    {
        $ticket = $this->closed();
        $this->say($ticket, 'Segue o orçamento da peça 50%');

        $this->assertSame([$ticket->id], $this->ids('orcamento da PECA'));
        $this->assertSame([$ticket->id], $this->ids('peça 50%'));
        $this->assertSame([], $this->ids('orcamento%peca'));
    }
}
