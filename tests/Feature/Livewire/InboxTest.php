<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Jobs\SendTicketMessageJob;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

use function array_filter;
use function array_values;
use function in_array;
use function str_contains;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
    }

    private function user(UserRole $role = UserRole::ATENDENTE): User
    {
        CompanySettings::save(['signatureEnabled' => false]);

        return User::factory()->create(['role' => $role]);
    }

    private function ticket(TicketStatus $status = TicketStatus::AGUARDANDO, ?User $owner = null, string $name = 'Maria Souza'): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $name]),
            'status' => $status,
            'assigned_user_id' => $owner?->id,
        ]);
    }

    public function test_contato_sem_nome_aparece_com_telefone_legivel(): void
    {
        $me = $this->user();
        $ticket = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => null, 'wa_id' => '5516997524950@c.us']),
            'status' => TicketStatus::AGUARDANDO,
        ]);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->assertSee('(16) 99752-4950')
            ->assertDontSee('@c.us');
    }

    public function test_visitante_vai_para_o_login(): void
    {
        $this->get(route('inbox'))->assertRedirect(route('login'));
    }

    public function test_lista_mostra_so_o_que_o_usuario_pode_ver(): void
    {
        $me = $this->user();
        $this->ticket(name: 'Na Fila');
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $me, 'Meu Cliente');
        $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->user(), 'Cliente Alheio');

        Livewire::actingAs($me)->test(QueueComponent::class)
            ->assertSee('Na Fila')
            ->assertSee('Meu Cliente')
            ->assertDontSee('Cliente Alheio');
    }

    public function test_abrir_ticket_de_outro_atendente_responde_403(): void
    {
        $alheio = $this->ticket(TicketStatus::EM_ATENDIMENTO, $this->user());

        Livewire::actingAs($this->user())->test(Inbox::class)
            ->call('select', $alheio->id)
            ->assertForbidden();
    }

    public function test_dois_usuarios_assumindo_o_mesmo_ticket_apenas_um_vence_e_o_outro_ve_aviso(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $ticket = $this->ticket();

        $lento = Livewire::actingAs($b)->test(Inbox::class)->call('select', $ticket->id);
        Livewire::actingAs($a)->test(Inbox::class)->call('select', $ticket->id)->call('claim')->assertDispatched('queue-reveal', id: $ticket->id);

        // O ator do teste é global: volta a ser quem tem a tela velha.
        $this->actingAs($b);
        $lento->call('claim')->assertSet('notice', Str::before($a->name, ' ').' assumiu esta conversa antes de você.')->assertNotDispatched('queue-reveal');
        $this->assertSame($a->id, $ticket->fresh()->assigned_user_id);
    }

    public function test_assumir_recusado_sem_responsavel_avisa_que_nao_esta_mais_disponivel(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $tela = Livewire::actingAs($this->user())->test(Inbox::class)->call('select', $ticket->id);

        // Devolvido ao bot depois de a tela abrir: ninguém é o responsável e o assumir já não é permitido.
        $ticket->update(['status' => TicketStatus::PENDENTE]);

        $tela->call('claim')->assertSet('notice', 'Esta conversa não está mais disponível para assumir.');
    }

    public function test_assumir_em_ticket_ja_encerrado_mostra_o_aviso_de_encerrado(): void
    {
        $ticket = $this->ticket();
        $tela = Livewire::actingAs($this->user())->test(Inbox::class)->call('select', $ticket->id);

        $ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $tela->call('claim')->assertSet('notice', 'Este ticket já foi encerrado por outra pessoa.');
    }

    public function test_assumir_em_ticket_que_ja_e_seu_mostra_que_voce_ja_assumiu(): void
    {
        $me = $this->user();
        $ticket = $this->ticket();
        $tela = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id);

        // A mesma pessoa assumiu em outra aba depois de esta tela abrir.
        $ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        $tela->call('claim')->assertSet('notice', 'Você já assumiu esta conversa.');
    }

    public function test_enviar_despacha_job_e_limpa_rascunho(): void
    {
        Queue::fake();
        $me = $this->user();
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->set('draft', '  Olá!  ')
            ->call('send')
            ->assertSet('draft', '');

        $message = Message::query()->sole();
        $this->assertSame('Olá!', $message->body);
        $this->assertNull($message->delivery_status);
        Queue::assertPushedOn('outbound', SendTicketMessageJob::class, fn ($job) => $job->messageId === $message->id);
    }

    public function test_previa_da_lista_nomeia_midia_e_visualizacao_unica(): void
    {
        $me = $this->user();
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $me);

        foreach ([
            [['type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg'], 'Foto'],
            [['type' => 'media', 'body' => '', 'media_mime' => 'image/webp'], 'Figurinha'],
            [['type' => 'media', 'body' => '', 'media_mime' => 'audio/ogg'], 'Áudio'],
            [['type' => 'media', 'body' => '', 'media_mime' => 'video/mp4'], 'Vídeo'],
            [['type' => 'media', 'body' => '', 'media_mime' => 'application/pdf'], 'Arquivo'],
            [['type' => 'view_once', 'body' => ''], 'Visualização única'],
            [['type' => 'location', 'body' => '-21.17,-47.81'], 'Localização'],
            [['type' => 'contact', 'body' => 'Contato: Maria (+55 16 99999-0001)'], 'Contato'],
            [['type' => 'media', 'body' => 'a legenda', 'media_mime' => 'image/jpeg'], 'a legenda'],
        ] as [$attributes, $expected]) {
            Message::factory()->for($ticket)->create($attributes);

            Livewire::actingAs($me)->test(Inbox::class)->assertSee($expected);
        }
    }

    public function test_enviar_texto_vazio_e_rejeitado(): void
    {
        Queue::fake();
        $me = $this->user();
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->set('draft', '   ')
            ->call('send')
            ->assertHasErrors('draft');

        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_atendente_nao_responde_ticket_em_triagem_do_bot(): void
    {
        Queue::fake();
        $ticket = $this->ticket(TicketStatus::PENDENTE);

        Livewire::actingAs($this->user())->test(Inbox::class)
            ->call('select', $ticket->id)
            ->set('draft', 'oi')
            ->call('send')
            ->assertForbidden();

        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    /** Fim do atendimento: confirma numa linha (toast) e volta ao resumo da fila, com o próximo cliente em destaque. */
    public function test_encerrar_confirma_e_volta_ao_resumo_da_fila(): void
    {
        $me = $this->user();
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $me);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->call('openPanel', 'close')
            ->set('closeReasonId', (string) CloseReason::query()->where('name', 'Resolvido')->value('id'))
            ->call('close')
            ->assertDispatched('ticket-moved')
            ->assertSet('ticketId', null);

        $this->assertSame(TicketStatus::ENCERRADO, $ticket->fresh()->status);
    }

    public function test_mensagem_fora_do_painel_mostra_o_selo(): void
    {
        $me = $this->user();
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $me);
        Message::factory()->for($ticket)->create(['origin' => MessageOrigin::FORA_DO_PAINEL, 'body' => 'pelo celular']);

        Livewire::actingAs($me)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->assertSee('Pelo celular da empresa')
            ->assertSee('pelo celular');
    }

    public function test_link_sem_ticket_nao_procura_o_ticket_zero(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = [$query->sql, $query->bindings];
        });

        Livewire::actingAs($this->user())->withQueryParams(['ticket' => 0])->test(Inbox::class)->assertSet('ticketId', null);

        $zero = array_filter($queries, fn (array $q): bool => str_contains($q[0], '"tickets"') && in_array(0, $q[1], true));
        $this->assertSame([], array_values($zero));
    }

    public function test_voltar_leva_ao_ticket_de_antes_e_sem_ticket_de_antes_nao_muda_nada(): void
    {
        $me = $this->user(UserRole::ADMIN);
        [$open, $first, $second] = [$this->ticket(TicketStatus::EM_ATENDIMENTO, $me, 'Aberta'), $this->ticket(TicketStatus::ENCERRADO, null, 'Primeira'), $this->ticket(TicketStatus::ENCERRADO, null, 'Segunda')];
        $screen = Livewire::actingAs($me)->test(Inbox::class)->call('select', $open->id)->call('goBack')->assertSet('ticketId', $open->id)->assertSet('previousTicketId', null);

        // O de antes é o aberto agora, e não o que já estava guardado.
        $screen->call('select', $first->id)->assertSet('previousTicketId', $open->id)
            ->call('select', $second->id)->assertSet('previousTicketId', $first->id)
            ->call('goBack')->assertSet('ticketId', $first->id)->assertSet('previousTicketId', null);

        // Sem conversa aberta, o que estava guardado continua valendo ao abrir um encerrado.
        $screen->call('select', $open->id)->call('select', $first->id)->call('deselect')->call('select', $second->id)->assertSet('previousTicketId', $open->id);
    }
}
