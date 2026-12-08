<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\History\Index as History;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\TicketTags;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    public function test_painel_do_inbox_tem_o_bloco_ticket_numa_linha_sem_canal_setor_e_responsavel(): void
    {
        $ticket = $this->ticket(TicketStatus::AGUARDANDO);
        $ticket->forceFill(['opened_at' => '2026-11-30 18:00:00'])->save();
        $html = Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $line = trim(preg_replace('/\s+/', ' ', $xpath->query('//details[@data-testid="details-ticket"]//*[@data-testid="details-ticket-line"]')->item(0)?->textContent ?? ''));
        $panel = $xpath->query('//aside[@id="ticket-details"]')->item(0)->textContent;

        $this->assertSame($ticket->protocol.' aberto 30/11 15:00', $line);
        foreach (['Canal', 'Setor', 'Responsável'] as $label) {
            $this->assertStringNotContainsString($label, $panel);
        }
    }

    /** A ordem de tabulação é a do DOM: o rodapé de ações (Chat, Editar contato) vem depois do Ticket e da Linha do tempo. */
    public function test_rodape_de_acoes_vem_depois_do_ticket_e_da_linha_do_tempo_no_dom(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();
        $this->assertSeeInOrder(['details-contact', 'details-ticket', 'details-timeline'], $html);

        $inbox = $this->inboxHtml();
        $this->assertSeeInOrder(['details-ticket', 'contact-actions'], $inbox);
    }

    /** @param  list<string>  $testids */
    private function assertSeeInOrder(array $testids, string $html): void
    {
        $last = -1;
        foreach ($testids as $testid) {
            $at = strpos($html, 'data-testid="'.$testid.'"');
            $this->assertNotFalse($at, "bloco {$testid} ausente");
            $this->assertGreaterThan($last, $at, "bloco {$testid} fora de ordem");
            $last = $at;
        }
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

        $this->assertSame(['Nome' => $contact->label(), 'Empresa' => 'Dimetal', 'Cargo' => 'Compras', 'E-mail' => 'ana@example.com'], $this->contactRows($contact));
    }

    public function test_contato_so_com_cargo_nao_mostra_empresa(): void
    {
        $contact = Contact::factory()->create(['company' => null, 'job_title' => 'Gerente', 'email' => null]);

        $this->assertSame(['Nome' => $contact->label(), 'Cargo' => 'Gerente'], $this->contactRows($contact));
    }

    /** @return array<string, string> rótulo => valor das linhas do bloco Contato no painel da Inbox */
    private function contactRows(Contact $contact): array
    {
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => $contact->id, 'status' => TicketStatus::AGUARDANDO]);

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $rows = [];
        foreach ((new \DOMXPath($dom))->query('//details[@data-testid="details-contact"]//dl/div') as $row) {
            $rows[trim($row->getElementsByTagName('dt')->item(0)->textContent)] = trim($row->getElementsByTagName('dd')->item(0)->textContent);
        }

        return $rows;
    }

    public function test_painel_do_historico_mantem_o_bloco_ticket_com_encerrado_em_e_motivo(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['close_summary' => 'Cliente atendido.'])->save();
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();

        $this->assertStringContainsString('Encerrado em', $html);
        $this->assertStringContainsString('Resumo do atendimento', $html);
        $this->assertStringContainsString('Cliente atendido.', $html);
        // Só o painel: o selo de responsável do cabeçalho da conversa também diz "Responsável".
        $this->assertSame(1, preg_match('/<aside[^>]*id="ticket-details".*?<\/aside>/s', $html, $aside));
        $this->assertStringNotContainsString('Responsável', $aside[0]);
    }

    /** O telefone já está na linha de baixo do cabeçalho; no Histórico continua no painel. */
    public function test_telefone_sai_do_painel_do_inbox_e_fica_no_do_historico(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us']);
        $channel = Channel::factory()->create();
        $open = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::AGUARDANDO]);
        $closed = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $panel = fn (string $html): string => (string) preg_replace('/^.*?<aside[^>]*id="ticket-details".*?>/s', '', $html);

        $inbox = Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $open->id)->html();
        $history = Livewire::actingAs($this->admin())->test(History::class)->call('select', $closed->id)->html();

        $this->assertStringNotContainsString($contact->phoneLabel(), $panel($inbox));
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
