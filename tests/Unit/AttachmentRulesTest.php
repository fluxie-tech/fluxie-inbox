<?php

namespace Tests\Unit;

use App\Services\Inbox\AttachmentRules;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

use function file_put_contents;
use function mb_strlen;
use function str_repeat;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

class AttachmentRulesTest extends TestCase
{
    /** @var list<string> */
    private array $temporary = [];

    protected function tearDown(): void
    {
        foreach ($this->temporary as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    private function file(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        $this->temporary[] = $path;
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function office(string $name, string $member): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'off');
        $this->temporary[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString($member, '<x/>');
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @return array<string, string> conteúdo mínimo reconhecido pelo libmagic */
    private static function samples(): array
    {
        return [
            'jpeg' => "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00".str_repeat("\x00", 64),
            'png' => "\x89PNG\r\n\x1a\n\x00\x00\x00\x0DIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89".str_repeat("\x00", 32),
            'pdf' => "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n",
            'mp3' => "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00", 64),
            'mp4' => "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free".str_repeat("\x00", 64),
            'ole' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 600),
            'kate' => "OggS\0\x02".str_repeat("\0", 20)."\x01\x1e\x80kate\0\0\0\0".str_repeat("\0", 64),
            'exe' => "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00".str_repeat("\x00", 128),
        ];
    }

    /** @return array<string, array{string, string, string, string}> nome, amostra, tipo esperado, categoria esperada */
    public static function aceitos(): array
    {
        return [
            'jpeg' => ['foto.jpg', 'jpeg', 'image/jpeg', 'image'],
            'jpeg maiusculo' => ['FOTO.JPEG', 'jpeg', 'image/jpeg', 'image'],
            'png' => ['print.png', 'png', 'image/png', 'image'],
            'pdf' => ['orcamento.pdf', 'pdf', 'application/pdf', 'document'],
            'mp3' => ['audio.mp3', 'mp3', 'audio/mpeg', 'audio'],
            'mp4' => ['video.mp4', 'mp4', 'video/mp4', 'video'],
            'ogg que o libmagic chama de application/ogg' => ['faixa.ogg', 'kate', 'audio/ogg', 'audio'],
            'm4a vira audio' => ['voz.m4a', 'mp4', 'audio/mp4', 'audio'],
            'doc' => ['contrato.doc', 'ole', 'application/msword', 'document'],
            'xls' => ['planilha.xls', 'ole', 'application/vnd.ms-excel', 'document'],
        ];
    }

    #[DataProvider('aceitos')]
    public function test_aceita_pelo_conteudo_e_pela_extensao_coerente(string $name, string $sample, string $mime, string $kind): void
    {
        $info = AttachmentRules::inspect($this->file($name, self::samples()[$sample]));

        $this->assertIsArray($info);
        $this->assertSame($mime, $info['mime']);
        $this->assertSame($kind, $info['kind']);
        $this->assertNull(AttachmentRules::validate($this->file($name, self::samples()[$sample])));
    }

    /** O libmagic ora chama o Office de zip genérico: o tipo gravado segue a extensão. */
    public function test_zip_com_extensao_de_office_recebe_o_tipo_do_office(): void
    {
        $docx = AttachmentRules::inspect($this->office('proposta.docx', 'a.txt'));
        $xlsx = AttachmentRules::inspect($this->office('tabela.xlsx', 'a.txt'));

        $this->assertIsArray($docx);
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx['mime']);
        $this->assertSame('document', $docx['kind']);
        $this->assertIsArray($xlsx);
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $xlsx['mime']);
    }

    public function test_docx_xlsx_e_csv(): void
    {
        $docx = AttachmentRules::inspect($this->office('proposta.docx', 'word/document.xml'));
        $xlsx = AttachmentRules::inspect($this->office('tabela.xlsx', 'xl/workbook.xml'));
        $csv = AttachmentRules::inspect($this->file('lista.csv', "nome;valor\nA;10\n"));

        $this->assertIsArray($docx);
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx['mime']);
        $this->assertIsArray($xlsx);
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $xlsx['mime']);
        $this->assertIsArray($csv);
        $this->assertSame('text/csv', $csv['mime']);
    }

    /** @return array<string, array{string, string}> */
    public static function recusados(): array
    {
        return [
            'executavel' => ['programa.exe', 'exe'],
            'executavel renomeado para pdf' => ['orcamento.pdf', 'exe'],
            'pdf com extensao exe' => ['orcamento.exe', 'pdf'],
            'png com extensao jpg' => ['foto.jpg', 'png'],
            'sem extensao' => ['orcamento', 'pdf'],
        ];
    }

    #[DataProvider('recusados')]
    public function test_recusa_quando_o_conteudo_nao_combina_com_o_nome(string $name, string $sample): void
    {
        $this->assertNotNull(AttachmentRules::validate($this->file($name, self::samples()[$sample])));
    }

    public function test_texto_puro_so_vale_como_csv_e_scripts_e_zip_sao_recusados(): void
    {
        $this->assertNotNull(AttachmentRules::validate($this->file('script.js', 'alert(1);')));
        $this->assertNotNull(AttachmentRules::validate($this->file('notas.txt', 'ola')));
        $this->assertNotNull(AttachmentRules::validate($this->office('pacote.zip', 'a.txt')));
        $this->assertNotNull(AttachmentRules::validate($this->file('instalar.bat', "@echo off\r\n")));
    }

    public function test_recusa_arquivo_vazio(): void
    {
        $this->assertSame('O arquivo vazio.pdf está vazio.', AttachmentRules::validate($this->file('vazio.pdf', '')));
        $this->assertNull(AttachmentRules::validate($this->file('um-byte.csv', "a;b\n")));
    }

    /** O limite é de 16 MB: o valor exato passa e um byte a mais não. */
    public function test_limite_de_16_mb_vale_no_valor_exato_e_um_a_mais(): void
    {
        $pdf = self::samples()['pdf'];

        $exato = $this->file('exato.pdf', $pdf.str_repeat('a', AttachmentRules::MAX_BYTES - strlen($pdf)));
        $umAMais = $this->file('grande.pdf', $pdf.str_repeat('a', AttachmentRules::MAX_BYTES - strlen($pdf) + 1));

        $this->assertNull(AttachmentRules::validate($exato));
        $this->assertSame('O arquivo grande.pdf passa de 16 MB.', AttachmentRules::validate($umAMais));
    }

    public function test_gravacao_so_confere_o_cabecalho_nos_primeiros_38_bytes(): void
    {
        $cabecalho = OggOpusTest::header();

        // Mono no byte 37 (o último dos 38 lidos) basta; um byte a menos no arquivo não deixa passar.
        $this->assertNull(AttachmentRules::validate($this->file('v.ogg', substr($cabecalho, 0, 38)), voice: true));
        $this->assertNotNull(AttachmentRules::validate($this->file('v.ogg', substr($cabecalho, 0, 37)), voice: true));
    }

    public function test_upload_interrompido_diz_que_nao_foi_possivel_receber_o_arquivo(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        $this->temporary[] = $path;

        $partial = new UploadedFile($path, 'foto.jpg', null, UPLOAD_ERR_PARTIAL, true);

        $this->assertSame('Não foi possível receber o arquivo foto.jpg.', AttachmentRules::validate($partial));
    }

    public function test_gravacao_do_microfone_so_aceita_ogg_opus_mono(): void
    {
        $webm = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02".str_repeat("\x00", 64);
        $mono = OggOpusTest::header().str_repeat("\x00", 64);

        $this->assertNull(AttachmentRules::validate($this->file('audio.ogg', $mono), voice: true));
        $this->assertSame('audio', AttachmentRules::inspect($this->file('audio.ogg', $mono), voice: true)['kind'] ?? null);
        // Sem o caminho antigo: WebM e OGG estéreo não são mais aceitos como gravação (o WAHA perdia a onda ao convertê-los).
        $this->assertStringContainsString('OGG/Opus mono', (string) AttachmentRules::validate($this->file('audio.webm', $webm), voice: true));
        $this->assertStringContainsString('OGG/Opus mono', (string) AttachmentRules::validate($this->file('audio.ogg', OggOpusTest::header(2).str_repeat("\x00", 64)), voice: true));
        // Anexo comum de áudio não muda: o OGG de qualquer tipo continua aceito pelo clipe.
        $this->assertNull(AttachmentRules::validate($this->file('audio.ogg', OggOpusTest::header(2).str_repeat("\x00", 64))));
    }

    public function test_nome_e_saneado_sem_caminho_nem_controle(): void
    {
        $this->assertSame('passwd', AttachmentRules::safeName('../../etc/passwd'));
        $this->assertSame('arquivo.pdf', AttachmentRules::safeName("arquivo\x00\x1f.pdf"));
        $this->assertSame('arquivo', AttachmentRules::safeName('..'));
        $this->assertSame(100, mb_strlen(AttachmentRules::safeName(str_repeat('a', 300).'.pdf')));
        $this->assertSame(str_repeat('ã', 100), AttachmentRules::safeName(str_repeat('ã', 150)));
        $this->assertSame('foto.pdf', AttachmentRules::safeName("  foto.pdf \t"));
        $this->assertSame('arquivo', AttachmentRules::safeName('   '));
        $this->assertSame('foto.pdf', AttachmentRules::safeName('C:\\fakepath\\foto.pdf'));
        // UTF-8 inválido não passa pelo filtro de controle: o nome vira o genérico.
        $this->assertSame('arquivo', AttachmentRules::safeName("\xff\xfe.pdf"));
    }

    public function test_tipo_pela_extensao_do_mime_gravado(): void
    {
        $this->assertSame('image', AttachmentRules::kindOfStored('image/png'));
        $this->assertSame('audio', AttachmentRules::kindOfStored('audio/webm'));
        $this->assertSame('video', AttachmentRules::kindOfStored('video/mp4'));
        $this->assertSame('document', AttachmentRules::kindOfStored('application/pdf'));
    }
}
