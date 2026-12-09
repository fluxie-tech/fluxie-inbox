<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Settings\ChannelCard;
use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Canal desativado de propósito não volta a ligar por uma aba que ainda mostra o botão de conectar. */
class ChannelCardDesativadoTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function acoes(): array
    {
        return ['conectar' => ['connect'], 'pedir codigo de pareamento' => ['requestPairingCode']];
    }

    #[DataProvider('acoes')]
    public function test_aba_desatualizada_nao_religa_o_canal_desativado(string $acao): void
    {
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'k']);
        Http::fake(['*' => Http::response(['status' => 'STARTING', 'code' => 'ABCD-1234'], 201)]);
        $channel = Channel::factory()->create(['waha_session' => 'main', 'active' => true]);

        $aba = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(ChannelCard::class, ['channel' => $channel])
            ->set('pairingPhone', '5511999998888');
        $channel->update(['active' => false]);

        $aba->call($acao);

        Http::assertNothingSent();
        $this->assertFalse($channel->fresh()?->active);
    }
}
