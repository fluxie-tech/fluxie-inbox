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

use function array_chunk;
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
        $recent = $this->attachment('outbound/2026/10/novo.pdf', 89);

        $this->artisan('app:purge-media')->assertSuccessful();

        Storage::disk('media')->assertMissing('outbound/2026/07/velho.pdf');
        Storage::disk('media')->assertExists('outbound/2026/10/novo.pdf');
        $this->assertNull($old->fresh()?->media_path);
        $this->assertNotNull($old->fresh()?->media_purged_at);
        $this->assertNotNull($recent->fresh()?->media_path);
        $this->assertNull($recent->fresh()?->media_purged_at);
        $this->assertSame(1, TicketEvent::query()->where('type', 'media_purged')->count());
        $this->assertSame($old->id, TicketEvent::query()->where('type', 'media_purged')->sole()->payload['message_id'] ?? null);
    }

    public function test_apaga_do_disco_de_midia_a_recebida_e_a_enviada(): void
    {
        $sent = $this->attachment('outbound/2026/07/enviado.pdf', 91);
        $received = $this->attachment('inbound/1/2026/07/recebido.pdf', 91);
        $received->update(['direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO]);

        $this->artisan('app:purge-media')->assertSuccessful();

        Storage::disk('media')->assertMissing('outbound/2026/07/enviado.pdf');
        Storage::disk('media')->assertMissing('inbound/1/2026/07/recebido.pdf');
        $this->assertNull($received->fresh()?->media_path);
        $this->assertNotNull($received->fresh()?->media_purged_at);
        $this->assertSame(2, TicketEvent::query()->where('type', 'media_purged')->whereIn('payload->message_id', [$sent->id, $received->id])->count());
    }

    public function test_e_idempotente(): void
    {
        $this->attachment('outbound/2026/07/velho.pdf', 120);

        $this->artisan('app:purge-media')->assertSuccessful();
        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame(1, TicketEvent::query()->where('type', 'media_purged')->count());
    }

    public function test_copia_que_ja_sumiu_do_disco_tambem_expira_sem_erro(): void
    {
        $message = $this->attachment('outbound/2026/07/sumiu.pdf', 100);
        Storage::disk('media')->delete('outbound/2026/07/sumiu.pdf');

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertNotNull($message->fresh()?->media_purged_at);
    }

    public function test_texto_e_a_linha_da_mensagem_permanecem(): void
    {
        $message = $this->attachment('outbound/2026/07/velho.pdf', 100);
        $message->update(['body' => 'Legenda que fica para sempre']);

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame('Legenda que fica para sempre', $message->fresh()?->body);
        $this->assertSame('orcamento.pdf', $message->fresh()?->media_name);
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

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame($expira, $message->fresh()?->media_purged_at !== null);
        $this->assertSame($expira ? $message->id : null, TicketEvent::query()->where('type', 'media_purged')->first()?->payload['message_id'] ?? null);
        $this->assertSame($expira ? 1 : 0, TicketEvent::query()->where('type', 'media_purged')->count());
    }

    public function test_midia_com_copia_de_20_dias_segue_os_90(): void
    {
        $message = $this->attachment('inbound/1/2026/10/recente.pdf', 20);

        $this->artisan('app:purge-media')->assertSuccessful();

        Storage::disk('media')->assertExists('inbound/1/2026/10/recente.pdf');
        $this->assertNull($message->fresh()?->media_purged_at);
    }

    public function test_texto_antigo_sem_midia_nao_e_marcado(): void
    {
        $message = $this->waiting(30, 'text');

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertNull($message->fresh()?->media_purged_at);
    }

    public function test_midia_sem_copia_ja_expirada_nao_gera_evento_de_novo(): void
    {
        $this->waiting(15);

        $this->artisan('app:purge-media')->assertSuccessful();
        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame(1, TicketEvent::query()->where('type', 'media_purged')->count());
    }

    public function test_expira_mais_de_mil_anexos_sem_copia_numa_rodada(): void
    {
        $old = now()->subDays(15);
        $rows = [];
        for ($i = 0; $i < 1001; $i++) {
            $rows[] = [
                'ticket_id' => $this->ticket->id,
                'channel_id' => $this->ticket->channel_id,
                'contact_id' => $this->ticket->contact_id,
                'wa_message_id' => "BULK{$i}",
                'direction' => MessageDirection::IN->value,
                'origin' => MessageOrigin::CONTATO->value,
                'type' => 'media',
                'body' => '',
                'media_ref' => 'abc.jpg',
                'sent_at' => $old,
                'created_at' => $old,
                'updated_at' => $old,
            ];
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            Message::query()->insert($chunk);
        }

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame(0, Message::query()->where('type', 'media')->whereNull('media_purged_at')->count());
    }

    public function test_expira_mais_de_mil_anexos_com_copia_de_90_dias_numa_rodada(): void
    {
        $old = now()->subDays(100);
        $rows = [];
        for ($i = 0; $i < 1001; $i++) {
            $rows[] = [
                'ticket_id' => $this->ticket->id,
                'channel_id' => $this->ticket->channel_id,
                'contact_id' => $this->ticket->contact_id,
                'wa_message_id' => "COPY{$i}",
                'direction' => MessageDirection::IN->value,
                'origin' => MessageOrigin::CONTATO->value,
                'type' => 'media',
                'body' => '',
                'media_path' => "inbound/bulk/{$i}.jpg",
                'sent_at' => $old,
                'created_at' => $old,
                'updated_at' => $old,
            ];
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            Message::query()->insert($chunk);
        }

        $this->artisan('app:purge-media')->assertSuccessful();

        $this->assertSame(0, Message::query()->where('type', 'media')->whereNull('media_purged_at')->count());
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

    public function test_o_resumo_conta_os_anexos_dos_dois_prazos(): void
    {
        $this->attachment('outbound/2026/07/a.pdf', 100);
        $this->attachment('outbound/2026/07/b.pdf', 100);
        $this->waiting(20);
        $this->waiting(20);
        $this->waiting(20);

        $this->artisan('app:purge-media')
            ->expectsOutput('Anexos expirados: 2')
            ->expectsOutput('Anexos sem cópia expirados: 3')
            ->assertSuccessful();
    }

    public function test_sem_nada_a_expirar_o_resumo_diz_zero(): void
    {
        $this->artisan('app:purge-media')
            ->expectsOutput('Anexos expirados: 0')
            ->expectsOutput('Anexos sem cópia expirados: 0')
            ->assertSuccessful();
    }
}
