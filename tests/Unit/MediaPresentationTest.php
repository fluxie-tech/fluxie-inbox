<?php

namespace Tests\Unit;

use App\Support\MediaPresentation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Como a mídia aparece: o tipo, a etiqueta do ícone e o tamanho legível. */
class MediaPresentationTest extends TestCase
{
    public function test_tipo_por_mime(): void
    {
        $this->assertSame('sticker', MediaPresentation::kind('image/webp'));
        $this->assertSame('image', MediaPresentation::kind('image/jpeg'));
        $this->assertSame('video', MediaPresentation::kind('video/mp4'));
        $this->assertSame('audio', MediaPresentation::kind('audio/ogg'));
        $this->assertSame('document', MediaPresentation::kind('application/pdf'));
        $this->assertSame('document', MediaPresentation::kind(null));
    }

    public function test_extensao_pelo_nome_e_depois_pelo_mime(): void
    {
        $this->assertSame('DOCX', MediaPresentation::extension('COTAÇÃO FLUXIE.docx', null));
        $this->assertSame('XLSX', MediaPresentation::extension('planilha.final.xlsx', 'application/octet-stream'));
        $this->assertSame('PDF', MediaPresentation::extension(null, 'application/pdf'));
        $this->assertSame('PDF', MediaPresentation::extension('sem-extensao', 'application/pdf'));
        $this->assertSame('', MediaPresentation::extension('sem-extensao', null));
        $this->assertSame('', MediaPresentation::extension(null, null));
    }

    public function test_depois_do_ultimo_ponto_so_vale_extensao_de_verdade(): void
    {
        $this->assertSame('', MediaPresentation::extension('Relatório v2.1 final', null));
        $this->assertSame('PDF', MediaPresentation::extension('Relatório v2.1 final', 'application/pdf'));
        $this->assertSame('', MediaPresentation::extension('nota.', null));
        $this->assertSame('', MediaPresentation::extension('a.extensaomuitolonga', null));
        $this->assertSame('GZ', MediaPresentation::extension('backup.tar.gz', null));
    }

    public function test_etiqueta_do_icone_por_extensao(): void
    {
        $this->assertSame(['label' => 'W', 'tone' => 'blue'], MediaPresentation::badge('DOCX'));
        $this->assertSame(['label' => 'W', 'tone' => 'blue'], MediaPresentation::badge('DOC'));
        $this->assertSame(['label' => 'X', 'tone' => 'green'], MediaPresentation::badge('XLSX'));
        $this->assertSame(['label' => 'X', 'tone' => 'green'], MediaPresentation::badge('CSV'));
        $this->assertSame(['label' => 'P', 'tone' => 'orange'], MediaPresentation::badge('PPTX'));
        $this->assertSame(['label' => 'PDF', 'tone' => 'red'], MediaPresentation::badge('PDF'));
        $this->assertSame(['label' => '', 'tone' => 'gray'], MediaPresentation::badge('ZIP'));
        $this->assertSame(['label' => '', 'tone' => 'gray'], MediaPresentation::badge(''));
    }

    public function test_tamanho_legivel_e_nulo_sem_valor(): void
    {
        $this->assertSame('22 KB', MediaPresentation::size(22528));
        $this->assertSame('512 B', MediaPresentation::size(512));
        $this->assertSame('1 KB', MediaPresentation::size(1024));
        $this->assertSame('1,5 MB', MediaPresentation::size(1572864));
        $this->assertSame('2 MB', MediaPresentation::size(2097152));
        $this->assertSame('1,2 GB', MediaPresentation::size(1288490189));
        $this->assertNull(MediaPresentation::size(0));
        $this->assertNull(MediaPresentation::size(null));
        $this->assertNull(MediaPresentation::size(-5));
    }

    /** @return array<string, array{int, string}> */
    public static function tamanhos(): array
    {
        return [
            '1 byte' => [1, '1 B'],
            'último valor em bytes' => [1023, '1023 B'],
            'um décimo de KB' => [1500, '1,5 KB'],
            'termina antes de arredondar para cima' => [1484, '1,4 KB'],
            'termina depois de arredondar para cima' => [1485, '1,5 KB'],
            'uma casa até 9,9' => [9728, '9,5 KB'],
            'dezena exata' => [10240, '10 KB'],
            'dezena arredonda para baixo' => [10650, '10 KB'],
            'dezena arredonda para cima' => [10854, '11 KB'],
            'centena de KB' => [102400, '100 KB'],
            'um MB redondo' => [1048576, '1 MB'],
            'MB termina antes de arredondar para cima' => [1484 * 1024, '1,4 MB'],
            'MB termina depois de arredondar para cima' => [1485 * 1024, '1,5 MB'],
            'dezenas de MB' => [(int) (10.4 * 1048576), '10 MB'],
            'um GB redondo' => [1073741824, '1 GB'],
            'GB não passa para outra unidade' => [1099511627776, '1024 GB'],
        ];
    }

    #[DataProvider('tamanhos')]
    public function test_tamanho_legivel_nos_limites_de_cada_unidade(int $bytes, string $esperado): void
    {
        $this->assertSame($esperado, MediaPresentation::size($bytes));
    }
}
