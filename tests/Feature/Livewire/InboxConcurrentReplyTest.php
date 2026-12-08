<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Renderless;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;
use Tests\Unit\OggOpusTest;

class InboxConcurrentReplyTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'Maria respondeu enquanto você escrevia. Enviar mesmo assim?';

    private User $me;

    private Ticket $ticket;

    private int $anchor;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
        $this->anchor = Message::factory()->create(['ticket_id' => $this->ticket->id])->id;
        Message::factory()->create([
            'ticket_id' => $this->ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'author_user_id' => User::factory()->create(['name' => 'Maria Souza'])->id,
        ]);
    }

    private function inbox()
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    private function outgoing(): int
    {
        return Message::query()->where('direction', MessageDirection::OUT->value)->where('author_user_id', $this->me->id)->count();
    }

    public function test_send_com_resposta_de_colega_depois_da_ancora_pergunta_e_nao_envia(): void
    {
        $this->inbox()->set('draft', 'Olá')->call('send', $this->anchor)
            ->assertSet('confirmSendQuestion', self::QUESTION)
            ->assertSet('draft', 'Olá');

        $this->assertSame(0, $this->outgoing());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_send_confirmado_envia_e_limpa_a_pergunta(): void
    {
        $this->inbox()->set('draft', 'Olá')->call('send', $this->anchor, true)
            ->assertSet('confirmSendQuestion', null)
            ->assertSet('draft', '');

        $this->assertSame(1, $this->outgoing());
    }

    public function test_send_sem_ancora_envia_direto(): void
    {
        $this->inbox()->set('draft', 'Olá')->call('send')->assertSet('confirmSendQuestion', null);

        $this->assertSame(1, $this->outgoing());
    }

    public function test_send_voice_pergunta_sem_descartar_a_gravacao_e_confirmado_reenvia_a_mesma(): void
    {
        $voice = UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64));
        $component = $this->inbox()->set('voice', $voice)->call('sendVoice', $this->ticket->id, $this->anchor);

        $component->assertReturned(fn ($retorno) => $retorno === false)->assertSet('confirmSendQuestion', self::QUESTION)->assertNotSet('voice', null);
        $this->assertSame(0, $this->outgoing());

        $component->call('sendVoice', $this->ticket->id, $this->anchor, true)->assertSet('confirmSendQuestion', null);
        $this->assertSame(1, $this->outgoing());
    }

    public function test_cancelar_a_pergunta_nao_perde_o_texto(): void
    {
        $this->inbox()->set('draft', 'Olá')->call('send', $this->anchor)->call('dismissSendQuestion')
            ->assertSet('confirmSendQuestion', null)->assertSet('draft', 'Olá');
    }

    public function test_cancelar_a_pergunta_nao_redesenha(): void
    {
        $this->assertNotEmpty((new ReflectionMethod(Inbox::class, 'dismissSendQuestion'))->getAttributes(Renderless::class));

        $this->inbox()->set('draft', 'Olá')->call('send', $this->anchor)
            ->assertSet('confirmSendQuestion', self::QUESTION)
            ->call('dismissSendQuestion')->assertSet('confirmSendQuestion', null);
    }

    public function test_envio_so_de_anexo_pergunta_e_confirmado_envia(): void
    {
        $jpeg = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";
        $component = $this->inbox()
            ->set('upload', UploadedFile::fake()->createWithContent('foto.jpg', $jpeg))->call('commitUpload', $this->ticket->id)
            ->call('send', $this->anchor);

        $component->assertSet('confirmSendQuestion', self::QUESTION);
        $this->assertSame(0, $this->outgoing());

        $component->call('send', $this->anchor, true)->assertSet('confirmSendQuestion', null);
        $this->assertSame(1, $this->outgoing());
    }

    public function test_retorno_antecipado_nao_deixa_a_pergunta_velha_aberta(): void
    {
        $this->inbox()->set('draft', 'Olá')->call('send', $this->anchor)
            ->assertSet('confirmSendQuestion', self::QUESTION)
            ->set('draft', '')->call('send', $this->anchor)
            ->assertSet('confirmSendQuestion', null);
    }

    public function test_voz_de_outro_ticket_nao_deixa_a_pergunta_velha_aberta(): void
    {
        $voice = UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64));
        $this->inbox()->set('voice', $voice)->call('sendVoice', $this->ticket->id, $this->anchor)
            ->assertSet('confirmSendQuestion', self::QUESTION)
            ->call('sendVoice', $this->ticket->id + 999, $this->anchor)
            ->assertSet('confirmSendQuestion', null);
    }
}
