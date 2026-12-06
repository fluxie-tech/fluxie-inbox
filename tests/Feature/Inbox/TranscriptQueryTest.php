<?php

namespace Tests\Feature\Inbox;

use App\Enums\UserRole;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A página da conversa: as últimas mensagens, o aviso de que há mais antigas e as notas do intervalo carregado. */
class TranscriptQueryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->ticket = Ticket::factory()->create();
    }

    private function mensagens(int $quantas): void
    {
        for ($n = 1; $n <= $quantas; $n++) {
            Message::factory()->for($this->ticket)->create(['body' => "msg-{$n}", 'sent_at' => now()->subMinutes($quantas - $n + 1)]);
        }
    }

    /**
     * @param  array{sent_at: string, id: int}|null  $from
     * @return array{messages: Collection<int, Message>, notes: Collection<int, TicketNote>, hasMore: bool, capped: bool, oldest: array{sent_at: string, id: int}|null}
     */
    private function pagina(?array $from = null, int $page = TranscriptQuery::PAGE): array
    {
        return app(TranscriptQuery::class)->for($this->admin, $this->ticket->id, $from, $page);
    }

    /** @return array{sent_at: string, id: int} o cursor da mensagem mais antiga do ticket */
    private function daPrimeira(): array
    {
        $oldest = $this->ticket->messages()->orderBy('sent_at')->orderBy('id')->firstOrFail();

        return ['sent_at' => $oldest->sent_at->format('Y-m-d H:i:s'), 'id' => $oldest->id];
    }

    public function test_traz_as_50_mais_recentes_e_avisa_que_ha_mais(): void
    {
        $this->mensagens(55);

        $page = $this->pagina();

        $this->assertCount(50, $page['messages']);
        $this->assertSame('msg-6', $page['messages']->first()?->body);
        $this->assertSame('msg-55', $page['messages']->last()?->body);
        $this->assertTrue($page['hasMore']);

        $all = $this->pagina(null, 100);
        $this->assertCount(55, $all['messages']);
        $this->assertFalse($all['hasMore']);
    }

    public function test_has_more_e_falso_com_exatamente_50(): void
    {
        $this->mensagens(50);
        $this->assertFalse($this->pagina()['hasMore']);

        Message::factory()->for($this->ticket)->create(['sent_at' => now()->addMinute()]);
        $this->assertTrue($this->pagina()['hasMore']);
    }

    public function test_nota_nova_nao_some_com_mais_de_200_notas(): void
    {
        $this->mensagens(1);

        foreach (range(1, 204) as $n) {
            TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => "nota-{$n}", 'created_at' => now()->addSeconds($n)]);
        }
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => 'ULTIMA', 'created_at' => now()->addSeconds(300)]);

        $notes = $this->pagina()['notes'];

        $this->assertCount(205, $notes);
        $this->assertSame('ULTIMA', $notes->last()?->body);
    }

    public function test_nota_anterior_a_mais_antiga_carregada_so_vem_com_ver_anteriores(): void
    {
        $this->mensagens(60);
        // Entre a 5ª e a 6ª mensagem: fica fora da primeira página (50) e entra com 100.
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => 'antiga', 'created_at' => now()->subMinutes(55)->subSeconds(30)]);

        $this->assertNotContains('antiga', $this->pagina()['notes']->pluck('body')->all());
        $this->assertContains('antiga', $this->pagina($this->daPrimeira())['notes']->pluck('body')->all());
    }

    public function test_nota_anterior_a_primeira_mensagem_aparece_sem_mais_anteriores(): void
    {
        $this->mensagens(10);
        TicketNote::factory()->create(['ticket_id' => $this->ticket->id, 'body' => 'antes de tudo', 'created_at' => now()->subHour()]);

        $page = $this->pagina();

        $this->assertFalse($page['hasMore']);
        $this->assertContains('antes de tudo', $page['notes']->pluck('body')->all());
    }

    public function test_cursor_considera_sent_at_e_nao_so_o_id(): void
    {
        $this->mensagens(60);
        $cursor = $this->pagina()['oldest'];
        // Id maior que todas, mas anterior a todas pelo horário (mensagem recuperada).
        $recuperada = Message::factory()->for($this->ticket)->create(['body' => 'recuperada', 'sent_at' => now()->subDay()]);

        $this->assertNotNull($cursor);
        $this->assertNotContains($recuperada->id, $this->pagina($cursor)['messages']->modelKeys());

        $older = app(TranscriptQuery::class)->older($this->admin, $this->ticket->id, $cursor);
        $this->assertNotNull($older);
        $bodies = $this->pagina($older)['messages']->pluck('body')->all();

        $this->assertSame(1, count(array_keys($bodies, 'recuperada', true)));
        $this->assertSame('recuperada', $bodies[0]);
    }

    public function test_ver_anteriores_nao_passa_do_teto(): void
    {
        $total = TranscriptQuery::MAX + 10;
        $rows = [];

        foreach (range(1, $total) as $n) {
            $rows[] = [
                'ticket_id' => $this->ticket->id, 'channel_id' => $this->ticket->channel_id, 'contact_id' => $this->ticket->contact_id,
                'wa_message_id' => "lote-{$n}", 'direction' => 'in', 'type' => 'text', 'body' => "m{$n}", 'origin' => 'contato',
                'sent_at' => now()->subSeconds($total - $n)->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        Message::query()->insert($rows);
        // 975 na tela: a 36ª mais antiga é o cursor.
        $from = $this->ticket->messages()->orderBy('sent_at')->orderBy('id')->skip(35)->firstOrFail();
        $cursor = ['sent_at' => $from->sent_at->format('Y-m-d H:i:s'), 'id' => $from->id];
        $this->assertCount(975, $this->pagina($cursor)['messages']);

        $older = app(TranscriptQuery::class)->older($this->admin, $this->ticket->id, $cursor);
        $this->assertNotNull($older);
        $page = $this->pagina($older);

        $this->assertCount(TranscriptQuery::MAX, $page['messages']);
        $this->assertTrue($page['capped']);
    }

    public function test_ticket_invisivel_nao_devolve_nada(): void
    {
        $this->mensagens(3);
        $outro = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket->update(['sector_id' => Sector::factory()->create()->id]);

        $page = app(TranscriptQuery::class)->for($outro, $this->ticket->id);

        $this->assertCount(0, $page['messages']);
        $this->assertFalse($page['hasMore']);
    }
}
