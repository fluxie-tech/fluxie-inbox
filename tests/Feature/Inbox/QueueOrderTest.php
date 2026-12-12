<?php

namespace Tests\Feature\Inbox;

use App\Enums\QueueSort;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Ordem da Fila por pessoa: Mais urgente (quem espera primeiro) e Mais recente (última mensagem do cliente). */
class QueueOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_mais_urgente_poe_quem_espera_antes_e_depois_o_mais_recente_do_cliente(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();

        $this->aguardando($channel, 'Ordem Waiting Recente', ['waiting_since' => now()->subMinutes(10), 'opened_at' => now()->subHours(2)]);
        $this->aguardando($channel, 'Ordem Inbound Medio', ['waiting_since' => null, 'last_inbound_at' => now()->subMinutes(40), 'opened_at' => now()->subMinutes(5)]);
        $this->aguardando($channel, 'Ordem Opened Antigo', ['waiting_since' => null, 'last_inbound_at' => null, 'opened_at' => now()->subMinutes(60)]);

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertSeeInOrder(['Ordem Waiting Recente', 'Ordem Inbound Medio', 'Ordem Opened Antigo']);
    }

    /** A lista é plana: quem espera vem antes de quem já foi respondido, seja qual for o status; em "Mais recente" vale só a última mensagem do cliente. */
    public function test_a_ordem_vale_entre_status_e_nao_por_status(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();
        $respondido = $this->aguardando($channel, 'Respondido Aguardando', ['waiting_since' => null, 'last_inbound_at' => now()->subMinutes(5)]);
        $espera = $this->emAtendimento($channel, 'Atendendo Com Espera', ['waiting_since' => now()->subHour(), 'last_inbound_at' => now()->subHour()]);
        $maisAntiga = $this->aguardando($channel, 'Aguardando Mais Antigo', ['waiting_since' => now()->subHours(3), 'last_inbound_at' => now()->subHours(3)]);
        $ids = fn (User $user): array => collect(app(TicketQueueQuery::class)->queue($user, 'todos', null, '', $user->queue_sort)['list']->modelKeys())->map(intval(...))->all();

        $this->assertSame([$maisAntiga->id, $espera->id, $respondido->id], $ids($admin));

        $admin->chooseQueueSort('recente');

        $this->assertSame([$respondido->id, $espera->id, $maisAntiga->id], $ids($admin->fresh()));
    }

    /** Com texto na busca entram tickets da Automação, que cairiam abaixo do divisor "Já respondidos": sem busca há divisor, com busca não. */
    public function test_com_busca_a_fila_nao_tem_divisor_de_ja_respondidos(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();
        $this->aguardando($channel, 'Busca Espera', ['waiting_since' => now()->subHour(), 'last_inbound_at' => now()->subHour()]);
        $respondido = $this->aguardando($channel, 'Busca Respondido', ['waiting_since' => null, 'last_inbound_at' => now()->subMinutes(5)]);

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertViewHas('dividerBefore', $respondido->id)
            ->set('search', 'Busca')
            ->assertViewHas('dividerBefore', fn ($id): bool => $id === null);
    }

    /** O rótulo e a ordem aplicada vêm da mesma conta: ligar e desligar a Automação não os separa, e a ordem da conta volta ao desligar. */
    public function test_ligar_e_desligar_a_automacao_mantem_rotulo_e_ordem_juntos(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'queue_sort' => QueueSort::RECENTE]);
        $channel = Channel::factory()->connected()->create();
        $velha = $this->aguardando($channel, 'Espera Velha', ['waiting_since' => now()->subHours(2), 'last_inbound_at' => now()->subHours(2)]);
        $nova = $this->aguardando($channel, 'Mensagem Nova', ['waiting_since' => null, 'last_inbound_at' => now()->subMinute()]);
        $this->aguardando($channel, 'Na Automacao', ['status' => TicketStatus::PENDENTE, 'waiting_since' => null]);

        $fila = Livewire::actingAs($admin)->test(Queue::class)->assertSet('sort', 'recente')->assertSet('drawnIds', [$nova->id, $velha->id]);

        $fila->set('bot', true)->set('bot', false)->assertSet('sort', 'recente')->assertSet('drawnIds', [$nova->id, $velha->id]);

        $fila->call('setQueueSort', 'urgente')->assertSet('sort', 'urgente')->assertSet('drawnIds', [$velha->id, $nova->id]);
        $fila->set('bot', true)->assertSet('sort', 'urgente')->set('bot', false)->assertSet('sort', 'urgente')->assertSet('drawnIds', [$velha->id, $nova->id]);
    }

    public function test_mais_recente_segue_a_ultima_mensagem_do_cliente(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'queue_sort' => QueueSort::RECENTE]);
        $channel = Channel::factory()->connected()->create();

        $this->emAtendimento($channel, 'Carla Quatro Dias', ['waiting_since' => null, 'last_inbound_at' => now()->subDays(4)]);
        $this->emAtendimento($channel, 'Davi Ontem', ['waiting_since' => null, 'last_inbound_at' => now()->subDay()]);
        $this->emAtendimento($channel, 'Ana Duas Horas', ['waiting_since' => now()->subHours(2), 'last_inbound_at' => now()->subHours(2)]);
        $this->emAtendimento($channel, 'Bruno Um Minuto', ['waiting_since' => now()->subMinute(), 'last_inbound_at' => now()->subMinute()]);

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertSeeInOrder(['Bruno Um Minuto', 'Ana Duas Horas', 'Davi Ontem', 'Carla Quatro Dias']);
    }

    public function test_set_queue_sort_grava_na_conta_e_reordena(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();

        $this->emAtendimento($channel, 'Ana Esperando', ['waiting_since' => now()->subHours(2), 'last_inbound_at' => now()->subHours(2)]);
        $this->emAtendimento($channel, 'Bruno Recente', ['waiting_since' => null, 'last_inbound_at' => now()->subMinute()]);

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertSeeInOrder(['Ana Esperando', 'Bruno Recente'])
            ->call('setQueueSort', 'recente')
            ->assertSeeInOrder(['Bruno Recente', 'Ana Esperando']);

        $this->assertSame(QueueSort::RECENTE, $admin->fresh()->queue_sort);
    }

    public function test_set_queue_sort_ignora_valor_forjado(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'queue_sort' => QueueSort::RECENTE]);

        Livewire::actingAs($admin)->test(Queue::class)->call('setQueueSort', 'qualquer')->assertOk();

        $this->assertSame(QueueSort::RECENTE, $admin->fresh()->queue_sort);
    }

    public function test_aba_encerrados_nao_muda_com_a_ordem(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'queue_sort' => QueueSort::RECENTE]);
        $channel = Channel::factory()->connected()->create();

        $this->encerrado($channel, 'Fechado Antigo', now()->subDays(3));
        $this->encerrado($channel, 'Fechado Novo', now()->subHour());

        Livewire::actingAs($admin)->test(Queue::class)->set('tab', 'encerrados')
            ->assertSeeInOrder(['Fechado Novo', 'Fechado Antigo']);
    }

    public function test_em_encerrados_a_ordem_fica_desabilitada_com_o_motivo_escrito(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $motivo = 'Encerrados ficam pela data de encerramento';

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertDontSee($motivo)
            ->set('tab', 'meus')
            ->assertDontSee($motivo)
            ->set('tab', 'encerrados')
            ->assertSee($motivo);
    }

    /** @param  array<string, mixed>  $overrides */
    private function emAtendimento(Channel $channel, string $nome, array $overrides): Ticket
    {
        return $this->aguardando($channel, $nome, ['status' => TicketStatus::EM_ATENDIMENTO, ...$overrides]);
    }

    private function encerrado(Channel $channel, string $nome, CarbonInterface $closedAt): Ticket
    {
        return $this->aguardando($channel, $nome, ['status' => TicketStatus::ENCERRADO, 'closed_at' => $closedAt]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function aguardando(Channel $channel, string $nome, array $overrides): Ticket
    {
        return Ticket::factory()->for($channel)->create(array_replace([
            'contact_id' => Contact::factory()->create(['name' => $nome])->id,
            'status' => TicketStatus::AGUARDANDO,
        ], $overrides));
    }
}
