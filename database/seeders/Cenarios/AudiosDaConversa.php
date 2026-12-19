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

use function pack;
use function round;
use function sin;
use function strlen;

/**
 * Um áudio do cliente e um da equipe, com arquivo real no disco de mídia, para conferir o player (onda, ouvido, retomar).
 * O WAV tem trechos de fala e um estalo de amplitude máxima perto dos 4 s: a onda pelo pico achata o resto, a pela média não.
 */
class AudiosDaConversa extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    private const TAXA = 8000;

    private const SEGUNDOS = 6;

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $admin = UsuariosDeTeste::admin();
        $ticket = Ticket::factory()->create([
            'contact_id' => Contact::factory()->create(['name' => 'Cliente com Áudios'])->id,
            'channel_id' => CanalConectado::canal()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $admin->id,
        ]);

        $wav = self::wav();
        $disco = MediaDisk::get();

        $audios = [
            ['recebido', MessageDirection::IN, MessageOrigin::CONTATO, null],
            ['enviado', MessageDirection::OUT, MessageOrigin::PAINEL, $admin->id],
        ];

        foreach ($audios as [$nome, $direcao, $origem, $autor]) {
            $caminho = "seed/audio-{$nome}.wav";
            $disco->put($caminho, $wav);
            Message::factory()->create([
                'ticket_id' => $ticket->id,
                'direction' => $direcao,
                'origin' => $origem,
                'author_user_id' => $autor,
                'type' => 'media',
                'body' => '',
                'media_mime' => 'audio/wav',
                'media_name' => "audio-{$nome}.wav",
                'media_size' => strlen($wav),
                'media_path' => $caminho,
            ]);
        }
    }

    /** WAV PCM 16 bits, mono, 8 kHz: 5 trechos de senoide com envelope e um estalo de 3 amostras em 4 s. Determinístico. */
    public static function wav(): string
    {
        $total = self::TAXA * self::SEGUNDOS;
        // [início s, duração s, frequência Hz, amplitude]
        $trechos = [[0.2, 0.9, 220, 9000], [1.3, 0.8, 300, 7000], [2.3, 1.0, 260, 11000], [3.3, 0.6, 340, 8000], [4.6, 1.1, 240, 9500]];
        $pcm = '';

        for ($i = 0; $i < $total; $i++) {
            $t = $i / self::TAXA;
            $v = 0.0;
            foreach ($trechos as [$inicio, $duracao, $freq, $amp]) {
                if ($t >= $inicio && $t < $inicio + $duracao) {
                    $v += $amp * sin(M_PI * ($t - $inicio) / $duracao) * sin(2 * M_PI * $freq * $t);
                }
            }
            if ($i >= 4 * self::TAXA && $i < 4 * self::TAXA + 3) {
                $v = $i % 2 === 0 ? 32767 : -32768;
            }
            $pcm .= pack('v', (int) round($v) & 0xFFFF);
        }

        $bytes = strlen($pcm);

        return 'RIFF'.pack('V', 36 + $bytes).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, self::TAXA, self::TAXA * 2, 2, 16).'data'.pack('V', $bytes).$pcm;
    }
}
