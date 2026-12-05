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

    public function test_mais_urgente_respondido_ha_dias_vai_para_baixo(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $channel = Channel::factory()->connected()->create();

        $this->emAtendimento($channel, 'Carla Respondida', ['waiting_since' => null, 'last_inbound_at' => now()->subDays(4)]);
        $this->emAtendimento($channel, 'Ana Esperando', ['waiting_since' => now()->subHours(2), 'last_inbound_at' => now()->subHours(2)]);

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertSeeInOrder(['Ana Esperando', 'Carla Respondida']);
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

    public function test_usuario_novo_comeca_em_mais_urgente(): void
    {
        $this->assertSame(QueueSort::URGENTE, User::factory()->create()->fresh()->queue_sort);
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

    public function test_botao_de_ordem_mostra_o_modo_atual_e_some_em_encerrados(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        Livewire::actingAs($admin)->test(Queue::class)
            ->assertSeeHtml('data-testid="queue-sort"')
            ->assertSeeHtml('aria-label="Ordem da fila: Mais urgente"')
            ->assertSeeHtml('Trocar para Mais recente')
            ->call('setQueueSort', 'recente')
            ->assertSeeHtml('aria-label="Ordem da fila: Mais recente"')
            ->assertSeeHtml('Trocar para Mais urgente')
            ->set('tab', 'encerrados')
            ->assertDontSeeHtml('data-testid="queue-sort"');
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
