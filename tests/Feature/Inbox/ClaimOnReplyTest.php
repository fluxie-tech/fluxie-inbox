<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\ClaimTicket;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\AgentTyping;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Unit\OggOpusTest;

class ClaimOnReplyTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Sector $sector;

    private Channel $channel;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');

        $this->channel = Channel::factory()->connected()->create();
        $this->sector = Sector::factory()->create();
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->me->sectors()->attach($this->sector);
        $this->ticket = $this->waiting(['sector_id' => $this->sector->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function waiting(array $attributes = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'assigned_user_id' => null,
            ...$attributes,
        ]);
    }

    private function inbox(?User $user = null, ?Ticket $ticket = null): Testable
    {
        return Livewire::actingAs($user ?? $this->me)->test(Inbox::class)->call('select', ($ticket ?? $this->ticket)->id);
    }

    private function mine(): int
    {
        return Message::query()->where('direction', MessageDirection::OUT->value)->where('author_user_id', $this->me->id)->count();
    }

    private function maria(Ticket $ticket): User
    {
        $maria = User::factory()->create(['name' => 'Maria Souza', 'role' => UserRole::ATENDENTE]);
        // assert() some com zend.assertions=-1 (CI): a corrida precisa acontecer de fato.
        $this->assertTrue((new ClaimTicket)($ticket, $maria));

        return $maria;
    }

    public function test_responder_conversa_sem_dono_assume_e_envia(): void
    {
        $this->inbox()->set('draft', 'oi')->call('send')
            ->assertSet('draft', '');

        $this->ticket->refresh();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $this->ticket->status);
        $this->assertSame($this->me->id, $this->ticket->assigned_user_id);
        $this->assertSame(1, $this->mine());
    }

    public function test_anexos_todos_recusados_nao_assumem(): void
    {
        $component = $this->inbox()
            ->set('upload', UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"))
            ->call('commitUpload', $this->ticket->id)
            ->assertCount('attachments', 1);
        // O temporário some do disco antes do envio: nenhum arquivo sobra para enviar.
        $component->get('attachments')[0]->delete();

        $component->call('send');

        $this->assertNull($this->ticket->refresh()->assigned_user_id);
        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
        $this->assertTrue($component->errors()->isNotEmpty());
    }

    public function test_voz_em_conversa_sem_dono_assume_e_envia(): void
    {
        $voice = UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64));

        $this->inbox()->set('voice', $voice)->call('sendVoice', $this->ticket->id)->assertReturned(true);

        $this->assertSame($this->me->id, $this->ticket->refresh()->assigned_user_id);
        $this->assertSame(1, $this->mine());
    }

    public function test_outro_assumiu_antes_o_envio_nao_sai_e_o_texto_fica(): void
    {
        $component = $this->inbox()->set('draft', 'oi');
        $this->maria($this->ticket);

        $component->call('send')
            ->assertSet('notice', 'Maria assumiu esta conversa antes de você.')
            ->assertSet('draft', 'oi');

        $this->assertSame(0, $this->mine());
        $this->assertNotSame($this->me->id, $this->ticket->refresh()->assigned_user_id);
    }

    /** @return array<string, array{UserRole}> */
    public static function managers(): array
    {
        return ['supervisor' => [UserRole::SUPERVISOR], 'admin' => [UserRole::ADMIN]];
    }

    #[DataProvider('managers')]
    public function test_supervisor_e_admin_so_escrevem_em_ticket_alheio_depois_de_assumir(UserRole $role): void
    {
        $boss = User::factory()->create(['role' => $role]);
        $paula = User::factory()->create(['name' => 'Paula Lima', 'role' => UserRole::ATENDENTE]);
        $this->assertTrue((new ClaimTicket)($this->ticket, $paula));

        $component = $this->inbox($boss)->set('draft', 'oi')->call('send')
            ->assertSet('notice', 'Conversa de Paula. Assuma antes de responder.')
            ->assertSet('draft', 'oi');

        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
        $this->assertSame($paula->id, $this->ticket->refresh()->assigned_user_id);

        // A nota privada continua liberada a quem lê.
        $component->call('saveNote');
        $this->assertSame(1, TicketNote::query()->where('ticket_id', $this->ticket->id)->count());

        $component->call('takeover', $paula->id)->set('draft', 'agora sou eu')->call('send');

        $this->assertSame($boss->id, $this->ticket->refresh()->assigned_user_id);
        $this->assertSame(1, Message::query()->where('direction', MessageDirection::OUT->value)->where('author_user_id', $boss->id)->count());
        $this->assertSame(['from_user' => $paula->id, 'to_user' => $boss->id], $this->ticket->events()->where('type', 'taken_over')->sole()->payload);
    }

    public function test_perdedor_em_ticket_sem_setor_recebe_o_aviso_generico_de_conversa_indisponivel(): void
    {
        $ticket = $this->waiting(['sector_id' => null]);
        $component = $this->inbox(ticket: $ticket)->set('draft', 'oi');
        $this->maria($ticket);

        $component->call('send')->assertSet('notice', 'Esta conversa não está mais disponível para você.')->assertSet('draft', 'oi');

        $this->assertSame(0, $this->mine());
    }

    public function test_voz_perdida_na_corrida_avisa_e_mantem_a_gravacao(): void
    {
        $voice = UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64));
        $component = $this->inbox()->set('voice', $voice);
        $this->maria($this->ticket);

        $component->call('sendVoice', $this->ticket->id)
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertSet('notice', 'Maria assumiu esta conversa antes de você.')
            ->assertNotSet('voice', null);

        $this->assertSame(0, $this->mine());
    }

    public function test_pendente_continua_sem_responder(): void
    {
        $ticket = $this->waiting(['status' => TicketStatus::PENDENTE, 'sector_id' => $this->sector->id]);

        $this->inbox(ticket: $ticket)->set('draft', 'oi')->call('send')->assertForbidden();

        $this->assertSame(0, $this->mine());
        $this->assertNull($ticket->refresh()->assigned_user_id);
    }

    public function test_quem_nao_pode_assumir_nao_responde(): void
    {
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach(Sector::factory()->create());

        $ticket = $this->waiting(['sector_id' => null]);
        $component = Livewire::actingAs($other)->test(Inbox::class)->call('select', $ticket->id)->set('draft', 'oi');
        $ticket->update(['sector_id' => $this->sector->id]);

        $component->call('send')->assertSet('notice', 'Esta conversa não está mais disponível para você.')->assertSet('draft', 'oi');

        $this->assertNull($ticket->refresh()->assigned_user_id);
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_canal_desativado_nao_assume(): void
    {
        $this->ticket->channel->update(['active' => false]);

        $this->inbox()->set('draft', 'oi')->call('send')->assertForbidden();

        $this->assertNull($this->ticket->refresh()->assigned_user_id);
    }

    public function test_pergunta_de_resposta_concorrente_vem_antes_de_assumir(): void
    {
        $anchor = Message::factory()->create(['ticket_id' => $this->ticket->id])->id;
        Message::factory()->create([
            'ticket_id' => $this->ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::FORA_DO_PAINEL,
        ]);

        $this->inbox()->set('draft', 'oi')->call('send', $anchor)
            ->assertSet('confirmSendQuestion', 'Chegou uma resposta pelo celular enquanto você escrevia. Enviar mesmo assim?');

        $this->assertNull($this->ticket->refresh()->assigned_user_id);
        $this->assertSame(0, $this->mine());
    }

    public function test_atalho_e_erro_de_validacao_nao_assumem(): void
    {
        $this->inbox()->set('draft', '')->call('send')->assertHasErrors('draft');
        $this->assertNull($this->ticket->refresh()->assigned_user_id);

        $this->inbox()->set('draft', str_repeat('a', 5000))->call('send')->assertHasErrors('draft');
        $this->assertNull($this->ticket->refresh()->assigned_user_id);
    }

    public function test_digitando_em_conversa_so_assumivel_volta_em_silencio(): void
    {
        Event::fake([AgentTyping::class]);

        $this->inbox()->call('typing', true, $this->ticket->id)->assertOk();
        $this->inbox()->call('recording', true, $this->ticket->id)->assertOk();

        Event::assertNotDispatched(AgentTyping::class);
    }

    public function test_campo_ajudantes_aceitam_quem_pode_assumir(): void
    {
        $this->inbox()->call('quickReplyList')->assertOk();
    }

    public function test_citar_mensagem_vale_para_quem_pode_assumir_e_o_envio_cita(): void
    {
        $message = Message::factory()->create(['ticket_id' => $this->ticket->id, 'wa_message_id' => 'IN1']);

        $this->inbox()->call('reply', $message->id)->assertSet('replyToId', $message->id)->set('draft', 'oi')->call('send');

        $this->assertSame($message->wa_message_id, Message::query()->where('author_user_id', $this->me->id)->firstOrFail()->quoted_wa_message_id);
    }

    public function test_texto_acima_do_limite_com_assinatura_nao_assume(): void
    {
        $this->me->update(['sign_messages' => true]);

        $this->inbox()->set('draft', str_repeat('a', 4090))->call('send')->assertHasErrors('draft');

        $this->assertNull($this->ticket->refresh()->assigned_user_id);
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_envio_barrado_pelo_limite_de_chamadas_nao_assume_e_nao_conta_em_dobro(): void
    {
        config(['security.send_message_per_minute' => 2]);
        RateLimiter::hit('send-message:'.$this->me->id, 60);
        RateLimiter::hit('send-message:'.$this->me->id, 60);

        $this->inbox()->set('draft', 'oi')->call('send')->assertHasErrors('draft')->assertSet('draft', 'oi');
        $this->assertNull($this->ticket->refresh()->assigned_user_id);

        RateLimiter::clear('send-message:'.$this->me->id);
        $this->inbox()->set('draft', 'oi')->call('send');
        $this->assertSame(1, (int) RateLimiter::attempts('send-message:'.$this->me->id)); // Redis devolve string
        $this->assertSame($this->me->id, $this->ticket->refresh()->assigned_user_id);
    }

    public function test_voz_invalida_nao_assume(): void
    {
        $this->inbox()->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', 'isto nao e ogg'))->call('sendVoice', $this->ticket->id)
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertHasErrors('voice');

        $this->assertNull($this->ticket->refresh()->assigned_user_id);
    }

    public function test_voz_barrada_pelo_limite_de_chamadas_nao_assume(): void
    {
        config(['security.send_message_per_minute' => 1]);
        RateLimiter::hit('send-message:'.$this->me->id, 60);
        $voice = UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat(' ', 64));

        $this->inbox()->set('voice', $voice)->call('sendVoice', $this->ticket->id)->assertReturned(fn ($retorno) => $retorno === false)->assertHasErrors('voice');

        $this->assertNull($this->ticket->refresh()->assigned_user_id);
        $this->assertSame(0, $this->mine());
    }

    /** @return array<string, array{string, int}> */
    public static function foreignSectorActions(): array
    {
        return [
            'commitUpload' => ['commitUpload', 404],
            'sendVoice' => ['sendVoice', 200],
            'typing' => ['typing', 404],
            'recording' => ['recording', 404],
        ];
    }

    #[DataProvider('foreignSectorActions')]
    public function test_setor_alheio_em_aguardando_nao_usa_o_campo(string $action, int $status): void
    {
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $other->sectors()->attach(Sector::factory()->create());
        $ticket = $this->waiting(['sector_id' => null]);
        $component = Livewire::actingAs($other)->test(Inbox::class)->call('select', $ticket->id);
        $component->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat(' ', 64)));
        $ticket->update(['sector_id' => $this->sector->id]);

        match ($action) {
            'commitUpload', 'sendVoice' => $component->call($action, $ticket->id),
            default => $component->call($action, true, $ticket->id),
        };

        $component->assertStatus($status);
        // `sendVoice` passa pelo filtro de visibilidade: em vez de 403, o aviso na tela e nada enviado.
        if ($action === 'sendVoice') {
            // A gravação não pode mais ser enviada a este ticket: o temporário é descartado.
            $component->assertSet('notice', 'Esta conversa não está mais disponível para você.')->assertSet('voice', null);
        }
        $this->assertNull($ticket->refresh()->assigned_user_id);
    }

    public function test_campo_troca_de_elemento_quando_quem_assumiu_passa_a_poder_responder(): void
    {
        $id = $this->ticket->id;
        $screen = $this->inbox()->assertSeeHtml('data-claim-composer');

        $this->ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);

        $screen->call('$refresh')->assertDontSeeHtml('data-claim-composer');
    }
}
