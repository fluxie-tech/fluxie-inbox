<?php

namespace Database\Seeders\Cenarios;

use App\Enums\ClosedReason;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\User;
use App\Services\Inbox\TicketProtocol;
use Carbon\CarbonImmutable;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

use function array_push;
use function array_rand;
use function array_values;
use function count;
use function mt_rand;
use function mt_srand;
use function range;

/**
 * 30 dias para os Relatórios: tickets com 1ª resposta medida (SLA de 10 min) de três atendentes em dois setores, com uns dias abaixo da
 * meta (dias "ruins", em que a atendente lenta entra), e mensagens recebidas de 7h a 21h, também em fins de semana. Determinístico (semente fixa).
 */
class RelatoriosDoMes extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    private const DIAS = 30;

    private const HORAS_DAS_MENSAGENS = [7, 8, 9, 9, 10, 10, 10, 11, 11, 12, 13, 14, 14, 15, 15, 16, 17, 18, 19, 20, 21];

    /** Fuso do banco (`app.timezone`): o `timestamp` não guarda fuso. */
    private string $banco;

    /** @var list<int> */
    private array $atendentes = [];

    /** @var list<int> */
    private array $setores = [];

    /** @var list<int> */
    private array $contatos = [];

    /** Contador que reparte contatos e setores entre os tickets. */
    private int $n = 0;

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();
        mt_srand(2026);

        try {
            $this->banco = config()->string('app.timezone');
            $this->n = 0;
            $this->expediente();
            $canal = CanalConectado::canal();
            $hoje = now(config()->string('app.display_timezone'))->toImmutable()->startOfDay();
            $this->atendentes = [
                UsuariosDeTeste::admin()->id,
                $this->atendente(AmbienteDeTesteSeeder::ATENDENTE_EMAIL, 'Atendente Teste'),
                $this->atendente('atendente2@teste.local', 'Carla Lenta'),
            ];
            $this->setores = array_values(Sector::query()->where('status', SectorStatus::ATIVO)->orderBy('menu_order')->limit(2)->get()->map(fn (Sector $s): int => $s->id)->all());
            $this->contatos = array_values(Contact::factory()->count(8)->create()->map(fn (Contact $c): int => $c->id)->all());
            $mensagens = [];

            for ($i = self::DIAS - 1; $i >= 0; $i--) {
                $dia = $hoje->subDays($i);
                array_push($mensagens, ...$this->ticketsRespondidos($canal->id, $dia, $i), ...$this->mensagensRecebidas($canal->id, $dia, $i));
            }

            DB::table('messages')->insert($mensagens);
        } finally {
            mt_srand();
        }
    }

    /**
     * Tickets com 1ª resposta medida de um dia (nenhum aos domingos, 2 aos sábados); nos dias "ruins" a atendente lenta entra. Devolve as mensagens deles.
     *
     * @return list<array<string, mixed>>
     */
    private function ticketsRespondidos(int $canal, CarbonImmutable $dia, int $i): array
    {
        $dow = $dia->dayOfWeek;
        $ruim = $i % 4 === 1 && $dow !== 0 && $dow !== 6;
        $quantos = $dow === 0 ? 0 : ($dow === 6 ? 2 : 4 + ($i * 7 % 5));
        $mensagens = [];

        for ($k = 1; $k <= $quantos; $k++) {
            $ator = $ruim ? $k % 3 : $k % 2;
            $atraso = match ($ator) {
                0 => mt_rand(2, 6),
                1 => $ruim ? mt_rand(9, 13) : mt_rand(7, 10),
                default => mt_rand(12, 20),
            };
            $abre = $dia->setTime(8 + mt_rand(0, $dow === 6 ? 2 : 8), mt_rand(0, 59));
            $responde = $abre->addMinutes($atraso)->addSeconds(mt_rand(0, 59));

            if ($responde->gt(now())) {
                continue;
            }

            $contato = $this->contatos[$this->n % count($this->contatos)];
            $id = $this->ticket($canal, $contato, $this->setores[$this->n++ % count($this->setores)], $this->atendentes[$ator], $abre, $responde);
            $mensagens[] = $this->mensagem($id, $canal, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $abre);
            $mensagens[] = $this->mensagem($id, $canal, $contato, MessageDirection::OUT, MessageOrigin::PAINEL, $this->atendentes[$ator], $responde);
        }

        return $mensagens;
    }

    /**
     * Mensagens recebidas do dia (inclusive domingo e noite), num ticket sem resposta medida.
     *
     * @return list<array<string, mixed>>
     */
    private function mensagensRecebidas(int $canal, CarbonImmutable $dia, int $i): array
    {
        $horarios = collect(range(1, 8 + $i * 3 % 7))
            ->map(fn () => $dia->setTime(self::HORAS_DAS_MENSAGENS[array_rand(self::HORAS_DAS_MENSAGENS)], mt_rand(0, 59)))
            ->reject(fn (CarbonImmutable $h) => $h->gt(now()))
            ->sort()
            ->values();

        if ($horarios->isEmpty()) {
            return [];
        }

        $contato = $this->contatos[$this->n++ % count($this->contatos)];
        $id = $this->ticket($canal, $contato, null, null, $horarios->firstOrFail(), null, $horarios->last());

        return array_values($horarios->map(fn (CarbonImmutable $h) => $this->mensagem($id, $canal, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $h))->all());
    }

    /** Seg a sex 8h às 18h e sábado 8h às 12h, só se ainda não houver faixa cadastrada. */
    private function expediente(): void
    {
        if (BusinessHour::query()->exists()) {
            return;
        }

        foreach ([1, 2, 3, 4, 5] as $dia) {
            BusinessHour::query()->create(['weekday' => $dia, 'opens_at' => '08:00:00', 'closes_at' => '18:00:00']);
        }

        BusinessHour::query()->create(['weekday' => 6, 'opens_at' => '08:00:00', 'closes_at' => '12:00:00']);
    }

    private function atendente(string $email, string $nome): int
    {
        return User::query()->updateOrCreate(['email' => $email], [
            'name' => $nome, 'password' => AmbienteDeTesteSeeder::SENHA, 'role' => UserRole::ATENDENTE, 'active' => true, 'email_verified_at' => now(),
        ])->id;
    }

    /** Ticket já encerrado; com `$responde` é uma 1ª resposta medida (a espera começa na abertura), sem ele só guarda mensagens recebidas. */
    private function ticket(int $canal, int $contato, ?int $setor, ?int $atendente, CarbonImmutable $abre, ?CarbonImmutable $responde, ?CarbonImmutable $ultima = null): int
    {
        $fim = ($responde ?? $ultima ?? $abre)->addMinutes(20)->min(now());

        return DB::table('tickets')->insertGetId([
            'protocol' => TicketProtocol::next($abre),
            'contact_id' => $contato,
            'channel_id' => $canal,
            'sector_id' => $setor,
            'assigned_user_id' => $atendente,
            'status' => TicketStatus::ENCERRADO->value,
            'opened_at' => $this->grava($abre),
            'first_wait_started_at' => $responde === null ? null : $this->grava($abre),
            'first_human_reply_at' => $responde === null ? null : $this->grava($responde),
            'last_inbound_at' => $this->grava($ultima ?? $abre),
            'last_outbound_at' => $responde === null ? null : $this->grava($responde),
            'closed_at' => $this->grava($fim),
            'closed_reason' => ClosedReason::MANUAL->value,
            'created_at' => $this->grava($abre),
            'updated_at' => $this->grava($fim),
        ]);
    }

    /** @return array<string, mixed> */
    private function mensagem(int $ticket, int $canal, int $contato, MessageDirection $direcao, MessageOrigin $origem, ?int $autor, CarbonImmutable $quando): array
    {
        return [
            'ticket_id' => $ticket, 'channel_id' => $canal, 'contact_id' => $contato, 'direction' => $direcao->value, 'type' => 'text',
            'body' => $direcao === MessageDirection::IN ? 'Preciso de ajuda com meu pedido.' : 'Claro, já verifico para você.',
            'origin' => $origem->value, 'author_user_id' => $autor, 'sent_at' => $this->grava($quando),
            'created_at' => $this->grava($quando), 'updated_at' => $this->grava($quando),
        ];
    }

    private function grava(CarbonImmutable $quando): string
    {
        return $quando->setTimezone($this->banco)->format('Y-m-d H:i:s');
    }
}
