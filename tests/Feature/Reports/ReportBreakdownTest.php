<?php

namespace Tests\Feature\Reports;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Livewire\Reports\Index;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Os recortes novos de Relatórios: motivos de encerramento, etiquetas e canais, atendente numa lista só e o pico do mapa de calor. */
class ReportBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-30 12:00:00'));
        $this->channel = Channel::factory()->connected()->create(['name' => 'WhatsApp Vendas']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->for($this->channel)->create(['opened_at' => now()->subHour(), ...$attributes]);
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return app(AttendanceReport::class)->for(now()->subDay(), now(), 30);
    }

    public function test_motivos_separam_o_escolhido_de_quem_encerrou_sozinho(): void
    {
        $preco = CloseReason::factory()->create(['name' => 'Preço']);
        $closed = ['status' => TicketStatus::ENCERRADO, 'closed_at' => now()];
        $this->ticket([...$closed, 'closed_reason' => ClosedReason::MANUAL->value, 'close_reason_id' => $preco->id]);
        $this->ticket([...$closed, 'closed_reason' => ClosedReason::MANUAL->value, 'close_reason_id' => $preco->id]);
        $this->ticket([...$closed, 'closed_reason' => ClosedReason::BOT->value]);
        $this->ticket([...$closed, 'closed_reason' => null]);
        $this->ticket(['status' => TicketStatus::AGUARDANDO]);
        $this->ticket([...$closed, 'closed_reason' => ClosedReason::IMPORTADO->value]);

        $this->assertSame([
            ['name' => 'Preço', 'count' => 2],
            ['name' => ClosedReason::BOT->label(), 'count' => 1],
            ['name' => 'Sem motivo', 'count' => 1],
        ], $this->report()['by_reason']);
    }

    public function test_volume_por_etiqueta_da_conversa_e_por_canal(): void
    {
        $orcamento = Tag::factory()->create(['name' => 'Orçamento']);
        $urgente = Tag::factory()->create(['name' => 'Urgente']);
        $this->ticket()->tags()->attach([$orcamento->id, $urgente->id]);
        $this->ticket()->tags()->attach($orcamento->id);
        $this->ticket();

        $report = $this->report();

        $this->assertSame([['name' => 'Orçamento', 'count' => 2], ['name' => 'Urgente', 'count' => 1]], $report['by_tag']);
        $this->assertSame([['name' => 'WhatsApp Vendas', 'count' => 3]], $report['by_channel']);
    }

    public function test_tela_mostra_motivos_etiquetas_canais_e_o_atendente_numa_lista_so(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Lima']);
        $this->ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'closed_reason' => ClosedReason::INATIVIDADE->value, 'assigned_user_id' => $ana->id]);

        Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)
            ->assertSeeHtml('data-testid="reason-volume"')
            ->assertSeeHtml('data-testid="channel-volume"')
            ->assertSee(ClosedReason::INATIVIDADE->label())
            ->assertSee('1 assumido · 1 encerrado')
            ->assertDontSeeHtml('min-w-[40rem]');
    }

    public function test_sem_ticket_os_recortes_mostram_o_estado_vazio(): void
    {
        Livewire::actingAs(User::factory()->supervisor()->create())->test(Index::class)
            ->assertSee('Nenhum encerrado no período.')
            ->assertDontSeeHtml('data-testid="channel-volume"');
    }

    public function test_mapa_de_calor_escreve_o_pico_e_some_sem_mensagem(): void
    {
        $rows = [['day' => 'ter', 'cells' => [['hour' => '9h', 'count' => 3, 'business' => true], ['hour' => '14h', 'count' => 12, 'business' => true]]]];

        $this->blade('<x-heatmap caption="Mapa" :rows="$rows" :max="12" />', ['rows' => $rows])->assertSee('Pico:')->assertSee('ter 14h')->assertSee('12 mensagens');

        $empty = [['day' => 'ter', 'cells' => [['hour' => '9h', 'count' => 0, 'business' => true]]]];
        $this->blade('<x-heatmap caption="Mapa" :rows="$rows" :max="0" />', ['rows' => $empty])->assertDontSee('Pico:');
    }
}
