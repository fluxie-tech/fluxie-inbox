<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Jobs\ImportHistoryJob;
use App\Livewire\Settings\ChannelCard;
use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ImportNowCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfSecond());
        Queue::fake();
    }

    private function card(Channel $channel): Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel]);
    }

    public function test_importar_agora_despacha_o_job_e_grava_os_dias(): void
    {
        $channel = Channel::factory()->connected()->create(['backfill_last_run_at' => now()->subDay()]);

        $this->card($channel)->set('importDays', 15)->call('importNow')->assertSee('Importação pedida');

        Queue::assertPushed(ImportHistoryJob::class, fn (ImportHistoryJob $job): bool => $job->channelId === $channel->id);
        $fresh = $channel->fresh();
        $this->assertSame(15, $fresh->backfill_days);
        $this->assertTrue($fresh->backfill_last_run_at?->equalTo(now()));
    }

    public function test_recusa_dias_fora_das_opcoes(): void
    {
        $channel = Channel::factory()->connected()->create();

        $this->card($channel)->set('importDays', 31)->call('importNow')->assertHasErrors(['importDays'])->assertSee('Escolha uma das opções');
        $this->card($channel)->set('importDays', 7)->call('importNow')->assertHasErrors(['importDays']);

        Queue::assertNotPushed(ImportHistoryJob::class);
    }

    public function test_dias_da_conexao_so_valem_com_a_caixa_marcada(): void
    {
        Http::fake(['*/api/sessions*' => Http::response(['status' => 'STARTING'], 200), '*/api/apps*' => Http::response([], 200)]);
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'k']);
        $channel = Channel::factory()->connected()->create();
        // A caixa vem desmarcada, com 5 dias de sugestão.
        $card = $this->card($channel)->assertSet('backfill', false)->assertSet('backfillDays', 5)->set('backfillDays', 15);

        $card->call('connect');
        $this->assertSame(0, $channel->fresh()->backfill_days);

        $card->set('backfill', true)->call('connect');
        $this->assertSame(15, $channel->fresh()->backfill_days);
    }

    public function test_canal_desconectado_nao_mostra_o_botao_nem_despacha(): void
    {
        $channel = Channel::factory()->create(['status' => ChannelStatus::STOPPED]);

        $this->card($channel)->call('importNow');

        Queue::assertNotPushed(ImportHistoryJob::class);
    }

    public function test_botao_pede_confirmacao(): void
    {
        $this->card(Channel::factory()->connected()->create())
            ->assertSee('Importar agora')
            ->assertSeeHtml('data-confirm=');
    }

    public function test_so_as_opcoes_1_5_15_e_30_dias_valem_e_cada_pedido_limpa_o_aviso_anterior(): void
    {
        $channel = Channel::factory()->connected()->create();
        $card = $this->card($channel);

        foreach ([1, 5, 15, 30] as $dias) {
            $card->set('importDays', $dias)->call('importNow')->assertHasNoErrors()->assertSee('Importação pedida');
            $this->assertSame($dias, $channel->fresh()?->backfill_days);
        }

        Queue::assertPushed(ImportHistoryJob::class, 1);

        foreach ([0, 2, 4, 6, 14, 16, 29, 31] as $dias) {
            $card->set('importDays', $dias)->call('importNow')->assertHasErrors('importDays')->assertSet('importNotice', null);
        }

        Queue::assertPushed(ImportHistoryJob::class, 1);
    }

    public function test_pedido_le_o_estado_atual_do_canal(): void
    {
        $channel = Channel::factory()->create(['status' => ChannelStatus::STOPPED]);
        $card = $this->card($channel);
        $channel->forceFill(['status' => ChannelStatus::WORKING])->save();

        $card->call('importNow')->assertSee('Importação pedida');

        Queue::assertPushed(ImportHistoryJob::class, 1);

        $channel->forceFill(['status' => ChannelStatus::STOPPED])->save();
        $card->call('importNow')->assertSet('importNotice', null);
        Queue::assertPushed(ImportHistoryJob::class, 1);
    }
}
