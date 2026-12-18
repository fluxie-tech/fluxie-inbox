<?php

namespace Tests\Unit;

use App\Support\FluxAppearanceHash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function base64_encode;
use function hash;

class FluxAppearanceHashTest extends TestCase
{
    public function test_hash_e_o_sha256_do_conteudo_do_script(): void
    {
        $this->assertSame(
            'sha256-'.base64_encode(hash('sha256', 'alert(1)', true)),
            FluxAppearanceHash::fromHtml('<div><script nonce="x">alert(1)</script></div>'),
        );
    }

    /** @return array<string, array{mixed}> */
    public static function semScript(): array
    {
        return ['html sem script' => ['<div></div>'], 'nao e texto' => [null]];
    }

    #[DataProvider('semScript')]
    public function test_sem_script_inline_recusa_em_vez_de_liberar_a_csp(mixed $html): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('O Flux não imprime mais um script inline em @fluxAppearance; revisar a CSP.');

        FluxAppearanceHash::fromHtml($html);
    }
}
