<?php

namespace Tests\Feature\Navigation;

use App\Enums\TicketStatus;
use App\Livewire\Navigation\QueueItem;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QueueItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_o_selo_vermelho_some_no_refresh_quando_o_ticket_deixa_de_estar_estourado(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory()->connected()->create())->create([
            'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);
        $this->actingAs(User::factory()->create());

        $screen = Livewire::test(QueueItem::class)->assertSeeHtml('data-test="sla-badge"')->assertSeeHtml('data-test="queue-badge"');

        Ticket::query()->whereKey($ticket->id)->update(['sla_due_at' => now()->addHour()]);

        $screen->call('$refresh')->assertDontSeeHtml('data-test="sla-badge"')->assertSeeHtml('data-test="queue-badge"');
    }

    public function test_contadores_do_menu_tem_numeros_tabulares(): void
    {
        Ticket::factory()->for(Channel::factory()->connected()->create())->create([
            'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);
        $this->actingAs(User::factory()->create());

        $html = Livewire::test(QueueItem::class)->html();

        $this->assertMatchesRegularExpression('/data-test="queue-badge"[^>]*tabular-nums|tabular-nums[^>]*data-test="queue-badge"/', $html);
        $this->assertMatchesRegularExpression('/data-test="sla-badge"[^>]*tabular-nums|tabular-nums[^>]*data-test="sla-badge"/', $html);
    }

    public function test_escuta_o_que_muda_a_fila_e_os_alertas(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $listeners = Livewire::test(QueueItem::class)->instance()->getListeners();

        $this->assertSame([
            'echo-private:inbox,.ticket.updated', 'echo-private:inbox,.ticket.seen', 'ticket-seen', 'echo-private:users.'.$user->id.',.Illuminate\Notifications\Events\BroadcastNotificationCreated',
            'realtime-reconnected', 'alerts-refresh',
        ], array_keys($listeners));
    }

    private function estourar(): Ticket
    {
        return Ticket::factory()->for(Channel::factory()->connected()->create())->create([
            'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);
    }

    /** Decisão 3: o selo da barra inferior é o mesmo número do menu lateral (sem os silenciados) e só o vermelho, sem o de aguardando. */
    #[DataProvider('selosDaBarra')]
    public function test_o_selo_da_barra_inferior_e_o_mesmo_numero_do_menu_lateral(int $estourados, int $silenciados, ?string $nome, int $aguardando = 0): void
    {
        $this->actingAs($user = User::factory()->create());
        $channel = Channel::factory()->connected()->create();
        $overdue = ['status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)];
        Ticket::factory()->count($estourados)->for($channel)->create($overdue);
        Ticket::factory()->count($silenciados)->for($channel)->create($overdue + ['sla_alarm_muted_at' => now()]);
        Ticket::factory()->count($aguardando)->for($channel)->create(['status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subMinute()]);

        $menu = Livewire::test(QueueItem::class);
        $barra = Livewire::test(QueueItem::class, ['bar' => true]);

        $this->assertSame($estourados, app(SidebarState::class)->counts($user)['breached']);
        $barra->assertSet('counts.breached', $menu->get('counts.breached'))->assertViewHas('badge', $estourados)->assertDontSee('aguardando');
        $nome === null ? $barra->assertDontSee('SLA estourado') : $barra->assertSee($nome);
    }

    /** @return array<string, array{int, int, ?string, 2?: int}> */
    public static function selosDaBarra(): array
    {
        return [
            'sem estourado' => [0, 0, null],
            'com estourados' => [2, 0, '2 com SLA estourado'],
            'um silenciado não conta' => [1, 1, '1 com SLA estourado'],
            'aguardando sem estourar não vira número' => [2, 0, '2 com SLA estourado', 3],
        ];
    }

    public function test_ticket_updated_que_nao_muda_as_contagens_nao_redesenha(): void
    {
        $this->estourar();
        $this->actingAs(User::factory()->create());

        $screen = Livewire::test(QueueItem::class)->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_ticket_updated_que_muda_as_contagens_redesenha(): void
    {
        $this->actingAs(User::factory()->create());
        $screen = Livewire::test(QueueItem::class)->assertDontSeeHtml('data-test="sla-badge"');

        $this->estourar();
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSeeHtml('data-test="sla-badge"');
    }

    public function test_contagem_que_muda_conta_uma_vez_so_na_requisicao(): void
    {
        $this->actingAs(User::factory()->create());
        $screen = Livewire::test(QueueItem::class);
        $this->estourar();

        DB::enableQueryLog();
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);
        $contagens = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'count(*)') && str_contains($q['query'], 'sla_due_at'));

        $this->assertCount(1, $contagens);
    }

    public function test_dois_eventos_na_mesma_requisicao_mantem_o_redesenho(): void
    {
        $this->actingAs(User::factory()->create());
        $screen = Livewire::test(QueueItem::class);
        $this->estourar();

        $screen->update(calls: [['method' => 'onTicketUpdated', 'params' => [], 'path' => ''], ['method' => 'onTicketUpdated', 'params' => [], 'path' => '']]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSeeHtml('data-test="sla-badge"');
    }

    public function test_realtime_reconnected_e_alerts_refresh_redesenham_mesmo_sem_mudar(): void
    {
        $this->estourar();
        $this->actingAs(User::factory()->create());

        foreach (['realtime-reconnected', 'alerts-refresh'] as $evento) {
            $screen = Livewire::test(QueueItem::class)->dispatch($evento);
            $this->assertArrayHasKey('html', $screen->effects, $evento);
        }
    }

    public function test_redesenho_por_mudanca_de_contagem_preserva_o_item_ativo(): void
    {
        $this->actingAs(User::factory()->create());
        $screen = Livewire::test(QueueItem::class, ['current' => true]);

        $this->estourar();
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSeeHtml(' data-current="');
    }

    public function test_na_rota_da_fila_o_item_segue_ativo_depois_do_refresh(): void
    {
        $this->actingAs(User::factory()->create());

        $html = (string) $this->get('/inbox')->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $link = (new \DOMXPath($dom))->query('//a[@data-flux-sidebar-item][1]')->item(0);
        $this->assertTrue($link instanceof \DOMElement && $link->hasAttribute('data-current'));

        Livewire::test(QueueItem::class, ['current' => true])->call('$refresh')->assertSeeHtml(' data-current="');
        // O pedido de atualização do Livewire não é a rota da Fila: quem diz se é a página atual é o layout, uma vez só.
        Livewire::test(QueueItem::class, ['current' => false])->call('$refresh')->assertDontSeeHtml(' data-current="');
    }
}
