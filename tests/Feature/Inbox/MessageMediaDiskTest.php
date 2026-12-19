<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_merge;
use function in_array;
use function ini_get;
use function parse_str;
use function parse_url;
use function set_time_limit;
use function str_contains;

class MessageMediaDiskTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $this->me = User::factory()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create(['waha_session' => 'main'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function media(array $attributes = []): Message
    {
        return Message::factory()->for($this->ticket)->create(array_merge([
            'type' => 'media', 'body' => '', 'media_mime' => 'audio/ogg', 'media_name' => 'voz.ogg',
            'media_path' => 'inbound/1/2026/11/voz.ogg',
        ], $attributes));
    }

    private function localDisk(): void
    {
        Storage::fake('media');
        config(['media.disk' => 'media']);
        Storage::disk('media')->put('inbound/1/2026/11/voz.ogg', '0123456789');
    }

    private function s3Disk(): void
    {
        config([
            'media.disk' => 'rustfs',
            'filesystems.disks.rustfs' => ['driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'b', 'endpoint' => 'http://rustfs.test:9000', 'use_path_style_endpoint' => true, 'throw' => false],
        ]);
    }

    public function test_serve_do_disco_com_os_cabecalhos_de_seguranca(): void
    {
        $this->localDisk();
        Http::fake();

        $response = $this->actingAs($this->me)->get(route('midia', $this->media()));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'audio/ogg');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        Http::assertNothingSent();
    }

    public function test_range_do_disco_devolve_206_invalido_serve_inteiro_e_fora_do_arquivo_416(): void
    {
        $this->localDisk();
        $message = $this->media();

        $partial = $this->actingAs($this->me)->get(route('midia', $message), ['Range' => 'bytes=0-3']);
        $partial->assertStatus(206);
        $partial->assertHeader('Content-Range', 'bytes 0-3/10');
        $this->assertSame('0123', $partial->streamedContent());

        // Range malformado é ignorado (RFC 9110) e o arquivo vai inteiro.
        $whole = $this->actingAs($this->me)->get(route('midia', $message), ['Range' => 'bytes=abc']);
        $whole->assertOk();
        $this->assertSame('0123456789', $whole->streamedContent());

        // Range que começa depois do fim: 416 com o tamanho (RFC 9110, Symfony 8.2.2+), como o bucket (S3) já responde.
        $outside = $this->actingAs($this->me)->get(route('midia', $message), ['Range' => 'bytes=100-']);
        $outside->assertStatus(416);
        $outside->assertHeader('Content-Range', 'bytes */10');
    }

    public function test_arquivo_purgado_da_404_mesmo_com_referencia_no_waha(): void
    {
        $this->localDisk();
        Http::fake(['*' => Http::response('DADOS', 200)]);

        $this->actingAs($this->me)->get(route('midia', $this->media(['media_purged_at' => now(), 'media_path' => null, 'media_ref' => 'abc.ogg'])))->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_copia_que_sumiu_do_disco_cai_no_waha(): void
    {
        $this->localDisk();
        Http::fake(['*/api/files/main/abc.ogg' => Http::response('DADOS', 200, ['Content-Type' => 'audio/ogg'])]);

        $response = $this->actingAs($this->me)->get(route('midia', $this->media(['media_path' => 'inbound/1/2026/11/sumiu.ogg', 'media_ref' => 'abc.ogg'])));

        $response->assertOk();
        $this->assertSame('DADOS', $response->streamedContent());
    }

    public function test_s3_repassa_o_range_e_o_status_do_endpoint_interno(): void
    {
        $this->s3Disk();
        Http::fake(['rustfs.test*' => Http::response('0123', 206, ['Content-Range' => 'bytes 0-3/10', 'Content-Length' => '4'])]);

        $response = $this->actingAs($this->me)->get(route('midia', $this->media()), ['Range' => 'bytes=0-3']);

        $response->assertStatus(206);
        $response->assertHeader('Content-Range', 'bytes 0-3/10');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('0123', $response->streamedContent());
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'rustfs.test') && $r->header('Range') === ['bytes=0-3']);
    }

    /** @return array<string, array{int, int}> resposta do bucket, resposta ao navegador */
    public static function respostasDoBucket(): array
    {
        return ['arquivo inteiro' => [200, 200], 'trecho fora do arquivo' => [416, 416]];
    }

    #[DataProvider('respostasDoBucket')]
    public function test_s3_responde_sem_passar_pelo_waha(int $bucket, int $expected): void
    {
        $this->s3Disk();
        $options = [];
        Http::fake(['rustfs.test*' => function (Request $request, array $sent) use (&$options, $bucket) {
            $options = $sent;

            return Http::response('DADOS', $bucket);
        }]);

        $response = $this->actingAs($this->me)->get(route('midia', $this->media(['media_ref' => 'abc.ogg'])));

        $response->assertStatus($expected);
        $this->assertSame('DADOS', $response->streamedContent());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => ! $r->hasHeader('Range'));
        // Em stream: um vídeo grande não pode ir inteiro para a memória do PHP.
        $this->assertTrue($options['stream']);
    }

    public function test_a_url_do_bucket_vale_cinco_minutos(): void
    {
        $this->s3Disk();
        Http::fake(['rustfs.test*' => Http::response('DADOS')]);

        $this->actingAs($this->me)->get(route('midia', $this->media()))->assertOk();

        Http::assertSent(function (Request $r): bool {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

            // A assinatura usa o relógio real: a virada do segundo pode descontar 1.
            return in_array($query['X-Amz-Expires'], ['299', '300'], true);
        });
    }

    /** @return array<string, array{?string, string}> */
    public static function nomesDoAnexo(): array
    {
        return ['com nome' => ['nota.html', "filename*=utf-8''nota.html"], 'sem nome' => [null, 'filename=arquivo']];
    }

    #[DataProvider('nomesDoAnexo')]
    public function test_tipo_que_nao_abre_na_tela_baixa_com_o_nome_do_arquivo(?string $name, string $filename): void
    {
        $this->localDisk();

        $response = $this->actingAs($this->me)->get(route('midia', $this->media(['media_mime' => 'text/html', 'media_name' => $name])));

        $response->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringContainsString($filename, (string) $response->headers->get('Content-Disposition'));
    }

    public function test_s3_sem_nome_de_arquivo_tambem_baixa(): void
    {
        $this->s3Disk();
        Http::fake(['rustfs.test*' => Http::response('DADOS')]);

        $response = $this->actingAs($this->me)->get(route('midia', $this->media(['media_mime' => 'text/html', 'media_name' => null])));

        $response->assertOk();
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_arquivo_grande_nao_para_no_limite_de_tempo_do_php(): void
    {
        $this->s3Disk();
        Http::fake(['rustfs.test*' => Http::response('DADOS')]);
        $response = $this->actingAs($this->me)->get(route('midia', $this->media()));
        set_time_limit(300);

        $response->streamedContent();

        $this->assertSame('0', ini_get('max_execution_time'));
    }

    public function test_s3_sem_o_objeto_cai_no_waha(): void
    {
        $this->s3Disk();
        Http::fake([
            'rustfs.test*' => Http::response('<Error/>', 404),
            '*/api/files/main/abc.ogg' => Http::response('DADOS', 200, ['Content-Type' => 'audio/ogg']),
        ]);

        $response = $this->actingAs($this->me)->get(route('midia', $this->media(['media_ref' => 'abc.ogg'])));

        $response->assertOk();
        $this->assertSame('DADOS', $response->streamedContent());
    }

    public function test_quem_nao_ve_o_ticket_leva_403_sem_tocar_no_disco(): void
    {
        $this->s3Disk();
        Http::fake();
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('midia', $this->media()))->assertForbidden();

        Http::assertNothingSent();
    }
}
