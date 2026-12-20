<?php

namespace Tests\Unit;

use App\Support\AccentFold;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function preg_match;

class AccentFoldTest extends TestCase
{
    /** O PostgreSQL e o destaque da tela precisam concordar: o que a busca acha, a tela destaca. */
    public function test_cada_letra_acentuada_vale_pela_letra_sem_acento_no_banco_e_no_destaque(): void
    {
        $pares = [
            'a' => ['á', 'à', 'â', 'ã', 'ä', 'Á', 'À', 'Â', 'Ã', 'Ä'],
            'e' => ['é', 'è', 'ê', 'ë', 'É', 'È', 'Ê', 'Ë'],
            'i' => ['í', 'ì', 'î', 'ï', 'Í', 'Ì', 'Î', 'Ï'],
            'o' => ['ó', 'ò', 'ô', 'õ', 'ö', 'Ó', 'Ò', 'Ô', 'Õ', 'Ö'],
            'u' => ['ú', 'ù', 'û', 'ü', 'Ú', 'Ù', 'Û', 'Ü'],
            'c' => ['ç', 'Ç'],
            'n' => ['ñ', 'Ñ'],
        ];

        foreach ($pares as $letra => $acentuadas) {
            foreach ($acentuadas as $acentuada) {
                $this->assertSame($letra, DB::scalar('select '.AccentFold::sql('?'), [$acentuada]), $acentuada);
                $this->assertSame(1, preg_match('/^'.AccentFold::pattern($letra).'$/iu', $acentuada), $acentuada);
                $this->assertSame(1, preg_match('/^'.AccentFold::pattern($acentuada).'$/iu', $letra), $acentuada);
            }
        }
    }

    /** @return array<string, array{string, string, bool}> */
    public static function termos(): array
    {
        return [
            'letras diferentes não casam' => ['ana', 'ena', false],
            'ponto vale como texto' => ['a.', 'ab', false],
            'barra vale como texto' => ['a/c', 'á/ç', true],
            'a mesma letra repetida' => ['aa', 'áÃ', true],
        ];
    }

    #[DataProvider('termos')]
    public function test_o_resto_do_termo_vale_como_texto(string $term, string $text, bool $matches): void
    {
        $this->assertSame($matches ? 1 : 0, preg_match('/^'.AccentFold::pattern($term).'$/iu', $text));
    }
}
