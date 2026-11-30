<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A linha de baixo do cabeçalho da conversa: protocolo, telefone e canal, com setor e responsável em selos (o bloco "Ticket" saiu do painel). */
class InboxHeaderLineTest extends TestCase
{
    use RefreshDatabase;

    private function node(Ticket $ticket, string $testid): \DOMElement
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $html = Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $node = (new \DOMXPath($dom))->query('//*[@data-testid="'.$testid.'"]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $node, "{$testid} ausente");

        return $node;
    }

    private function text(Ticket $ticket, string $testid): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($this->node($ticket, $testid)->textContent));
    }

    /** `data-line` repete a linha inteira (o texto visível leva também o tooltip do protocolo). */
    private function line(Ticket $ticket): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($this->node($ticket, 'header-line')->getAttribute('data-line')));
    }

    public function test_linha_traz_protocolo_telefone_e_canal_e_setor_e_responsavel_viram_selos(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us']);
        $channel = Channel::factory()->create(['name' => 'Balcão']);
        $ana = User::factory()->create(['name' => 'Ana Souza']);
        $ticket = Ticket::factory()->create([
            'contact_id' => $contact->id,
            'channel_id' => $channel->id,
            'sector_id' => Sector::factory()->create(['name' => 'Vendas'])->id,
            'assigned_user_id' => $ana->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);

        $this->assertSame("{$ticket->protocol} · {$contact->phoneLabel()} · Balcão", $this->line($ticket));
        $this->assertSame('Setor: Vendas', $this->text($ticket, 'header-sector'));
        $this->assertSame('Responsável: Ana Souza', $this->text($ticket, 'header-assignee'));
    }

    public function test_sem_setor_e_sem_responsavel_os_selos_dizem_fila_geral_e_nao_atribuido(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us']);
        $channel = Channel::factory()->create(['name' => 'Balcão']);
        $ticket = Ticket::factory()->create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'sector_id' => null, 'assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO]);

        $this->assertSame("{$ticket->protocol} · {$contact->phoneLabel()} · Balcão", $this->line($ticket));
        $this->assertSame('Setor: Fila geral', $this->text($ticket, 'header-sector'));
        $this->assertSame('Responsável: Não atribuído', $this->text($ticket, 'header-assignee'));
    }

    public function test_selos_truncam_em_coluna_estreita_e_tem_title_e_prefixo_para_leitor_de_tela(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza']);
        $ticket = Ticket::factory()->create([
            'sector_id' => Sector::factory()->create(['name' => 'Vendas'])->id,
            'assigned_user_id' => $ana->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);

        foreach (['header-sector' => ['Setor', 'Vendas'], 'header-assignee' => ['Responsável', 'Ana Souza']] as $testid => [$label, $value]) {
            $chip = $this->node($ticket, $testid);

            $this->assertMatchesRegularExpression('/\bmax-w-full\b.*\btruncate\b|\btruncate\b.*\bmax-w-full\b/', $chip->getAttribute('class'));
            $this->assertSame("{$label}: {$value}", $chip->getAttribute('title'));
            $this->assertSame("{$label}: ", $chip->getElementsByTagName('span')->item(0)?->textContent);
            $this->assertSame('sr-only', $chip->getElementsByTagName('span')->item(0)?->getAttribute('class'));
        }
    }

    public function test_nome_do_contato_no_cabecalho_tem_16px(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);

        $this->assertStringContainsString('text-base', $this->node($ticket, 'header-title')->getAttribute('class'));
    }

    public function test_linha_de_metadados_mostra_o_texto_inteiro_no_title(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $html = Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $node = (new \DOMXPath($dom))->query('//*[@data-testid="header-line"]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $node);
        $this->assertNotSame('', $node->getAttribute('data-line'));
        $this->assertSame($node->getAttribute('data-line'), $node->getAttribute('title'));
    }

    /** Protocolo e telefone nunca são cortados (decisão do dono, 30/11); o canal sai da linha em coluna estreita e continua no `title`. */
    public function test_protocolo_e_telefone_nao_cortam_e_o_canal_sai_em_coluna_estreita(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $html = Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $this->assertSame(0, $xpath->query('//*[@data-testid="header-line"]/descendant-or-self::*[contains(concat(" ", normalize-space(@class), " "), " truncate ")][not(@data-testid="header-line-channel")]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-testid="header-line"]/ancestor::*[contains(concat(" ", normalize-space(@class), " "), " truncate ")]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-testid="header-line"]//*[@data-testid="header-line-phone"]')->length);
        $channel = $xpath->query('//*[@data-testid="header-line"]//*[@data-testid="header-line-channel"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $channel);
        // Sai da vista, mas continua para o leitor de tela (`sr-only`, não `hidden`).
        $this->assertMatchesRegularExpression('/(^|\s)@max-xl:sr-only(\s|$)/', $channel->getAttribute('class'));
        $this->assertDoesNotMatchRegularExpression('/(^|\s)hidden(\s|$)/', $channel->getAttribute('class'));
        $this->assertStringContainsString($ticket->channel->name, $channel->textContent);
        $this->assertStringContainsString($ticket->channel->name, $xpath->query('//*[@data-testid="header-line"]')->item(0)->getAttribute('title'));
    }

    public function test_aberto_em_fica_no_tooltip_do_protocolo(): void
    {
        $opened = CarbonImmutable::parse('2026-11-14 17:56:00', 'UTC');
        $ticket = Ticket::factory()->create(['opened_at' => $opened, 'status' => TicketStatus::AGUARDANDO]);
        $expected = 'Aberto em '.$opened->setTimezone(config()->string('app.display_timezone'))->format('d/m/Y H:i');
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->assertSee($expected);
    }
}
