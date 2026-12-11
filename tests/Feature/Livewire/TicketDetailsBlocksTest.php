<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\History\Index as History;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\TicketTags;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TicketDetailsBlocksTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(TicketStatus $status): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => $status,
            'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    private function inboxHtml(): string
    {
        return Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $this->ticket(TicketStatus::AGUARDANDO)->id)->html();
    }

    /** A linha do tempo só existe no painel do Histórico. */
    private function historyHtml(): string
    {
        return Livewire::actingAs($this->admin())->test(History::class)->call('select', $this->ticket(TicketStatus::ENCERRADO)->id)->html();
    }

    /** @return array<string, string> rótulo => valor das linhas de um bloco do painel */
    private function panelRows(string $html, string $testid): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $rows = [];
        foreach ((new \DOMXPath($dom))->query('//details[@data-testid="'.$testid.'"]//dl/div') as $row) {
            $rows[trim($row->getElementsByTagName('dt')->item(0)->textContent)] = trim(preg_replace('/\s+/', ' ', $row->getElementsByTagName('dd')->item(0)->textContent));
        }

        return $rows;
    }

    public static function ticketRows(): array
    {
        return ['com setor e responsável' => [true], 'sem setor e sem responsável' => [false]];
    }

    #[DataProvider('ticketRows')]
    public function test_bloco_ticket_do_painel_mostra_protocolo_setor_responsavel_canal_e_aberto_em(bool $assigned): void
    {
        $ticket = $this->ticket($assigned ? TicketStatus::EM_ATENDIMENTO : TicketStatus::AGUARDANDO);
        $ticket->forceFill([
            'opened_at' => '2026-11-30 18:00:00',
            'sector_id' => $assigned ? Sector::factory()->create(['name' => 'Vendas'])->id : null,
            'assigned_user_id' => $assigned ? User::factory()->create(['name' => 'Paula Souza Lima'])->id : null,
        ])->save();
        $html = Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertSame([
            'Protocolo' => $ticket->protocol,
            'Setor' => $assigned ? 'Vendas' : 'Fila geral',
            'Responsável' => $assigned ? 'Paula Souza Lima' : 'Não atribuído',
            'Canal' => $ticket->channel->name,
            'Aberto em' => '30/11/2026 15:00',
        ], $this->panelRows($html, 'details-ticket'));
    }

    public static function panels(): array
    {
        return [
            'inbox' => [false, ['details-contact', 'details-ticket-tags', 'details-ticket', 'details-contact-tags', 'details-history']],
            'histórico' => [true, ['details-contact', 'details-ticket-tags', 'details-ticket', 'details-timeline', 'details-contact-tags', 'details-history', 'contact-actions']],
        ];
    }

    /**
     * A ordem de tabulação é a do DOM: Contato, Etiquetas da conversa, Ticket (com a Linha do tempo, só no Histórico), Etiquetas do contato,
     * Atendimentos anteriores e, no fim, o rodapé de ações (Conversar, só com o ticket encerrado).
     *
     * @param  list<string>  $order
     */
    #[DataProvider('panels')]
    public function test_blocos_do_painel_vem_na_ordem_da_tela_no_dom(bool $history, array $order): void
    {
        $html = $history ? $this->historyHtml() : $this->inboxHtml();

        $last = -1;
        foreach ($order as $testid) {
            $at = strpos($html, 'data-testid="'.$testid.'"');
            $this->assertNotFalse($at, "bloco {$testid} ausente");
            $this->assertGreaterThan($last, $at, "bloco {$testid} fora de ordem");
            $last = $at;
        }
    }

    /** @return array<string, array{UserRole, bool, bool, TicketStatus, bool, bool}> */
    public static function sheetActions(): array
    {
        return [
            'dona sem a chave de transferir' => [UserRole::ATENDENTE, true, false, TicketStatus::EM_ATENDIMENTO, false, true],
            'dona com a chave de transferir' => [UserRole::ATENDENTE, true, true, TicketStatus::EM_ATENDIMENTO, true, true],
            'colega do setor' => [UserRole::ATENDENTE, false, true, TicketStatus::EM_ATENDIMENTO, false, false],
            'supervisor numa conversa de outra pessoa' => [UserRole::SUPERVISOR, false, false, TicketStatus::EM_ATENDIMENTO, true, true],
            'admin num ticket encerrado' => [UserRole::ADMIN, false, false, TicketStatus::ENCERRADO, false, false],
        ];
    }

    /** A folha de detalhes do celular só oferece Transferir e Encerrar a quem pode (as mesmas regras do menu ⋮ do cabeçalho). */
    #[DataProvider('sheetActions')]
    public function test_folha_de_detalhes_so_oferece_transferir_e_encerrar_a_quem_pode(UserRole $role, bool $isOwner, bool $hasTransferKey, TicketStatus $status, bool $seesTransfer, bool $seesClose): void
    {
        $sector = Sector::factory()->create();
        $viewer = User::factory()->create(['role' => $role, 'can_transfer' => $hasTransferKey]);
        $viewer->sectors()->attach($sector);
        $ticket = $this->ticket($status);
        $ticket->forceFill([
            'sector_id' => $sector->id,
            'assigned_user_id' => $isOwner ? $viewer->id : User::factory()->create(['role' => UserRole::ATENDENTE])->id,
        ])->save();

        $screen = Livewire::actingAs($viewer)->test(Inbox::class)->call('select', $ticket->id);
        $html = $screen->html();

        // O estado que o componente entrega às duas telas e o que cada uma desenha com ele (folha e menu ⋮ do cabeçalho).
        $screen->assertViewHas('canTransfer', $seesTransfer)->assertViewHas('canClose', $seesClose);
        $this->assertSame($seesTransfer, str_contains($html, 'data-testid="sheet-transfer"'));
        $this->assertSame($seesClose, str_contains($html, 'data-testid="sheet-close"'));
        $this->assertSame($seesTransfer, str_contains($html, 'data-testid="header-menu-transfer"'));
        $this->assertSame($seesClose, str_contains($html, 'data-testid="header-menu-close"'));
    }

    public function test_folha_de_detalhes_do_historico_e_so_leitura_sem_transferir_nem_encerrar(): void
    {
        $html = $this->historyHtml();

        $this->assertStringNotContainsString('data-testid="sheet-transfer"', $html);
        $this->assertStringNotContainsString('data-testid="sheet-close"', $html);
    }

    public function test_aviso_de_sla_no_painel_so_com_ticket_esperando(): void
    {
        $sla = function (array $attributes): string {
            $ticket = $this->ticket(TicketStatus::AGUARDANDO);
            $ticket->forceFill($attributes)->save();

            return Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)->html();
        };
        $box = fn (string $html): ?string => preg_match('/<[^>]*data-testid="details-sla".*?<\/div>/s', $html, $m) ? $m[0] : null;

        $onTime = $box($sla(['waiting_since' => now()->subMinute(), 'sla_warn_at' => now()->addMinutes(30), 'sla_due_at' => now()->addHour()]));
        $this->assertNotNull($onTime);
        $this->assertStringContainsString('Responder até', $onTime);

        $near = $box($sla(['waiting_since' => now()->subMinutes(40), 'sla_warn_at' => now()->subMinute(), 'sla_due_at' => now()->addHour()]));
        $this->assertNotNull($near);
        $this->assertStringContainsString('Responder até', $near);

        $breached = $box($sla(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()]));
        $this->assertNotNull($breached);
        $this->assertStringContainsString('SLA estourado', $breached);

        $this->assertNull($box($sla(['waiting_since' => now()->subMinute(), 'sla_due_at' => null])));
    }

    public function test_historico_mantem_ticket_encerrado_e_sem_aviso_de_sla(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()])->save();
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();

        $this->assertStringContainsString('Encerrado em', $html);
        $this->assertStringContainsString('Motivo', $html);
        $this->assertStringNotContainsString('details-sla', $html);
    }

    public function test_contato_em_linhas_rotuladas(): void
    {
        $contact = Contact::factory()->create(['company' => 'Dimetal', 'job_title' => 'Compras', 'email' => 'ana@example.com']);

        $this->assertSame(['Empresa' => 'Dimetal', 'Cargo' => 'Compras', 'Telefone' => $contact->phoneLabel(), 'E-mail' => 'ana@example.com'], $this->contactRows($contact));
    }

    public function test_contato_so_com_cargo_nao_mostra_empresa(): void
    {
        $contact = Contact::factory()->create(['company' => null, 'job_title' => 'Gerente', 'email' => null]);

        $this->assertSame(['Cargo' => 'Gerente', 'Telefone' => $contact->phoneLabel()], $this->contactRows($contact));
    }

    /** @return array<string, string> rótulo => valor das linhas do bloco Contato no painel da Inbox */
    private function contactRows(Contact $contact): array
    {
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => $contact->id, 'status' => TicketStatus::AGUARDANDO]);

        return $this->panelRows(Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)->html(), 'details-contact');
    }

    public function test_painel_do_historico_mantem_o_bloco_ticket_com_encerrado_em_e_motivo(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['close_summary' => 'Cliente atendido.'])->save();
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();

        $this->assertStringContainsString('Encerrado em', $html);
        $this->assertStringContainsString('Resumo do atendimento', $html);
        $this->assertStringContainsString('Cliente atendido.', $html);
        // O bloco Ticket é o mesmo do Inbox: responsável, setor e canal também aparecem no Histórico.
        $this->assertSame(['Protocolo', 'Setor', 'Responsável', 'Canal', 'Aberto em', 'Encerrado em'], array_keys($this->panelRows($html, 'details-ticket')));
    }

    /** O telefone está no bloco Contato nos dois painéis. */
    public function test_telefone_fica_no_bloco_contato_do_inbox_e_do_historico(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us']);
        $channel = Channel::factory()->create();
        $open = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::AGUARDANDO]);
        $closed = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $panel = fn (string $html): string => (string) preg_replace('/^.*?<aside[^>]*id="ticket-details".*?>/s', '', $html);

        $inbox = Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $open->id)->html();
        $history = Livewire::actingAs($this->admin())->test(History::class)->call('select', $closed->id)->html();

        $this->assertStringContainsString($contact->phoneLabel(), $panel($inbox));
        $this->assertStringContainsString($contact->phoneLabel(), $panel($history));
    }

    public function test_painel_lista_todas_as_etiquetas_do_ticket(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->tags()->attach(Tag::factory()->count(3)->sequence(['name' => 'Gama'], ['name' => 'Alfa'], ['name' => 'Beta'])->create());

        Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)
            ->assertSee('Etiquetas')
            ->assertSeeInOrder(['Alfa', 'Beta', 'Gama']);
    }

    public function test_painel_do_historico_tambem_mostra_as_etiquetas(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->tags()->attach(Tag::factory()->create(['name' => 'Alfa']));

        Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->assertSee('Etiquetas')->assertSee('Alfa');
    }

    public function test_etiquetas_do_painel_ordenam_sem_diferenciar_maiuscula_nem_acento(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->tags()->attach(Tag::factory()->count(3)->sequence(['name' => 'Zeta'], ['name' => 'alfa'], ['name' => 'Árvore'])->create());

        Livewire::actingAs($this->admin())->test(TicketTags::class, ['ticketId' => $ticket->id])->assertSeeInOrder(['alfa', 'Árvore', 'Zeta']);
    }
}
