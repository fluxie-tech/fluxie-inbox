<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Events\AgentTyping;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\AgentRateLimits;
use App\Services\Inbox\PanelPresence;
use App\Services\Inbox\Presence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function array_unique;
use function array_values;
use function str_ends_with;

class AgentTypingTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        Http::fake(['*' => Http::response([], 201)]);
        Event::fake([AgentTyping::class]);
        $this->withoutDefer(); // o aviso ao WAHA roda depois da resposta

        $this->agent = User::factory()->create();
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => '5516997524950@c.us']))
            ->for(Channel::factory()->connected()->create(['waha_session' => 'main']))
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->agent->id]);
    }

    private function screen(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->agent)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    private function assertAnnounced(bool $on, bool $recording): void
    {
        Event::assertDispatched(AgentTyping::class, fn (AgentTyping $e) => $e->ticketId === $this->ticket->id
            && $e->userId === $this->agent->id && $e->on === $on && $e->recording === $recording);
    }

    public function test_digitar_avisa_os_colegas_da_conversa(): void
    {
        $this->screen()->call('typing', true, $this->ticket->id);

        $this->assertAnnounced(true, false);
    }

    public function test_parar_tambem_avisa(): void
    {
        $this->screen()->call('typing', false, $this->ticket->id);

        $this->assertAnnounced(false, false);
    }

    public function test_gravar_audio_avisa_como_gravando(): void
    {
        $this->screen()->call('recording', true, $this->ticket->id);

        $this->assertAnnounced(true, true);
    }

    public function test_quem_nao_pode_responder_nao_gera(): void
    {
        $screen = $this->screen();
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        $screen->call('typing', true, $this->ticket->id)->assertForbidden();

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_parar_sem_poder_responder_nao_gera_evento_nem_403(): void
    {
        $screen = $this->screen();
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        $screen->call('typing', false, $this->ticket->id)->assertOk();

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_falha_no_aviso_ao_whatsapp_nao_segura_o_digitando_do_painel(): void
    {
        $this->mock(PanelPresence::class)->shouldReceive('announce')->andThrow(new RuntimeException('waha fora'));

        try {
            $this->screen()->call('typing', true, $this->ticket->id);
        } catch (RuntimeException) {
            // o aviso ao cliente falhou; o que importa é o evento já ter saído
        }

        $this->assertAnnounced(true, false);
    }

    public function test_aviso_que_o_waha_recusa_nao_deixa_o_online_marcado_e_o_proximo_tenta_de_novo(): void
    {
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);
        $online = app(Presence::class)->onlineKey($this->ticket->channel_id);

        $this->screen()->call('typing', true, $this->ticket->id)->assertHasNoErrors();

        $this->assertFalse(Cache::has($online));

        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response([], 201)]);
        $this->screen()->call('typing', true, $this->ticket->id);

        $this->assertTrue(Cache::has($online));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/presence') && $request['presence'] === 'online');
    }

    /** O Livewire enfileira as ações do componente: com o WAHA dentro da resposta, a troca de conversa esperava ele voltar. */
    public function test_aviso_ao_whatsapp_sai_depois_da_resposta(): void
    {
        $this->withDefer();

        $this->screen()->call('typing', true, $this->ticket->id);

        Http::assertNothingSent();

        app(DeferredCallbackCollection::class)->invoke();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/presence'));
    }

    /** O aviso roda depois da resposta, mas ainda prende um worker do PHP-FPM: um WAHA lento não pode segurá-lo por 15 s. */
    #[DataProvider('avisosAoCliente')]
    public function test_aviso_ao_whatsapp_nao_espera_o_waha_mais_de_3_segundos(string $acao): void
    {
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'] ?? null;

            return null;
        });

        $this->screen()->call($acao, true, $this->ticket->id);

        $this->assertNotEmpty($timeouts);
        $this->assertSame([3], array_values(array_unique($timeouts)));
    }

    /** @return array<string, array{string}> */
    public static function avisosAoCliente(): array
    {
        return ['digitando' => ['typing'], 'gravando' => ['recording']];
    }

    public function test_acima_do_limite_nao_gera(): void
    {
        while (app(AgentRateLimits::class)->allowPresence($this->agent)) {
        }

        $this->screen()->call('typing', true, $this->ticket->id);

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_parou_de_digitar_acima_do_limite_nao_gera(): void
    {
        while (app(AgentRateLimits::class)->allowPresenceOff($this->agent)) {
        }

        $this->screen()->call('typing', false, $this->ticket->id);

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_limite_do_parou_nao_depende_do_digitando(): void
    {
        while (app(AgentRateLimits::class)->allowPresenceOff($this->agent)) {
        }

        $this->screen()->call('typing', true, $this->ticket->id);

        $this->assertAnnounced(true, false);
    }

    public function test_payload_so_tem_ids_e_booleanos(): void
    {
        $event = new AgentTyping(7, 3, true, false);

        $this->assertSame(['ticket_id' => 7, 'user_id' => 3, 'on' => true, 'recording' => false], $event->broadcastWith());
        $this->assertSame('presence-ticket.7', $event->broadcastOn()[0]->name);
    }
}
