<?php

namespace Tests\Feature\Inbox;

use App\Enums\NoteOrigin;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TicketNoteTrash;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\MountsTranscriptPage;
use Tests\TestCase;

use function json_encode;
use function preg_match;
use function str_contains;
use function str_repeat;

class SaveNoteTest extends TestCase
{
    use MountsTranscriptPage;
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function ticket(User $owner, TicketStatus $status = TicketStatus::EM_ATENDIMENTO): Ticket
    {
        return Ticket::factory()->create(['channel_id' => ($this->channel ??= Channel::factory()->create())->id, 'status' => $status, 'assigned_user_id' => $owner->id]);
    }

    public function test_salvar_nota_grava_limpa_o_campo_e_nao_envia_nada(): void
    {
        Queue::fake();
        Http::fake();
        $me = User::factory()->create();
        $ticket = $this->ticket($me);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->set('draft', "  combinado X \n")
            ->call('saveNote')
            ->assertSet('draft', '')
            ->assertDispatched('transcript-refresh')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('ticket_notes', ['ticket_id' => $ticket->id, 'user_id' => $me->id, 'body' => 'combinado X']);
        $this->assertSame(0, Message::query()->count());
        $this->assertNull($ticket->fresh()->last_outbound_at);
        Queue::assertNotPushed(SendTicketMessageJob::class);
        Http::assertNothingSent();
    }

    public function test_nota_acima_do_teto_de_envios_e_recusada_com_aviso(): void
    {
        config(['security.send_message_per_minute' => 1]);
        $me = User::factory()->create();
        $ticket = $this->ticket($me);
        $screen = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id);

        $screen->set('draft', 'primeira')->call('saveNote')->assertHasNoErrors();
        $screen->set('draft', 'segunda')->call('saveNote')
            ->assertHasErrors(['draft' => 'Você está enviando mensagens rápido demais. Aguarde alguns segundos.'])
            ->assertSet('draft', 'segunda');

