<?php

namespace Tests\Feature\Reports;

use App\Enums\UserRole;
use App\Livewire\Reports\Index;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsMarkupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_view_recebe_a_meta_de_sla(): void
    {
        CompanySettings::save(['slaTargetPercent' => 85]);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class)->assertViewHas('target', 85);
    }

    private function page(): \DOMXPath
    {
        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class)->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    private function panel(string $title): string
    {
        return "//*[@data-panel][.//h2[normalize-space()='{$title}']]";
    }

    public function test_os_quatro_cartoes_e_os_paineis_aparecem_com_os_rotulos_novos(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Index::class)
            ->assertSee(['Atendimentos', 'Primeira resposta (mediana)', 'SLA cumprido', 'Sem resposta além do SLA', 'Aguardando resposta além do SLA', 'Volume por setor', 'Desempenho por atendente'])
            ->assertDontSee('Tickets abertos');
    }

    public function test_tabelas_dos_paineis_tem_nome_acessivel(): void
    {
        $agent = User::factory()->create(['name' => 'Ana Lima']);
        Ticket::factory()->for(Channel::factory()->connected()->create())->create([
            'assigned_user_id' => $agent->id, 'opened_at' => now(), 'status' => 'aguardando',
            'waiting_since' => now()->subHour(), 'sla_warn_at' => now()->subMinutes(30), 'sla_due_at' => now()->subMinutes(10),
        ]);
        $xpath = $this->page();

        foreach (['Aguardando resposta além do SLA', 'Desempenho por atendente'] as $title) {
            $table = $xpath->query($this->panel($title).'//table')->item(0);
            $this->assertInstanceOf(\DOMElement::class, $table, "tabela {$title}");
            // O nome da tabela vem do <caption> ou, na que vira card no celular (`.table-cards`), do aria-label.
            $this->assertSame($title, $table->getAttribute('aria-label') ?: trim($xpath->query('./caption', $table)->item(0)?->textContent ?? ''));
        }
    }

    public function test_paineis_vazios_dizem_o_que_falta(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class)
            ->assertSeeText('Ninguém perto nem além do SLA agora.')
            ->assertSeeText('Nenhum ticket no período.')
            ->assertSeeText('Nenhum atendimento no período.');
    }

    public function test_volume_por_setor_usa_o_grafico_de_barras(): void
    {
        $sector = Sector::factory()->create(['name' => 'Comercial']);
        Ticket::factory()->for(Channel::factory()->connected()->create())->create(['sector_id' => $sector->id, 'opened_at' => now()]);

        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Index::class);

        $screen->assertSeeText('Comercial: 1 · 100% do total');
    }
}
