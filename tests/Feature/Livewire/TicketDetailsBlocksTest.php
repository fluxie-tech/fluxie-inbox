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

use function array_keys;
use function preg_replace;
use function str_contains;
use function strpos;
use function trim;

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

    private function inboxHtml(): string
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $this->ticket(TicketStatus::AGUARDANDO)->id)->html();
    }

    /** A linha do tempo só existe no painel do Histórico. */
    private function historyHtml(): string
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(History::class)->call('select', $this->ticket(TicketStatus::ENCERRADO)->id)->html();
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

    public static function panels(): array
    {
        return [
            'inbox' => [false, ['details-contact', 'details-tags', 'details-ticket-tags', 'details-contact-tags', 'details-ticket', 'details-history']],
            'histórico' => [true, ['details-contact', 'details-tags', 'details-ticket-tags', 'details-contact-tags', 'details-ticket', 'details-timeline', 'details-history', 'contact-actions']],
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
            'assigned_user_id' => $isOwner ? $viewer->id : User::factory()->create()->id,
        ])->save();

        // O estado que o componente entrega às duas telas (folha e menu ⋮ do cabeçalho).
        Livewire::actingAs($viewer)->test(Inbox::class)->call('select', $ticket->id)
            ->assertViewHas('canTransfer', $seesTransfer)
            ->assertViewHas('canClose', $seesClose);
    }

    /** Na folha do celular as ações ficam no pé, perto do polegar: depois de todos os blocos; o topo é o nome e o X. */
    public function test_folha_de_detalhes_tem_o_nome_no_topo_e_as_acoes_no_pe(): void
    {
        $owner = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO);
        $ticket->forceFill(['assigned_user_id' => $owner->id])->save();
        $html = Livewire::actingAs($owner)->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertLessThan(strpos($html, 'data-testid="details-contact"'), strpos($html, 'aria-label="Fechar detalhes"'));
        // De `lg` a `xl` a folha cobre o cabeçalho da conversa: o protocolo vem no topo dela.
        $this->assertMatchesRegularExpression('#data-testid="sheet-protocol">\s*'.$ticket->protocol.'\s*<#', $html);
        $this->assertGreaterThan(strpos($html, 'data-testid="details-history"'), strpos($html, 'data-testid="sheet-close"'));
    }

    public function test_folha_de_detalhes_do_historico_e_so_leitura_sem_transferir_nem_encerrar(): void
    {
        $html = $this->historyHtml();

        $this->assertStringNotContainsString('Transferir', $html);
        $this->assertStringNotContainsString('Encerrar', $html);
    }

    public function test_aviso_de_sla_no_painel_so_com_ticket_esperando(): void
    {
        $sla = function (array $attributes): string {
            $ticket = $this->ticket(TicketStatus::AGUARDANDO);
            $ticket->forceFill($attributes)->save();

            return Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html();
        };
        $this->assertStringContainsString('Responder até', $sla(['waiting_since' => now()->subMinute(), 'sla_warn_at' => now()->addMinutes(30), 'sla_due_at' => now()->addHour()]));
        $this->assertStringContainsString('Responder até', $sla(['waiting_since' => now()->subMinutes(40), 'sla_warn_at' => now()->subMinute(), 'sla_due_at' => now()->addHour()]));
        $this->assertStringContainsString('SLA estourado', $sla(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()]));

        $semPrazo = $sla(['waiting_since' => now()->subMinute(), 'sla_due_at' => null]);
        $this->assertStringNotContainsString('Responder até', $semPrazo);
        $this->assertStringNotContainsString('SLA estourado', $semPrazo);
    }

    public function test_historico_mantem_ticket_encerrado_e_sem_aviso_de_sla(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()])->save();
        $html = Livewire::actingAs(User::factory()->admin()->create())->test(History::class)->call('select', $ticket->id)->html();

        $this->assertStringContainsString('Encerrado em', $html);
        $this->assertStringContainsString('Motivo', $html);
        $this->assertStringNotContainsString('Responder até', $html);
        $this->assertStringNotContainsString('SLA estourado', $html);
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
        $ticket->forceFill(['close_summary' => 'Cliente atendido.'])->save();
        $html = Livewire::actingAs(User::factory()->admin()->create())->test(History::class)->call('select', $ticket->id)->html();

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

        $inbox = Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $open->id)->html();
        $history = Livewire::actingAs(User::factory()->admin()->create())->test(History::class)->call('select', $closed->id)->html();

        $this->assertStringContainsString($contact->phoneLabel(), $panel($inbox));
        $this->assertStringContainsString($contact->phoneLabel(), $panel($history));
    }

    public function test_aviso_de_sla_vem_no_topo_do_painel_antes_do_contato(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->forceFill(['waiting_since' => now()->subMinute(), 'sla_due_at' => now()->addHour()])->save();
        $html = Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertLessThan(strpos($html, 'data-testid="details-contact"'), strpos($html, 'data-testid="details-sla"'));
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

    public function test_painel_lista_todas_as_etiquetas_do_ticket(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->tags()->attach(Tag::factory()->count(3)->sequence(['name' => 'Gama'], ['name' => 'Alfa'], ['name' => 'Beta'])->create());

        Livewire::actingAs(User::factory()->admin()->create())->test(Inbox::class)->call('select', $ticket->id)
            ->assertSee('Etiquetas')
            ->assertSeeInOrder(['Alfa', 'Beta', 'Gama']);
    }

    public function test_painel_do_historico_tambem_mostra_as_etiquetas(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->tags()->attach(Tag::factory()->create(['name' => 'Alfa']));

        Livewire::actingAs(User::factory()->admin()->create())->test(History::class)->call('select', $ticket->id)->assertSee('Etiquetas')->assertSee('Alfa');
    }

    public function test_etiquetas_do_painel_ordenam_sem_diferenciar_maiuscula_nem_acento(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->tags()->attach(Tag::factory()->count(3)->sequence(['name' => 'Zeta'], ['name' => 'alfa'], ['name' => 'Árvore'])->create());

        Livewire::actingAs(User::factory()->admin()->create())->test(TicketTags::class, ['ticketId' => $ticket->id])->assertSeeInOrder(['alfa', 'Árvore', 'Zeta']);
    }
}
