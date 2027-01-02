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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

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

    /** @return iterable<string, array{?string, bool, string, string}> */
    public static function responsaveis(): iterable
    {
        yield 'outra pessoa: só o primeiro nome' => ['Marina Souza Albuquerque', false, 'Com Marina · Vendas', 'com Marina Souza Albuquerque, Vendas'];
        yield 'espaço no começo do nome' => [' Marina Souza', false, 'Com Marina · Vendas', 'com Marina Souza, Vendas'];
        yield 'espaço não separável no começo do nome' => ["\u{00A0}Marina Souza", false, 'Com Marina · Vendas', 'com Marina Souza, Vendas'];
        yield 'a própria pessoa: "Com você"' => ['Marina Souza', true, 'Com você · Vendas', 'com você, Vendas'];
        yield 'sem responsável: para assumir' => [null, false, 'Para assumir · Vendas', 'para assumir, Vendas'];
    }

    /** A linha de baixo diz de quem é a vez e o setor; para o leitor de tela o nome do colega sai inteiro (duas "Ana" não se confundem). */
    #[DataProvider('responsaveis')]
    public function test_card_diz_de_quem_e_a_vez_e_o_setor(?string $name, bool $mine, string $expected, string $accessible): void
    {
        $owner = $name === null ? null : User::factory()->admin()->create(['name' => $name]);
        $sector = Sector::factory()->create(['name' => 'Vendas']);
        $this->ticket(['sector_id' => $sector->id, ...($owner === null ? [] : ['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $owner->id])]);
        $viewer = $mine ? $owner : User::factory()->admin()->create();

        $page = Livewire::actingAs($viewer)->test(Queue::class);

        $page->assertSeeText($expected)->assertSee('aria-label="Joaquim, respondido, '.$accessible.'"', false);
        // Vale em toda aba, também em Minhas.
        $mine && $page->set('tab', 'meus')->assertSeeText($expected);
    }

    public function test_sem_setor_a_linha_nao_deixa_separador_solto(): void
    {
        $this->ticket(['sector_id' => null]);

        $this->assertMatchesRegularExpression('/data-testid="card-owner"[^>]*>Para assumir</', $this->html());
    }

    /** Etiquetas, canal e selo de estado saíram do card: ficam nos Detalhes da conversa (`TicketDetailsBlocksTest`). */
    public function test_card_nao_mostra_etiqueta_nem_canal(): void
    {
        Channel::factory()->create(['waha_session' => 'segundo']);
        $this->channel->forceFill(['name' => 'Comercial Centro'])->save();
        $ticket = $this->ticket();
        $ticket->tags()->attach(Tag::factory()->create(['name' => 'Orçamento']));
        $ticket->contact->tags()->attach(Tag::factory()->contato()->create(['name' => 'Revenda']));

        $text = strip_tags($this->html());

        $this->assertStringContainsString('Joaquim', $text);
        foreach (['Orçamento', 'Revenda', 'Comercial Centro', 'Aguardando'] as $absent) {
            $this->assertStringNotContainsString($absent, $text);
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

    /** O compacto é uma linha só: sem prévia nem a linha de quem atende. O estado em texto e o selo de não lidas ficam nos dois. */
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
        Message::factory()->for($ticket)->count(120)->create(['direction' => MessageDirection::IN, 'body' => 'Quero saber o preço', 'sent_at' => now()->subMinute()]);
        $user = $compact ? $this->compactUser() : User::factory()->admin()->create();

        $page = Livewire::actingAs($user)->test(Queue::class);

        $page->assertSee('Rosana Prado')->assertSee('99+')->assertSeeText('Respondido');

        if ($compact) {
            $page->assertDontSee('Quero saber o preço')->assertDontSeeText('Vendas')->assertDontSeeText('Marina');
        } else {
            $page->assertSeeTextInOrder(['Quero saber o preço', 'Com Marina · Vendas']);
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
        $this->assertSame(1, substr_count($html, 'aria-label="Alarme de atraso silenciado"'));
    }
}
