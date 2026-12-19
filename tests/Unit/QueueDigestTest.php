<?php

namespace Tests\Unit;

use App\Enums\ChannelStatus;
use App\Enums\MessageDirection;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\QueueDigest;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function strlen;

/** O digest cobre tudo o que o cartão e o cabeçalho da Fila desenham, e nada além disso. */
class QueueDigestTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $first;

    /** @var array<string, mixed> */
    private array $view = ['compact' => false, 'sort' => 'urgente', 'tab' => 'todos', 'tagId' => null, 'search' => ''];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeTime();
        $this->me = User::factory()->supervisor()->create();
        $channel = Channel::factory()->create(['status' => ChannelStatus::WORKING]);
        $sector = Sector::factory()->create();

        foreach ([TicketStatus::AGUARDANDO, TicketStatus::EM_ATENDIMENTO] as $status) {
            $ticket = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id, 'status' => $status, 'sector_id' => $sector->id]);
            $this->first ??= $ticket;
        }
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return app(TicketQueueQuery::class)->queue($this->me, 'todos', null, '', $this->me->queue_sort);
    }

    private function digest(?array $data = null, array $view = []): string
    {
        return QueueDigest::of($data ?? $this->data(), [...$this->view, ...$view]);
    }

    public function test_o_mesmo_dado_da_o_mesmo_digest(): void
    {
        $this->assertSame($this->digest(), $this->digest());
    }

    public function test_contagem_das_abas_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['tabCounts']['meus']++;

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_a_urgencia_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['urgency']['overdue']++;

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_o_passar_do_tempo_nao_muda_o_digest(): void
    {
        $this->first->forceFill(['waiting_since' => now()->subMinutes(5), 'sla_due_at' => now()->addHour()])->save();
        $before = $this->digest();

        $this->travel(5)->minutes();

        $this->assertSame($before, $this->digest());
    }

    public function test_densidade_muda_o_digest(): void
    {
        $this->assertNotSame($this->digest(), $this->digest(view: ['compact' => true]));
    }

    /**
     * Cada campo de risco do cartão: `[prepara, muda]`. O digest tirado depois de `prepara` tem de diferir do tirado depois de `muda`.
     *
     * @return array<string, array{Closure(Ticket): mixed, Closure(Ticket): mixed}>
     */
    public static function camposDoCartao(): array
    {
        $none = fn (Ticket $t) => null;

        return [
            'espera (waiting_since)' => [fn (Ticket $t) => $t->forceFill(['waiting_since' => now()->subMinutes(5)])->save(), fn (Ticket $t) => $t->forceFill(['waiting_since' => now()->subMinutes(10)])->save()],
            'estado do SLA' => [
                fn (Ticket $t) => $t->forceFill(['waiting_since' => now()->subMinutes(5), 'sla_warn_at' => now()->addMinutes(1), 'sla_due_at' => now()->addMinutes(5)])->save(),
                fn (Ticket $t) => $t->forceFill(['sla_warn_at' => now()->subMinutes(2), 'sla_due_at' => now()->subMinute()])->save(),
            ],
            'responsável (nome)' => [
                fn (Ticket $t) => $t->update(['assigned_user_id' => User::factory()->create(['name' => 'Ana'])->id]),
                fn (Ticket $t) => $t->assignee->update(['name' => 'Bia']),
            ],
            'cadeado do encerramento' => [$none, fn (Ticket $t) => $t->forceFill(['auto_close_paused_at' => now()])->save()],
            'alarme silenciado' => [
                fn (Ticket $t) => $t->forceFill(['waiting_since' => now()->subMinutes(5), 'sla_due_at' => now()->subMinute()])->save(),
                fn (Ticket $t) => $t->forceFill(['sla_alarm_muted_at' => now()])->save(),
            ],
            'mensagem do cliente (não lidas e prévia)' => [$none, fn (Ticket $t) => Message::factory()->for($t)->create(['direction' => MessageDirection::IN, 'body' => 'Oi, tudo bem?'])],
            // Só o prefixo "Você: " muda a prévia: o texto é o mesmo.
            'última mensagem passa de entrada para saída' => [
                fn (Ticket $t) => Message::factory()->for($t)->create(['direction' => MessageDirection::IN, 'body' => 'Combinado']),
                fn (Ticket $t) => $t->messages()->update(['direction' => MessageDirection::OUT]),
            ],
            'etiqueta da conversa' => [$none, fn (Ticket $t) => $t->tags()->attach(Tag::factory()->create(['scope' => TagScope::CONVERSA]))],
            'setor' => [$none, fn (Ticket $t) => $t->update(['sector_id' => Sector::factory()->create()->id])],
            'canal (nome)' => [$none, fn (Ticket $t) => $t->channel->update(['name' => 'Canal renomeado'])],
            'contato (rótulo)' => [$none, fn (Ticket $t) => $t->contact->update(['name' => 'Outro Nome'])],
            'contato (foto)' => [$none, fn (Ticket $t) => $t->contact->forceFill(['avatar_url' => 'https://exemplo.test/foto.jpg'])->save()],
        ];
    }

    #[DataProvider('camposDoCartao')]
    public function test_cada_campo_do_cartao_muda_o_digest(Closure $prepare, Closure $change): void
    {
        $prepare($this->first);
        $before = $this->digest();

        $change($this->first->fresh());

        $this->assertNotSame($before, $this->digest());
    }

    /** Em memória, para as contagens das abas (que também mudariam num update real) não mascararem o campo. */
    public function test_status_do_ticket_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['list']->first()->setAttribute('status', TicketStatus::PENDENTE);

        $this->assertNotSame($before, $this->digest($data));
    }

    /**
     * Em memória, para a urgência (que também cai quando a espera some) não mascarar: a resposta zera só `waiting_since`, o instante
     * (`waiting_since ?? last_inbound_at`) continua o mesmo e o divisor muda de lugar.
     */
    public function test_responder_muda_o_digest_mesmo_com_o_mesmo_instante_de_espera(): void
    {
        $at = now()->subMinutes(5);
        $this->first->forceFill(['waiting_since' => $at, 'last_inbound_at' => $at])->save();
        $data = $this->data();
        $before = $this->digest($data);

        $data['list']->firstWhere('id', $this->first->id)->setAttribute('waiting_since', null);

        $this->assertNotSame($before, $this->digest($data));
    }

    /** Em memória: a mesma lista em outra ordem (o divisor e o card mudam de lugar) não pode dar o mesmo digest. */
    public function test_a_posicao_do_ticket_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['list'] = $data['list']->reverse()->values();

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_a_contagem_de_aguardando_da_urgencia_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['urgency']['waiting']++;

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_o_mais_antigo_da_urgencia_muda_o_digest(): void
    {
        $data = $this->data();
        $data['urgency']['oldestSince'] = now()->toImmutable()->subMinutes(5);
        $before = $this->digest($data);
        $data['urgency']['oldestSince'] = now()->toImmutable()->subMinutes(10);

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_o_id_do_ticket_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['list']->first()->setAttribute('id', 999999);

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_o_id_do_canal_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['list']->first()->channel->setAttribute('id', 999999);

        $this->assertNotSame($before, $this->digest($data));
    }

    /** @return array<string, array{string}> */
    public static function instantes(): array
    {
        return [
            'espera' => ['waiting_since'],
            'última mensagem do cliente' => ['last_inbound_at'],
            'abertura' => ['opened_at'],
            'cadeado do encerramento' => ['auto_close_paused_at'],
        ];
    }

    #[DataProvider('instantes')]
    public function test_cada_instante_do_ticket_muda_o_digest(string $campo): void
    {
        $data = $this->data();
        $ticket = $data['list']->first();
        $ticket->setAttribute($campo, now()->subMinutes(5));
        $before = $this->digest($data);

        $ticket->setAttribute($campo, now()->subMinutes(10));

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_ticket_sem_contato_nem_canal_entra_no_digest(): void
    {
        $data = $this->data();
        $ticket = $data['list']->first();
        $before = $this->digest($data);

        $ticket->setRelation('contact', null);
        $ticket->setRelation('channel', null);

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_ticket_sem_instantes_opcionais_entra_no_digest(): void
    {
        $data = $this->data();
        $ticket = $data['list']->first();
        $ticket->setAttribute('waiting_since', null);
        $ticket->setAttribute('last_inbound_at', null);
        $ticket->setAttribute('auto_close_paused_at', null);

        $this->assertSame(40, strlen($this->digest($data)));
    }

    public function test_o_id_da_etiqueta_muda_o_digest(): void
    {
        $tag = Tag::factory()->make(['id' => 1]);
        $data = $this->data();
        $data['ticketTags'] = collect([$tag]);
        $before = $this->digest($data);

        $tag->id = 2;

        $this->assertNotSame($before, $this->digest($data));
    }

    public function test_a_presenca_do_cliente_nao_muda_o_digest(): void
    {
        $before = $this->digest();
        $data = $this->data();
        $data['clientPresence'] = [$this->first->id => 'typing'];

        $this->assertSame($before, $this->digest($data));
    }
}
