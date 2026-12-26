<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Jobs\GoOfflineJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function str_ends_with;

class InboxTypingTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    private Ticket $ticket;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer(); // o aviso ao WAHA roda depois da resposta

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Http::fake(['*' => Http::response([], 201)]);
        // Os jobs de apoio (visto, presença offline) não são o objeto deste teste e, com a fila `sync` do phpunit.xml, rodariam na hora e
        // chegariam ao WAHA falso; no CI (fila Redis) eles só ficam na fila. Faz o teste valer igual nos dois.
        Queue::fake();

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->author = User::factory()->create();
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create(['wa_id' => self::PEER]))
            ->for($this->channel)
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->author->id]);
    }

    private function screen(): Testable
    {
        return Livewire::actingAs($this->author)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    public function test_digitar_manda_online_e_typing_ao_cliente(): void
    {
        $this->screen()->call('typing', true, $this->ticket->id);

        Http::assertSentInOrder([
            fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'online' && ! isset($r['chatId']),
            fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'typing' && $r['chatId'] === self::PEER,
        ]);
    }

    public function test_varios_avisos_seguidos_pedem_online_uma_vez_so(): void
    {
        $screen = $this->screen();

        $screen->call('typing', true, $this->ticket->id)->call('typing', true, $this->ticket->id)->call('typing', true, $this->ticket->id);

        $this->assertCount(1, Http::recorded(fn (Request $r) => ($r['presence'] ?? null) === 'online'));
        $this->assertCount(3, Http::recorded(fn (Request $r) => ($r['presence'] ?? null) === 'typing'));
    }

    public function test_parar_de_digitar_manda_paused_e_agenda_offline(): void
    {
        $this->screen()->call('typing', false, $this->ticket->id);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && $r['presence'] === 'paused' && $r['chatId'] === self::PEER);
        Queue::assertPushed(GoOfflineJob::class);
    }

    public function test_quem_so_ve_o_ticket_leva_403_ao_digitar_e_quem_so_pode_assumir_volta_em_silencio(): void
    {
        $viewer = User::factory()->create();
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::PENDENTE]);

        Livewire::actingAs($viewer)->test(Inbox::class)->call('typing', true, $this->ticket->id)->assertForbidden();
        Livewire::actingAs($viewer)->test(Inbox::class)->call('typing', false, $this->ticket->id)->assertOk();

        $sector = Sector::factory()->create();
        $viewer->sectors()->attach($sector);
        $this->ticket->update(['status' => TicketStatus::AGUARDANDO, 'sector_id' => $sector->id]);

        Livewire::actingAs($viewer)->test(Inbox::class)->call('typing', true, $this->ticket->id)->assertOk();
        Http::assertNothingSent();
    }
}