        $this->assertSame(['primeira'], TicketNote::query()->where('ticket_id', $ticket->id)->pluck('body')->all());
    }

    public function test_nota_vazia_ou_longa_demais_e_recusada_com_o_motivo_e_o_limite_vale_no_valor_exato(): void
    {
        $me = User::factory()->create();
        $ticket = $this->ticket($me);
        $screen = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id);

        $screen->set('draft', '')->call('saveNote')->assertHasErrors(['draft' => 'Escreva a nota.']);
        $screen->set('draft', " \n ")->call('saveNote')->assertHasErrors(['draft' => 'Escreva a nota.']);
        $screen->set('draft', str_repeat('a', 4097))->call('saveNote')->assertHasErrors(['draft' => 'A nota passa de 4096 caracteres.']);

        $this->assertSame(0, TicketNote::query()->count());

        $screen->set('draft', str_repeat('a', 4096))->call('saveNote')->assertHasNoErrors();
        $this->assertSame(1, TicketNote::query()->count());
    }

    public function test_o_erro_de_uma_tentativa_some_na_seguinte(): void
    {
        config(['security.send_message_per_minute' => 1]);
        $me = User::factory()->create();
        RateLimiter::clear('send-message:'.$me->id);
        $ticket = $this->ticket($me);
        $screen = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id);

        $screen->set('draft', 'primeira')->call('saveNote');
        $screen->set('draft', 'segunda')->call('saveNote')->assertHasErrors('draft');

        RateLimiter::clear('send-message:'.$me->id);
        $screen->call('saveNote')->assertHasNoErrors();
        $this->assertSame(2, TicketNote::query()->count());
    }

    public function test_mencoes_vindas_do_navegador_so_valem_se_forem_ids_de_gente_mencionavel(): void
    {
        $me = User::factory()->create();
        $ana = User::factory()->supervisor()->create(['name' => 'Ana']);
        $ticket = $this->ticket($me);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->set('draft', 'oi @Ana')
            ->call('saveNote', ['abc', (string) $ana->id, $ana->id, '0', []])
            ->assertHasNoErrors();

        $this->assertSame([$ana->id], TicketNote::query()->sole()->mentions);
    }

    public function test_falha_ao_avisar_o_mencionado_e_registrada_e_a_nota_fica(): void
    {
        Exceptions::fake();
        $this->app->instance(Dispatcher::class, new class implements Dispatcher
        {
            public function send($notifiables, $notification): void
            {
                throw new RuntimeException('sem aviso');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new RuntimeException('sem aviso');
            }
        });
        $me = User::factory()->create();
        $ana = User::factory()->supervisor()->create();
        $ticket = $this->ticket($me);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->set('draft', 'oi @Ana')->call('saveNote', [$ana->id])
            ->assertSet('draft', '')
            ->assertHasNoErrors();

        $this->assertSame([$ana->id], TicketNote::query()->sole()->mentions);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'sem aviso');
    }

    public function test_nota_em_ticket_encerrado_ou_de_outro_atendente_e_recusada(): void
    {
        $me = User::factory()->create();
        $outro = User::factory()->create();

        $encerrado = $this->ticket($me, TicketStatus::ENCERRADO);
        Livewire::actingAs($me)->test(Inbox::class)->call('select', $encerrado->id)->set('draft', 'x')->call('saveNote')->assertForbidden();

        $alheio = $this->ticket($outro);
        $alheio->update(['sector_id' => null, 'status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null]);
        $component = Livewire::actingAs($me)->test(Inbox::class)->call('select', $alheio->id)->set('draft', 'x');
        $alheio->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $outro->id]);
        $component->call('saveNote')->assertStatus(404);

        $this->assertSame(0, TicketNote::query()->count());
    }

    public function test_so_o_autor_apaga_pelo_transcript(): void
    {
        $autor = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $ticket = $this->ticket($autor);
        $note = TicketNote::factory()->for($ticket)->create(['user_id' => $autor->id]);
        $outraDoutroTicket = TicketNote::factory()->for($this->ticket($autor))->create(['user_id' => $autor->id]);

        $this->transcriptPage($admin, $ticket)->call('deleteNote', $note->id)->assertForbidden();
        $this->assertDatabaseHas('ticket_notes', ['id' => $note->id]);

        $screen = $this->transcriptPage($autor, $ticket);
        $screen->call('deleteNote', $outraDoutroTicket->id);
        $this->assertDatabaseHas('ticket_notes', ['id' => $outraDoutroTicket->id]);

        $screen->call('deleteNote', $note->id);
        $this->assertDatabaseMissing('ticket_notes', ['id' => $note->id]);
        $this->assertTrue(TicketEvent::query()->where(['ticket_id' => $ticket->id, 'type' => 'note_deleted', 'actor_user_id' => $autor->id])->exists());
    }

    /** @return array{0: User, 1: Ticket, 2: TicketNote} */
    private function noteOf(TicketStatus $status = TicketStatus::EM_ATENDIMENTO): array
    {
        $autor = User::factory()->create();
        $ticket = $this->ticket($autor, $status);
        $note = TicketNote::factory()->for($ticket)->create(['user_id' => $autor->id, 'body' => 'Ligar amanhã', 'created_at' => now()->subHour()->startOfSecond()]);

        return [$autor, $ticket, $note];
    }

    /** O casco é quem ouve o "Desfazer" do aviso (um ouvinte só); apagar é da página. */
    private function casco(User $user, Ticket $ticket): Testable
    {
        return Livewire::actingAs($user)->test(Transcript::class, ['ticketId' => $ticket->id]);
    }

    private function undoToken(Testable $screen): string
    {
        $params = json_encode(collect($screen->effects['dispatches'] ?? [])->firstWhere('name', 'toast-show')['params'] ?? [], JSON_UNESCAPED_UNICODE);
        preg_match('/"token":"([A-Za-z0-9]{32})"/', (string) $params, $match);

        return $match[1] ?? '';
    }

    public function test_apagar_a_nota_oferece_desfazer(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();

        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);

        $screen->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'Nota apagada.') && str_contains(json_encode($params), 'undo-note-delete'));
        $this->assertNotSame('', $this->undoToken($screen));
        $this->assertDatabaseMissing('ticket_notes', ['id' => $note->id]);
    }

    public function test_desfazer_recria_a_nota_identica_e_registra_o_evento(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);

        $this->casco($autor, $ticket)->call('restoreNote', $this->undoToken($screen));

        $restored = TicketNote::query()->where('ticket_id', $ticket->id)->sole();
        $this->assertSame(['Ligar amanhã', $autor->id, NoteOrigin::EQUIPE], [$restored->body, $restored->user_id, $restored->origin]);
        $this->assertTrue($note->created_at->equalTo($restored->created_at));
        $this->assertTrue(TicketEvent::query()->where(['ticket_id' => $ticket->id, 'type' => 'note_restored', 'actor_user_id' => $autor->id])->exists());
    }

    public function test_nota_apagada_com_a_conversa_ja_encerrada_volta(): void
    {
        [$autor, $ticket, $note] = $this->noteOf(TicketStatus::ENCERRADO);
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);

        $this->casco($autor, $ticket)->call('restoreNote', $this->undoToken($screen))->assertNotDispatched('toast-show');

        $this->assertSame('Ligar amanhã', TicketNote::query()->where('ticket_id', $ticket->id)->sole()->body);
    }

    public function test_conversa_encerrada_depois_de_apagar_a_nota_nao_a_recria_e_avisa(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        $token = $this->undoToken($this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id));
        $ticket->update(['status' => TicketStatus::ENCERRADO]);

        // O painel de outra conversa também ouve o "Desfazer": só o da nota avisa.
        $this->casco($autor, $this->ticket($autor))->call('restoreNote', $token)->assertNotDispatched('toast-show');
        $this->casco($autor, $ticket)->call('restoreNote', $token)
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'A nota não voltou'));

        $this->assertSame(0, TicketNote::query()->count());
    }

    public function test_o_mesmo_token_nao_recria_duas_vezes(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);
        $token = $this->undoToken($screen);

        $this->casco($autor, $ticket)->call('restoreNote', $token)->call('restoreNote', $token);

        $this->assertSame(1, TicketNote::query()->where('ticket_id', $ticket->id)->count());
        $this->assertSame(1, TicketEvent::query()->where('type', 'note_restored')->count());
    }

    public function test_token_de_outro_usuario_ou_inventado_ou_vencido_nao_faz_nada(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);
        $token = $this->undoToken($screen);
        $outro = User::factory()->admin()->create();

        Livewire::actingAs($outro)->test(Transcript::class, ['ticketId' => $ticket->id])->call('restoreNote', $token);
        $casco = $this->casco($autor, $ticket);
        $casco->call('restoreNote', str_repeat('x', 32));
        $this->assertSame(0, TicketNote::query()->count());

        Cache::forget("undo-note:{$autor->id}:{$token}");
        $casco->call('restoreNote', $token);
        $this->assertSame(0, TicketNote::query()->count());
    }

    public function test_desfazer_so_recria_no_ticket_do_proprio_componente(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        $outroTicket = $this->ticket($autor);
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);

        $token = $this->undoToken($screen);
        Livewire::actingAs($autor)->test(Transcript::class, ['ticketId' => $outroTicket->id])->call('restoreNote', $token);

        $this->assertSame(0, TicketNote::query()->count());

        // O painel de outro ticket não gasta o token: voltar ao ticket certo ainda desfaz.
        $this->casco($autor, $ticket)->call('restoreNote', $token);
        $this->assertSame(1, TicketNote::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_desfazer_com_o_ticket_apagado_na_janela_nao_quebra_nem_recria(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);
        $token = $this->undoToken($screen);

        $ticket->delete();
        $this->casco($autor, $ticket)->call('restoreNote', $token)->assertOk();

        $this->assertSame(0, TicketNote::query()->count());
    }

    #[TestWith([TicketStatus::EM_ATENDIMENTO])]
    #[TestWith([TicketStatus::ENCERRADO])]
    public function test_desfazer_de_usuario_inativado_na_janela_nao_recria(TicketStatus $status): void
    {
        [$autor, $ticket, $note] = $this->noteOf($status);
        $screen = $this->transcriptPage($autor, $ticket)->call('deleteNote', $note->id);
        $token = $this->undoToken($screen);

        $autor->forceFill(['active' => false])->save();
        $this->casco($autor, $ticket)->call('restoreNote', $token);

        $this->assertSame(0, TicketNote::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_apagar_e_desfazer_gravam_a_nota_no_evento_e_avisam_o_painel(): void
    {
        [$autor, $ticket, $note] = $this->noteOf();
        Event::fake([TicketUpdated::class]);
        $trash = new TicketNoteTrash;

        $token = $trash->delete($note, $autor);

        Event::assertDispatchedTimes(TicketUpdated::class, 1);
        $this->assertSame(['note_id' => $note->id], TicketEvent::query()->where('type', 'note_deleted')->sole()->payload);

        $this->assertTrue($trash->restore($autor, $ticket->id, $token));

        Event::assertDispatchedTimes(TicketUpdated::class, 2);
        $restored = TicketNote::query()->where('ticket_id', $ticket->id)->sole();
        $this->assertSame(['note_id' => $restored->id], TicketEvent::query()->where('type', 'note_restored')->sole()->payload);
    }
}
