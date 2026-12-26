<?php

namespace Tests\Feature\Services;

use App\Models\Channel;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaContacts;
use App\Services\Waha\WahaRequestException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WahaContactsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    private function waha(): WahaContacts
    {
        return new WahaContacts(new WahaClient(Channel::factory()->create(['waha_session' => 'main'])));
    }

    /** @return array<string, array{array<string, mixed>, ?array{chatId: string, pn: ?string}}> */
    public static function lookups(): array
    {
        return [
            'não tem conta' => [['numberExists' => false], null],
            'completo' => [['numberExists' => true, 'chatId' => '123@lid', 'pn' => '5516997524950@c.us'], ['chatId' => '123@lid', 'pn' => '5516997524950@c.us']],
            'sem chatId usa o telefone' => [['numberExists' => true], ['chatId' => '5516997524950@c.us', 'pn' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  ?array{chatId: string, pn: ?string}  $expected
     */
    #[DataProvider('lookups')]
    public function test_lookup_devolve_chat_e_telefone_ou_nulo(array $body, ?array $expected): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response($body)]);

        $this->assertSame($expected, $this->waha()->lookup('+55 (16) 99752-4950@c.us'));
        Http::assertSent(fn ($request): bool => $request['phone'] === '5516997524950' && $request['session'] === 'main' && $request->hasHeader('X-Api-Key', 'test-key'));
    }

    public function test_erro_do_waha_no_lookup_sobe_a_excecao(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->waha()->lookup('5516997524950@c.us');
    }

    /** @return array<string, array{int, mixed, ?string}> */
    public static function lidAnswers(): array
    {
        return [
            'telefone' => [200, ['pn' => '5516997524950@c.us'], '5516997524950@c.us'],
            'pn vazio' => [200, ['pn' => ''], null],
            'não conhecido' => [404, ['message' => 'x'], null],
        ];
    }

    /** @param  array<string, mixed>  $body */
    #[DataProvider('lidAnswers')]
    public function test_telefone_por_tras_do_lid(int $status, array $body, ?string $expected): void
    {
        Http::fake(['*/api/main/lids/*' => Http::response($body, $status)]);

        $this->assertSame($expected, $this->waha()->phoneForLid('123@lid'));
        Http::assertSent(fn ($request): bool => $request->url() === 'http://waha.test:3000/api/main/lids/123%40lid');
    }

    public function test_erro_do_waha_no_lid_sobe_a_excecao(): void
    {
        Http::fake(['*/api/main/lids/*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->waha()->phoneForLid('123@lid');
    }

    /** @return array<string, array{int, mixed, array{agenda: ?string, push: ?string}}> */
    public static function nameAnswers(): array
    {
        return [
            'com espaços nas pontas' => [200, ['name' => '  Maria ', 'pushname' => ' Mari  '], ['agenda' => 'Maria', 'push' => 'Mari']],
            'vazios e ausentes' => [200, ['name' => ''], ['agenda' => null, 'push' => null]],
            'contato desconhecido' => [404, ['message' => 'x'], ['agenda' => null, 'push' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array{agenda: ?string, push: ?string}  $expected
     */
    #[DataProvider('nameAnswers')]
    public function test_nomes_do_contato(int $status, array $body, array $expected): void
    {
        Http::fake(['*/api/contacts?*' => Http::response($body, $status)]);

        $this->assertSame($expected, $this->waha()->contactNames('5516997524950@c.us'));
        Http::assertSent(fn ($request): bool => $request['contactId'] === '5516997524950@c.us' && $request['session'] === 'main');
    }

    public function test_erro_do_waha_nos_nomes_sobe_a_excecao(): void
    {
        Http::fake(['*/api/contacts?*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        $this->waha()->contactNames('5516997524950@c.us');
    }
}
