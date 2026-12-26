<?php

namespace Tests\Unit;

use App\Services\Google\GoogleBatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_keys;

class GoogleBatchTest extends TestCase
{
    public function test_erro_permanente_vira_null(): void
    {
        $this->assertSame(['people/c1' => null], GoogleBatch::parse([['status' => ['code' => 5], 'requestedResourceName' => 'people/c1']]));
    }

    public function test_erro_passageiro_fica_fora(): void
    {
        foreach ([4, 8, 13, 14] as $code) {
            $this->assertSame([], GoogleBatch::parse([['status' => ['code' => $code], 'requestedResourceName' => 'people/c1']]), "code $code");
        }
    }

    public function test_http_status_obsoleto(): void
    {
        foreach ([404, 499] as $http) {
            $this->assertSame(['people/c1' => null], GoogleBatch::parse([['httpStatusCode' => $http, 'requestedResourceName' => 'people/c1']]), "http $http");
        }

        foreach ([429, 500] as $http) {
            $this->assertSame([], GoogleBatch::parse([['httpStatusCode' => $http, 'requestedResourceName' => 'people/c1']]), "http $http");
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function itensOk(): array
    {
        return [
            'status vazio' => [['status' => []]],
            'http 200' => [['httpStatusCode' => 200]],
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

    public function test_resposta_que_nao_e_lista_nao_tem_itens(): void
    {
        $this->assertSame([], GoogleBatch::parse(null));
    }

    public function test_pessoa_sem_resource_name_vira_null(): void
    {
        $this->assertSame(['people/c1' => null], GoogleBatch::parse([['status' => ['code' => 0], 'requestedResourceName' => 'people/c1', 'person' => ['names' => []]]]));
    }

    public function test_item_ok_sem_pessoa_vira_null(): void
    {
        $this->assertSame(['people/c1' => null], GoogleBatch::parse([['status' => ['code' => 0], 'requestedResourceName' => 'people/c1']]));
    }
}
