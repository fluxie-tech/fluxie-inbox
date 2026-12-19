<?php

namespace Database\Seeders\Cenarios;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Media\MediaDisk;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

use function array_shift;
use function count;
use function imagecolorallocate;
use function imagecreatetruecolor;
use function imagefill;
use function imageline;
use function imagepng;
use function imagesetthickness;
use function imagewebp;
use function intdiv;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function strlen;

/**
 * Conversa longa com foto em pé, deitada e sem medida, figurinha, PDF e áudio, com arquivo real no disco de mídia,
 * para conferir o tamanho das bolhas e a rolagem. A foto em pé, a deitada e a figurinha gravam `media_width`/`media_height`;
 * a de 640x480 fica sem medida (o caso "sem medida").
 */
class MidiasDaConversa extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    private const TEXTOS = 35;

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $admin = UsuariosDeTeste::admin();
        $ticket = Ticket::factory()->create([
            'contact_id' => Contact::factory()->create(['name' => 'Cliente com Mídias'])->id,
            'channel_id' => CanalConectado::canal()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $admin->id,
        ]);

        // [nome, mime, bytes, direção, medida (largura, altura) ou nada]; entram espalhados entre os textos
        $midias = [
            ['foto-em-pe.png', 'image/png', self::imagem(600, 800, 'png'), MessageDirection::IN, [600, 800]],
            ['foto-deitada.png', 'image/png', self::imagem(800, 450, 'png'), MessageDirection::OUT, [800, 450]],
            ['foto-sem-medida.png', 'image/png', self::imagem(640, 480, 'png'), MessageDirection::IN],
            ['figurinha.webp', 'image/webp', self::imagem(512, 512, 'webp'), MessageDirection::IN, [512, 512]],
            ['orcamento.pdf', 'application/pdf', self::pdf(), MessageDirection::OUT],
            ['audio.wav', 'audio/wav', AudiosDaConversa::wav(), MessageDirection::IN],
        ];
        $passo = intdiv(self::TEXTOS, count($midias));
        $disco = MediaDisk::get();

        for ($i = 0; $i < self::TEXTOS; $i++) {
            $this->mensagem($ticket, $admin->id, $i % 2 === 0 ? MessageDirection::IN : MessageDirection::OUT, ['body' => "Mensagem {$i} da conversa longa"]);

            if ($i % $passo === $passo - 1 && ($midia = array_shift($midias))) {
                [$nome, $mime, $bytes, $direcao, $medida] = $midia + [4 => [null, null]];
                $disco->put("seed/{$nome}", $bytes);
                $this->mensagem($ticket, $admin->id, $direcao, [
                    'type' => 'media',
                    'body' => '',
                    'media_mime' => $mime,
                    'media_name' => $nome,
                    'media_size' => strlen($bytes),
                    'media_path' => "seed/{$nome}",
                    'media_width' => $medida[0],
                    'media_height' => $medida[1],
                ]);
            }
        }
    }

    /** @param array<string, mixed> $campos */
    private function mensagem(Ticket $ticket, int $adminId, MessageDirection $direcao, array $campos): void
    {
        $entrada = $direcao === MessageDirection::IN;
        Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => $direcao,
            'origin' => $entrada ? MessageOrigin::CONTATO : MessageOrigin::PAINEL,
            'author_user_id' => $entrada ? null : $adminId,
        ] + $campos);
    }

    /**
     * Imagem lisa com uma diagonal, para ver o corte e a proporção.
     *
     * @param  int<1, max>  $largura
     * @param  int<1, max>  $altura
     */
    public static function imagem(int $largura, int $altura, string $formato): string
    {
        $img = imagecreatetruecolor($largura, $altura);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 70, 130, 180));
        imagesetthickness($img, 6);
        imageline($img, 0, 0, $largura, $altura, (int) imagecolorallocate($img, 255, 255, 255));

        ob_start();
        $formato === 'webp' ? imagewebp($img) : imagepng($img);

        return (string) ob_get_clean();
    }

    /** PDF mínimo de 1 página com texto fixo, com xref e startxref calculados. */
    public static function pdf(): string
    {
        $fluxo = 'BT /F1 18 Tf 72 720 Td (Orcamento de teste) Tj ET';
        $objetos = [
            '<</Type/Catalog/Pages 2 0 R>>',
            '<</Type/Pages/Kids[3 0 R]/Count 1>>',
            '<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
            '<</Length '.strlen($fluxo).">>\nstream\n{$fluxo}\nendstream",
            '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
        ];

        $pdf = "%PDF-1.4\n";
        $xref = "xref\n0 ".(count($objetos) + 1)."\n0000000000 65535 f \n";
        foreach ($objetos as $n => $corpo) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($n + 1)." 0 obj\n{$corpo}\nendobj\n";
        }

        return $pdf.$xref.'trailer<</Root 1 0 R/Size '.(count($objetos) + 1).">>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
