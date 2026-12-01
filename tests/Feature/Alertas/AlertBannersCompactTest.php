<?php

namespace Tests\Feature\Alertas;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Os avisos do topo ocupam uma linha: em 1280x720 a altura é o recurso escasso (spec 4a). */
class AlertBannersCompactTest extends TestCase
{
    use RefreshDatabase;

    private function xpath(): \DOMXPath
    {
        Channel::factory()->create(['name' => 'Loja Centro', 'status' => ChannelStatus::FAILED]);
        Ticket::factory()->for(Channel::query()->first())->create([
            'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);

        $html = (string) $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->get('/inbox')->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_avisos_dividem_uma_linha_compacta_em_12_px(): void
    {
        $xpath = $this->xpath();
        $line = $xpath->query('//*[@data-alert-line]');

        $this->assertSame(1, $line->length);
        $this->assertStringContainsString('text-xs', $line->item(0)->getAttribute('class'));
        $this->assertStringContainsString('bg-surface', $line->item(0)->getAttribute('class'));
        $this->assertStringNotContainsString('text-[13px]', $line->item(0)->getAttribute('class'));
        $this->assertSame(2, $xpath->query('.//*[@data-alert]', $line->item(0))->length);
    }

    public function test_so_a_lista_de_canais_encolhe_e_leva_o_nome_inteiro_no_title(): void
    {
        $list = $this->xpath()->query('//*[@data-alert="connection-down"]//*[contains(@class,"truncate")]')->item(0);

        $this->assertNotNull($list);
        $this->assertSame('Loja Centro', $list->getAttribute('title'));
    }

    public function test_botoes_da_linha_tem_alvo_de_24_px(): void
    {
        $buttons = $this->xpath()->query('//*[@data-alert-line]//*[@data-flux-button]');

        $this->assertGreaterThanOrEqual(2, $buttons->length);
        foreach ($buttons as $button) {
            $this->assertStringContainsString('h-6', $button->getAttribute('class'), trim($button->textContent));
        }
    }
}
