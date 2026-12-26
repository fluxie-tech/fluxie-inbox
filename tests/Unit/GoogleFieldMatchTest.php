<?php

namespace Tests\Unit;

use App\Services\Google\GoogleFieldMatch;
use App\Services\Google\GooglePerson;
use PHPUnit\Framework\TestCase;

use function str_repeat;

class GoogleFieldMatchTest extends TestCase
{
    private function google(string $name): GooglePerson
    {
        return GooglePerson::fromApi([
            'resourceName' => 'people/c1', 'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c1', 'etag' => 'E1']]],
            'names' => [['displayName' => $name, 'metadata' => ['source' => ['type' => 'CONTACT', 'id' => 'c1'], 'primary' => true]]],
        ]);
    }

    /** @return array<string, mixed> */
    private function app(string $name): array
    {
        return ['names' => [['unstructuredName' => $name]]];
    }

    public function test_nome_do_google_maior_que_120_guardado_cortado_conta_como_igual(): void
    {
        $long = str_repeat('á', 120).'bcd';

        $this->assertTrue(GoogleFieldMatch::same('names', $this->app(str_repeat('á', 120)), $this->google($long)));
    }

    public function test_campo_que_o_app_nao_tem_nunca_conta_como_igual(): void
    {
        $semNome = GooglePerson::fromApi(['resourceName' => 'people/c1', 'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c1', 'etag' => 'E1']]]]);

        $this->assertFalse(GoogleFieldMatch::same('names', [], $semNome));
        $this->assertFalse(GoogleFieldMatch::same('names', $this->app(str_repeat('a', 120)), $semNome));
        $this->assertFalse(GoogleFieldMatch::same('biographies', ['biographies' => [['value' => 'x']]], $semNome));
    }

    public function test_nome_diferente_ou_curto_demais_nao_conta_como_igual(): void
    {
        $this->assertFalse(GoogleFieldMatch::same('names', $this->app(str_repeat('a', 119)), $this->google(str_repeat('a', 119).'bcd')));
        $this->assertFalse(GoogleFieldMatch::same('names', $this->app(str_repeat('b', 120)), $this->google(str_repeat('a', 120).'bcd')));
        $this->assertTrue(GoogleFieldMatch::same('names', $this->app('Ana'), $this->google('Ana')));
    }
}
