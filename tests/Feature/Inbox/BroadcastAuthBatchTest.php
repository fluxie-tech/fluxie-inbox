<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** `/broadcasting/auth-lote`: a mesma regra e a mesma assinatura do `/broadcasting/auth`, para vários canais num pedido. */
class BroadcastAuthBatchTest extends TestCase
{
    use RefreshDatabase;

    /** Só depois de criar os dados: com o driver real, os eventos de modelo tentariam falar com o Reverb. */
    private function useRealBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        Broadcast::purge();
        require base_path('routes/channels.php');
    }

    /** @param  array<mixed>  $channels */
    private function batch(array $channels): TestResponse
    {
        return $this->post('/broadcasting/auth-lote', ['socket_id' => '1.1', 'channels' => $channels], ['Accept' => 'application/json']);
    }

    public function test_cada_canal_do_lote_tem_a_resposta_da_rota_do_laravel(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);
        $theirs = Ticket::factory()->create(['channel_id' => $mine->channel_id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $other->id]);
        $this->useRealBroadcaster();
        $this->actingAs($user);

        $allowed = ['private-inbox', 'private-users.'.$user->id, 'presence-team', 'private-ticket.'.$mine->id, 'presence-ticket.'.$mine->id];
        $denied = ['private-users.'.$other->id, 'private-ticket.'.$theirs->id, 'presence-ticket.'.$theirs->id, 'private-ticket.999999', 'private-ticket.abc', 'private-inventado'];

        $auth = $this->batch([...$denied, ...$allowed])->assertOk()->json();

        foreach ($allowed as $channel) {
            $single = $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $channel])->assertOk()->json();
            $this->assertNotEmpty($single['auth']);
            $this->assertSame($single, $auth[$channel], $channel);
        }

        foreach ($denied as $channel) {
            $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $channel])->assertForbidden();
            $this->assertArrayHasKey($channel, $auth);
            $this->assertNull($auth[$channel], $channel);
        }
    }

    public function test_visitante_e_inativo_nao_entram_em_nenhum_canal(): void
    {
        $inactive = User::factory()->create(['active' => false]);
        $this->useRealBroadcaster();

        $this->batch(['private-inbox', 'presence-team'])->assertExactJson(['private-inbox' => null, 'presence-team' => null]);
        $this->actingAs($inactive)->batch(['private-inbox', 'presence-team'])->assertExactJson(['private-inbox' => null, 'presence-team' => null]);
    }

    /** @return array<string, array{array<mixed>}> */
    public static function lotesInvalidos(): array
    {
        return [
            'vazio' => [[]],
            'canal que não é texto' => [[['private-inbox']]],
            'chaves no lugar de lista' => [['a' => 'private-inbox']],
            'acima do teto' => [array_fill(0, 21, 'private-inbox')],
        ];
    }

    /** @param  array<mixed>  $channels */
    #[DataProvider('lotesInvalidos')]
    public function test_lote_invalido_e_recusado_inteiro(array $channels): void
    {
        $user = User::factory()->create();
        $this->useRealBroadcaster();

        $this->actingAs($user)->batch($channels)->assertUnprocessable();
    }

    public function test_o_pedido_de_fundo_nao_gasta_o_aviso_da_proxima_tela_e_passa_durante_a_configuracao(): void
    {
        $this->startFreshInstall();
        $admin = User::factory()->admin()->create();
        $this->useRealBroadcaster();

        $this->actingAs($admin)->withSession(['status' => 'salvo', '_flash' => ['old' => ['status'], 'new' => []]])
            ->batch(['private-inbox'])->assertOk()->assertSessionHas('status', 'salvo');
    }
}
