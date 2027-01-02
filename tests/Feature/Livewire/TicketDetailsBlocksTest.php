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
use DOMDocument;
use DOMXPath;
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

    /** @return array<string, string> rótulo => valor das linhas de um bloco do painel */
    private function panelRows(string $html, string $testid): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $rows = [];
        foreach ((new DOMXPath($dom))->query('//details[@data-testid="'.$testid.'"]//dl/div') as $row) {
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
        $html = Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html();

        // O protocolo fica no cabeçalho da conversa em toda largura; o bloco Atendimento não o repete.
        $this->assertSame([
            'Setor' => $assigned ? 'Vendas' : 'Fila geral',
            'Responsável' => $assigned ? 'Paula Souza Lima' : 'Não atribuído',
            'Canal' => $ticket->channel->name,
            'Aberto em' => '30/11/2026 15:00',
        ], $this->panelRows($html, 'details-ticket'));
    }

    /** As etiquetas e o canal saíram do card da Fila: o painel é onde ficam, com o número quando há mais de um canal. */
    public function test_painel_mostra_as_etiquetas_e_o_canal_com_o_numero_quando_ha_mais_de_um(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->channel->forceFill(['name' => 'Comercial', 'phone' => '5516999990000'])->save();
        $ticket->tags()->attach(Tag::factory()->create(['name' => 'Orçamento']));
        $ticket->contact->tags()->attach(Tag::factory()->contato()->create(['name' => 'Revenda']));
        Channel::factory()->create(['waha_session' => 'segundo']);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id);

        $page->assertSee('Orçamento')->assertSee('Revenda');
        $this->assertSame('Comercial · '.$ticket->channel->fresh()->phoneLabel(), $this->panelRows($page->html(), 'details-ticket')['Canal']);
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
            'assigned_user_id' => $isOwner ? $viewer->id : User::factory()->create()->id,
        ])->save();

        // O estado que o componente entrega às duas telas (folha e menu ⋮ do cabeçalho).
        Livewire::actingAs($viewer)->test(Inbox::class)->call('select', $ticket->id)
            ->assertViewHas('canTransfer', $seesTransfer)
            ->assertViewHas('canClose', $seesClose);
    }

    public function test_aviso_de_sla_no_painel_so_com_ticket_esperando(): void
    {
        $sla = function (array $attributes): string {
            $ticket = $this->ticket(TicketStatus::AGUARDANDO);
            $ticket->forceFill($attributes)->save();

            return Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html();
        };
        $this->assertStringContainsString('Responder até', $sla(['waiting_since' => now()->subMinute(), 'sla_warn_at' => now()->addMinutes(30), 'sla_due_at' => now()->addHour()]));
        $this->assertStringContainsString('Atrasada', $sla(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()]));

        $semPrazo = $sla(['waiting_since' => now()->subMinute(), 'sla_due_at' => null]);
        $this->assertStringNotContainsString('Responder até', $semPrazo);
        $this->assertStringNotContainsString('Atrasada', $semPrazo);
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

        return $this->panelRows(Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html(), 'details-contact');
    }

    public function test_painel_do_historico_mantem_o_bloco_ticket_com_encerrado_em_e_motivo(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['close_summary' => 'Cliente atendido.', 'waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()])->save();
        $html = Livewire::actingAs(User::factory()->admin()->create())->test(History::class)->call('select', $ticket->id)->html();

        $this->assertStringContainsString('Motivo', $html);
        $this->assertStringContainsString('Resumo do atendimento', $html);
        $this->assertStringContainsString('Cliente atendido.', $html);
        // O bloco Ticket é o mesmo do Inbox: responsável, setor e canal também aparecem no Histórico.
        $this->assertSame(['Protocolo', 'Setor', 'Responsável', 'Canal', 'Aberto em', 'Encerrado em'], array_keys($this->panelRows($html, 'details-ticket')));
        $this->assertSame($ticket->contact->phoneLabel(), $this->panelRows($html, 'details-contact')['Telefone']);

        foreach (['Responder até', 'Atrasada', 'Transferir', 'Encerrar'] as $soDaInbox) {
            $this->assertStringNotContainsString($soDaInbox, $html);
        }
    }

    /** @return array<string, array{?string, bool}> observação do contato e se o bloco abre sozinho */
    public static function observacoes(): array
    {
        return ['com observação: abre e não lembra o fechado' => ['Não ligar antes das 10h', true], 'sem observação: fechado e lembrado' => [null, false]];
    }

    #[DataProvider('observacoes')]
    public function test_observacoes_abrem_sozinhas_quando_existem(?string $notes, bool $open): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->contact->forceFill(['notes' => $notes])->save();
        $html = Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html();

        $tag = (string) preg_replace('/^.*?(<details[^>]*data-testid="details-notes"[^>]*>).*$/s', '$1', $html);
        $this->assertSame($open, str_contains($tag, ' open'));
        $this->assertSame(! $open, str_contains($tag, 'detailsMemory'));
    }

    public function test_atendimento_anterior_mostra_a_primeira_linha_do_resumo_a_quem_le(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        Ticket::factory()->create([
            'channel_id' => $ticket->channel_id, 'contact_id' => $ticket->contact_id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now(),
            'close_summary' => "Orçamento enviado por e-mail.\nCliente volta na segunda.",
        ]);

        Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)
            ->assertSeeHtml('data-testid="history-summary"')
            ->assertSee('Orçamento enviado por e-mail.')
            ->assertDontSee('Cliente volta na segunda.');
    }

    public function test_resumo_de_atendimento_anterior_nao_aparece_a_quem_nao_le_o_ticket(): void
    {
        $sector = Sector::factory()->create();
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $agent->sectors()->attach($sector);
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->forceFill(['sector_id' => $sector->id])->save();
        Ticket::factory()->create([
            'channel_id' => $ticket->channel_id, 'contact_id' => $ticket->contact_id, 'sector_id' => Sector::factory()->create()->id,
            'status' => TicketStatus::ENCERRADO, 'closed_at' => now(), 'close_summary' => 'Negociação sigilosa.',
        ]);

        Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id)
            ->assertSeeHtml('data-testid="details-history"')
            ->assertDontSee('Negociação sigilosa.');
    }

    public function test_etiquetas_do_painel_ordenam_sem_diferenciar_maiuscula_nem_acento(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->tags()->attach(Tag::factory()->count(3)->sequence(['name' => 'Zeta'], ['name' => 'alfa'], ['name' => 'Árvore'])->create());

        Livewire::actingAs(User::factory()->admin()->create())->test(TicketTags::class, ['ticketId' => $ticket->id])->assertSeeInOrder(['alfa', 'Árvore', 'Zeta']);
    }
}
