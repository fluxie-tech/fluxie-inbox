<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\Channels;
use App\Models\AuditLog;
use App\Models\Channel;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Waha\WahaCalls;
use App\Settings\CallSettings;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function range;
use function str_ends_with;
use function str_repeat;

class ChannelsCallsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'k']);
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_salvar_grava_aplica_e_audita(): void
    {
        Channel::factory()->connected()->create(['waha_session' => 'main']);
        Http::fake(['*/api/apps*' => fn (Request $r) => Http::response($r->method() === 'GET' ? [] : ['id' => 'app_1'])]);

        Livewire::test(Channels::class)
            ->assertSet('rejectCalls', true)
            ->assertSet('callMessage', CallSettings::DEFAULT_MESSAGE)
            ->set('callMessage', "  Não atendemos\nligações.  ")
            ->call('saveCalls')
            ->assertSet('callsNotice', 'Configuração aplicada aos canais.');

        $this->assertSame("Não atendemos\nligações.", CallSettings::message());
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/apps'));
        $this->assertSame(['reject' => true], AuditLog::query()->where('action', 'calls.settings_updated')->sole()->detail);
    }

    public function test_waha_fora_do_ar_salva_e_avisa(): void
    {
        Channel::factory()->connected()->create();
        Http::fake(['*' => Http::response([], 500)]);

        Livewire::test(Channels::class)
            ->set('callMessage', 'Outro texto.')
            ->call('saveCalls')
            ->assertSet('callsNotice', 'Configuração salva; será aplicada aos canais quando o WhatsApp responder.');

        $this->assertSame('Outro texto.', CallSettings::message());
    }

    /** @return array<string, array{string, string}> */
    public static function invalidMessages(): array
    {
        return [
            'só espaços' => ['   ', 'Escreva a mensagem enviada a quem ligar.'],
            'controle' => ["oi\x07", 'O campo mensagem tem caracteres que não podem ser usados.'],
            '501 caracteres' => [str_repeat('a', 501), 'A mensagem pode ter no máximo 500 caracteres.'],
        ];
    }

    #[DataProvider('invalidMessages')]
    public function test_texto_invalido_com_chave_ligada_e_recusado(string $text, string $error): void
    {
        Livewire::test(Channels::class)
            ->set('callsNotice', 'Configuração aplicada aos canais.')
            ->set('callMessage', $text)
            ->call('saveCalls')
            ->assertHasErrors(['callMessage' => $error])
            ->assertSet('callsNotice', '');

        $this->assertSame(CallSettings::DEFAULT_MESSAGE, CallSettings::message());
    }

    public function test_chave_desligada_aceita_texto_vazio(): void
    {
        Livewire::test(Channels::class)
            ->set('rejectCalls', false)
            ->set('callMessage', '')
            ->call('saveCalls')
            ->assertHasNoErrors()
            ->assertSet('callMessage', CallSettings::DEFAULT_MESSAGE);

        $this->assertFalse(CallSettings::rejects());
    }

    public function test_nao_admin_recebe_403(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Channels::class)->call('saveCalls')->assertForbidden();
    }

    /** @return array<string, array{int, int, int, string}> */
    public static function resultadosDaAplicacao(): array
    {
        return [
            'nenhum canal' => [0, 0, 0, 'Configuração salva. Nenhum canal conectado agora; ela vale quando um canal conectar.'],
            'so sem mudança' => [0, 1, 0, 'Configuração aplicada aos canais.'],
            'um aplicado e um falhou' => [1, 0, 1, 'Configuração salva; será aplicada aos canais quando o WhatsApp responder.'],
        ];
    }

    #[DataProvider('resultadosDaAplicacao')]
    public function test_o_aviso_depende_do_que_aconteceu_em_cada_canal(int $applied, int $unchanged, int $failed, string $aviso): void
    {
        $this->app->instance(WahaCalls::class, new class($applied, $unchanged, $failed) extends WahaCalls
        {
            public function __construct(private readonly int $applied, private readonly int $unchanged, private readonly int $failed) {}

            public function applyAll(): array
            {
                return ['applied' => $this->applied, 'unchanged' => $this->unchanged, 'failed' => $this->failed];
            }
        });

        Livewire::test(Channels::class)->call('saveCalls')->assertSet('callsNotice', $aviso);
    }

    private function event(string $id, string $session, DateTimeInterface $at): void
    {
        WahaEvent::query()->create(['waha_event_id' => $id, 'event' => 'message', 'session' => $session, 'payload' => [], 'received_at' => $at]);
    }

    public function test_recebendo_vale_para_evento_dos_ultimos_10_minutos(): void
    {
        $this->freezeTime();
        $this->event('velho', 'main', now()->subMinutes(10)->subSecond());
        Livewire::test(Channels::class)->assertViewHas('receiving', false);

        $this->event('limite', 'main', now()->subMinutes(10));
        Livewire::test(Channels::class)->assertViewHas('receiving', true);
    }

    public function test_os_ultimos_eventos_sao_10_do_mais_novo_ao_mais_antigo_com_a_hora_de_sao_paulo(): void
    {
        $this->freezeTime();

        foreach (range(1, 11) as $i) {
            $this->event("e{$i}", "s{$i}", now()->subMinutes(30));
        }

        $this->event('e12', 'main', now()->setDate(2026, 10, 28)->setTime(12, 0));
        $eventos = Livewire::test(Channels::class)->viewData('lastEvents');

        $this->assertCount(10, $eventos);
        $this->assertSame(['event' => 'message', 'session' => 'main', 'at' => '28/10/2026 09:00:00'], $eventos[0]);
        $this->assertSame('s11', $eventos[1]['session']);
        $this->assertSame('s3', $eventos[9]['session']);
    }
}
