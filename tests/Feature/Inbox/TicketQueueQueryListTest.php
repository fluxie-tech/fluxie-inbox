<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;

/** `queue()` devolve a lista da aba; com o botão "Na automação" ligado (só em Todos e Aguardando) a lista são só os tickets da Automação. */
class TicketQueueQueryListTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Sector $mine;

    private Sector $other;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mine = Sector::factory()->create();
        $this->other = Sector::factory()->create();
        $this->me = User::factory()->create();
        $this->me->sectors()->attach($this->mine);

        $this->make('pendente', TicketStatus::PENDENTE, $this->other, 'Zeferino Pendente');
        $this->make('aguardando', TicketStatus::AGUARDANDO, $this->mine);
        $this->make('alheio', TicketStatus::AGUARDANDO, $this->other);
        $this->make('meu', TicketStatus::EM_ATENDIMENTO, $this->mine, null, $this->me);
        $this->make('colega', TicketStatus::EM_ATENDIMENTO, $this->mine);
    }

    private function make(string $key, TicketStatus $status, Sector $sector, ?string $name = null, ?User $assignee = null): void
    {
        $this->ids[$key] = Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'contact_id' => Contact::factory()->create($name === null ? [] : ['name' => $name])->id,
            'status' => $status,
            'sector_id' => $sector->id,
            'assigned_user_id' => $assignee?->id,
        ])->id;
    }

    /** @return array<string, array{string, string, bool, list<string>}> */
    public static function abas(): array
    {
        return [
            'Todos: tudo o que o atendente vê, menos a Automação' => ['todos', '', false, ['aguardando', 'meu', 'colega']],
            'Aguardando: só aguardando' => ['aguardando', '', false, ['aguardando']],
            'Meus: só os meus' => ['meus', '', false, ['meu']],
            'Todos ligado: só a Automação' => ['todos', '', true, ['pendente']],
            'Aguardando ligado: só a Automação' => ['aguardando', '', true, ['pendente']],
            'Todos ligado com busca: a busca vale' => ['todos', 'Zeferino', true, ['pendente']],
            'Todos ligado com busca sem resultado' => ['todos', 'Ninguém', true, []],
            'Meus ligado: o botão não existe, vale a aba' => ['meus', '', true, ['meu']],
            'Todos com busca e botão desligado: a Automação entra' => ['todos', 'Zeferino', false, ['pendente']],
            'Aguardando com busca e botão desligado: a Automação entra' => ['aguardando', 'Zeferino', false, ['pendente']],
            'Meus com busca: a Automação não entra' => ['meus', 'Zeferino', false, []],
        ];
    }

    /** @param  list<string>  $list */
    #[DataProvider('abas')]
    public function test_a_aba_e_o_botao_da_automacao_definem_a_lista(string $tab, string $search, bool $bot, array $list): void
    {
        $data = app(TicketQueueQuery::class)->queue($this->me, $tab, null, $search, $this->me->queue_sort, $bot);

        $sorted = fn (array $keys): array => collect($keys)->map(intval(...))->sort()->values()->all();
        $expected = fn (array $names): array => $sorted(array_map(fn (string $name): int => $this->ids[$name], $names));

        $this->assertSame($expected($list), $sorted($data['list']->modelKeys()));
    }

    public function test_busca_so_com_espacos_nao_traz_a_automacao(): void
    {
        $data = app(TicketQueueQuery::class)->queue($this->me, 'todos', null, '   ', $this->me->queue_sort);

        $this->assertNotContains($this->ids['pendente'], $data['list']->modelKeys());
        $this->assertContains($this->ids['aguardando'], $data['list']->modelKeys());
    }

    public function test_busca_na_aba_aguardando_traz_os_aguardando_e_a_automacao_que_casam(): void
    {
        $this->make('zef', TicketStatus::AGUARDANDO, $this->mine, 'Zeferino Dois');

        $data = app(TicketQueueQuery::class)->queue($this->me, 'aguardando', null, 'Zeferino', $this->me->queue_sort);

        $this->assertEqualsCanonicalizing([$this->ids['pendente'], $this->ids['zef']], $data['list']->modelKeys());
    }

    public function test_encerrados_recentes_so_vem_na_aba_encerrados(): void
    {
        $this->make('fechado', TicketStatus::ENCERRADO, $this->mine);
        Ticket::query()->whereKey($this->ids['fechado'])->update(['closed_at' => now()]);
        $query = app(TicketQueueQuery::class);

        $this->assertSame([], $query->queue($this->me, 'todos', null, '', $this->me->queue_sort)['closed']->modelKeys());
        $this->assertSame([$this->ids['fechado']], $query->queue($this->me, 'encerrados', null, '', $this->me->queue_sort)['closed']->modelKeys());
    }

    public function test_conversa_aberta_leva_o_digitando_do_cliente_so_dela(): void
    {
        $query = app(TicketQueueQuery::class);
        $ticket = Ticket::query()->findOrFail($this->ids['aguardando']);
        Cache::put('client-presence:'.$ticket->id, 'digitando', 60);

        $this->assertSame([$ticket->id => 'digitando'], $query->conversation($this->me, $ticket)['clientPresence']);
        $this->assertSame([], $query->conversation($this->me, null)['clientPresence']);
    }
}
