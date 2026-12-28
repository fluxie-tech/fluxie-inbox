<?php

namespace Tests\Feature\Navigation;

use App\Enums\MessageDirection;
use App\Enums\QueueSort;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Navigation\QueueItem;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O "(N)" do título da aba: as conversas com selo de não lidas que a pessoa vê na Fila (decisão 6, opção A). */
class UnreadTitleTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $mine;

    private Sector $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create();
        $this->mine = Sector::factory()->create();
        $this->other = Sector::factory()->create();
    }

    /** @param  array<string, mixed>  $attrs */
    private function ticket(int $unread, array $attrs = []): Ticket
    {
        $ticket = Ticket::factory()->for($this->channel)->create([
            'status' => TicketStatus::AGUARDANDO, 'sector_id' => $this->mine->id, 'waiting_since' => now()->subMinute(), ...$attrs,
        ]);
        Message::factory()->count($unread)->for($ticket)->create(['direction' => MessageDirection::IN]);

        return $ticket;
    }

    /** Papel de quem olha o título, e o que ele deve contar (um ticket por linha de "dados"). */
    #[DataProvider('cenarios')]
    public function test_o_n_e_a_soma_de_conversas_com_selo_que_a_pessoa_ve_na_fila(UserRole $role, bool $inMySector, int $esperado): void
    {
        $user = User::factory()->create(['role' => $role]);
        $inMySector && $user->sectors()->attach($this->mine);

        $this->ticket(3);                                                            // 1 conversa, mesmo com 3 mensagens
        $this->ticket(1);                                                            // outra
        $this->ticket(0);                                                            // sem mensagem do cliente: sem selo
        $this->ticket(2, ['sector_id' => $this->other->id]);                         // setor de outro
        $this->ticket(2, ['status' => TicketStatus::PENDENTE]);                      // na Automação: fora de Todos
        $this->ticket(2, ['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
        $lida = $this->ticket(2);
        $lida->forceFill(['agent_seen_message_id' => $lida->messages()->max('id')])->save(); // já vista

        $card = app(TicketQueueQuery::class)->queue($user, 'todos', null, '', QueueSort::URGENTE)['list']
            ->filter(fn (Ticket $t): bool => $t->getAttribute('unread') > 0)->count();

        $this->assertSame($esperado, app(SidebarState::class)->unread($user));
        $this->assertSame($card, app(SidebarState::class)->unread($user), 'o título e o selo do card divergiram');
        $this->assertSame($esperado, app(SidebarState::class)->counts($user)['unread']);
    }

    /** @return array<string, array{UserRole, bool, int}> */
    public static function cenarios(): array
    {
        return [
            'atendente do setor' => [UserRole::ATENDENTE, true, 2],
            'atendente de outro setor' => [UserRole::ATENDENTE, false, 0],
            'supervisor vê todos os setores' => [UserRole::SUPERVISOR, false, 3],
            'admin vê todos os setores' => [UserRole::ADMIN, false, 3],
        ];
    }

    public function test_o_n_nao_custa_consulta_a_mais_por_evento(): void
    {
        $user = User::factory()->admin()->create();
        $this->ticket(1);

        DB::enableQueryLog();
        app(SidebarState::class)->counts($user);

        $this->assertCount(2, DB::getQueryLog(), 'aguardando e não lidas dividem a consulta; estourados é a outra');
    }

    public function test_o_menu_avisa_o_navegador_do_n_quando_ele_muda(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $screen = Livewire::test(QueueItem::class)->assertDispatched('queue-unread', count: 0);

        $this->ticket(2);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999])->assertDispatched('queue-unread', count: 1);
    }

    public function test_ler_a_conversa_redesenha_o_n_na_mesma_aba(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $ticket = $this->ticket(2, ['assigned_user_id' => $user->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $screen = Livewire::test(QueueItem::class)->assertDispatched('queue-unread', count: 1);

        Livewire::test(Inbox::class)->call('select', $ticket->id)->assertDispatched('queue-unread', count: 0)->assertNotDispatched('ticket-seen');
        $screen->dispatch('ticket-seen')->assertDispatched('queue-unread', count: 0);
    }

    public function test_a_pagina_traz_o_n_no_titulo_e_some_com_zero(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $title = fn (): string => preg_match('/<title>\s*(.*?)\s*<\/title>/s', (string) $this->get('/inbox')->assertOk()->getContent(), $m) ? $m[1] : '';

        $this->assertStringStartsNotWith('(', $title());

        $this->ticket(1);
        $this->ticket(1);

        $this->assertStringStartsWith('(2) ', $title());
    }

    public function test_a_tela_de_acesso_nao_traz_o_n_no_titulo_mesmo_com_sessao_ativa(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->ticket(1);
        $this->ticket(1);

        preg_match('/<title>\s*(.*?)\s*<\/title>/s', (string) $this->get(route('password.confirm'))->assertOk()->getContent(), $m);

        $this->assertStringStartsNotWith('(', $m[1]);
    }

    /** Abrir a conversa zera o título sem passar pelo menu, que segue com o número antigo: o próximo aviso igual ainda precisa chegar. */
    public function test_numero_igual_ao_ultimo_do_menu_ainda_corrige_o_titulo(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->ticket(1);
        $screen = Livewire::test(QueueItem::class)->assertDispatched('queue-unread', count: 1);

        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999])->assertRenderSkipped()->assertDispatched('queue-unread', count: 1);
    }

    /** Corrida: o menu contou antes de a conversa ser aberta e responde depois. O navegador descarta a contagem lida primeiro. */
    public function test_a_contagem_da_abertura_e_mais_nova_que_a_do_menu_em_andamento(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $ticket = $this->ticket(1, ['assigned_user_id' => $user->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $at = fn (Testable $screen): float => collect($screen->effects['dispatches'])->firstWhere('name', 'queue-unread')['params']['at'];

        $menu = Livewire::test(QueueItem::class);
        $atrasada = $at($menu->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]));
        $abertura = $at(Livewire::test(Inbox::class)->call('select', $ticket->id));

        $this->assertGreaterThan(0, $atrasada);
        $this->assertGreaterThan($atrasada, $abertura);
    }
}
