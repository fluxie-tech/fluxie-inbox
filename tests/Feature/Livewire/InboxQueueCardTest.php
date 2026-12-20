<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\QueueDensity;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function array_replace;
use function array_slice;
use function count;
use function explode;
use function range;
use function str_replace;
use function strip_tags;
use function substr_count;
use function trim;

class InboxQueueCardTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
    }

    /** @param  array<string, mixed>  $override */
    private function ticket(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => 'Joaquim'])->id,
            'status' => TicketStatus::AGUARDANDO,
            'waiting_since' => null,
            'sla_warn_at' => null,
            'sla_due_at' => null,
        ], $override));
    }

    /** Ticket sem nenhuma mensagem: a linha da prévia diz isso em vez de ficar vazia (parecia card quebrado). */
    public function test_card_sem_mensagem_diz_sem_mensagens_ainda(): void
    {
        $this->ticket();

        $this->assertStringContainsString('Sem mensagens ainda', $this->html());
    }

    private function html(): string
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(Queue::class)->html();
    }

    /** O único elemento do HTML que casa com o XPath. */
    private function node(string $html, string $xpath): DOMElement
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $nodes = (new DOMXPath($dom))->query($xpath);

        $this->assertSame(1, $nodes->length, "{$xpath} deveria casar um elemento");

        return $nodes->item(0);
    }

    /** @return iterable<string, array{?string, bool, ?string}> */
    public static function responsaveis(): iterable
    {
        yield 'outra pessoa: só o primeiro nome' => ['Marina Souza Albuquerque', false, 'Marina'];
        yield 'espaço no começo do nome' => [' Marina Souza', false, 'Marina'];
        yield 'espaço não separável no começo do nome' => ["\u{00A0}Marina Souza", false, 'Marina'];
        yield 'a própria pessoa: "Você"' => ['Marina Souza', true, 'Você'];
        yield 'sem responsável: nada' => [null, false, null];
    }

    /** O responsável fica na linha 3: o primeiro nome de outra pessoa, "Você" para quem está olhando, e nada sem responsável. */
    #[DataProvider('responsaveis')]
    public function test_card_mostra_o_responsavel_na_linha_3(?string $name, bool $mine, ?string $expected): void
    {
        $owner = $name === null ? null : User::factory()->admin()->create(['name' => $name]);
        $this->ticket($owner === null ? [] : ['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $owner->id]);
        $viewer = $mine ? $owner : User::factory()->admin()->create();

        $page = Livewire::actingAs($viewer)->test(Queue::class);

        if ($expected === null) {
            $page->assertDontSee('Atendente:')->assertDontSee('Você');

            return;
        }

        $page->assertSee($expected);

        // Para o leitor de tela o nome sai inteiro (duas "Ana" não se confundem); quem olha continua sendo só "Você".
        if ($mine) {
            $page->assertDontSee('Marina')->assertSeeText('Atendente: você');
        } else {
            $page->assertSeeText('Atendente: '.trim(str_replace("\u{00A0}", ' ', (string) $name)));
        }
    }

    /** @return iterable<string, array{list<string>, bool}> */
    public static function listasDeSetores(): iterable
    {
        yield 'a lista mistura setores' => [['Vendas', 'Suporte'], true];
        yield 'todos os cards do mesmo setor' => [['Vendas', 'Vendas'], false];
    }

    /** O setor só ajuda quando a lista tem mais de um: com todos os cards do mesmo, repetir só polui. */
    #[DataProvider('listasDeSetores')]
    public function test_setor_so_aparece_quando_a_lista_mistura(array $sectors, bool $expected): void
    {
        $bySector = [];
        foreach ($sectors as $name) {
            $this->ticket(['sector_id' => ($bySector[$name] ??= Sector::factory()->create(['name' => $name]))->id]);
        }

        Livewire::actingAs(User::factory()->admin()->create())->test(Queue::class)->assertViewHas('showSector', $expected);
    }

    /** Na visão "Meus" o responsável é sempre quem está olhando: repetir o "Você" em todo card só polui. */
    public function test_na_visao_meus_o_responsavel_some_do_card_e_nas_outras_aparece_como_voce(): void
    {
        $me = User::factory()->admin()->create();
        $this->ticket(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        $page = Livewire::actingAs($me)->test(Queue::class);

        $page->assertSee('Você');
        $page->set('tab', 'meus')->assertDontSee('Você');
    }

    /** @return list<string> */
    private function names(int $count): array
    {
        return array_slice(['Alfa', 'Beta', 'Cama', 'Delta', 'Eta', 'Fox', 'Gama', 'Hotel'], 0, $count);
    }

    private function conversationTags(Ticket $ticket, int $count): void
    {
        $ticket->tags()->attach(Tag::factory()->count($count)->sequence(...array_map(fn (string $name): array => ['name' => $name], $this->names($count)))->create());
    }

    /** @return iterable<string, array{int, bool, list<string>, ?string}> Etiquetas da conversa, se o contato tem a dele, as que aparecem e os nomes escondidos no "+N". */
    public static function etiquetas(): iterable
    {
        yield 'uma: sem o mais' => [1, false, ['Alfa'], null];
        // No card do celular (de @xs a @md) só a primeira fica à vista e a segunda vira "+1"; no largo aparecem as duas.
        yield 'duas: no celular a segunda vira mais 1' => [2, false, ['Alfa', 'Beta'], 'Beta'];
        yield 'três: mais 1' => [3, false, ['Alfa', 'Beta'], 'Cama'];
        yield 'quatro: mais 2 com os nomes' => [4, false, ['Alfa', 'Beta'], 'Cama, Delta'];
        yield 'a do contato vem primeiro e conta no limite' => [3, true, ['Revenda', 'Alfa'], 'Beta, Cama'];
    }

    /** @param  list<string>  $shown */
    #[DataProvider('etiquetas')]
    public function test_card_mostra_ate_duas_etiquetas_e_o_resto_vira_mais_n(int $count, bool $withContactTag, array $shown, ?string $hidden): void
    {
        $ticket = $this->ticket();
        $this->conversationTags($ticket, $count);
        if ($withContactTag) {
            $ticket->contact->tags()->attach(Tag::factory()->contato()->create(['name' => 'Revenda']));
        }

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Queue::class);

        $page->assertSeeInOrder($shown);
        if ($hidden === null) {
            $page->assertDontSee('mais etiquetas');
        } else {
            $page->assertSee('mais etiquetas: '.$hidden);
            $page->assertSee('+'.count(explode(', ', $hidden)));
        }
    }

    public function test_a_lista_nao_faz_consulta_por_ticket_ao_mostrar_chips_e_nao_lidas(): void
    {
        $count = function (int $tickets): int {
            Ticket::query()->delete();
            Once::flush();
            foreach (range(1, $tickets) as $i) {
                $ticket = $this->ticket();
                $ticket->contact->tags()->attach(Tag::factory()->contato()->create());
                $ticket->tags()->attach(Tag::factory()->create());
                // Os tickets da Automação também não podem fazer consulta por ticket.
                $pending = $this->ticket(['status' => TicketStatus::PENDENTE]);
                $pending->contact->tags()->attach(Tag::factory()->contato()->create());
                $pending->tags()->attach(Tag::factory()->create());
            }
            $admin = User::factory()->admin()->create();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($admin)->test(Queue::class)->html();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count(2), $count(12));
    }

    private function compactUser(): User
    {
        return User::factory()->admin()->create(['queue_density' => QueueDensity::COMPACTO]);
    }

    /** @return iterable<string, array{bool}> */
    public static function modos(): iterable
    {
        yield 'confortável' => [false];
        yield 'compacto' => [true];
    }

    /** O compacto é uma linha só: sem prévia nem linha 3 (estado, setor, etiqueta, responsável). O selo de não lidas fica nos dois. */
    #[DataProvider('modos')]
    public function test_compacto_tira_a_previa_e_a_linha_3_e_mantem_o_selo(bool $compact): void
    {
        $other = Sector::factory()->create(['name' => 'Suporte']);
        $this->ticket(['sector_id' => $other->id]);
        $ticket = $this->ticket([
            'contact_id' => Contact::factory()->create(['name' => 'Rosana Prado'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => User::factory()->create(['name' => 'Marina Souza'])->id,
            'sector_id' => Sector::factory()->create(['name' => 'Vendas'])->id,
        ]);
        $this->conversationTags($ticket, 1);
        Message::factory()->for($ticket)->count(120)->create(['direction' => MessageDirection::IN, 'body' => 'Quero saber o preço', 'sent_at' => now()->subMinute()]);
        $user = $compact ? $this->compactUser() : User::factory()->admin()->create();

        $page = Livewire::actingAs($user)->test(Queue::class);

        $page->assertSee('Rosana Prado')->assertSee('99+');

        if ($compact) {
            $page->assertDontSee('Quero saber o preço')->assertDontSee('Vendas')->assertDontSee('Marina');
        } else {
            $page->assertSeeInOrder(['Quero saber o preço', 'Em atendimento', 'Vendas', 'Alfa', 'Marina']);
        }
    }

    public function test_avatar_sem_foto_mostra_as_iniciais(): void
    {
        $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Maria Souza', 'avatar_url' => null])->id]);

        $this->assertMatchesRegularExpression('/\bMS\b/', strip_tags($this->html()));
    }

    /** O cadeado e o alarme silenciado (ícones de 16 px com nome acessível) ficam ao lado do tempo nos dois modos, só no ticket que os tem. */
    #[DataProvider('modos')]
    public function test_cadeado_e_alarme_silenciado_aparecem_nos_dois_modos_so_no_ticket_que_os_tem(bool $compact): void
    {
        $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Cliente Marcado'])->id, 'auto_close_paused_at' => now(), 'waiting_since' => now()->subMinutes(30), 'sla_due_at' => now()->subMinutes(10), 'sla_alarm_muted_at' => now()]);
        $this->ticket(['contact_id' => Contact::factory()->create(['name' => 'Cliente Quieto'])->id]);
        $user = $compact ? $this->compactUser() : User::factory()->admin()->create();

        $html = Livewire::actingAs($user)->test(Queue::class)->html();

        $this->assertSame(1, substr_count($html, 'aria-label="Não fecha sozinho"'));
        $this->assertSame(1, substr_count($html, 'aria-label="Alarme do SLA silenciado"'));
    }
}
