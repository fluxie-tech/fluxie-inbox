<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** O menu da bolha: a barra com os seis emojis e o clique que reage. */
class InboxReactTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    private Message $original;

    private int $wahaStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Http::fake(fn () => Http::response([], $this->wahaStatus));
        // Os jobs de apoio (visto, presença offline) não são o objeto deste teste e, com a fila `sync` do phpunit.xml, rodariam na hora e
        // chegariam ao WAHA falso; no CI (fila Redis) eles só ficam na fila. Faz o teste valer igual nos dois.
        Queue::fake();

        $this->me = User::factory()->create();
        RateLimiter::clear('message-action:'.$this->me->id);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create(['waha_session' => 'main'])->id,
            'contact_id' => Contact::factory()->create(['wa_id' => '5516997524950@c.us'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
        $this->original = Message::factory()->for($this->ticket)->create(['wa_message_id' => 'ORIG1']);
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    private function reactions(): int
    {
        return TicketEvent::query()->where('type', 'message_reacted')->count();
    }

    public function test_barra_mostra_os_seis_emojis_e_clicar_reage(): void
    {
        $component = $this->inbox();

        $component->call('react', $this->original->id, '👍');

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['reaction'] === '👍');
        $this->assertSame(1, $this->reactions());
    }

    public function test_acima_do_teto_a_acao_e_recusada_com_aviso(): void
    {
        config(['security.message_action_per_minute' => 2]);
        $component = $this->inbox();

        foreach (['👍', '😂', '🙏'] as $emoji) {
            $component->call('react', $this->original->id, $emoji);
        }

        $component->assertSee('rápido demais');
        $this->assertSame(2, $this->reactions());
    }

    public function test_o_teto_vale_por_usuario_e_so_zera_depois_de_60_segundos(): void
    {
        config(['security.message_action_per_minute' => 1, 'cache.default' => 'array']);
        // O teto vive no cache: no CI ele é o Redis, que não anda com o relógio simulado.
        $this->app->forgetInstance(CacheRateLimiter::class);
        RateLimiter::clearResolvedInstance(CacheRateLimiter::class);
        $this->freezeTime();
        $colleague = User::factory()->create();
        $theirs = Ticket::factory()->create([
            'channel_id' => $this->ticket->channel_id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $colleague->id,
        ]);
        $theirMessage = Message::factory()->for($theirs)->create(['wa_message_id' => 'THEIRS1']);
        $component = $this->inbox();

        $component->call('react', $this->original->id, '👍');
        $this->assertSame(1, RateLimiter::attempts('message-action:'.$this->me->id));
        $component->call('react', $this->original->id, '😂')->assertSet('notice', 'Você está agindo rápido demais. Aguarde alguns segundos.');
        $this->assertSame(1, $this->reactions());

        // Outra pessoa não paga pelo teto desta.
        Livewire::actingAs($colleague)->test(Inbox::class)->call('select', $theirs->id)->call('react', $theirMessage->id, '🙏');
        $this->assertSame(2, $this->reactions());
        $this->assertSame(1, RateLimiter::attempts('message-action:'.$colleague->id));
        $this->actingAs($this->me);

        $this->travel(59)->seconds();
        $component->call('react', $this->original->id, '😂')->assertSet('notice', 'Você está agindo rápido demais. Aguarde alguns segundos.');
        $this->assertSame(2, $this->reactions());

        $this->travel(1)->seconds();
        $component->call('react', $this->original->id, '😂')->assertSet('notice', null);
        $this->assertSame(3, $this->reactions());
    }

    public function test_falha_do_waha_mostra_o_motivo_e_nao_grava_evento(): void
    {
        $this->wahaStatus = 400;

        $this->inbox()->call('react', $this->original->id, '👍')->assertSee('recusou');

        $this->assertSame(0, $this->reactions());
    }

    public function test_mensagem_de_outro_ticket_e_ignorada_e_emoji_invalido_e_recusado(): void
    {
        $other = Ticket::factory()->create([
            'channel_id' => $this->ticket->channel_id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
        $foreign = Message::factory()->for($other)->create(['wa_message_id' => 'OTHER1']);

        $this->inbox()->call('react', $foreign->id, '👍')->call('react', $this->original->id, '🔥')->assertSee('não permitido');

        Http::assertNothingSent();
    }

    public function test_sem_poder_responder_ninguem_reage(): void
    {
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        $this->inbox()->call('react', $this->original->id, '👍')->assertForbidden();
    }
}
