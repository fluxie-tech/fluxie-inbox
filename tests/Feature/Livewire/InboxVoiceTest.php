<?php

namespace Tests\Feature\Livewire;

use App\Actions\Inbox\ClaimTicket;
use App\Actions\Inbox\SendComposedMessage;
use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\AgentRateLimits;
use App\Services\Inbox\SendOnce;
use App\Services\Inbox\SendTicketMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Tests\Unit\OggOpusTest;

use function base64_encode;
use function file_put_contents;
use function range;
use function str_ends_with;
use function str_repeat;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

class InboxVoiceTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private const WEBM = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02";

    private User $me;

    private Channel $channel;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer(); // o aviso da gravação ao WAHA roda depois da resposta

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        Sleep::fake();
        Storage::fake('local');

        $this->me = User::factory()->create();
        RateLimiter::clear('presence:'.$this->me->id);
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['wa_id' => self::PEER])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    private function inbox()
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    private function presenceRequests(): int
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && ($r['chatId'] ?? null) === self::PEER)->count();
    }

    public function test_comecar_a_gravar_avisa_o_cliente_e_parar_volta_para_pausado(): void
    {
        Http::fake(['*' => Http::response([], 201)]);

        $this->inbox()->call('recording', true, $this->ticket->id)->call('recording', false, $this->ticket->id);

        $presences = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && isset($r['chatId']))
            ->map(fn (array $pair): string => $pair[0]['presence'])->values()->all();
        $this->assertSame(['recording', 'paused'], $presences);
    }

    public function test_depois_de_20_avisos_no_minuto_os_seguintes_sao_ignorados_sem_erro(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $component = $this->inbox();

        foreach (range(1, 25) as $ignored) {
            $component->call('recording', true, $this->ticket->id)->assertHasNoErrors();
        }

        $this->assertSame(20, $this->presenceRequests());
    }

    public function test_parar_de_gravar_nao_e_limitado(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $component = $this->inbox();

        foreach (range(1, 20) as $ignored) {
            $component->call('recording', true, $this->ticket->id);
        }

        $component->call('recording', false, $this->ticket->id);

        $this->assertSame(21, $this->presenceRequests());
    }

    public function test_falha_do_waha_na_presenca_nao_derruba_nada(): void
    {
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);

        $this->inbox()->call('recording', true, $this->ticket->id)->assertHasNoErrors();
    }

    public function test_canal_desconectado_nao_chama_o_waha(): void
    {
        Http::fake();
        $this->channel->update(['status' => ChannelStatus::STOPPED]);

        $this->inbox()->call('recording', true, $this->ticket->id);

        Http::assertNothingSent();
    }

    public function test_quem_nao_pode_responder_nao_avisa_gravacao(): void
    {
        Http::fake();
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::PENDENTE]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->call('recording', true, $this->ticket->id)->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_gravacao_vira_mensagem_de_voz_com_copia_local_e_vai_pelo_send_voice(): void
    {
        Http::fake(['*' => Http::response(['id' => 'true_'.self::PEER.'_VOZ1'], 201)]);

        $component = $this->inbox()
            ->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64)));
        $temporary = $component->get('voice');
        $component->call('sendVoice', $this->ticket->id)
            ->assertHasNoErrors()
            ->assertDispatched('transcript-refresh');
        $this->assertFalse($temporary->exists());

        $message = Message::query()->where('direction', MessageDirection::OUT->value)->sole();
        $this->assertSame('media', $message->type);
        $this->assertSame('audio.ogg', $message->media_name);
        $this->assertStringStartsWith('audio/', (string) $message->media_mime);
        Storage::disk('local')->assertExists((string) $message->media_path);
        Queue::assertPushed(SendTicketMessageJob::class, 1);

        app(SendTicketMessage::class)->deliver($message);

        $request = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/sendVoice'))->first()[0] ?? null;
        $this->assertNotNull($request);
        $this->assertFalse($request['convert']);
        $this->assertSame('audio/ogg; codecs=opus', $request['file']['mimetype']);
        $this->assertSame(base64_encode(OggOpusTest::header().str_repeat("\0", 64)), $request['file']['data']);
    }

    public function test_nova_gravacao_apaga_a_que_esperava_o_dialogo(): void
    {
        $anchor = Message::factory()->create(['ticket_id' => $this->ticket->id, 'direction' => MessageDirection::IN])->id;
        Message::factory()->create(['ticket_id' => $this->ticket->id, 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL]);
        $header = OggOpusTest::header().str_repeat("\0", 64);

        $component = $this->inbox()->set('voice', UploadedFile::fake()->createWithContent('a.ogg', $header))
            ->call('sendVoice', $this->ticket->id, $anchor);
        $component->assertNotSet('confirmSendQuestion', null);
        $first = $component->get('voice');
        $this->assertTrue($first->exists());

        $component->set('voice', UploadedFile::fake()->createWithContent('b.ogg', $header));

        $this->assertFalse($first->exists());
        $this->assertTrue($component->get('voice')->exists());
    }

    public function test_gravacao_webm_e_recusada_sem_criar_mensagem_nem_chamar_o_waha(): void
    {
        Http::fake(['*' => Http::response([], 201)]);

        $this->inbox()->set('voice', UploadedFile::fake()->createWithContent('audio.webm', self::WEBM))->call('sendVoice', $this->ticket->id)->assertHasErrors('voice');

        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
        Http::assertNothingSent();
    }

    public function test_gravacao_ogg_estereo_e_recusada(): void
    {
        $this->inbox()->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header(2).str_repeat("\0", 64)))->call('sendVoice', $this->ticket->id)->assertHasErrors('voice');

        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
    }

    public function test_arquivo_que_nao_e_audio_nao_passa_como_voz(): void
    {
        $this->inbox()
            ->set('voice', UploadedFile::fake()->createWithContent('audio.webm', "MZ\x90\x00\x03\x00\x00\x00"))
            ->call('sendVoice', $this->ticket->id)
            ->assertHasErrors('voice');

        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
    }

    public function test_voz_sem_permissao_de_resposta_e_recusada(): void
    {
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::PENDENTE]);

        Livewire::actingAs($this->me)->test(Inbox::class)
            ->call('select', $this->ticket->id)
            ->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64)))
            ->call('sendVoice', $this->ticket->id)
            ->assertForbidden();
    }

    public function test_gravacao_de_outra_conversa_nunca_vai_para_a_que_esta_na_tela(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $other = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['wa_id' => '5516999990002@c.us'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);

        // A gravação nasceu na conversa de $other; o atendente já está na conversa de $this->ticket.
        $component = $this->inbox()
            ->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64)));
        $stray = $component->get('voice');
        $component->call('sendVoice', $other->id)
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertSet('voice', null);
        $this->assertFalse($stray->exists());

        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_voz_sem_arquivo_subido_nao_tem_o_que_enviar(): void
    {
        $this->inbox()->call('sendVoice', $this->ticket->id)->assertReturned(fn ($retorno) => $retorno === true);

        $this->assertSame(0, Message::query()->where('direction', MessageDirection::OUT->value)->count());
    }

    public function test_voz_em_ticket_que_saiu_da_visao_descarta_a_gravacao(): void
    {
        $component = $this->inbox()
            ->set('voice', UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat(' ', 64)));
        $this->ticket->update(['sector_id' => null]);

        $component->call('sendVoice', $this->ticket->id)
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertSet('voice', null);
    }

    public function test_voz_em_ticket_que_deixou_de_ser_visivel_descarta_a_gravacao_e_avisa(): void
    {
        $component = $this->inbox()->set('voice', $this->ogg());
        $discarded = $component->get('voice');
        $this->hideTicket();

        $component->call('sendVoice', $this->ticket->id)
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertSet('voice', null)
            ->assertSet('notice', 'Esta conversa não está mais disponível para você.');

        $this->assertFalse($discarded->exists());
        $this->assertSame(0, $this->sentVoices());
    }

    public function test_voz_sem_gravacao_em_ticket_que_deixou_de_ser_visivel_nao_quebra(): void
    {
        $component = $this->inbox();
        $this->hideTicket();

        $component->call('sendVoice', $this->ticket->id)
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertSet('notice', 'Esta conversa não está mais disponível para você.');
    }

    /** O ticket passa a ser de outra pessoa, em outro setor: quem estava com ele aberto não o vê mais. */
    private function hideTicket(): void
    {
        $this->ticket->update(['assigned_user_id' => User::factory()->create()->id, 'sector_id' => Sector::factory()->create()->id]);
    }

    private function ogg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('audio.ogg', OggOpusTest::header().str_repeat("\0", 64));
    }

    private function sentVoices(): int
    {
        return Message::query()->where('direction', MessageDirection::OUT->value)->count();
    }

    public function test_voz_com_a_mesma_chave_sai_uma_vez(): void
    {
        Http::fake(['*' => Http::response([], 201)]);

        $component = $this->inbox()->set('voice', $this->ogg())->call('sendVoice', $this->ticket->id, null, false, 'k1')
            ->assertReturned(fn ($retorno) => $retorno === true);
        $component->set('voice', $this->ogg());
        $repeated = $component->get('voice');
        $component->call('sendVoice', $this->ticket->id, null, false, 'k1')
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertSet('voice', null)
            ->assertSet('notice', 'Essa mensagem já tinha saído.')
            ->assertDispatched('transcript-refresh');

        $this->assertFalse($repeated->exists());
        $this->assertSame(1, $this->sentVoices());
    }

    public function test_voz_com_chave_em_andamento_espera(): void
    {
        app(SendOnce::class)->first($this->me, 'k1');

        $this->inbox()->set('voice', $this->ogg())->call('sendVoice', $this->ticket->id, null, false, 'k1')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertHasErrors(['voice' => 'O envio anterior ainda não terminou. Tente de novo em instantes.'])
            ->assertNotSet('voice', null);

        $this->assertSame(0, $this->sentVoices());
    }

    public function test_voz_que_falha_libera_a_chave(): void
    {
        Http::fake(['*' => Http::response([], 201)]);

        $component = $this->inbox()->set('voice', UploadedFile::fake()->createWithContent('audio.webm', self::WEBM))
            ->call('sendVoice', $this->ticket->id, null, false, 'k2')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertHasErrors('voice');
        $this->assertSame(0, $this->sentVoices());

        $component->set('voice', $this->ogg())->call('sendVoice', $this->ticket->id, null, false, 'k2')
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertHasNoErrors();

        $this->assertSame(1, $this->sentVoices());
    }

    public function test_voz_que_perde_o_assumir_libera_a_chave(): void
    {
        $sector = Sector::factory()->create();
        $this->me->sectors()->attach($sector);
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $sector->id]);
        $component = $this->inbox()->set('voice', $this->ogg());
        $maria = User::factory()->create(['name' => 'Maria Souza']);
        // assert() some com zend.assertions=-1 (CI): a corrida precisa acontecer de fato.
        $this->assertTrue((new ClaimTicket)($this->ticket, $maria));

        $component->call('sendVoice', $this->ticket->id, null, false, 'k4')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertSet('notice', 'Maria assumiu esta conversa antes de você.');

        $this->assertSame(0, $this->sentVoices());
        $this->assertTrue(app(SendOnce::class)->first($this->me, 'k4'));
    }

    /** Teto de envios estourado: a gravação fica à espera com o erro, nada sai e a chave volta; quem só podia assumir também não assume. */
    #[DataProvider('quemEnviaVoz')]
    public function test_voz_acima_do_teto_de_envios_nao_sai_nao_assume_e_avisa(bool $soPodiaAssumir): void
    {
        if ($soPodiaAssumir) {
            $sector = Sector::factory()->create();
            $this->me->sectors()->attach($sector);
            $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $sector->id]);
        }
        config(['security.send_message_per_minute' => 1]);
        $this->assertTrue(app(AgentRateLimits::class)->reserveSends($this->me, 1));

        $this->inbox()->set('voice', $this->ogg())->call('sendVoice', $this->ticket->id, null, false, 'k5')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertHasErrors(['voice' => SendComposedMessage::RATE_ERROR]);

        $this->assertSame($soPodiaAssumir ? null : $this->me->id, $this->ticket->fresh()?->assigned_user_id);
        $this->assertSame(0, $this->sentVoices());
        $this->assertTrue(app(SendOnce::class)->first($this->me, 'k5'));
    }

    /** O último envio do minuto ainda sai (o teto conta um por gravação); quem só podia assumir assume e a lista rola até o card. */
    #[DataProvider('quemEnviaVoz')]
    public function test_voz_no_ultimo_envio_do_minuto_sai(bool $soPodiaAssumir): void
    {
        if ($soPodiaAssumir) {
            $sector = Sector::factory()->create();
            $this->me->sectors()->attach($sector);
            $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $sector->id]);
        }
        config(['security.send_message_per_minute' => 1]);
        RateLimiter::clear('send-message:'.$this->me->id);

        $component = $this->inbox()->set('voice', $this->ogg())->call('sendVoice', $this->ticket->id, null, false, 'k6')
            ->assertReturned(fn ($retorno) => $retorno === true)
            ->assertHasNoErrors();

        $soPodiaAssumir ? $component->assertDispatched('queue-reveal', id: $this->ticket->id) : $component->assertNotDispatched('queue-reveal');
        $this->assertSame($this->me->id, $this->ticket->fresh()?->assigned_user_id);
        $this->assertSame(1, $this->sentVoices());
    }

    public function test_gravacao_recusada_nao_assume_a_conversa_nem_vira_aviso_de_teto(): void
    {
        $sector = Sector::factory()->create();
        $this->me->sectors()->attach($sector);
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $sector->id]);
        config(['security.send_message_per_minute' => 1]);
        RateLimiter::clear('send-message:'.$this->me->id);
        $this->assertTrue(app(AgentRateLimits::class)->reserveSends($this->me, 1));

        $this->inbox()->set('voice', UploadedFile::fake()->createWithContent('audio.webm', self::WEBM))
            ->call('sendVoice', $this->ticket->id, null, false, 'k7')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertHasErrors(['voice' => 'A gravação audio.webm não é OGG/Opus mono. Grave de novo no Chrome, Edge ou Firefox.']);

        $this->assertNull($this->ticket->fresh()?->assigned_user_id);
        $this->assertSame(0, $this->sentVoices());
    }

    /** @return array<string, array{bool}> */
    public static function quemEnviaVoz(): array
    {
        return ['dono do ticket' => [false], 'quem só podia assumir' => [true]];
    }

    /** O servidor confere o arquivo de novo na hora de gravar: o que mudou depois da primeira conferência vira erro na gravação. */
    public function test_voz_cujo_arquivo_muda_no_meio_do_envio_mostra_o_erro_da_gravacao(): void
    {
        $sector = Sector::factory()->create();
        $this->me->sectors()->attach($sector);
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $sector->id]);
        $component = $this->inbox()->set('voice', $this->ogg());
        $path = $component->get('voice')->getRealPath();

        // Corrida real: o arquivo é trocado na gravação do evento do assumir, que roda entre a conferência do arquivo e a gravação.
        $swapped = false;
        TicketEvent::creating(function () use (&$swapped, $path): void {
            if (! $swapped) {
                $swapped = file_put_contents($path, self::WEBM) !== false;
            }
        });

        $component->call('sendVoice', $this->ticket->id, null, false, 'k6')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertHasErrors(['voice' => 'A gravação audio.ogg não é OGG/Opus mono. Grave de novo no Chrome, Edge ou Firefox.']);

        $this->assertTrue($swapped);
        $this->assertSame(0, $this->sentVoices());
        $this->assertTrue(app(SendOnce::class)->first($this->me, 'k6'));
    }

    public function test_disco_que_recusa_a_gravacao_libera_a_chave_e_deixa_o_erro_chegar(): void
    {
        // Disco real que não consegue gravar: a raiz é um arquivo comum, então a pasta do anexo não pode ser criada dentro dele.
        $root = (string) tempnam(sys_get_temp_dir(), 'disco');
        config(['filesystems.disks.quebrado' => ['driver' => 'local', 'root' => $root], 'media.disk' => 'quebrado']);
        $component = $this->inbox()->set('voice', $this->ogg());

        try {
            $component->call('sendVoice', $this->ticket->id, null, false, 'k7');
            $this->fail('o disco recusou: a chamada devia lançar');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($root, $e->getMessage());
        } finally {
            unlink($root);
        }

        $this->assertSame(0, $this->sentVoices());
        $this->assertTrue(app(SendOnce::class)->first($this->me, 'k7'));
    }

    public function test_pergunta_concorrente_nao_gasta_a_chave(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $anchor = Message::factory()->create(['ticket_id' => $this->ticket->id, 'direction' => MessageDirection::IN])->id;
        Message::factory()->create(['ticket_id' => $this->ticket->id, 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL]);
        $before = $this->sentVoices();

        $component = $this->inbox()->set('voice', $this->ogg())->call('sendVoice', $this->ticket->id, $anchor, false, 'k3')
            ->assertReturned(fn ($retorno) => $retorno === false)
            ->assertNotSet('confirmSendQuestion', null);
        $component->call('sendVoice', $this->ticket->id, $anchor, true, 'k3')
            ->assertReturned(fn ($retorno) => $retorno === true);

        $this->assertSame($before + 1, $this->sentVoices());
    }

    public function test_aviso_de_que_parou_de_gravar_chega_ao_cliente_da_conversa_de_origem(): void
    {
        Http::fake(['*' => Http::response([], 201)]);
        $other = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['wa_id' => '5516999990002@c.us'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);

        // O atendente trocou para $this->ticket no meio da gravação de $other; ao desmontar, o gravador avisa que parou.
        $this->inbox()->call('recording', false, $other->id);

        $stopped = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/api/main/presence') && ($r['chatId'] ?? null) === '5516999990002@c.us' && $r['presence'] === 'paused');
        $this->assertCount(1, $stopped);
    }

    public function test_parar_de_gravar_em_conversa_que_nao_aceita_mais_resposta_e_ignorado_em_silencio(): void
    {
        Http::fake();
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('recording', false, $this->ticket->id)->assertHasNoErrors();

        Http::assertNothingSent();
    }
}
