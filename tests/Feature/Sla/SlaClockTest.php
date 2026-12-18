<?php

namespace Tests\Feature\Sla;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Inbox\SlaClock;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

use function array_filter;
use function array_replace;
use function array_values;
use function count;
use function str_contains;
use function strtolower;

class SlaClockTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();

        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
        }

        BusinessHour::create(['weekday' => 6, 'opens_at' => '08:00', 'closes_at' => '12:00']);
    }

    /** Um horário de São Paulo (sexta 30/10/2026, terça 27/10/2026) como o instante em UTC: o Eloquent grava no fuso do objeto. */
    private function sp(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo')->utc();
    }

    private function at(string $localTime): void
    {
        $this->travelTo($this->sp($localTime));
    }

    private function ticket(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
        ], $override));
    }

    private function tick(): array
    {
        return app(SlaClock::class)();
    }

    private function localTime(?CarbonImmutable $value): ?string
    {
        return $value?->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i:s');
    }

    private function breaches(Ticket $ticket): int
    {
        return $ticket->events()->where('type', 'sla_breached')->count();
    }

    public function test_adota_o_ticket_que_ja_esperava_antes_da_implantacao(): void
    {
        $this->at('2026-10-30 10:00');
        $waiting = $this->ticket(['last_inbound_at' => $this->sp('2026-10-30 09:50'), 'last_outbound_at' => null]);
        $answeredBefore = $this->ticket(['last_inbound_at' => $this->sp('2026-10-30 09:40'), 'last_outbound_at' => $this->sp('2026-10-30 09:45')]);
        $neverWrote = $this->ticket(['last_inbound_at' => null]);

        $result = $this->tick();

        $this->assertSame(1, $result['adopted']);
        $this->assertSame('2026-10-30 09:50:00', $this->localTime($waiting->fresh()?->waiting_since));
        $this->assertNull($answeredBefore->fresh()?->waiting_since, 'respondido: ninguém espera');
        $this->assertNull($neverWrote->fresh()?->waiting_since);
    }

    public function test_calcula_aviso_em_80_por_cento_e_vencimento_em_100(): void
    {
        $this->at('2026-10-30 10:00');
        $ticket = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'waiting_since' => $this->sp('2026-10-30 10:00')]);

        $this->assertSame(1, $this->tick()['scheduled']);

        $fresh = $ticket->fresh();
        $this->assertSame('2026-10-30 10:08:00', $this->localTime($fresh?->sla_warn_at), '80% de 10 min');
        $this->assertSame('2026-10-30 10:10:00', $this->localTime($fresh->sla_due_at));
    }

    public function test_aviso_a_80_por_cento_vale_para_prazo_de_uma_hora(): void
    {
        CompanySettings::save(['slaMinutes' => 60]);
        $this->at('2026-10-30 08:30');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-30 08:30')]);

        $this->tick();

        $fresh = $ticket->fresh();
        $this->assertSame('2026-10-30 09:18:00', $this->localTime($fresh?->sla_warn_at), '80% de 60 min');
        $this->assertSame('2026-10-30 09:30:00', $this->localTime($fresh->sla_due_at));
    }

    public function test_esperas_ja_agendadas_nao_sao_recalculadas(): void
    {
        $this->at('2026-10-30 10:00');
        $ticket = $this->ticket([
            'waiting_since' => $this->sp('2026-10-30 10:00'),
            'sla_warn_at' => $this->sp('2026-10-30 10:07:30'),
            'sla_due_at' => $this->sp('2026-10-30 10:10:00'),
        ]);

        $this->assertSame(0, $this->tick()['scheduled']);

        $this->assertSame('2026-10-30 10:07:30', $this->localTime($ticket->fresh()?->sla_warn_at), 'espera em curso mantém o aviso já gravado');
    }

    public function test_mensagem_das_22h_so_vence_depois_da_abertura_seguinte(): void
    {
        $this->at('2026-10-27 22:01');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-27 22:00')]);

        $this->tick();

        $fresh = $ticket->fresh();
        $this->assertSame('2026-10-28 08:08:00', $this->localTime($fresh?->sla_warn_at));
        $this->assertSame('2026-10-28 08:10:00', $this->localTime($fresh->sla_due_at));
        $this->assertNull($fresh->sla_warned_at, 'fechado: nada foi marcado');
        $this->assertSame(0, $this->breaches($fresh));
    }

    public function test_aviso_e_estouro_gravam_a_marca_e_so_o_estouro_vira_evento(): void
    {
        $this->at('2026-10-30 10:00');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $this->tick();

        $this->at('2026-10-30 10:07:59');
        $this->assertSame(0, $this->tick()['warned'], 'aos 7min59s ainda não avisa');

        $this->at('2026-10-30 10:08');
        $this->assertSame(1, $this->tick()['warned']);
        $afterWarning = $ticket->fresh();
        $this->assertNotNull($afterWarning?->sla_warned_at);
        $this->assertNull($afterWarning->sla_breached_at);
        $this->assertSame(0, $this->breaches($afterWarning));

        $this->at('2026-10-30 10:11');
        $this->assertSame(1, $this->tick()['breached']);
        $afterBreach = $ticket->fresh();
        $this->assertNotNull($afterBreach?->sla_breached_at);
        $this->assertSame(1, $this->breaches($afterBreach));

        $event = $afterBreach->events()->where('type', 'sla_breached')->sole();
        $this->assertSame('2026-10-30T13:00:00+00:00', $event->payload['waiting_since'] ?? null);
        $this->assertSame('2026-10-30T13:10:00+00:00', $event->payload['due_at'] ?? null);
    }

    public function test_varios_tickets_vencidos_na_mesma_rodada_sao_todos_marcados_com_o_proprio_evento(): void
    {
        $this->at('2026-10-30 10:00');
        $first = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $second = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:01')]);
        $this->tick();
        $this->at('2026-10-30 10:12');

        $this->assertSame(2, $this->tick()['breached']);

        foreach ([[$first, '2026-10-30T13:00:00+00:00', '2026-10-30T13:10:00+00:00'], [$second, '2026-10-30T13:01:00+00:00', '2026-10-30T13:11:00+00:00']] as [$ticket, $since, $due]) {
            $this->assertNotNull($ticket->fresh()?->sla_breached_at);
            $event = $ticket->events()->where('type', 'sla_breached')->sole();
            $this->assertSame($since, $event->payload['waiting_since'] ?? null);
            $this->assertSame($due, $event->payload['due_at'] ?? null);
        }
    }

    public function test_duas_rodadas_gravam_um_unico_sla_breached(): void
    {
        $this->at('2026-10-30 10:00');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $this->tick();
        $this->at('2026-10-30 10:11');

        $this->tick();
        $second = $this->tick();

        $this->assertSame(0, $second['breached']);
        $this->assertSame(1, $this->breaches($ticket));
    }

    public function test_encerrado_e_ignorado_mesmo_com_marca_antiga(): void
    {
        $this->at('2026-10-30 10:30');
        $closed = $this->ticket([
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => $this->sp('2026-10-30 10:05'),
            'waiting_since' => $this->sp('2026-10-30 10:00'),
            'sla_warn_at' => $this->sp('2026-10-30 10:07:30'),
            'sla_due_at' => $this->sp('2026-10-30 10:10'),
        ]);

        $result = $this->tick();

        $this->assertSame(['adopted' => 0, 'scheduled' => 0, 'warned' => 0, 'breached' => 0], $result);
        $this->assertNull($closed->fresh()?->sla_breached_at);
        $this->assertSame(0, $this->breaches($closed));
    }

    public function test_a_rodada_e_limitada_a_200_por_passo_e_o_resto_sai_na_seguinte(): void
    {
        $this->at('2026-10-30 10:00');
        Ticket::factory()->count(250)->create([
            'channel_id' => $this->channel->id,
            'status' => TicketStatus::AGUARDANDO,
            'last_inbound_at' => $this->sp('2026-10-30 09:55'),
            'last_outbound_at' => null,
        ]);

        $this->assertSame(200, $this->tick()['adopted']);
        $this->assertSame(200, Ticket::query()->whereNotNull('waiting_since')->count());

        $this->assertSame(50, $this->tick()['adopted']);
        $this->assertSame(250, Ticket::query()->whereNotNull('waiting_since')->count());
    }

    public function test_dispara_ticket_updated_so_quando_muda_o_estado(): void
    {
        $this->at('2026-10-30 10:00');
        $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $this->tick();

        Event::fake([TicketUpdated::class]);
        $this->at('2026-10-30 10:05');
        $this->tick();
        Event::assertNotDispatched(TicketUpdated::class);

        $this->at('2026-10-30 10:08');
        $this->tick();
        Event::assertDispatchedTimes(TicketUpdated::class, 1);

        $this->at('2026-10-30 10:11');
        $this->tick();
        Event::assertDispatchedTimes(TicketUpdated::class, 2);

        $this->tick();
        Event::assertDispatchedTimes(TicketUpdated::class, 2);
    }

    public function test_ticket_respondido_apos_o_aviso_nao_estoura(): void
    {
        $this->at('2026-10-30 10:00');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $this->tick();
        $this->at('2026-10-30 10:08');
        $this->tick();

        $ticket->recordOutbound($this->sp('2026-10-30 10:09'));
        $this->at('2026-10-30 10:30');
        $result = $this->tick();

        $this->assertSame(0, $result['breached']);
        $this->assertSame(0, $this->breaches($ticket));
    }

    public function test_ticket_sem_espera_com_datas_orfas_no_passado_nao_e_avisado_nem_estoura(): void
    {
        $this->at('2026-10-30 10:30');
        $orphan = $this->ticket([
            'waiting_since' => null,
            'sla_warn_at' => $this->sp('2026-10-30 10:07:30'),
            'sla_due_at' => $this->sp('2026-10-30 10:10'),
        ]);

        $result = $this->tick();

        $this->assertSame(0, $result['warned']);
        $this->assertSame(0, $result['breached']);
        $this->assertNull($orphan->fresh()?->sla_breached_at);
        $this->assertSame(0, $this->breaches($orphan));
    }

    /**
     * Uma resposta humana que chega entre a leitura do ticket e a gravação da rotina (a rodada leva segundos): o evento
     * `retrieved` dispara na leitura, antes do UPDATE, e é o ponto exato da corrida.
     */
    private function humanRepliesWhileTheRoundReads(): void
    {
        $fired = false;

        Ticket::retrieved(function (Ticket $ticket) use (&$fired): void {
            if (! $fired) {
                $fired = true;
                // Outra instância, como outro processo: a que a rotina está usando continua com os valores lidos.
                Ticket::query()->whereKey($ticket->getKey())->firstOrFail()->recordOutbound(now());
            }
        });
    }

    public function test_a_adocao_le_e_grava_numa_unica_instrucao_sem_intervalo_para_corrida(): void
    {
        $this->at('2026-10-30 10:00');
        $this->ticket(['last_inbound_at' => $this->sp('2026-10-30 09:50'), 'last_outbound_at' => null]);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->tick();

        $adoption = array_values(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'last_inbound_at')));
        DB::disableQueryLog();

        $this->assertCount(1, $adoption, 'selecionar os ids e gravar depois deixaria uma janela entre as duas consultas');
        $this->assertStringStartsWith('update', strtolower($adoption[0]['query']));
    }

    public function test_resposta_durante_o_calculo_nao_deixa_vencimento_orfao(): void
    {
        $this->at('2026-10-30 10:00');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $this->humanRepliesWhileTheRoundReads();

        $this->tick();

        $fresh = $ticket->fresh();
        $this->assertNull($fresh?->waiting_since);
        $this->assertNull($fresh->sla_due_at, 'o vencimento de uma espera que acabou não pode ser gravado');
        $this->assertNull($fresh->sla_warn_at);
    }

    public function test_resposta_durante_o_aviso_nao_marca_nem_avisa_a_tela(): void
    {
        $this->at('2026-10-30 10:08');
        $ticket = $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00'), 'sla_warn_at' => $this->sp('2026-10-30 10:07:30'), 'sla_due_at' => $this->sp('2026-10-30 10:10')]);
        $this->humanRepliesWhileTheRoundReads();
        Event::fake([TicketUpdated::class]);

        $result = $this->tick();

        $this->assertSame(0, $result['warned']);
        $this->assertNull($ticket->fresh()?->sla_warned_at);
        Event::assertNotDispatched(TicketUpdated::class);
    }

    public function test_resposta_durante_o_estouro_nao_marca_nem_cria_o_evento(): void
    {
        $this->at('2026-10-30 10:11');
        // Já avisado: o estouro é o único passo que lê o ticket nesta rodada, então a resposta cai exatamente nele.
        $ticket = $this->ticket([
            'waiting_since' => $this->sp('2026-10-30 10:00'),
            'sla_warn_at' => $this->sp('2026-10-30 10:07:30'),
            'sla_warned_at' => $this->sp('2026-10-30 10:08'),
            'sla_due_at' => $this->sp('2026-10-30 10:10'),
        ]);
        $this->humanRepliesWhileTheRoundReads();

        $result = $this->tick();

        $this->assertSame(0, $result['breached']);
        $this->assertNull($ticket->fresh()?->sla_breached_at);
        $this->assertSame(0, $this->breaches($ticket), 'nenhum evento falso na auditoria');
    }

    public function test_agendar_o_sla_le_faixas_e_feriados_uma_vez_por_rodada(): void
    {
        $this->at('2026-10-30 10:00');
        $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        $this->ticket(['waiting_since' => $this->sp('2026-10-30 10:00')]);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $result = $this->tick();

        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $reads = fn (string $table): int => count(array_filter($log, fn (array $q): bool => str_contains($q['query'], 'from "'.$table.'"')));

        $this->assertSame(2, $result['scheduled']);
        $this->assertSame(1, $reads('business_hours'), 'as faixas são lidas uma vez por rodada, não uma por ticket');
        $this->assertSame(1, $reads('holidays'), 'os feriados são lidos uma vez por rodada, não uma por ticket');
    }

    public function test_rodada_sem_ticket_a_agendar_nao_le_o_expediente(): void
    {
        $this->at('2026-10-30 10:00');
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->tick();

        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $reads = fn (string $table): int => count(array_filter($log, fn (array $q): bool => str_contains($q['query'], 'from "'.$table.'"')));

        $this->assertSame(0, $reads('business_hours'), 'rodada sem ticket não deve ler as faixas');
        $this->assertSame(0, $reads('holidays'), 'rodada sem ticket não deve ler os feriados');
    }
}
