<?php

namespace Tests\Unit;

use App\Services\Inbox\Mp4Size;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function file_put_contents;
use function pack;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/** Com o Laravel no ar, o aviso do unpack() vira ErrorException: é assim que a produção o vê. */
class Mp4SizeTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function arquivosTortos(): array
    {
        $head = pack('N', 1).'free';

        return [
            'caixa de 64 bits sem o tamanho' => [$head],
            'caixa de 64 bits com o tamanho cortado' => [$head.'abc'],
        ];
    }

    #[DataProvider('arquivosTortos')]
    public function test_arquivo_que_termina_num_cabecalho_de_64_bits_cortado_nao_tem_medida(string $bytes): void
    {
        $path = tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($path, $bytes);

        try {
            $this->assertNull(Mp4Size::of($path));
        } finally {
            unlink($path);
        }
    }
}
