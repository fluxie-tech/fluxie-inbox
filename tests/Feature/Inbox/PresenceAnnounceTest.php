<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Inbox\PanelPresence;
use App\Services\Inbox\Presence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function is_string;
use function str_ends_with;

class PresenceAnnounceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        $this->withoutDefer(); // o aviso ao WAHA roda depois da resposta
    }

    private function ticketOn(Channel $channel): Ticket
    {
        return Ticket::factory()->for(Contact::factory()->create(['wa_id' => '5516997524950@c.us']))->for($channel)->create();
    }

    public function test_canal_conectado_avisa_digitando_no_waha(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), true, false);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && ($r['presence'] ?? null) === 'typing');
    }

    public function test_canal_desconectado_nao_chama_o_waha(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), true, false);

        Http::assertNothingSent();
    }

    /** O envio do próprio atendente vem logo atrás na fila: precisa achar a conversa humana antes de o WAHA responder. */
    public function test_marca_o_atendente_ativo_antes_do_aviso_ao_waha(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $this->withDefer();
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), true, false);

        $this->assertTrue(app(Presence::class)->isHumanActive($channel, '5516997524950@c.us'));
        Http::assertNothingSent();
    }

    public function test_digitando_atrasado_nao_chega_ao_waha_depois_do_parou(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $this->withDefer();
        $ticket = $this->ticketOn(Channel::factory()->connected()->create(['waha_session' => 'main']));

        app(PanelPresence::class)->announce($ticket, true, false);
        app(PanelPresence::class)->announce($ticket, false, false);
        app(DeferredCallbackCollection::class)->invoke();

        Http::assertNotSent(fn (Request $r) => ($r['presence'] ?? null) === 'typing');
        Http::assertSent(fn (Request $r) => ($r['presence'] ?? null) === 'paused');
    }

    /** Cada aviso prende um worker do PHP-FPM até o timeout: com o WAHA sem responder, os seguintes ficam de fora por um tempo. */
    public function test_waha_sem_resposta_pausa_os_avisos_do_canal(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), true, false);
        app(PanelPresence::class)->announce(Ticket::factory()->for(Contact::factory()->create(['wa_id' => '5516900000000@c.us']))->for($channel)->create(), true, false);

        Http::assertSentCount(1);
    }

    /** @return array<string, array{bool, bool, bool}> */
    public static function avisosDoPainel(): array
    {
        return [
            'digitando' => [true, false, true],
            'parou de digitar' => [false, false, false],
            'gravando' => [true, true, false],
            'parou de gravar' => [false, true, false],
        ];
    }

    /** O `online` da sessão só sai antes de um "digitando" de texto: gravar e parar não o pedem. */
    #[DataProvider('avisosDoPainel')]
    public function test_online_so_sai_antes_do_digitando_de_texto(bool $on, bool $recording, bool $expectsOnline): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), $on, $recording);

        $online = Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/api/main/presence') && ($r['presence'] ?? null) === 'online');
        $this->assertCount($expectsOnline ? 1 : 0, $online);
    }

    public function test_a_contagem_dos_avisos_da_conversa_comeca_em_um_e_vence_em_um_dia(): void
    {
        // No CI o cache é Redis; com o relógio simulado só o array acompanha.
        config(['cache.default' => 'array']);
        $this->withDefer();
        $ticket = $this->ticketOn(Channel::factory()->connected()->create(['waha_session' => 'main']));

        app(PanelPresence::class)->announce($ticket, true, false);

        $this->assertSame(1, Cache::get("presence-panel-seq:{$ticket->id}"));

        $this->travel(25)->hours();

        $this->assertNull(Cache::get("presence-panel-seq:{$ticket->id}"));
    }

    public function test_waha_sem_resposta_registra_o_canal_e_o_erro(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        Log::spy();
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), true, false);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => ($context['canal'] ?? null) === $channel->id && is_string($context['erro'] ?? null) && $context['erro'] !== '');
    }

    public function test_falha_do_waha_registra_o_erro_e_libera_o_online_para_a_proxima(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);
        Log::spy();
        $channel = Channel::factory()->connected()->create(['waha_session' => 'main']);

        app(PanelPresence::class)->announce($this->ticketOn($channel), true, false);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => is_string($context['erro'] ?? null) && $context['erro'] !== '');
        $this->assertFalse(Cache::has(app(Presence::class)->onlineKey($channel->id)));
    }
}
