<?php

namespace Database\Seeders\Cenarios;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\SectorStatus;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageEdit;
use App\Models\MessageReaction;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendFailure;
use App\Services\Media\MediaDisk;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\MensagensDeOntemEHoje;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

use function array_map;
use function array_values;
use function cos;
use function count;
use function implode;
use function in_array;
use function intdiv;
use function mb_strlen;
use function range;
use function round;
use function sin;
use function sprintf;
use function strlen;
use function trim;

/**
 * Carga para medir o navegador (spec 2026-12-04-navegador-leve): 150 conversas abertas visíveis ao admin, uma delas com 200
 * mensagens (texto, foto, áudio, citação, falha, notas no meio). Sem sorteio: a medida se compara antes e depois.
 */
class FilaDe150ComConversaLonga extends Seeder
{
    use MensagensDeOntemEHoje;
    use SoRodaEmAmbienteDeTeste;

    public const AGUARDANDO = 90;

    /** Inclui a conversa longa. */
    public const EM_ATENDIMENTO = 60;

    public const MENSAGENS = 200;

    public const NOTAS = 8;

    public const NOME_DA_CONVERSA_LONGA = 'Cliente da Conversa Longa';

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $canal = CanalConectado::canal();
        $admin = UsuariosDeTeste::admin();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $setores = Sector::query()->where('status', SectorStatus::ATIVO)->orderBy('menu_order')->pluck('id')->all();
        $dele = $atendente->sectors()->where('sectors.status', SectorStatus::ATIVO)->orderBy('menu_order')->pluck('sectors.id')->all();
        $etiquetas = array_values(Tag::query()->where('scope', TagScope::CONVERSA)->orderBy('id')->get()->map(fn (Tag $t): int => $t->id)->all());
        $agora = now()->toImmutable();
        $perguntas = count(FilaCheia::PERGUNTAS);

        for ($i = 0; $i < self::AGUARDANDO; $i++) {
            $desde = $agora->subMinutes(2 + 2 * $i);
            $quantas = 1 + $i % 2;
            $ticket = $this->ticket($canal->id, sprintf('Carga %03d', $i + 1), [
                'sector_id' => $setores[$i % count($setores)], 'status' => TicketStatus::AGUARDANDO, 'waiting_since' => $desde, 'first_wait_started_at' => $desde,
                'sla_warn_at' => $desde->addMinutes(35), 'sla_due_at' => $desde->addMinutes(45),
                'last_inbound_at' => $desde->addSeconds(($quantas - 1) * 40),
            ], $desde, $i, $etiquetas);

            for ($k = 0; $k < $quantas; $k++) {
                $this->linha($ticket, $desde->addSeconds($k * 40), FilaCheia::PERGUNTAS[($i + $k) % $perguntas]);
            }
        }

        for ($i = 0; $i < self::EM_ATENDIMENTO - 1; $i++) {
            $dono = $i % 2 === 0 ? $admin : $atendente;
            $abriu = $agora->subMinutes(20 + 7 * $i);
            $resposta = $abriu->addMinutes(3);
            $ticket = $this->ticket($canal->id, sprintf('Carga %03d', self::AGUARDANDO + $i + 1), [
                'sector_id' => $dono->is($admin) ? $setores[intdiv($i, 2) % count($setores)] : $dele[intdiv($i, 2) % count($dele)],
                'assigned_user_id' => $dono->id, 'status' => TicketStatus::EM_ATENDIMENTO,
                // sem first_human_reply_at: protege as medianas do cenário de relatórios
                'first_wait_started_at' => $abriu, 'last_inbound_at' => $abriu, 'last_outbound_at' => $resposta,
            ], $abriu, $i + 1, $etiquetas);
            $this->linha($ticket, $abriu, FilaCheia::PERGUNTAS[$i % $perguntas]);
            $this->linha($ticket, $resposta, FilaCheia::RESPOSTAS[$i % count(FilaCheia::RESPOSTAS)], $this->painel($dono));
        }

        $ontem = $this->ontem(7, 55)->utc(); // o cast grava a hora de parede: tudo em UTC, como nas mensagens
        $longa = $this->ticket($canal->id, self::NOME_DA_CONVERSA_LONGA, [
            'sector_id' => $setores[0], 'assigned_user_id' => $admin->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'first_wait_started_at' => $ontem,
        ], $ontem, 0, $etiquetas);
        $this->conversaLonga($longa, $admin, $atendente);
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @param  list<int>  $etiquetas
     */
    private function ticket(int $canal, string $nome, array $atributos, CarbonImmutable $abriu, int $n, array $etiquetas): Ticket
    {
        $ticket = Ticket::factory()->create([
            'contact_id' => Contact::factory()->create(['name' => $nome])->id, 'channel_id' => $canal, 'opened_at' => $abriu, ...$atributos,
        ]);

        if ($etiquetas !== [] && $n % 4 === 1) {
            $ticket->tags()->attach($etiquetas[intdiv($n, 4) % count($etiquetas)]);
        }

        return $ticket;
    }

    /**
     * `channel_id` e `contact_id` explícitos cortam 2 consultas por mensagem na factory.
     *
     * @param  array<string, mixed>  $campos
     */
    private function linha(Ticket $ticket, CarbonInterface $quando, string $texto, array $campos = []): Message
    {
        return $this->mensagem($ticket, $quando, $texto, ['channel_id' => $ticket->channel_id, 'contact_id' => $ticket->contact_id, ...$campos]);
    }

