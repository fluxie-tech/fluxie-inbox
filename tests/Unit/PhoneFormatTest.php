<?php

namespace Tests\Unit;

use App\Support\PhoneFormat;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function file_get_contents;
use function is_string;
use function json_decode;
use function json_encode;

class PhoneFormatTest extends TestCase
{
    /** @return array<string, array{string|null, string}> */
    public static function exibicoes(): array
    {
        return [
            'doze dígitos que não são do Brasil' => ['441234567890@c.us', '+441234567890'],
            'começa em 55 mas é curto' => ['55123456789@c.us', '+55123456789'],
            'sem telefone (so lid)' => [null, 'Número oculto pelo WhatsApp'],
        ];
    }

    #[DataProvider('exibicoes')]
    public function test_display(?string $waId, string $esperado): void
    {
        $this->assertSame($esperado, PhoneFormat::display($waId));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function variantes(): array
    {
        return [
            'celular com nono dígito' => ['5516997524950@c.us', ['5516997524950@c.us', '551697524950@c.us']],
            'celular antigo sem o nono dígito' => ['551697524950@c.us', ['551697524950@c.us', '5516997524950@c.us']],
            'fixo não ganha variante' => ['551633334444@c.us', ['551633334444@c.us']],
            'outro país' => ['14155550100@c.us', ['14155550100@c.us']],
            'texto antes do número com nono dígito' => ['95516997524950@c.us', ['95516997524950@c.us']],
            'texto depois do número com nono dígito' => ['55169975249501@c.us', ['55169975249501@c.us']],
            'texto antes do celular antigo' => ['9551687524950@c.us', ['9551687524950@c.us']],
            'texto depois do celular antigo' => ['5516875249501@c.us', ['5516875249501@c.us']],
        ];
    }

    /** @param  list<string>  $esperado */
    #[DataProvider('variantes')]
    public function test_variants(string $waId, array $esperado): void
    {
        $this->assertSame($esperado, PhoneFormat::variants($waId));
    }

    /**
     * Amostras compartilhadas com o aviso ao vivo do navegador (tests/js/phone-hint.test.mjs): o veredito e o "como fica" têm de bater.
     *
     * @return array<string, array{string, string|null, string|null}>
     */
    public static function amostras(): array
    {
        $cases = [];
        $samples = Arr::array(['lista' => json_decode((string) file_get_contents(__DIR__.'/../js/fixtures/phone-samples.json'), true)], 'lista');

        foreach (array_keys($samples) as $i) {
            $waId = Arr::get($samples, "{$i}.waId");
            $shown = Arr::get($samples, "{$i}.shown");
            $input = Arr::string($samples, "{$i}.input");
            $cases[(string) json_encode($input)] = [$input, is_string($waId) ? $waId : null, is_string($shown) ? $shown : null];
        }

        return $cases;
    }

    #[DataProvider('amostras')]
    public function test_amostras_do_aviso_ao_vivo(string $entrada, ?string $waId, ?string $mostrado): void
    {
        $this->assertSame($waId, PhoneFormat::toWaId($entrada));
        $this->assertSame($mostrado, $waId === null ? null : PhoneFormat::display($waId));
    }
}
