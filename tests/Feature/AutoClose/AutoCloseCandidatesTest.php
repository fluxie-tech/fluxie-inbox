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
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

use function array_map;
use function array_slice;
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

    #[TestWith([AutoCloseCandidates::LIMIT + 1])]
    #[TestWith([AutoCloseCandidates::LIMIT])]
    public function test_rodadas_sucessivas_cobrem_todos_os_candidatos_e_o_cursor_volta_ao_inicio(int $total): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::now());
        $this->overdueInBulk($total);
        $all = Ticket::query()->orderBy('id')->pluck('id')->all();

        $rounds = [$this->ids(), $this->ids(), $this->ids()];

        $first = array_slice($all, 0, AutoCloseCandidates::LIMIT);
        $this->assertSame([$first, array_slice($all, AutoCloseCandidates::LIMIT) ?: $first, $first], $rounds);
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
