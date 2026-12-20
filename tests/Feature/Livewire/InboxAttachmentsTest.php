<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendTicketMedia;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function file_put_contents;
use function range;
use function str_repeat;

class InboxAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const MP3 = "ID3\x03\x00\x00\x00\x00\x00\x00\xFF\xFB\x90\x00\xFF\xFB\x90\x00\xFF\xFB\x90\x00\xFF\xFB\x90\x00";

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
        RateLimiter::clear('send-message:1');

        CompanySettings::save(['signatureEnabled' => false]);
        $this->me = User::factory()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** @return Testable */
    private function inbox()
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    /** @param  array<string, string>  $files nome => bytes */
    private function attach(object $component, array $files): object
    {
        foreach ($files as $name => $bytes) {
            $component->set('upload', $this->upload($name, $bytes))->call('commitUpload', $this->ticket->id);
        }

        return $component;
    }

    /** @return Collection<int, Message> */
    private function sent()
    {
        return Message::query()->where('direction', MessageDirection::OUT->value)->orderBy('id')->get();
    }

    public function test_tres_arquivos_viram_tres_mensagens_em_ordem_e_o_texto_e_a_legenda_do_primeiro(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['foto.jpg' => self::JPEG, 'orcamento.pdf' => self::PDF, 'outra.jpg' => self::JPEG]);

        $component->set('draft', 'Segue o material')->call('send')->assertHasNoErrors();

        $messages = $this->sent();
        $this->assertCount(3, $messages);
        $this->assertSame(['foto.jpg', 'orcamento.pdf', 'outra.jpg'], $messages->pluck('media_name')->all());
        $this->assertSame(['Segue o material', '', ''], $messages->pluck('body')->all());
        $this->assertSame(['media', 'media', 'media'], $messages->pluck('type')->all());
        Queue::assertPushed(SendTicketMessageJob::class, 3);
        $component->assertSet('attachments', [])->assertSet('draft', '');
    }

    public function test_arquivo_recusado_mostra_o_erro_e_nao_impede_os_validos(): void
    {
        $component = $this->inbox();
        $component->set('upload', $this->upload('programa.exe', "MZ\x90\x00\x03\x00\x00\x00"));
        $rejected = $component->get('upload');
        $component->call('commitUpload', $this->ticket->id);

        $component->assertHasErrors(['attachments' => 'O arquivo programa.exe não é de um tipo aceito (fotos, PDF, Word, Excel, áudio e vídeo MP4).'])->assertCount('attachments', 0);
        $this->assertFalse($rejected->exists());

        $this->attach($component, ['foto.jpg' => self::JPEG]);

        $component->assertCount('attachments', 1)->assertHasNoErrors();
    }

    public function test_erro_inesperado_no_segundo_arquivo_apaga_so_o_ja_enviado_e_mantem_o_resto_na_bandeja(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['a.jpg' => self::JPEG, 'b.jpg' => self::JPEG]);
        $files = $component->get('attachments');

        $this->app->bind(SendTicketMedia::class, fn () => new class(app(OutgoingMessages::class)) extends SendTicketMedia
        {
            private int $calls = 0;

            public function __invoke(Ticket $ticket, ?User $author, UploadedFile $file, string $caption = '', bool $voice = false, ?Message $quoted = null): Message
            {
                if (++$this->calls === 2) {
                    throw new RuntimeException('queda do banco');
                }

                return parent::__invoke($ticket, $author, $file, $caption, $voice, $quoted);
            }
        });

        try {
            $component->call('send');
        } catch (RuntimeException) {
            // esperado: só importa o que sobrou em disco
        }

        $this->assertFalse($files[0]->exists());
        $this->assertTrue($files[1]->exists());
    }

    public function test_subir_sem_arquivo_nao_mexe_na_bandeja_nem_da_erro(): void
    {
        $this->inbox()->call('commitUpload', $this->ticket->id)->assertCount('attachments', 0)->assertHasNoErrors();
    }

    public function test_arquivo_que_mudou_na_bandeja_e_recusado_no_envio_e_o_texto_sai(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['foto.jpg' => self::JPEG]);
        // O servidor confere o arquivo de novo ao enviar: o conteúdo trocado depois de aceito não passa.
        file_put_contents($component->get('attachments')[0]->getRealPath(), "MZ\x90\x00\x03\x00\x00\x00");

        $component->set('draft', 'Segue a foto')->call('send')
            ->assertHasErrors(['attachments' => 'O arquivo foto.jpg não é de um tipo aceito (fotos, PDF, Word, Excel, áudio e vídeo MP4).'])
            ->assertSet('draft', '');

        $this->assertSame(['Segue a foto'], $this->sent()->pluck('body')->all());
        $this->assertSame(['text'], $this->sent()->pluck('type')->all());
    }

    public function test_no_maximo_dez_arquivos_por_envio(): void
    {
        $component = $this->inbox();

        foreach (range(1, 10) as $i) {
            $this->attach($component, ["f{$i}.jpg" => self::JPEG]);
        }

        $component->set('upload', $this->upload('onze.jpg', self::JPEG));
        $eleventh = $component->get('upload');
        $component->call('commitUpload', $this->ticket->id);

        $component->assertCount('attachments', 10)->assertHasErrors(['attachments' => 'No máximo 10 arquivos por envio.']);
        $this->assertFalse($eleventh->exists());
    }

    public function test_remover_da_bandeja(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['a.jpg' => self::JPEG, 'b.pdf' => self::PDF]);
        $removed = $component->get('attachments')[0];

        $component->call('removeAttachment', 0);
        $this->assertFalse($removed->exists());

        $component->assertCount('attachments', 1);
        $this->assertSame('b.pdf', $component->get('attachments')[0]->getClientOriginalName());
    }

    public function test_sem_arquivo_o_texto_segue_como_mensagem_normal(): void
    {
        $this->inbox()->set('draft', 'so texto')->call('send')->assertHasNoErrors();

        $message = $this->sent()->sole();
        $this->assertSame('text', $message->type);
        $this->assertSame('so texto', $message->body);
    }

    public function test_enviar_sem_texto_e_sem_arquivo_pede_uma_mensagem(): void
    {
        $this->inbox()->call('send')->assertHasErrors(['draft' => 'Escreva uma mensagem.']);

        $this->assertCount(0, $this->sent());
    }

    public function test_texto_acima_do_limite_e_recusado_com_o_motivo_e_o_limite_vale_no_valor_exato(): void
    {
        $component = $this->inbox();

        $component->set('draft', str_repeat('a', 4097))->call('send')->assertHasErrors(['draft' => 'A mensagem passa de 4096 caracteres.']);
        $this->assertCount(0, $this->sent());

        $component->set('draft', str_repeat('a', 4096))->call('send')->assertHasNoErrors();
        $this->assertCount(1, $this->sent());
    }

    public function test_so_arquivos_sem_texto_enviam_sem_legenda(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['foto.jpg' => self::JPEG]);

        $component->call('send')->assertHasNoErrors();

        $this->assertSame('', $this->sent()->sole()->body);
    }

    public function test_audio_no_primeiro_lugar_manda_o_texto_antes_em_mensagem_propria(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['musica.mp3' => self::MP3, 'foto.jpg' => self::JPEG]);

        $component->set('draft', 'Ouça isto')->call('send')->assertHasNoErrors();

        $messages = $this->sent();
        $this->assertSame(['text', 'media', 'media'], $messages->pluck('type')->all());
        $this->assertSame(['Ouça isto', '', ''], $messages->pluck('body')->all());
    }

    public function test_legenda_acima_de_1024_caracteres_sai_como_texto_separado(): void
    {
        $component = $this->inbox();
        $this->attach($component, ['foto.jpg' => self::JPEG]);

        $component->set('draft', str_repeat('a', 1025))->call('send')->assertHasNoErrors();

        $this->assertSame(['text', 'media'], $this->sent()->pluck('type')->all());
        $this->assertSame('', $this->sent()->last()?->body);
    }

    public function test_cada_arquivo_conta_no_limite_de_envio_e_nada_sai_se_estourar(): void
    {
        config(['security.send_message_per_minute' => 2]);
        $component = $this->inbox();
        $this->attach($component, ['a.jpg' => self::JPEG, 'b.jpg' => self::JPEG, 'c.jpg' => self::JPEG]);

        $component->call('send')->assertHasErrors('draft');

        $this->assertCount(0, $this->sent());
        $component->assertCount('attachments', 3);
    }

    public function test_quem_nao_pode_responder_nao_anexa(): void
    {
        // Em triagem do bot o atendente vê o ticket, mas não responde nem assume (na fila, o envio assume: ClaimOnReplyTest).
        $this->ticket->update(['assigned_user_id' => null, 'status' => TicketStatus::PENDENTE]);

        $component = Livewire::actingAs($this->me)->test(Inbox::class);
        $component->call('select', $this->ticket->id);
        $component->set('upload', $this->upload('foto.jpg', self::JPEG))->call('commitUpload', $this->ticket->id)->assertForbidden();
    }

    public function test_arquivo_que_subiu_para_outra_conversa_nao_entra_na_bandeja_desta(): void
    {
        $other = Ticket::factory()->create([
            'channel_id' => $this->ticket->channel_id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);

        $component = $this->inbox();
        $component->set('upload', $this->upload('foto.jpg', self::JPEG));
        $stray = $component->get('upload');
        $component->call('commitUpload', $other->id);

        $component->assertCount('attachments', 0)->assertHasNoErrors();
        $this->assertFalse($stray->exists());
    }

    /** @return array<string, array{string}> */
    public static function saidasDaConversa(): array
    {
        return ['abrir outro ticket' => ['select'], 'voltar para a lista' => ['deselect']];
    }

    #[DataProvider('saidasDaConversa')]
    public function test_sair_da_conversa_descarta_anexos_painel_e_erros(string $exit): void
    {
        $other = Ticket::factory()->create([
            'channel_id' => $this->ticket->channel_id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
        $component = $this->inbox();
        $this->attach($component, ['foto.jpg' => self::JPEG]);
        $component->assertCount('attachments', 1)->call('openPanel', 'close')->call('close')->assertHasErrors('closeReasonId')->assertSet('panel', 'close');

        $exit === 'select' ? $component->call('select', $other->id) : $component->call('deselect');

        $component->assertCount('attachments', 0)->assertSet('panel', null)->assertHasNoErrors()->assertDispatched('modal-close', name: 'close');
    }

    public function test_abrir_o_painel_de_novo_limpa_o_erro_da_tentativa_anterior(): void
    {
        $component = $this->inbox()->call('openPanel', 'close')->call('close')->assertHasErrors('closeReasonId');

        $component->call('openPanel', 'close')->assertHasNoErrors();
    }
}