    /** @return array<string, mixed> */
    private function painel(User $autor): array
    {
        return ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $autor->id, 'delivery_status' => DeliveryStatus::READ];
    }

    /** Ciclo fixo; as mensagens nomeadas pelas regras (alvo da citação, apagada, editada, citação, falhas, celular, três últimas) vencem o ciclo. */
    private function entra(int $i): bool
    {
        if (in_array($i, [40, 60, 70], true)) {
            return true;
        }

        if (in_array($i, [42, 150, 160, 197, 198, 199], true) || $i % 30 === 15) {
            return false;
        }

        return [true, true, false, true, false, false, false][$i % 7];
    }

    private function conversaLonga(Ticket $ticket, User $admin, User $atendente): void
    {
        $foto = MidiasDaConversa::imagem(800, 450, 'png');
        $wav = AudiosDaConversa::wav();
        MediaDisk::get()->put('seed/medicao-foto.png', $foto);
        MediaDisk::get()->put('seed/medicao-audio.wav', $wav);

        $longo = '';
        while (mb_strlen($longo) < 520) {
            $longo .= implode(' ', FilaCheia::PERGUNTAS).' ';
        }

        $alvo = null;
        $ultimaEntrada = null;
        $ultimaSaida = null;

        for ($i = 0; $i < self::MENSAGENS; $i++) {
            $quando = $i < 190 ? $this->ontem(8, 0)->addMinutes(3 * $i) : $this->hoje(600 - 50 * ($i - 190));
            $entra = $this->entra($i);
            $texto = FilaCheia::RESPOSTAS[$i % count(FilaCheia::RESPOSTAS)];

            if ($entra) {
                $campos = ['direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO];
                $texto = $i === 40 ? trim($longo) : FilaCheia::PERGUNTAS[$i % count(FilaCheia::PERGUNTAS)];
                $ultimaEntrada = $quando->utc();
            } elseif ($i % 30 === 15) {
                $campos = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'delivery_status' => DeliveryStatus::READ];
                $ultimaSaida = $quando->utc();
            } else {
                $autor = $i >= 197 || $i % 9 !== 0 ? $admin : $atendente;
                $campos = $this->painel($autor);
                $ultimaSaida = $quando->utc();
            }

            if ($i % 25 === 5) {
                $campos += ['type' => 'media', 'media_mime' => 'image/png', 'media_name' => 'medicao-foto.png', 'media_size' => strlen($foto), 'media_path' => 'seed/medicao-foto.png', 'media_width' => 800, 'media_height' => 450];
                $texto = '';
            } elseif ($i % 25 === 12) {
                $campos += ['type' => 'media', 'media_mime' => 'audio/wav', 'media_name' => 'medicao-audio.wav', 'media_size' => strlen($wav), 'media_path' => 'seed/medicao-audio.wav'];
                if (intdiv($i - 12, 25) % 2 === 0) {
                    $campos += [
                        'media_seconds' => 6,
                        'media_waveform' => array_map(fn (int $n): int => (int) round(50 + 45 * sin($n / 3) * cos($n / 7)), range(0, 63)),
                    ];
                }
                $texto = '';
            }

            if ($i === 42) {
                $campos += OutgoingMessages::quoteColumns($alvo);
            }

            if ($i === 60) {
                $campos['revoked_at'] = $quando->addMinute()->utc();
            }

            if ($i === 70) {
                $campos['edited_at'] = $quando->addMinutes(2)->utc();
            }

            if ($i === 150 || $i === 160) {
                $campos = ['wa_message_id' => null, 'delivery_status' => DeliveryStatus::FAILED, 'failure_reason' => 'Falha ao enviar pelo WhatsApp', 'failure_code' => $i === 150 ? SendFailure::EXPIRED : SendFailure::UNKNOWN] + $campos;
            }

            $mensagem = $this->linha($ticket, $quando, $texto, $campos);

            if ($i === 40) {
                $alvo = $mensagem;
            }

            if ($i === 70) {
                MessageEdit::query()->create(['message_id' => $mensagem->id, 'previous_body' => 'Texto antes da edição.', 'edited_at' => $quando->addMinutes(2)->utc()]);
            }

            if ($i % 20 === 3) {
                MessageReaction::query()->create(['message_id' => $mensagem->id, 'by' => intdiv($i, 20) % 2 === 0 ? 'me' : 'contact', 'emoji' => '👍', 'reacted_at' => $quando->addMinute()->utc()]);
            }
        }

        for ($k = 0; $k < self::NOTAS; $k++) {
            TicketNote::factory()->create([
                'ticket_id' => $ticket->id,
                'user_id' => $k % 2 === 0 ? $admin->id : $atendente->id,
                'body' => sprintf('Nota %d: conferir o pedido com o financeiro antes de responder.', $k + 1),
                'mentions' => $k === 6 ? [$atendente->id] : null,
                'created_at' => $this->ontem(8, 0)->addMinutes(3 * (25 * $k + 10) + 1)->utc(),
            ]);
        }

        $ticket->forceFill(['last_inbound_at' => $ultimaEntrada, 'last_outbound_at' => $ultimaSaida])->save();
    }
}
