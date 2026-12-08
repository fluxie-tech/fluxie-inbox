<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\SendComposedMessage;
use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\SendOnce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class SendOnceTest extends TestCase
{
    use RefreshDatabase;

    private const ALREADY_SENT = 'Essa mensagem já tinha saído.';

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";

    private User $me;

    private Ticket $ticket;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');

        $this->channel = Channel::factory()->connected()->create();
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create()->id,
            ...$attributes,
        ]);
    }

    private function inbox(?User $user = null, ?Ticket $ticket = null): Testable
    {
        return Livewire::actingAs($user ?? $this->me)->test(Inbox::class)->call('select', ($ticket ?? $this->ticket)->id);
    }

    private function sent(): int
    {
        return Message::query()->where('direction', MessageDirection::OUT->value)->count();
    }

    public function test_mesmo_codigo_duas_vezes_envia_uma_so(): void
    {
        $component = $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1')
            ->set('draft', 'oi')->call('send', null, false, 'k-1');

        $component->assertSet('draft', '')->assertSet('notice', self::ALREADY_SENT)->assertDispatched('transcript-refresh');
        $this->assertSame(1, $this->sent());
    }

    public function test_codigos_diferentes_enviam_duas(): void
    {
        $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1')
            ->set('draft', 'oi')->call('send', null, false, 'k-2')
            ->assertSet('notice', null);

        $this->assertSame(2, $this->sent());
    }

    public function test_sem_codigo_envia_como_hoje(): void
    {
        $this->inbox()->set('draft', 'oi')->call('send')->set('draft', 'oi')->call('send');

        $this->assertSame(2, $this->sent());
    }

    public function test_codigo_invalido_vale_como_sem_codigo(): void
    {
        foreach ([str_repeat('a', 65), 'a:b', 'k-1
'] as $key) {
            $this->inbox()->set('draft', 'oi')->call('send', null, false, $key)->set('draft', 'oi')->call('send', null, false, $key);
        }

        $this->assertSame(6, $this->sent());
    }

    public function test_envio_recusado_libera_o_codigo(): void
    {
        config(['security.send_message_per_minute' => 1]);
        RateLimiter::hit('send-message:'.$this->me->id, 60);

        $component = $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1')->assertHasErrors('draft');
        $this->assertSame(0, $this->sent());

        RateLimiter::clear('send-message:'.$this->me->id);
        $component->call('send', null, false, 'k-1')->assertSet('draft', '')->assertSet('notice', null);

        $this->assertSame(1, $this->sent());
    }

    public function test_repeticao_de_quem_assumiu_ao_responder_nao_assume_de_novo_nem_envia(): void
    {
        $sector = Sector::factory()->create();
        $this->me->sectors()->attach($sector);
        $ticket = $this->ticket(['status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null, 'sector_id' => $sector->id]);

        $component = $this->inbox(ticket: $ticket)->set('draft', 'oi')->call('send', null, false, 'k-1')
            ->set('draft', 'oi')->call('send', null, false, 'k-1');

        $component->assertSet('confirmSendQuestion', null)->assertSet('notice', self::ALREADY_SENT);
        $this->assertSame(1, $this->sent());
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $ticket->id)->where('type', 'claimed')->count());
    }

    public function test_repeticao_com_anexo_zera_a_bandeja(): void
    {
        $attach = fn (Testable $c) => $c->set('upload', UploadedFile::fake()->createWithContent('a.jpg', self::JPEG))->call('commitUpload', $this->ticket->id);

        $component = $this->inbox()->set('draft', 'oi');
        $attach($component)->call('send', null, false, 'k-1');
        $this->assertSame(1, $this->sent());

        $component->set('draft', 'oi');
        $attach($component)->assertCount('attachments', 1)->call('send', null, false, 'k-1');

        $component->assertCount('attachments', 0);
        $this->assertSame(1, $this->sent());
    }

    public function test_repeticao_com_anexo_ja_apagado_nao_envia_e_zera_a_bandeja(): void
    {
        $attach = fn (Testable $c) => $c->set('upload', UploadedFile::fake()->createWithContent('a.jpg', self::JPEG))->call('commitUpload', $this->ticket->id);

        $component = $this->inbox()->set('draft', 'oi');
        $attach($component)->call('send', null, false, 'k-1');
        $this->assertSame(1, $this->sent());

        // O navegador repete com a bandeja de antes: o primeiro envio já apagou o temporário.
        $component->set('draft', 'oi');
        $attach($component)->assertCount('attachments', 1);
        $component->get('attachments')[0]->delete();
        $component->call('send', null, false, 'k-1');

        $component->assertCount('attachments', 0)->assertSet('notice', self::ALREADY_SENT);
        $this->assertSame(1, $this->sent());
    }

    public function test_envio_que_nao_terminou_nao_limpa_o_campo(): void
    {
        app(SendOnce::class)->first($this->me, 'k-1');

        $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1')
            ->assertSet('draft', 'oi')
            ->assertSet('notice', 'O envio anterior ainda não terminou. Tente de novo em instantes.');

        $this->assertSame(0, $this->sent());
    }

    public function test_envio_confirmado_repetido_diz_que_ja_saiu(): void
    {
        $once = app(SendOnce::class);
        $once->first($this->me, 'k-1');
        $once->confirm($this->me, 'k-1');

        $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1')
            ->assertSet('draft', '')
            ->assertSet('notice', self::ALREADY_SENT);

        $this->assertSame(0, $this->sent());
    }

    public function test_pendente_vence_em_60_segundos(): void
    {
        app(SendOnce::class)->first($this->me, 'k-1');
        // Simula a expiração do 'pending' (nunca travel(): no Redis o TTL é do servidor).
        app(SendOnce::class)->release($this->me, 'k-1');

        $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1');

        $this->assertSame(1, $this->sent());
    }

    public function test_mesmo_codigo_de_usuarios_diferentes_nao_se_bloqueia(): void
    {
        $other = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $other->id]);

        $this->inbox()->set('draft', 'oi')->call('send', null, false, 'k-1');
        $this->inbox($other, $ticket)->set('draft', 'oi')->call('send', null, false, 'k-1')->assertSet('notice', null);

        $this->assertSame(2, $this->sent());
    }

    public function test_excecao_no_envio_libera_o_codigo(): void
    {
        $this->app->bind(SendComposedMessage::class, fn () => throw new RuntimeException('falhou'));
        $component = $this->inbox()->set('draft', 'oi');

        try {
            $component->call('send', null, false, 'k-1');
            $this->fail('A exceção devia subir.');
        } catch (RuntimeException $e) {
            $this->assertSame('falhou', $e->getMessage());
        }

        $this->app->bind(SendComposedMessage::class);
        $component->call('send', null, false, 'k-1')->assertSet('draft', '')->assertSet('notice', null);

        $this->assertSame(1, $this->sent());
    }

    public function test_enviar_em_aba_velha_sem_conversa_aberta_avisa_em_vez_de_404(): void
    {
        // Aba antiga depois do "Encerrar": o ticket saiu da tela, mas o campo ainda manda o texto.
        Livewire::actingAs($this->me)->test(Inbox::class)
            ->set('draft', 'oi')
            ->call('send')
            ->assertOk()
            ->assertSet('notice', 'Esta conversa não está mais disponível para você.');

        $this->assertSame(0, Message::query()->count());
    }
}
