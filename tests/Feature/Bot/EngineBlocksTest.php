<?php

namespace Tests\Feature\Bot;

use App\Enums\NoteOrigin;
use App\Enums\TicketStatus;
use App\Events\TicketQueued;
use App\Models\BotSession;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Models\WorkflowVersion;
use App\Notifications\TicketAssigned;
use App\Services\Bot\BotEngine;
use App\Services\Inbox\SlaClock;
use App\Services\Team\UserActivity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsBotFlows;
use Tests\TestCase;

use function str_starts_with;

/** Os blocos e validações da fatia 4a, pelo motor real. */
class EngineBlocksTest extends TestCase
{
    use BuildsBotFlows;
    use RefreshDatabase;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Sector::factory()->create(['name' => 'Vendas', 'menu_order' => 1]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create(['name' => 'Maria'])->id,
            'status' => TicketStatus::PENDENTE,
        ]);
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes
     * @param  list<array{string, string, string}>  $edges
     */
    private function start(array $nodes, array $edges): BotSession
    {
        $version = $this->version($nodes, $edges);

        return app(BotEngine::class)->startIfPending($this->ticket, $version);
    }

    private function say(BotSession $session, string $text): void
    {
        $message = Message::factory()->create(['ticket_id' => $this->ticket->id, 'type' => 'text', 'body' => $text]);
        app(BotEngine::class)->receive($session->fresh() ?? $session, $message);
    }

    /** @return array{list<array{string, string, array<string, mixed>}>, list<array{string, string, string}>} */
    private function askCnpj(): array
    {
        return [
            [
                ['i', 'inicio', []],
                ['p', 'pergunta', ['texto' => 'Seu CNPJ?', 'variavel' => 'cnpj', 'validacao' => 'cnpj', 'invalido' => 'CNPJ inválido.']],
                ['n', 'mensagem', ['texto' => 'Recebi {{cnpj}}.']],
                ['e', 'encerrar', []],
            ],
            [['i', 'out', 'p'], ['p', 'out', 'n'], ['n', 'out', 'e']],
        ];
    }

    public function test_pergunta_cnpj_guarda_formatado(): void
    {
        $session = $this->start(...$this->askCnpj());

        $this->say($session, '11222333000181');

        $this->assertSame('Recebi 11.222.333/0001-81.', $this->botTexts()[1]);
    }

    public function test_pergunta_cnpj_invalido_repete_e_na_terceira_vai_a_fila(): void
    {
        $session = $this->start(...$this->askCnpj());

        $this->say($session, '11222333000180');
        $this->assertSame('CNPJ inválido.', $this->botTexts()[1]);
        $this->assertSame(TicketStatus::PENDENTE, $this->ticket->fresh()?->status);

        $this->say($session, 'abc');
        $this->say($session, '1');

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket->fresh()?->status);
        $this->assertNotContains('Recebi 1.', $this->botTexts());
    }

    public function test_pergunta_sem_validacao_nova_continua_igual(): void
    {
        $session = $this->start(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Qtd?', 'variavel' => 'qtd', 'validacao' => 'numero']], ['n', 'mensagem', ['texto' => 'Qtd {{qtd}}.']], ['e', 'encerrar', []]],
            [['i', 'out', 'p'], ['p', 'out', 'n'], ['n', 'out', 'e']],
        );

        $this->say($session, 'doze');
        $this->assertNotContains('Qtd doze.', $this->botTexts());

        $this->say($session, '12');
        $this->assertContains('Qtd 12.', $this->botTexts());
    }

    public function test_nota_grava_origem_bot_sem_autor_com_as_variaveis(): void
    {
        $version = WorkflowVersion::factory()->create(['graph' => [
            'nodes' => [
                ['id' => 'i', 'type' => 'inicio', 'x' => 0, 'y' => 0, 'data' => []],
                ['id' => 'p', 'type' => 'pergunta', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'CNPJ?', 'variavel' => 'cnpj', 'validacao' => 'cnpj']],
                ['id' => 'n', 'type' => 'nota', 'x' => 0, 'y' => 0, 'data' => ['texto' => 'CNPJ {{cnpj}} e [{{inexistente}}]']],
                ['id' => 'e', 'type' => 'encerrar', 'x' => 0, 'y' => 0, 'data' => []],
            ],
            'edges' => [['from' => 'i', 'port' => 'out', 'to' => 'p'], ['from' => 'p', 'port' => 'out', 'to' => 'n'], ['from' => 'n', 'port' => 'out', 'to' => 'e']],
        ]]);
        $session = app(BotEngine::class)->startIfPending($this->ticket, $version);

        $this->say($session, '11222333000181');

        $note = TicketNote::query()->where('ticket_id', $this->ticket->id)->sole();
        $this->assertSame(NoteOrigin::BOT, $note->origin);
        $this->assertNull($note->user_id);
        $this->assertSame('CNPJ 11.222.333/0001-81 e []', $note->body);
    }

    public function test_nota_aparada_e_sem_nada_quando_so_tem_variavel_desconhecida(): void
    {
        $this->start(
            [['i', 'inicio', []], ['a', 'nota', ['texto' => "  {{x}} Pedido {{y}}\n "]], ['b', 'nota', ['texto' => ' {{z}} ']], ['e', 'encerrar', []]],
            [['i', 'out', 'a'], ['a', 'out', 'b'], ['b', 'out', 'e']],
        );

        $this->assertSame(['Pedido'], TicketNote::query()->where('ticket_id', $this->ticket->id)->pluck('body')->all());
    }

    public function test_transferir_com_setor_da_variavel_em_texto_numerico_nao_inteiro(): void
    {
        $suporte = Sector::factory()->create(['name' => 'Suporte', 'menu_order' => 2]);
        $session = $this->start(
            [['i', 'inicio', []], ['p', 'pergunta', ['texto' => 'Setor?', 'variavel' => 'setor_id']], ['t', 'transferir', []]],
            [['i', 'out', 'p'], ['p', 'out', 't']],
        );

        $this->say($session, $suporte->id.'.0');

        $this->assertSame($suporte->id, $this->ticket->fresh()?->sector_id);
    }

    /** @param  array<string, mixed>  $data */
    private function transfer(array $data): BotSession
    {
        return $this->start([['i', 'inicio', []], ['t', 'transferir', $data]], [['i', 'out', 't']]);
    }

    private function attendant(bool $active = true, bool $inVendas = true): User
    {
        $user = User::factory()->create(['active' => $active]);

        if ($inVendas) {
            $user->sectors()->attach(Sector::query()->where('name', 'Vendas')->firstOrFail());
        }

        app(UserActivity::class)->touch($user); // em uso agora: só quem usa o app recebe da Automação

        return $user;
    }

    public function test_atribuir_a_assume_o_ticket_para_a_pessoa_do_setor(): void
    {
        Notification::fake();
        $user = $this->attendant();

        $this->transfer(['setor_id' => Sector::query()->firstOrFail()->id, 'atribuir_a' => $user->id]);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket?->status);
        $this->assertSame($user->id, $ticket?->assigned_user_id);
        $this->assertTrue(TicketEvent::query()->where('ticket_id', $ticket?->id)->where('type', 'claimed')->exists());
        Notification::assertSentTo($user, TicketAssigned::class);
    }

    /** @return array<string, array{string}> */
    public static function notAssignable(): array
    {
        return [
            'pessoa inativa' => ['inactive'],
            'pessoa de outro setor' => ['otherSector'],
            'pessoa que não existe' => ['missing'],
        ];
    }

    #[DataProvider('notAssignable')]
    public function test_atribuir_a_que_nao_pode_deixa_so_na_fila(string $case): void
    {
        $id = match ($case) {
            'inactive' => $this->attendant(active: false)->id,
            'otherSector' => $this->attendant(inVendas: false)->id,
            default => 999999,
        };

        $this->transfer(['setor_id' => Sector::query()->firstOrFail()->id, 'atribuir_a' => $id]);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $ticket?->status);
        $this->assertNull($ticket?->assigned_user_id);
        $this->assertSame(BotSession::TRANSFERRED, BotSession::query()->where('ticket_id', $ticket?->id)->value('state'));
    }

    public function test_atribuir_a_nao_toca_o_som_de_fila_do_setor(): void
    {
        Event::fake([TicketQueued::class]);
        $this->attendant(); // outra pessoa do setor, que ouviria o som da fila
        $assignee = $this->attendant();

        $this->transfer(['setor_id' => Sector::query()->firstOrFail()->id, 'atribuir_a' => $assignee->id]);

        $this->assertSame($assignee->id, $this->ticket->fresh()?->assigned_user_id);
        Event::assertNotDispatched(TicketQueued::class);
    }

    public function test_atribuir_a_que_nao_pode_ainda_avisa_a_fila(): void
    {
        Event::fake([TicketQueued::class]);
        $this->attendant(); // quem ouve a fila
        $inactive = $this->attendant(active: false);

        $this->transfer(['setor_id' => Sector::query()->firstOrFail()->id, 'atribuir_a' => $inactive->id]);

        Event::assertDispatched(TicketQueued::class, 1);
    }

    public function test_fila_geral_ignora_o_setor_e_deixa_o_ticket_sem_setor(): void
    {
        $this->transfer(['fila_geral' => true, 'setor_id' => Sector::query()->firstOrFail()->id]);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatus::AGUARDANDO, $ticket?->status);
        $this->assertNull($ticket?->sector_id);
        $this->assertSame(BotSession::TRANSFERRED, BotSession::query()->where('ticket_id', $ticket?->id)->value('state'));
    }

    public function test_fila_geral_fora_do_expediente_so_comeca_a_contar_o_sla_na_abertura(): void
    {
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '18:00']);
        }

        // Domingo à noite, em São Paulo: fechado até segunda 08:00.
        $this->travelTo(CarbonImmutable::parse('2026-11-08 22:00', 'America/Sao_Paulo'));

        $this->transfer(['fila_geral' => true]);
        app(SlaClock::class)();

        $ticket = $this->ticket->fresh();
        $this->assertNull($ticket?->sector_id);
        $this->assertSame('2026-11-09 08:10:00', $ticket?->sla_due_at?->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i:s'));
    }

    public function test_transferir_sem_atribuir_a_continua_igual(): void
    {
        $this->transfer(['setor_id' => Sector::query()->firstOrFail()->id]);

        $this->assertSame(TicketStatus::AGUARDANDO, $this->ticket->fresh()?->status);
        $this->assertNull($this->ticket->fresh()?->assigned_user_id);
    }

    /** @return array{list<array{string, string, array<string, mixed>}>, list<array{string, string, string}>} */
    private function branch(string $kind): array
    {
        return [
            [['i', 'inicio', []], ['c', 'condicao', ['kind' => $kind]], ['s', 'mensagem', ['texto' => 'SIM']], ['n', 'mensagem', ['texto' => 'NAO']], ['e', 'encerrar', []]],
            [['i', 'out', 'c'], ['c', 'true', 's'], ['c', 'false', 'n'], ['s', 'out', 'e'], ['n', 'out', 'e']],
        ];
    }

    /** @return array{list<array{string, string, array<string, mixed>}>, list<array{string, string, string}>} */
    private function branchOnTag(?int $tagId): array
    {
        [$nodes, $edges] = $this->branch('etiqueta');
        $nodes[1][2] = ['kind' => 'etiqueta', 'tag_id' => $tagId];

        return [$nodes, $edges];
    }

    /** @return array<string, array{string, string}> */
    public static function condicoes(): array
    {
        return [
            'etiqueta do contato: contato tem' => ['etiqueta_contato_com', 'SIM'],
            'etiqueta do contato: contato não tem' => ['etiqueta_contato_sem', 'NAO'],
            'etiqueta da conversa olha o ticket e não o contato' => ['etiqueta_ticket', 'SIM'],
            'etiqueta apagada ou sem escolha' => ['etiqueta_apagada', 'NAO'],
            'nome do contato preenchido' => ['nome_com', 'SIM'],
            'nome do contato vazio' => ['nome_sem', 'NAO'],
            'retorno sem ticket anterior' => ['retorno_sem', 'NAO'],
            'retorno com ticket anterior do contato' => ['retorno_com', 'SIM'],
        ];
    }

    /** Monta o cenário de cada condição e devolve o fluxo que a consulta. */
    private function conditionFlow(string $case): array
    {
        $contact = $this->ticket->contact()->firstOrFail();

        switch ($case) {
            case 'etiqueta_contato_com':
                $tag = Tag::factory()->contato()->create();
                $contact->tags()->attach($tag);

                return $this->branchOnTag($tag->id);
            case 'etiqueta_contato_sem':
                return $this->branchOnTag(Tag::factory()->contato()->create()->id);
            case 'etiqueta_ticket':
                $tag = Tag::factory()->create();
                $contact->tags()->attach(Tag::factory()->contato()->create());
                $this->ticket->tags()->attach($tag);

                return $this->branchOnTag($tag->id);
            case 'etiqueta_apagada':
                return $this->branchOnTag(99999);
            case 'nome_sem':
                $contact->forceFill(['name' => ''])->save();

                return $this->branch('nome');
            case 'retorno_com':
                Ticket::factory()->create(['channel_id' => $this->ticket->channel_id, 'contact_id' => $this->ticket->contact_id, 'status' => TicketStatus::ENCERRADO]);

                return $this->branch('retorno');
            default:
                return $this->branch(str_starts_with($case, 'nome') ? 'nome' : 'retorno');
        }
    }

    #[DataProvider('condicoes')]
    public function test_condicao_segue_pelo_ramo_certo(string $case, string $expected): void
    {
        $this->start(...$this->conditionFlow($case));

        $this->assertSame([$expected], $this->botTexts());
    }
}
