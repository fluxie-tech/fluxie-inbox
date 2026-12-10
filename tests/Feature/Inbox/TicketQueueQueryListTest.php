<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** `queue()` separa a lista (sem pendentes, filtrada pela aba) do grupo "Na automação" (só em Todos e Aguardando). */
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
        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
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

    /** @return array<string, array{string, string, list<string>, list<string>}> */
    public static function abas(): array
    {
        return [
            'Todos: tudo o que o atendente vê, e o pendente no grupo' => ['todos', '', ['aguardando', 'meu', 'colega'], ['pendente']],
            'Aguardando: só aguardando na lista, o grupo continua' => ['aguardando', '', ['aguardando'], ['pendente']],
            'Meus: só os meus, sem grupo' => ['meus', '', ['meu'], []],
            'Todos com busca: a busca vale para o grupo' => ['todos', 'Zeferino', [], ['pendente']],
        ];
    }

    /**
     * @param  list<string>  $list
     * @param  list<string>  $pending
     */
    #[DataProvider('abas')]
    public function test_a_aba_separa_a_lista_do_grupo_da_automacao(string $tab, string $search, array $list, array $pending): void
    {
        $data = app(TicketQueueQuery::class)->queue($this->me, $tab, null, $search, $this->me->queue_sort);

        $sorted = fn (array $keys): array => collect($keys)->map(intval(...))->sort()->values()->all();
        $expected = fn (array $names): array => $sorted(array_map(fn (string $name): int => $this->ids[$name], $names));

        $this->assertSame($expected($list), $sorted($data['list']->modelKeys()));
        $this->assertSame($expected($pending), $sorted($data['pending']->modelKeys()));
    }
}
