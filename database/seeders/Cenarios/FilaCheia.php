<?php

namespace Database\Seeders\Cenarios;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\SectorStatus;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

use function array_values;
use function count;
use function intdiv;
use function mt_rand;
use function mt_srand;
use function round;

/**
 * Dia cheio na Fila para conferir rolagem e densidade: 40 conversas abertas, com espera crescente, SLA a vencer e estourado, etiquetas
 * e textos de distribuidora. Determinístico (semente fixa).
 */
class FilaCheia extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    public const AGUARDANDO = 26;

    public const EM_ATENDIMENTO = 12;

    public const PENDENTE = 2;

    public const PERGUNTAS = [
        'Bom dia, preciso de um orçamento.',
        'Qual o prazo de entrega para Campinas?',
        'Preciso da 2ª via do boleto vencido ontem, pode me mandar?',
        'Recebi o pedido com a peça errada e gostaria de fazer a troca.',
        'Podem reenviar a nota fiscal do pedido 4821? Não chegou no e-mail do financeiro.',
        'Vocês têm chapa de aço 3mm em estoque?',
        'Quanto fica o frete para 200 parafusos sextavados M10 e 50 arruelas?',
        'Meu pedido já saiu para entrega?',
        'Oi, tudo bem? Queria saber se aceitam pagamento em 28 dias.',
        'Pode me passar o preço da barra roscada de 1 metro, por favor? Estou fechando uma obra e preciso do valor ainda hoje.',
        'Boa tarde! Fiz o pedido na semana passada e o boleto veio com valor diferente do orçamento que combinamos.',
        'Obrigado, aguardo.',
    ];

    public const RESPOSTAS = [
        'Claro, já verifico para você.',
        'Bom dia! Vou conferir o prazo e já retorno.',
        'Enviei a 2ª via por aqui, é só abrir o arquivo. Qualquer dúvida me avise.',
        'Sem problema, vou abrir a troca e passo o novo prazo de coleta ainda hoje.',
    ];

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();
        mt_srand(2026);

        try {
            $canal = CanalConectado::canal();
            $admin = UsuariosDeTeste::admin();
            $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
            $setores = Sector::query()->where('status', SectorStatus::ATIVO)->orderBy('menu_order')->pluck('id')->all();
            $dele = $atendente->sectors()->where('sectors.status', SectorStatus::ATIVO)->orderBy('menu_order')->pluck('sectors.id')->all();
            $etiquetas = array_values(Tag::query()->where('scope', TagScope::CONVERSA)->orderBy('id')->get()->map(fn (Tag $t): int => $t->id)->all());
            $agora = now()->toImmutable();

            for ($i = 0; $i < self::AGUARDANDO; $i++) {
                $espera = 2 + (int) round($i * 58 / (self::AGUARDANDO - 1)); // 2 a 60 min: passa do aviso (35) e do prazo (45)
                $desde = $agora->subMinutes($espera);
                $ticket = $this->ticket($canal->id, [
                    'sector_id' => $setores[$i % count($setores)], 'status' => TicketStatus::AGUARDANDO, 'waiting_since' => $desde, 'first_wait_started_at' => $desde,
                    'sla_warn_at' => $desde->addMinutes(35), 'sla_due_at' => $desde->addMinutes(45),
                ], $desde, $i, $etiquetas);
                $this->perguntas($ticket, $desde, mt_rand(1, 3));
            }

            for ($i = 0; $i < self::EM_ATENDIMENTO; $i++) {
                $dono = $i % 2 === 0 ? $admin : $atendente;
                $abriu = $agora->subMinutes(20 + $i * 7);
                $resposta = $abriu->addMinutes(3);
                $ticket = $this->ticket($canal->id, [
                    'sector_id' => $dono->is($admin) ? $setores[intdiv($i, 2) % count($setores)] : $dele[intdiv($i, 2) % count($dele)],
                    'assigned_user_id' => $dono->id, 'status' => TicketStatus::EM_ATENDIMENTO,
                    'first_wait_started_at' => $abriu, 'first_human_reply_at' => $resposta, 'last_outbound_at' => $resposta,
                    'auto_close_paused_at' => $i < 2 ? $resposta : null,
                ], $abriu, $i + 1, $etiquetas);
                $this->perguntas($ticket, $abriu, 1);
                $this->mensagem($ticket, MessageDirection::OUT, MessageOrigin::PAINEL, self::RESPOSTAS[$i % count(self::RESPOSTAS)], $resposta, $dono->id);

                // Cliente volta depois da resposta; `waiting_since` fica nulo de propósito: conversa com dono não entra na espera do SLA da fila.
                if ($i % 3 === 0) {
                    $this->mensagem($ticket, MessageDirection::IN, MessageOrigin::CONTATO, self::PERGUNTAS[($i + 5) % count(self::PERGUNTAS)], $resposta->addMinutes(2));
                }
            }

            for ($i = 0; $i < self::PENDENTE; $i++) {
                $abriu = $agora->subMinutes(5 + $i * 4);
                $this->perguntas($this->ticket($canal->id, ['status' => TicketStatus::PENDENTE], $abriu, $i, $etiquetas), $abriu, 1);
            }
        } finally {
            mt_srand();
        }
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @param  list<int>  $etiquetas
     */
    private function ticket(int $canal, array $atributos, CarbonImmutable $abriu, int $n, array $etiquetas): Ticket
    {
        $ticket = Ticket::factory()->create(['channel_id' => $canal, 'opened_at' => $abriu, ...$atributos]);

        if ($etiquetas !== [] && $n % 4 === 1) {
            $ticket->tags()->attach($etiquetas[intdiv($n, 4) % count($etiquetas)]);
        }

        return $ticket;
    }

    private function perguntas(Ticket $ticket, CarbonImmutable $inicio, int $quantas): void
    {
        for ($k = 0; $k < $quantas; $k++) {
            $this->mensagem($ticket, MessageDirection::IN, MessageOrigin::CONTATO, self::PERGUNTAS[mt_rand(0, count(self::PERGUNTAS) - 1)], $inicio->addSeconds($k * 40));
        }
    }

    private function mensagem(Ticket $ticket, MessageDirection $direcao, MessageOrigin $origem, string $texto, CarbonImmutable $quando, ?int $autor = null): void
    {
        Message::factory()->create(['ticket_id' => $ticket->id, 'direction' => $direcao, 'origin' => $origem, 'body' => $texto, 'sent_at' => $quando, 'author_user_id' => $autor]);

        if ($direcao === MessageDirection::IN) {
            $ticket->forceFill(['last_inbound_at' => $quando])->save(); // chamadas em ordem cronológica: a última vence
        }
    }
}
