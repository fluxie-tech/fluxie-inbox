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
use Illuminate\Support\Facades\Blade;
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

    /** O `<details>` (abertura) do bloco com esse data-testid. */
    private function tag(string $html, string $testid): string
    {
        $this->assertSame(1, preg_match('/<details[^>]*data-testid="'.$testid.'"[^>]*>/', $html, $m), "bloco {$testid} ausente");

        return $m[0];
    }

    public function test_etiquetas_e_anteriores_vem_abertas_observacoes_e_linha_do_tempo_fechadas(): void
    {
        $inbox = $this->inboxHtml();

        $this->assertMatchesRegularExpression('/\sopen[\s>]/', $this->tag($inbox, 'details-tags'));
        $this->assertDoesNotMatchRegularExpression('/\sopen[\s>]/', $this->tag($inbox, 'details-notes'));
        $this->assertMatchesRegularExpression('/\sopen[\s>]/', $this->tag($inbox, 'details-history'));
        $this->assertDoesNotMatchRegularExpression('/\sopen[\s>]/', $this->tag($this->historyHtml(), 'details-timeline'));
    }

    public function test_ticket_e_linha_do_tempo_lembram_aberto_fechado(): void
    {
        $this->assertStringContainsString("x-data=\"detailsMemory('ticket', true)\"", $this->tag($this->inboxHtml(), 'details-ticket'));
        $this->assertStringContainsString("x-data=\"detailsMemory('timeline', false)\"", $this->tag($this->historyHtml(), 'details-timeline'));
    }

    public function test_blocos_ignoram_o_morph_do_livewire(): void
    {
        $this->assertStringContainsString('wire:ignore.self', $this->tag($this->inboxHtml(), 'details-tags'));
        $this->assertStringContainsString('wire:ignore.self', $this->tag($this->historyHtml(), 'details-timeline'));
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
        $this->assertSame(0, $xpath->query('//details[@data-testid="details-ticket"]//dl')->length);
        foreach (['Canal', 'Setor', 'Responsável'] as $label) {
            $this->assertStringNotContainsString($label, $panel);
        }
        $this->assertStringContainsString('data-testid="header-line"', $html);
    }

    public function test_blocos_do_painel_do_inbox_na_ordem_de_uso(): void
    {
        $this->assertSeeInOrder(['details-tags', 'details-notes', 'details-history', 'details-contact', 'details-ticket'], $this->inboxHtml());
    }

    /** Sem observação nem atendimento anterior os blocos fechados dizem isso em vez de ficar vazios. */
    public function test_contato_sem_historico_nem_observacao_nao_deixa_bloco_vazio(): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->inboxHtml(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $text = fn (string $testid): string => trim(preg_replace('/\s+/', ' ', $xpath->query('//details[@data-testid="'.$testid.'"]/div')->item(0)->textContent));

        $this->assertSame('Nenhuma observação.', $text('details-notes'));
        $this->assertSame('Nenhum atendimento ainda.', $text('details-history'));
    }

    /** A ordem de tabulação é a do DOM: o rodapé de ações (Chat, Editar contato) vem depois do Ticket e da Linha do tempo. */
    public function test_rodape_de_acoes_vem_depois_do_ticket_e_da_linha_do_tempo_no_dom(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();
        $this->assertSeeInOrder(['details-contact', 'details-ticket', 'details-timeline'], $html);

        $inbox = $this->inboxHtml();
        $this->assertSeeInOrder(['details-ticket', 'contact-actions'], $inbox);
        $this->assertStringNotContainsString('order-1', $inbox);
        $this->assertStringNotContainsString('order-last', $inbox);
    }

    /** Em edição o cartão não é `contents`: o slot (Ticket e Linha do tempo) segue desenhado, depois do formulário. */
    public function test_slot_do_cartao_aparece_abaixo_do_formulario_em_edicao(): void
    {
        $this->actingAs($this->admin());
        $contact = Contact::factory()->create();

        $html = Blade::render(
            '<livewire:contacts.contact-card :contact-id="$id" :compact="true" :editing="true"><div data-testid="details-ticket"></div></livewire:contacts.contact-card>',
            ['id' => $contact->id],
        );

        $this->assertStringContainsString('Salvar contato', $html);
        $this->assertGreaterThan(strpos($html, 'Salvar contato'), strpos($html, 'data-testid="details-ticket"'));
    }

    /**
     * O morph do Livewire só preserva o conteúdo do slot quando o marcador de início do slot antigo e o novo caem na mesma posição
     * do DOM; se o filho re-renderiza sozinho (Editar contato, Cancelar), o slot volta vazio. Por isso o slot é filho direto da raiz
     * do cartão, logo depois de um único elemento de modo, nos dois modos.
     */
    public function test_marcador_do_slot_e_filho_direto_da_raiz_logo_apos_o_elemento_do_modo(): void
    {
        $this->actingAs($this->admin());
        $contact = Contact::factory()->create();

        // [compact, editing]: o painel da Inbox (leitura e edição) e a gaveta de Contatos (leitura e edição).
        foreach ([[true, false], [true, true], [false, false], [false, true]] as [$compact, $editing]) {
            $html = Blade::render(
                '<livewire:contacts.contact-card :contact-id="$id" :compact="$compact" :editing="$editing"><div data-testid="details-ticket"></div></livewire:contacts.contact-card>',
                ['id' => $contact->id, 'compact' => $compact, 'editing' => $editing],
            );
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $root = (new \DOMXPath($dom))->query('//*[@x-data="focusTagPicker"]')->item(0);
            $this->assertNotNull($root);

            $before = [];
            $after = [];
            $found = false;
            foreach ($root->childNodes as $node) {
                if ($node->nodeType === XML_COMMENT_NODE && str_starts_with(trim($node->textContent), '[if FRAGMENT')) {
                    $found = true;
                } elseif ($node->nodeType === XML_ELEMENT_NODE) {
                    $found ? $after[] = $node : $before[] = $node;
                }
            }

            $mode = ($compact ? 'compacto' : 'gaveta').($editing ? ' em edição' : '');
            $this->assertTrue($found, "marcador do slot não é filho direto da raiz ({$mode})");
            $this->assertCount(1, $before, "um só elemento antes do slot ({$mode})");

            // O rodapé é só do painel compacto em leitura: filho direto da raiz, depois do slot (nunca dentro do `div.contents`).
            $footers = array_filter($after, fn (\DOMNode $n): bool => $n instanceof \DOMElement && $n->getAttribute('data-testid') === 'contact-actions');
            $this->assertCount($compact && ! $editing ? 1 : 0, $footers, "rodapé depois do slot, filho direto da raiz ({$mode})");
        }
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
        $this->assertStringContainsString('text-ink-2', $onTime);
        $this->assertStringNotContainsString('text-warn', $onTime);
        $this->assertDoesNotMatchRegularExpression('/\bbg-|rounded/', $onTime, 'o SLA do painel é só texto: a cor de estado fica com o cabeçalho e o card');
        $this->assertStringNotContainsString('role="status"', $onTime);

        $near = $box($sla(['waiting_since' => now()->subMinutes(40), 'sla_warn_at' => now()->subMinute(), 'sla_due_at' => now()->addHour()]));
        $this->assertNotNull($near);
        $this->assertStringContainsString('Responder até', $near);
        $this->assertStringContainsString('text-warn', $near);

        $breached = $box($sla(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()]));
        $this->assertNotNull($breached);
        $this->assertStringContainsString('SLA estourado', $breached);
        $this->assertStringContainsString('text-danger', $breached);

        $this->assertNull($box($sla(['waiting_since' => now()->subMinute(), 'sla_due_at' => null])));
    }

    public function test_historico_mantem_ticket_encerrado_e_sem_aviso_de_sla(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['waiting_since' => now()->subHours(2), 'sla_due_at' => now()->subHour()])->save();
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();

        $this->tag($html, 'details-ticket');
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

    public function test_titulos_de_secao_em_caixa_alta(): void
    {
        $this->assertSame(1, preg_match('/<summary class="([^"]*)"/', $this->inboxHtml(), $m));
        $this->assertEmpty(array_diff(['uppercase', 'tracking-wider', 'font-bold'], explode(' ', $m[1])));
    }

    public function test_painel_do_historico_mantem_o_bloco_ticket_com_encerrado_em_e_motivo(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['close_summary' => 'Cliente atendido.'])->save();
        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();

        $this->tag($html, 'details-ticket');
        $this->assertStringContainsString('data-testid="details-ticket-line"', $html);
        $this->assertStringContainsString('Encerrado em', $html);
        $this->assertStringContainsString('Resumo do atendimento', $html);
        $this->assertStringContainsString('Cliente atendido.', $html);
        // Só o painel: o selo de responsável do cabeçalho da conversa também diz "Responsável".
        $this->assertSame(1, preg_match('/<aside[^>]*id="ticket-details".*?<\/aside>/s', $html, $aside));
        $this->assertStringNotContainsString('Responsável', $aside[0]);
        $this->assertStringContainsString('<dt class="text-xs text-ink-3">Telefone</dt>', $html);
    }

    public function test_um_unico_bloco_de_etiquetas_com_as_linhas_conversa_e_contato(): void
    {
        // As linhas só aparecem quando há etiqueta aplicada ou a aplicar.
        Tag::factory()->create();
        Tag::factory()->contato()->create();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->inboxHtml(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//details[@data-testid="details-tags"]')->length);
        $this->assertSame(1, $xpath->query('//details[@data-testid="details-tags"]//*[@data-testid="tags-row-conversa"]')->length);
        $this->assertSame(1, $xpath->query('//details[@data-testid="details-tags"]//*[@data-testid="tags-row-contato"]')->length);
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

    public function test_blocos_do_painel_tem_espacamento_compacto(): void
    {
        $html = $this->inboxHtml();

        $this->assertMatchesRegularExpression('/<details[^>]*data-testid="details-tags"[^>]*\spy-0\.5[\s"]/', $html);
        $this->assertStringContainsString('min-h-9', $html);
        $this->assertStringNotContainsString('min-h-11', $html);
    }

    /** O painel é uma coluna flex para o rodapé de ações ir para o fim mesmo com pouco conteúdo (1080p, 2K). */
    public function test_painel_e_coluna_flex_e_o_rodape_de_acoes_vai_para_o_fim(): void
    {
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO);
        $html = Livewire::actingAs($this->admin())->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertMatchesRegularExpression('/<aside[^>]*id="ticket-details"[^>]*x-bind:class="[^"]*hidden 2xl:flex 2xl:flex-col/', $html);
        $this->assertMatchesRegularExpression('/data-testid="contact-actions" class="[^"]*\bmt-auto\b/', $html);
    }

    /** O painel é coluna flex (stretch): o botão "Voltar à conversa" do celular não pode virar uma barra de largura total. */
    public function test_botao_voltar_do_celular_nao_estica_na_gaveta(): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->inboxHtml(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $button = (new \DOMXPath($dom))->query('//aside[@id="ticket-details"]//button[contains(normalize-space(.), "Voltar")]')->item(0);

        $this->assertNotNull($button);
        $this->assertStringContainsString('self-start', $button->getAttribute('class'));
    }
}
