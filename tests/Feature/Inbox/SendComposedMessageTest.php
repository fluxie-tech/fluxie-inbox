<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\SendComposedMessage;
use App\Jobs\SendTicketMessageJob;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\TestCase;

use function array_filter;
use function array_key_first;
use function str_repeat;

/** O envio composto direto na ação: limites de texto e de legenda, freio de envios e arquivos recusados. */
class SendComposedMessageTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNED_LIMIT = 'Com a assinatura, a mensagem passa de 4096 caracteres.';

    private const RATE = 'Você está enviando mensagens rápido demais. Aguarde alguns segundos.';

    private User $by;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array', 'security.send_message_per_minute' => 30]);
        Queue::fake();
        Storage::fake('local');
        Storage::fake('media');
        CompanySettings::save(['signatureEnabled' => false]);
        $this->by = User::factory()->create();
        $this->ticket = Ticket::factory()->for(Channel::factory())->create();
    }

    private function action(): SendComposedMessage
    {
        return app(SendComposedMessage::class);
    }

    private function temp(string $name, string $content): TemporaryUploadedFile
    {
        $upload = UploadedFile::fake()->createWithContent($name, $content);
        $hash = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($upload);
        FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($hash, false), $content);

        return TemporaryUploadedFile::createFromLivewire($hash);
    }

    private function png(): TemporaryUploadedFile
    {
        return $this->temp('foto.png', UploadedFile::fake()->image('foto.png')->getContent());
    }

    private function invalid(string $name = 'ruim.pdf'): TemporaryUploadedFile
    {
        return $this->temp($name, 'isto não é um pdf');
    }

    private function limit(int $perMinute): void
    {
        config(['security.send_message_per_minute' => $perMinute]);
    }

    public function test_texto_de_4096_caracteres_passa_mesmo_com_acentos_e_4097_e_recusado(): void
    {
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, str_repeat('é', 4096), []));
        $this->assertSame(self::SIGNED_LIMIT, $this->action()->refusal($this->ticket, $this->by, str_repeat('a', 4097), []));

        $this->assertSame(['error' => null, 'failures' => []], $this->action()($this->ticket, $this->by, str_repeat('é', 4096), [], null));
        Queue::assertPushedTimes(SendTicketMessageJob::class, 1);

        $this->assertSame(['error' => self::SIGNED_LIMIT, 'failures' => []], $this->action()($this->ticket, $this->by, str_repeat('a', 4097), [], null));
        Queue::assertPushedTimes(SendTicketMessageJob::class, 1);
    }

    public function test_a_assinatura_conta_no_limite(): void
    {
        CompanySettings::save(['signatureEnabled' => true]);

        $this->assertSame(self::SIGNED_LIMIT, $this->action()->refusal($this->ticket, $this->by, str_repeat('a', 4096), []));
        $this->assertSame('error', array_key_first(array_filter($this->action()($this->ticket, $this->by, str_repeat('a', 4096), [], null))));
    }

    public function test_legenda_de_ate_1024_caracteres_vai_no_arquivo_e_acima_disso_sai_como_mensagem_propria(): void
    {
        $this->action()($this->ticket, $this->by, str_repeat('é', 1024), [$this->png()], null);

        $this->assertSame(1, Message::query()->count());
        $this->assertSame(str_repeat('é', 1024), Message::query()->sole()->body);

        $this->action()($this->ticket, $this->by, str_repeat('é', 1025), [$this->png()], null);

        $this->assertSame(3, Message::query()->count());
        $this->assertSame(1, Message::query()->where('type', 'text')->count());
        $this->assertSame(1, Message::query()->where('type', 'media')->where('body', '')->count());
    }

    public function test_arquivos_recusados_na_hora_de_enviar_voltam_todos_na_lista_de_falhas(): void
    {
        $result = $this->action()($this->ticket, $this->by, '', [$this->invalid('a.pdf'), $this->invalid('b.pdf')], null);

        $this->assertNull($result['error']);
        $this->assertCount(2, $result['failures']);
        $this->assertSame(0, Message::query()->count());
    }

    public function test_recusa_previa_so_com_arquivos_devolve_o_erro_do_primeiro_quando_nenhum_passa(): void
    {
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, '', []));
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, '', [$this->png(), $this->invalid()]));
        $this->assertSame('O arquivo ruim.pdf não é de um tipo aceito (fotos, PDF, Word, Excel, áudio e vídeo MP4).', $this->action()->refusal($this->ticket, $this->by, '', [$this->invalid(), $this->invalid('outro.pdf')]));
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, 'Oi', [$this->invalid()]));
    }

    public function test_freio_conta_o_texto_proprio_e_cada_arquivo(): void
    {
        $this->limit(1);
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, 'oi', []));
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, '', [$this->png()]));
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, 'oi', [$this->png()]), 'a legenda não conta à parte');
        $this->assertSame(self::RATE, $this->action()->refusal($this->ticket, $this->by, 'oi', [$this->png(), $this->png()]));
        $this->assertSame(self::RATE, $this->action()->refusal($this->ticket, $this->by, '', [$this->png(), $this->png()]));

        $this->limit(0);
        $this->assertNull($this->action()->refusal($this->ticket, $this->by, '', []));
        $this->assertSame(self::RATE, $this->action()->refusal($this->ticket, $this->by, 'oi', []));
        $this->assertSame(self::RATE, $this->action()->refusal($this->ticket, $this->by, '', [$this->png()]));
    }

    public function test_envio_reserva_o_freio_do_texto_e_dos_arquivos(): void
    {
        $this->limit(0);
        $this->assertSame(['error' => null, 'failures' => []], $this->action()($this->ticket, $this->by, '', [], null));
        $this->assertSame(self::RATE, $this->action()($this->ticket, $this->by, 'oi', [], null)['error']);
        $this->assertSame(self::RATE, $this->action()($this->ticket, $this->by, '', [$this->png()], null)['error']);

        $this->limit(1);
        $this->assertNull($this->action()($this->ticket, $this->by, '', [$this->png()], null)['error']);
        $this->assertSame(self::RATE, $this->action()($this->ticket, $this->by, '', [$this->png()], null)['error']);
        $this->assertSame(0, RateLimiter::remaining("send-message:{$this->by->id}", 1));
    }
}
