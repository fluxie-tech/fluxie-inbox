<?php

namespace Tests\Feature\Audit;

use App\Enums\UserRole;
use App\Livewire\Audit\Index as TicketsAudit;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TicketsAuditBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotulo_longo_da_acao_quebra_dentro_da_coluna_sem_vazar_sobre_o_ticket(): void
    {
        TicketEvent::create(['ticket_id' => Ticket::factory()->create()->id, 'type' => 'auto_close_warned']);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(TicketsAudit::class)->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $selo = $xpath->query("//span[@data-status-tone][contains(normalize-space(.), 'Automação avisou o cliente do encerramento por inatividade')]")->item(0);
        $this->assertInstanceOf(\DOMElement::class, $selo, 'selo do rótulo longo não renderizado');
        $this->assertStringContainsString('whitespace-normal', $selo->getAttribute('class'));
        $this->assertStringContainsString('rounded-md', $selo->getAttribute('class'));

        $celula = $xpath->query('ancestor::td[1]', $selo)->item(0);
        $this->assertInstanceOf(\DOMElement::class, $celula);
        $this->assertStringContainsString('whitespace-normal', $celula->getAttribute('class'));
    }
}
