<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\NewConversation;
use App\Livewire\Settings\QuickReplies;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** O texto de instrução dos seletores (Encerrar, Transferir, Nova conversa) é só placeholder: o navegador não deixa escolher. */
class SelectPlaceholdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $sector = Sector::factory()->create(['name' => 'Vendas']);
        $this->admin->sectors()->attach($sector);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->admin->id,
            'sector_id' => $sector->id,
        ]);
    }

    private function open(string $panel): Testable
    {
        return Livewire::actingAs($this->admin)->test(Inbox::class)->set('ticketId', $this->ticket->id)->call('openPanel', $panel);
    }

    private function assertDisabledOption(string $text, string $html): void
    {
        $this->assertMatchesRegularExpression('/<option(?=[^>]*\bdisabled\b)(?=[^>]*\bselected\b)[^>]*>\s*'.preg_quote($text, '/').'/', $html);
    }

    private function assertChoosableOption(string $text, string $html): void
    {
        $this->assertMatchesRegularExpression('/<option(?![^>]*disabled)[^>]*value=""[^>]*>\s*'.preg_quote($text, '/').'/', $html);
    }

    public function test_motivo_do_encerramento_nao_e_escolhivel(): void
    {
        $this->assertDisabledOption('Motivo do encerramento', $this->open('close')->html());
    }

    public function test_escolha_o_setor_do_transferir_nao_e_escolhivel_quando_o_setor_atual_recebe(): void
    {
        $this->assertDisabledOption('Escolha o setor', $this->open('transfer')->html());
    }

    public function test_transferir_com_setor_atual_fora_nao_mostra_escolha_o_setor(): void
    {
        $this->ticket->update(['sector_id' => null]);

        $html = $this->open('transfer')->html();

        $this->assertStringNotContainsString('Escolha o setor', $html);
        $this->assertStringContainsString('Fila geral (atual)', $html);
    }

    public function test_ninguem_vai_para_a_fila_do_setor_segue_escolhivel(): void
    {
        $this->assertChoosableOption('Ninguém: vai para a fila do setor', $this->open('transfer')->html());
    }

    public function test_nova_conversa_nao_deixa_escolher_o_texto_de_canal_e_setor(): void
    {
        Channel::factory()->connected()->create(['waha_session' => 'outro']);
        $this->admin->sectors()->attach(Sector::factory()->create(['name' => 'Suporte']));

        $html = Livewire::actingAs($this->admin)->test(NewConversation::class)->dispatch('start-conversation')->html();

        $this->assertDisabledOption('Escolha o canal', $html);
        $this->assertDisabledOption('Escolha o setor', $html);
    }

    public function test_todos_os_setores_das_respostas_rapidas_segue_escolhivel(): void
    {
        $html = Livewire::actingAs($this->admin)->test(QuickReplies::class)->call('newReply')->html();

        $this->assertChoosableOption('Todos os setores', $html);
    }
}
