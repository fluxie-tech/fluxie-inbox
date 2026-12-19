<?php

namespace Database\Seeders\Cenarios;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\Ticket;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Media\MediaDisk;
use Carbon\CarbonInterface;
use Database\Seeders\MensagensDeOntemEHoje;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

use function array_map;
use function cos;
use function range;
use function round;
use function sin;
use function strlen;

/**
 * Conversa em dois dias para conferir as bolhas como no WhatsApp: hora que cai para a linha de baixo, nome só na primeira
 * do grupo da equipe, bolha tracejada (enviada do celular), apagada, áudio com onda, figurinha solta com reação,
 * documento de nome longo, resposta citando foto e reação em bolha de texto dos dois lados.
 */
class BolhasComoWhatsapp extends Seeder
{
    use MensagensDeOntemEHoje;
    use SoRodaEmAmbienteDeTeste;

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $admin = UsuariosDeTeste::admin();
        $ticket = Ticket::factory()->create([
            'contact_id' => Contact::factory()->create(['name' => 'Cliente das Bolhas'])->id,
            'channel_id' => CanalConectado::canal()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $admin->id,
        ]);
        $cliente = ['direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO];
        $painel = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $admin->id];
        $celular = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL];

        // Ontem
        $pergunta = $this->mensagem($ticket, $this->ontem(16, 40), "Boa tarde! Preciso saber sobre o pedido de ontem.\nO prazo combinado de entrega era de cinco dias úteis, certo?", $cliente);
        $foto = $this->midia($ticket, 'foto-do-pedido.png', 'image/png', MidiasDaConversa::imagem(600, 800, 'png'), $this->ontem(16, 41), $cliente + ['media_width' => 600, 'media_height' => 800]);
        $this->mensagem($ticket, $this->ontem(16, 45), 'Boa tarde! Vou conferir agora.', $painel);
        $localizei = $this->mensagem($ticket, $this->ontem(16, 46), 'Já localizei o seu pedido.', $painel);
        $this->mensagem($ticket, $this->ontem(16, 47), 'Ele saiu para entrega hoje cedo.', $painel);
        $this->mensagem($ticket, $this->ontem(16, 50), 'Mandei uma mensagem pelo celular também.', $celular);
        $this->reacao($pergunta, 'me', '👍', $this->ontem(16, 42));
        $this->reacao($localizei, 'contact', '🙏', $this->ontem(16, 48));

        // Hoje
        $this->mensagem($ticket, $this->hoje(3000), 'Essa mensagem foi apagada pelo cliente.', $cliente)->forceFill(['revoked_at' => now()])->save();
        $this->mensagem($ticket, $this->hoje(2900), 'Respondendo a foto que você enviou.', $painel + OutgoingMessages::quoteColumns($foto));
        $this->audio($ticket, $this->hoje(2800), 'cliente', $cliente, 9);
        $this->audio($ticket, $this->hoje(2700), 'celular', $celular, 14);

        $figurinha = MidiasDaConversa::imagem(512, 512, 'webp');
        $deles = $this->midia($ticket, 'figurinha-cliente.webp', 'image/webp', $figurinha, $this->hoje(2600), $cliente + ['media_width' => 512, 'media_height' => 512]);
        $nossa = $this->midia($ticket, 'figurinha-equipe.webp', 'image/webp', $figurinha, $this->hoje(2500), $painel + ['media_width' => 512, 'media_height' => 512]);
        $this->reacao($deles, 'me', '❤️', $this->hoje(2450));
        $this->reacao($nossa, 'contact', '😂', $this->hoje(2400));

        $nome = 'Proposta comercial detalhada com condicoes de pagamento prazos de entrega e garantia estendida 2026.pdf';
        $this->midia($ticket, $nome, 'application/pdf', MidiasDaConversa::pdf(), $this->hoje(2300), $cliente);
    }

    /** @param array<string, mixed> $extra */
    private function midia(Ticket $ticket, string $nome, string $mime, string $bytes, CarbonInterface $quando, array $extra): Message
    {
        MediaDisk::get()->put("seed/{$nome}", $bytes);

        return $this->mensagem($ticket, $quando, '', $extra + [
            'type' => 'media', 'media_mime' => $mime, 'media_name' => $nome, 'media_size' => strlen($bytes), 'media_path' => "seed/{$nome}",
        ]);
    }

    /** @param array<string, mixed> $lado */
    private function audio(Ticket $ticket, CarbonInterface $quando, string $nome, array $lado, int $segundos): void
    {
        $wav = AudiosDaConversa::wav();
        MediaDisk::get()->put("seed/bolhas-audio-{$nome}.wav", $wav);

        $this->mensagem($ticket, $quando, '', $lado + [
            'type' => 'media', 'media_mime' => 'audio/wav', 'media_name' => "bolhas-audio-{$nome}.wav", 'media_size' => strlen($wav),
            'media_path' => "seed/bolhas-audio-{$nome}.wav", 'media_seconds' => $segundos,
            // 64 valores de 0 a 100 que variam, como no proto do WhatsApp
            'media_waveform' => array_map(fn (int $i): int => (int) round(50 + 45 * sin($i / 3) * cos($i / 7)), range(0, 63)),
        ]);
    }

    private function reacao(Message $mensagem, string $por, string $emoji, CarbonInterface $quando): void
    {
        MessageReaction::query()->create(['message_id' => $mensagem->id, 'by' => $por, 'emoji' => $emoji, 'reacted_at' => $quando->utc()]);
    }
}
