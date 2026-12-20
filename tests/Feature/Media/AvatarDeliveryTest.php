<?php

namespace Tests\Feature\Media;

use App\Jobs\SyncContactPhotoJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Media\AvatarImage;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function basename;
use function imagecolorallocate;
use function imagecreatetruecolor;
use function imagefill;
use function imagejpeg;
use function imagepng;
use function ob_get_clean;
use function ob_start;
use function sha1;
use function str_repeat;
use function substr;

class AvatarDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config()->string('media.disk'));
    }

    private function png(int $r = 200): string
    {
        $image = imagecreatetruecolor(40, 40);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $r, 30, 30));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function webp(int $r = 200): string
    {
        return (new AvatarImage)->fromBinary($this->png($r), 64);
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(40, 40);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    public function test_foto_exige_login(): void
    {
        $user = User::factory()->create();
        $user->setAvatar($this->webp());

        $this->get(route('avatar', ['users', $user->id]))->assertRedirect(route('login'));
    }

    public function test_logo_e_publico(): void
    {
        $webp = $this->webp();
        CompanySettings::setLogo($webp);

        $response = $this->get(route('logo'))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));

        $this->assertSame($webp, $this->get(route('logo'))->streamedContent());
    }

    public function test_logo_ausente_devolve_404(): void
    {
        $this->get(route('logo'))->assertNotFound();
    }

    public function test_foto_com_cabecalhos_de_cache_e_etag(): void
    {
        $viewer = User::factory()->create();
        $user = User::factory()->create();
        $user->setAvatar($this->webp());

        $first = $this->actingAs($viewer)->get($user->avatarUrl());

        $first->assertOk();
        $this->assertSame('immutable, max-age=31536000, private', $first->headers->get('Cache-Control'));

        $etag = (string) $first->headers->get('ETag');
        $this->assertSame('"'.basename((string) $user->avatar_path, '.webp').'"', $etag);
        $this->actingAs($viewer)->get($user->avatarUrl(), ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_url_com_versao_velha_serve_a_imagem_atual(): void
    {
        $viewer = User::factory()->create();
        $user = User::factory()->create();
        $user->setAvatar($this->webp());

        $this->actingAs($viewer)->get(route('avatar', ['users', $user->id, 'v' => 'antiga']))->assertOk();
    }

    public function test_sem_foto_devolve_404(): void
    {
        $viewer = User::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($viewer)->get(route('avatar', ['users', $user->id]))->assertNotFound();
        $this->actingAs($viewer)->get(route('avatar', ['contacts', Contact::factory()->create()->id]))->assertNotFound();
    }

    public function test_trocar_a_foto_apaga_o_objeto_antigo_e_muda_a_versao(): void
    {
        $user = User::factory()->create();
        $user->setAvatar($this->webp(10));
        $oldPath = (string) $user->avatar_path;
        $oldVersion = $user->avatar_version;

        $user->setAvatar($this->webp(240));

        Storage::disk(config()->string('media.disk'))->assertMissing($oldPath);
        Storage::disk(config()->string('media.disk'))->assertExists((string) $user->avatar_path);
        $this->assertNotSame($oldVersion, $user->avatar_version);
        $this->assertMatchesRegularExpression('#^avatars/users/[0-9a-z]{26}\.webp$#', (string) $user->avatar_path);
    }

    public function test_a_versao_e_o_inicio_do_hash_do_conteudo(): void
    {
        $webp = $this->webp();
        $user = User::factory()->create();

        $user->setAvatar($webp);

        $this->assertSame(substr(sha1($webp), 0, 10), $user->avatar_version);
    }

    public function test_foto_registrada_sem_objeto_no_disco_devolve_404(): void
    {
        $user = User::factory()->create();
        $user->setAvatar($this->webp());
        Storage::disk(config()->string('media.disk'))->delete((string) $user->avatar_path);

        $this->actingAs(User::factory()->create())->get($user->avatarUrl())->assertNotFound();
    }

    public function test_remover_a_foto_apaga_o_objeto_e_zera_as_colunas(): void
    {
        $user = User::factory()->create();
        $user->setAvatar($this->webp());
        $path = (string) $user->avatar_path;

        $user->clearAvatar();

        Storage::disk(config()->string('media.disk'))->assertMissing($path);
        $this->assertNull($user->fresh()?->avatar_path);
        $this->assertNull($user->avatarUrl());
    }

    public function test_tipo_invalido_na_rota_devolve_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/avatares/grupos/1')->assertNotFound();
    }

    public function test_foto_de_contato_e_repassada_sem_gravar_no_disco(): void
    {
        $body = $this->jpeg();
        Http::fake(['https://pps.whatsapp.net/*' => Http::response($body, 200, ['Content-Type' => 'image/jpeg'])]);
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1', 'avatar_checked_at' => now()]);

        $response = $this->actingAs(User::factory()->create())->get($contact->avatarUrl());

        $response->assertOk();
        $this->assertSame($body, $response->getContent());
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=86400', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], Storage::disk(config()->string('media.disk'))->allFiles());
    }

    public function test_foto_de_contato_com_cdn_403_devolve_404_e_enfileira_nova_busca(): void
    {
        Queue::fake();
        Http::fake(['https://pps.whatsapp.net/*' => Http::response('', 403)]);
        $channel = Channel::factory()->create();
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1']);
        Ticket::factory()->create(['contact_id' => $contact->id, 'channel_id' => $channel->id]);

        $this->actingAs(User::factory()->create())->get($contact->avatarUrl())->assertNotFound();

        Queue::assertPushed(SyncContactPhotoJob::class, fn (SyncContactPhotoJob $job): bool => $job->contactId === $contact->id && $job->channelId === $channel->id);
        // A URL vencida sai da tela de uma vez: nada de pedir a mesma imagem de novo a cada renderização.
        $this->assertNull($contact->fresh()?->avatar_url);
    }

    public function test_cdn_fora_do_ar_devolve_404_e_mantem_a_url_do_contato(): void
    {
        Http::fake(['https://pps.whatsapp.net/*' => fn () => throw new ConnectionException('tempo esgotado')]);
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1']);

        $this->actingAs(User::factory()->create())->get($contact->avatarUrl())->assertNotFound();

        // Falha de rede não prova que a URL venceu: ela fica para a próxima tentativa.
        $this->assertSame('https://pps.whatsapp.net/v/t61/foto.jpg?sig=1', $contact->fresh()?->avatar_url);
    }

    public function test_url_vencida_devolvida_de_novo_pelo_waha_nao_vira_laco_de_jobs(): void
    {
        Queue::fake();
        Http::fake(['https://pps.whatsapp.net/*' => Http::response('', 403)]);
        $channel = Channel::factory()->create();
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1']);
        Ticket::factory()->create(['contact_id' => $contact->id, 'channel_id' => $channel->id]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->get($contact->avatarUrl())->assertNotFound();
        // O WAHA guarda a URL por 24 h e devolve a mesma, já vencida: o job a grava de novo e a tela pede outra vez.
        Contact::query()->whereKey($contact->id)->update(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1']);
        $this->actingAs($viewer)->get((string) $contact->fresh()?->avatarUrl())->assertNotFound();

        Queue::assertPushed(SyncContactPhotoJob::class, 1);
    }

    public function test_foto_de_contato_com_content_length_acima_do_limite_e_recusada(): void
    {
        Http::fake(['https://pps.whatsapp.net/*' => Http::response('pequeno', 200, ['Content-Type' => 'image/jpeg', 'Content-Length' => '3000000'])]);
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/enorme.jpg']);

        $this->actingAs(User::factory()->create())->get($contact->avatarUrl())->assertNotFound();
    }

    public function test_foto_de_contato_recusa_http_texto_e_arquivo_grande(): void
    {
        $viewer = User::factory()->create();

        $http = Contact::factory()->create(['avatar_url' => 'http://pps.whatsapp.net/foto.jpg']);
        $this->actingAs($viewer)->get($http->avatarUrl())->assertNotFound();
        Http::assertNothingSent();

        Http::fake(['https://pps.whatsapp.net/texto' => Http::response('nao sou imagem', 200, ['Content-Type' => 'text/html'])]);
        $text = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/texto']);
        $this->actingAs($viewer)->get($text->avatarUrl())->assertNotFound();

        Http::fake(['https://pps.whatsapp.net/grande' => Http::response(str_repeat('a', 2_100_000), 200, ['Content-Type' => 'image/jpeg'])]);
        $big = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/grande']);
        $this->actingAs($viewer)->get($big->avatarUrl())->assertNotFound();
    }

    public function test_foto_de_contato_so_e_buscada_no_cdn_do_whatsapp(): void
    {
        Http::fake();
        $viewer = User::factory()->create();

        foreach (['https://169.254.169.254/latest', 'https://redis.interno/x.jpg', 'https://pps.whatsapp.net.atacante.com/x.jpg', 'https://whatsapp.net@10.0.0.1/x.jpg'] as $url) {
            $contact = Contact::factory()->create(['avatar_url' => $url]);
            $this->actingAs($viewer)->get($contact->avatarUrl())->assertNotFound();
        }

        Http::assertNothingSent();
    }

    /** @return array<string, array{int, bool}> */
    public static function upstreamStatuses(): array
    {
        return [
            '403' => [403, true], '404' => [404, true], '410' => [410, true],
            '405' => [405, false], '409' => [409, false], '411' => [411, false],
        ];
    }

    #[DataProvider('upstreamStatuses')]
    public function test_so_403_404_e_410_do_cdn_tiram_a_url_vencida_do_contato(int $status, bool $expires): void
    {
        Queue::fake();
        Http::fake(['https://pps.whatsapp.net/*' => Http::response('', $status)]);
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1']);

        $this->actingAs(User::factory()->create())->get($contact->avatarUrl())->assertNotFound();

        $this->assertSame($expires ? null : 'https://pps.whatsapp.net/v/t61/foto.jpg?sig=1', $contact->fresh()?->avatar_url);
    }

    public function test_tipo_do_cdn_com_maiusculas_espacos_e_parametros_e_normalizado(): void
    {
        $body = $this->jpeg();
        Http::fake(['https://pps.whatsapp.net/*' => Http::response($body, 200, ['Content-Type' => 'Image/JPEG ; charset=binary'])]);
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg']);

        $response = $this->actingAs(User::factory()->create())->get($contact->avatarUrl());

        $response->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    /** @return array<string, array{string, int, array<string, string>, bool}> */
    public static function upstreamSizes(): array
    {
        return [
            'cabeçalho no teto' => ['pequeno', 200, ['Content-Length' => '2097152'], true],
            'cabeçalho 1 byte acima' => ['pequeno', 404, ['Content-Length' => '2097153'], false],
            'cabeçalho ilegível vale pelo corpo' => ['pequeno', 200, ['Content-Length' => 'abc'], true],
            'corpo no teto' => [str_repeat('a', 2_097_152), 200, [], true],
            'corpo 1 byte acima' => [str_repeat('a', 2_097_153), 404, [], false],
        ];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('upstreamSizes')]
    public function test_tamanho_da_foto_do_cdn_vale_nos_dois_lados_do_teto(string $body, int $status, array $headers, bool $served): void
    {
        Http::fake(['https://pps.whatsapp.net/*' => Http::response($body, 200, ['Content-Type' => 'image/jpeg', ...$headers])]);
        $contact = Contact::factory()->create(['avatar_url' => 'https://pps.whatsapp.net/v/t61/foto.jpg']);

        $response = $this->actingAs(User::factory()->create())->get($contact->avatarUrl());

        $response->assertStatus($status);
        $this->assertSame($served, $response->getContent() === $body);
    }

    public function test_host_do_cdn_em_maiusculas_e_aceito_mas_usuario_porta_e_http_nao(): void
    {
        Http::fake(['*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg'])]);
        $viewer = User::factory()->create();

        $ok = Contact::factory()->create(['avatar_url' => 'https://PPS.WhatsApp.NET/v/t61/foto.jpg']);
        $this->actingAs($viewer)->get($ok->avatarUrl())->assertOk();
        Http::assertSentCount(1);

        foreach (['https://usuario@pps.whatsapp.net/foto.jpg', 'https://pps.whatsapp.net:8443/foto.jpg', 'http://pps.whatsapp.net/foto.jpg'] as $url) {
            $contact = Contact::factory()->create(['avatar_url' => $url]);
            $this->actingAs($viewer)->get($contact->avatarUrl())->assertNotFound();
        }

        Http::assertSentCount(1);
    }

    public function test_etag_fraco_e_lista_de_etags_tambem_dao_304(): void
    {
        $viewer = User::factory()->create();
        $user = User::factory()->create();
        $user->setAvatar($this->webp());
        $etag = (string) $this->actingAs($viewer)->get($user->avatarUrl())->headers->get('ETag');

        foreach (['W/'.$etag, '"outro", W/'.$etag] as $header) {
            $this->actingAs($viewer)->get($user->avatarUrl(), ['If-None-Match' => $header])->assertStatus(304);
        }

        // `*` fica sem 304 de propósito: 200 com o corpo é resposta válida e não serve objeto que sumiu do disco.
        $this->actingAs($viewer)->get($user->avatarUrl(), ['If-None-Match' => '*'])->assertOk();
    }

    public function test_logo_so_e_imutavel_com_a_versao_atual(): void
    {
        CompanySettings::setLogo($this->webp());

        $this->assertStringContainsString('immutable', (string) $this->get((string) CompanySettings::logoUrl())->headers->get('Cache-Control'));

        $semVersao = (string) $this->get(route('logo'))->assertOk()->headers->get('Cache-Control');
        $this->assertSame('no-cache, public', $semVersao);
        $this->assertStringNotContainsString('immutable', $semVersao);
    }
}
