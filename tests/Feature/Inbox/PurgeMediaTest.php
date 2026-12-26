<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_contains;

class PurgeMediaTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        config(['media.disk' => 'media']);
        $this->ticket = Ticket::factory()->for(Channel::factory()->connected()->create())->for(Contact::factory()->create())->create(['status' => TicketStatus::EM_ATENDIMENTO]);
    }

    private function attachment(string $path, int $ageDays): Message
    {
        Storage::disk('media')->put($path, 'conteudo');

        $message = Message::factory()->create([
            'ticket_id' => $this->ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'type' => 'media',
            'body' => '',
            'media_mime' => 'application/pdf',
            'media_name' => 'orcamento.pdf',
            'media_path' => $path,
        ]);
        Message::query()->whereKey($message->id)->update(['created_at' => now()->subDays($ageDays)]);

        return $message->fresh() ?? $message;
    }

    private function waiting(int $ageDays, string $type = 'media'): Message
    {
        $message = Message::factory()->create([
            'ticket_id' => $this->ticket->id,
            'direction' => MessageDirection::IN,
            'origin' => MessageOrigin::CONTATO,
            'type' => $type,
            'body' => '',
            'media_ref' => $type === 'media' ? 'abc.jpg' : null,
            'media_path' => null,
        ]);
        Message::query()->whereKey($message->id)->update(['created_at' => now()->subDays($ageDays)]);

        return $message->fresh() ?? $message;
    }

    public function test_apaga_so_o_que_passou_de_90_dias_e_registra_o_evento(): void
    {
        $old = $this->attachment('outbound/2026/07/velho.pdf', 91);
        $old->update(['body' => 'Legenda que fica para sempre']);
        $received = $this->attachment('inbound/1/2026/07/sumiu-do-disco.pdf', 91);
        $received->update(['direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO]);
        Storage::disk('media')->delete('inbound/1/2026/07/sumiu-do-disco.pdf');
        $recent = $this->attachment('outbound/2026/10/novo.pdf', 89);

        $this->artisan('app:purge-media')->assertSuccessful();

        Storage::disk('media')->assertMissing('outbound/2026/07/velho.pdf');
        Storage::disk('media')->assertExists('outbound/2026/10/novo.pdf');
        $this->assertNull($old->fresh()?->media_path);
        $this->assertNotNull($old->fresh()?->media_purged_at);
        $this->assertSame('Legenda que fica para sempre', $old->fresh()?->body);
        $this->assertSame('orcamento.pdf', $old->fresh()?->media_name);
        $this->assertNull($received->fresh()?->media_path);
        $this->assertNotNull($received->fresh()?->media_purged_at);
        $this->assertNotNull($recent->fresh()?->media_path);
        $this->assertNull($recent->fresh()?->media_purged_at);
        $this->assertEqualsCanonicalizing([$old->id, $received->id], TicketEvent::query()->where('type', 'media_purged')->get()->pluck('payload.message_id')->all());
    }

    public function test_e_idempotente(): void
    {
        $this->attachment('outbound/2026/07/velho.pdf', 120);
        $this->waiting(15);

        $this->artisan('app:purge-media')->assertSuccessful();
        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame(2, TicketEvent::query()->where('type', 'media_purged')->count());
    }

    /** @return array<string, array{int, bool}> */
    public static function idadesDaMidiaSemCopia(): array
    {
        return ['15 dias expira' => [15, true], '13 dias fica' => [13, false]];
    }

    #[DataProvider('idadesDaMidiaSemCopia')]
    public function test_midia_sem_copia_expira_depois_de_14_dias(int $dias, bool $expira): void
    {
        $message = $this->waiting($dias);
        $text = $this->waiting(30, 'text');

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame($expira, $message->fresh()?->media_purged_at !== null);
        $this->assertNull($text->fresh()?->media_purged_at);
        $this->assertSame($expira ? $message->id : null, TicketEvent::query()->where('type', 'media_purged')->first()?->payload['message_id'] ?? null);
        $this->assertSame($expira ? 1 : 0, TicketEvent::query()->where('type', 'media_purged')->count());
    }

    public function test_a_tela_avisa_que_o_arquivo_expirou(): void
    {
        $this->attachment('outbound/2026/07/velho.pdf', 100);
        $this->artisan('app:purge-media')->assertSuccessful();
        $viewer = User::factory()->admin()->create();

        Livewire::actingAs($viewer)->test(Inbox::class)
            ->call('select', $this->ticket->id)
            ->assertSee('Arquivo expirado');
    }

    public function test_esta_agendado_para_rodar_todo_dia(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

        $this->assertTrue($commands->contains(fn (string $command): bool => str_contains($command, 'app:purge-media')));
    }
}
