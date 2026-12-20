<?php

namespace Tests\Feature\AutoClose;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\AutoClose\AutoCloseCandidates;
use App\Settings\AutoCloseSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function range;

/** O pré-filtro em SQL sozinho (o relógio e o comando só o veem depois dele). */
class AutoCloseCandidatesTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function overdue(array $attributes = []): Ticket
    {
        $ticket = Ticket::factory()->create($attributes + [
            'channel_id' => $this->channel->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);
        Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'sent_at' => now()->subDays(3),
        ]);

        return $ticket;
    }

    /** @return array<int, int> */
    private function ids(): array
    {
        return (new AutoCloseCandidates)->ids(CarbonImmutable::now(), AutoCloseSettings::snapshot());
    }

    /** Cria o vencido e mais `$total - 1` cópias em massa (contatos, chamados e mensagens por inserção direta, sem fábrica um a um). */
    private function overdueInBulk(int $total): void
    {
        $template = $this->overdue();
        $ticket = collect($template->getAttributes())->except('id', 'protocol');
        $message = collect(Message::query()->where('ticket_id', $template->id)->firstOrFail()->getAttributes())->except('id');
        $now = now();

        DB::table('contacts')->insert(array_map(
            fn (int $i): array => ['wa_id' => "bulk-{$i}", 'created_at' => $now, 'updated_at' => $now],
            range(1, $total - 1),
        ));
        $contacts = DB::table('contacts')->where('wa_id', 'like', 'bulk-%')->pluck('id');

        DB::table('tickets')->insert($contacts->map(fn (mixed $id): array => $ticket->merge(['contact_id' => $id])->all())->all());
        $ids = Ticket::query()->where('id', '>', $template->id)->pluck('id');

        foreach ($ids->chunk(200) as $chunk) {
            DB::table('messages')->insert($chunk->map(fn (mixed $id): array => $message->merge(['ticket_id' => $id, 'wa_message_id' => (string) Str::uuid()])->all())->all());
        }
    }

    /** @return array<string, array{int, array<int, int>}> total de candidatos e o tamanho esperado de cada uma das três rodadas */
    public static function lotes(): array
    {
        $limit = AutoCloseCandidates::LIMIT;

        return [
            'mais candidatos que o lote' => [$limit + 1, [$limit, 1, $limit]],
            'menos candidatos que o lote' => [3, [3, 3, 3]],
            'exatamente o lote' => [$limit, [$limit, $limit, $limit]],
        ];
    }

    /** @param  array<int, int>  $sizes */
    #[DataProvider('lotes')]
    public function test_rodadas_sucessivas_cobrem_todos_os_candidatos_e_o_cursor_volta_ao_inicio(int $total, array $sizes): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::now());
        $this->overdueInBulk($total);
        $all = Ticket::query()->orderBy('id')->pluck('id')->all();

        $rounds = [$this->ids(), $this->ids(), $this->ids()];

        $limit = AutoCloseCandidates::LIMIT;
        $first = array_slice($all, 0, $limit);
        $expected = $total > $limit ? [$first, array_slice($all, $limit), $first] : [$all, $all, $all];

        $this->assertSame($sizes, array_map('count', $rounds));
        $this->assertSame($expected, $rounds);
        $this->assertEqualsCanonicalizing($all, array_values(array_unique([...$rounds[0], ...$rounds[1]])));
    }

    public function test_vencido_entra_e_o_marcado_nao_fecha_sozinho_fica_de_fora(): void
    {
        $free = $this->overdue();
        $this->overdue(['auto_close_paused_at' => now()->subDay()]);

        $this->assertSame([$free->id], $this->ids());
    }

    public function test_so_a_ultima_mensagem_que_conta_decide_e_o_chamado_aparece_uma_vez(): void
    {
        $answered = $this->overdue();
        Message::factory()->create(['ticket_id' => $answered->id, 'direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO, 'sent_at' => now()->subDays(2)]);
        $twice = $this->overdue();
        Message::factory()->create(['ticket_id' => $twice->id, 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'sent_at' => now()->subDays(2)]);

        $this->assertSame([$twice->id], $this->ids());
    }

    public function test_pendente_vencido_sem_sessao_do_bot_entra_e_encerrado_nao(): void
    {
        $pending = $this->overdue(['status' => TicketStatus::PENDENTE]);
        $this->overdue(['status' => TicketStatus::ENCERRADO]);

        $this->assertSame([$pending->id], $this->ids());
    }
}
