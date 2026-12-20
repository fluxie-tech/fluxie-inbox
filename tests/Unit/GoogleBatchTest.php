<?php

namespace Tests\Unit;

use App\Services\Google\GoogleBatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_combine;
use function array_keys;
use function array_map;

class GoogleBatchTest extends TestCase
{
    /** @return array<string, array{int}> */
    public static function permanentes(): array
    {
        return array_combine(array_map(fn (int $c): string => "code $c", [3, 5, 6, 7, 9, 11, 12, 15, 16]), array_map(fn (int $c): array => [$c], [3, 5, 6, 7, 9, 11, 12, 15, 16]));
    }

    /** @return array<string, array{int}> */
    public static function passageiros(): array
    {
        return array_combine(array_map(fn (int $c): string => "code $c", [1, 2, 4, 8, 10, 13, 14]), array_map(fn (int $c): array => [$c], [1, 2, 4, 8, 10, 13, 14]));
    }

    #[DataProvider('permanentes')]
    public function test_erro_permanente_vira_null(int $code): void
    {
        $this->assertSame(['people/c1' => null], GoogleBatch::parse([['status' => ['code' => $code], 'requestedResourceName' => 'people/c1']]));
    }

    #[DataProvider('passageiros')]
    public function test_erro_passageiro_fica_fora(int $code): void
    {
        $this->assertSame([], GoogleBatch::parse([['status' => ['code' => $code], 'requestedResourceName' => 'people/c1']]));
    }

    public function test_http_status_obsoleto(): void
    {
        foreach ([404, 400, 403, 499] as $http) {
            $this->assertSame(['people/c1' => null], GoogleBatch::parse([['httpStatusCode' => $http, 'requestedResourceName' => 'people/c1']]), "http $http");
        }

        foreach ([429, 500, 503] as $http) {
            $this->assertSame([], GoogleBatch::parse([['httpStatusCode' => $http, 'requestedResourceName' => 'people/c1']]), "http $http");
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function itensOk(): array
    {
        return [
            'status vazio' => [['status' => []]],
            'status 0' => [['status' => ['code' => 0]]],
            'http 200' => [['httpStatusCode' => 200]],
            'sem status nem http' => [[]],
        ];
    }

    /** @param  array<string, mixed>  $item */
    #[DataProvider('itensOk')]
    public function test_item_ok_traz_a_pessoa(array $item): void
    {
        $found = GoogleBatch::parse([$item + ['requestedResourceName' => 'people/c1', 'person' => ['resourceName' => 'people/c9']]]);

        $this->assertSame(['people/c1'], array_keys($found));
        $this->assertSame('people/c9', $found['people/c1']?->resourceName);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function erroIlegivelOuPassageiro(): array
    {
        return [
            'código que não é número' => [['status' => ['code' => '5']]],
            'http 429' => [['httpStatusCode' => 429]],
            'http 500' => [['httpStatusCode' => 500]],
            'http que não é número' => [['httpStatusCode' => '400']],
        ];
    }

    /** @param  array<string, mixed>  $item */
    #[DataProvider('erroIlegivelOuPassageiro')]
    public function test_erro_ilegivel_ou_passageiro_fica_fora(array $item): void
    {
        $this->assertSame([], GoogleBatch::parse([$item + ['requestedResourceName' => 'people/c1']]));
    }

    public function test_resposta_que_nao_e_lista_nao_tem_itens(): void
    {
        $this->assertSame([], GoogleBatch::parse(null));
        $this->assertSame([], GoogleBatch::parse('texto'));
    }

    public function test_pessoa_sem_resource_name_vira_null(): void
    {
        $this->assertSame(['people/c1' => null], GoogleBatch::parse([['status' => ['code' => 0], 'requestedResourceName' => 'people/c1', 'person' => ['names' => []]]]));
    }

    public function test_item_sem_nome_pedido_e_ignorado(): void
    {
        $this->assertSame(['people/c2' => null], GoogleBatch::parse(['texto', ['status' => ['code' => 5]], ['status' => ['code' => 5], 'requestedResourceName' => 'people/c2']]));
    }

    public function test_item_ok_sem_pessoa_vira_null(): void
    {
        $this->assertSame(['people/c1' => null], GoogleBatch::parse([['status' => ['code' => 0], 'requestedResourceName' => 'people/c1']]));
    }
}
