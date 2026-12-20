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

use function str_contains;

class QueueItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contagem_de_estourados_zera_no_refresh_quando_o_ticket_deixa_de_estar_estourado(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory()->connected()->create())->create([
            'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);
        $this->actingAs(User::factory()->create());

        $screen = Livewire::test(QueueItem::class)->assertSet('counts.breached', 1)->assertSet('counts.waiting', 1);

        Ticket::query()->whereKey($ticket->id)->update(['sla_due_at' => now()->addHour()]);

        $screen->call('$refresh')->assertSet('counts.breached', 0)->assertSet('counts.waiting', 1);
    }

    public function test_escuta_o_que_muda_a_fila_e_os_alertas(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $listeners = Livewire::test(QueueItem::class)->effects['listeners'];

        $this->assertSame([
            'echo-private:inbox,.ticket.updated', 'echo-private:inbox,.ticket.seen', 'ticket-seen', 'echo-private:users.'.$user->id.',.Illuminate\Notifications\Events\BroadcastNotificationCreated',
            'realtime-reconnected', 'alerts-refresh',
        ], $listeners);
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
        $screen = Livewire::test(QueueItem::class)->assertSet('counts.breached', 0);

        $this->estourar();
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSet('counts.breached', 1);
    }

    public function test_visto_de_ticket_que_a_pessoa_nao_ve_nao_reconta_e_o_de_ticket_visivel_sim(): void
    {
        $this->actingAs(User::factory()->create());
        $screen = Livewire::test(QueueItem::class);
        $aberto = $this->estourar();
        $fechado = Ticket::factory()->for($aberto->channel)->create(['status' => TicketStatus::ENCERRADO]);

        DB::enableQueryLog();
        $screen->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => $fechado->id]);
        $contagens = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'count(*)'));
        $this->assertCount(0, $contagens);
        $screen->assertSet('counts.breached', 0);

        $screen->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => $aberto->id])->assertSet('counts.breached', 1);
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
        $screen->assertSet('counts.breached', 1);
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
        $screen->assertSet('current', true);
    }

    public function test_o_item_ativo_vem_do_layout_e_o_refresh_nao_o_muda(): void
    {
        $this->actingAs(User::factory()->create());

        // O pedido de atualização do Livewire não é a rota da Fila: quem diz se é a página atual é o layout, uma vez só.
        Livewire::test(QueueItem::class, ['current' => true])->call('$refresh')->assertSet('current', true);
        Livewire::test(QueueItem::class, ['current' => false])->call('$refresh')->assertSet('current', false);
    }

    public function test_sem_usuario_nao_ha_numeros_nem_item(): void
    {
        $tela = Livewire::test(QueueItem::class)->assertSet('counts', ['waiting' => 0, 'breached' => 0, 'unread' => 0]);
        $this->assertNull($tela->viewData('item'));
        $this->assertSame(['waiting' => 0, 'breached' => 0, 'unread' => 0], $tela->viewData('counts'));

        // O visto de um ticket válido sem usuário só recalcula (nada para consultar).
        $tela->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => 5]);
        $this->assertArrayNotHasKey('html', $tela->effects);
    }

    public function test_visto_com_ticket_invalido_recalcula_em_vez_de_pular(): void
    {
        $this->actingAs(User::factory()->create());
        $tela = Livewire::test(QueueItem::class);
        $this->estourar();

        $tela->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => 'abc']);

        $this->assertArrayHasKey('html', $tela->effects);
        $tela->assertSet('counts.breached', 1);
    }

    public function test_visto_de_ticket_visivel_sem_mudar_os_numeros_nao_redesenha(): void
    {
        $this->actingAs(User::factory()->create());
        $aberto = $this->estourar();
        $tela = Livewire::test(QueueItem::class);

        $tela->dispatch('echo-private:inbox,.ticket.seen', ['ticket_id' => $aberto->id]);

        $this->assertArrayNotHasKey('html', $tela->effects);
    }

    public function test_o_marcador_de_espaco_vem_sem_selos(): void
    {
        $this->actingAs(User::factory()->create());
        $vazio = ['waiting' => 0, 'breached' => 0, 'unread' => 0];

        $menu = (new QueueItem)->placeholder()->getData();
        $barra = (new QueueItem)->placeholder(['bar' => true])->getData();

        $this->assertSame($vazio, $menu['counts']);
        $this->assertSame(0, $barra['badge']);
    }

    public function test_a_tela_entrega_ao_desenho_os_numeros_e_o_item_ativo(): void
    {
        $this->actingAs(User::factory()->create());
        $this->estourar();

        Livewire::test(QueueItem::class, ['current' => true])
            ->assertViewHas('current', true)
            ->assertViewHas('counts', ['waiting' => 1, 'breached' => 1, 'unread' => 0]);
        Livewire::test(QueueItem::class, ['bar' => true, 'current' => true])
            ->assertViewHas('current', true)
            ->assertViewHas('badge', 1);
    }
}
