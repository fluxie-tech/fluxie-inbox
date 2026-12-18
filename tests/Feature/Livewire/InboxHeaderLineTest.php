<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

use function preg_replace;
use function trim;

/** A linha de baixo do cabeçalho da conversa: protocolo, telefone, canal, setor e responsável. */
class InboxHeaderLineTest extends TestCase
{
    use RefreshDatabase;

    private function node(Ticket $ticket, string $testid): DOMElement
    {
        $admin = User::factory()->admin()->create();
        $html = Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->html();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $node = (new DOMXPath($dom))->query('//*[@data-testid="'.$testid.'"]')->item(0);

        $this->assertInstanceOf(DOMElement::class, $node, "{$testid} ausente");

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

    public function test_linha_traz_protocolo_telefone_e_canal_setor_e_responsavel(): void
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

    public function test_sem_setor_e_sem_responsavel_a_linha_diz_fila_geral_e_nao_atribuido(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us']);
        $channel = Channel::factory()->create(['name' => 'Balcão']);
        $ticket = Ticket::factory()->create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'sector_id' => null, 'assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO]);

        $this->assertSame("{$ticket->protocol} · {$contact->phoneLabel()} · Balcão", $this->line($ticket));
        $this->assertSame('Setor: Fila geral', $this->text($ticket, 'header-sector'));
        $this->assertSame('Responsável: Não atribuído', $this->text($ticket, 'header-assignee'));
    }

    public function test_aberto_em_fica_no_tooltip_do_protocolo(): void
    {
        $opened = CarbonImmutable::parse('2026-11-14 17:56:00', 'UTC');
        $ticket = Ticket::factory()->create(['opened_at' => $opened, 'status' => TicketStatus::AGUARDANDO]);
        $expected = 'Aberto em '.$opened->setTimezone(config()->string('app.display_timezone'))->format('d/m/Y H:i');
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->assertSee($expected);
    }

    public function test_a_espera_diz_ha_quanto_tempo_e_o_prazo_do_sla(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subMinutes(13), 'sla_due_at' => now()->addMinutes(2)]);

        $this->assertSame('Espera 13 min · SLA '.CompanySettings::slaMinutes().' min', $this->text($ticket, 'header-wait'));
    }
}
