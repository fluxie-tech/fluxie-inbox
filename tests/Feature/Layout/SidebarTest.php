<?php

namespace Tests\Feature\Layout;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Navigation\QueueItem;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function iterator_to_array;
use function mb_strtoupper;
use function mb_substr;
use function trim;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    private function page(UserRole $role, string $url = '/inbox'): string
    {
        return (string) $this->actingAs(User::factory()->create(['role' => $role]))->get($url)->assertOk()->getContent();
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    private function entry(string $html): ?DOMElement
    {
        $node = $this->xpath($html)->query('//a[@data-test="settings-entry"]')?->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    /** A Fila do menu é `lazy`: o que ela mostra (selos, ponto, nome) sai do componente carregado, não do HTML inicial da página. */
    private function queue(): DOMXPath
    {
        $this->actingAs(User::factory()->admin()->create());

        return $this->xpath(Livewire::test(QueueItem::class)->html());
    }

    private function linksTo(string $html, string $route): int
    {
        // A busca Ctrl+K (o <dialog>) e a barra inferior do celular repetem as telas; aqui só contam os links da barra lateral.
        return $this->xpath($html)->query('//ui-sidebar//a[@href="'.route($route).'"][not(ancestor::dialog)]')->length;
    }

    /** O botão com o texto "Ctrl K" à vista leva o atalho no nome (WCAG 2.5.3); o da barra superior do celular, só ícone, é "Buscar". */
    public function test_botoes_de_busca_tem_nome_acessivel(): void
    {
        $buttons = $this->xpath($this->page(UserRole::ATENDENTE))->query('//*[@data-palette-open]');

        $this->assertSame(['Buscar Ctrl K', 'Buscar'], array_map(fn ($button) => $button->getAttribute('aria-label'), iterator_to_array($buttons)));
    }

    public function test_a_raiz_leva_ao_atendimento(): void
    {
        $this->get('/')->assertRedirect('/inbox');
    }

    public function test_atendente_so_ve_o_trabalho_e_nenhuma_entrada_de_configuracao(): void
    {
        $html = $this->page(UserRole::ATENDENTE);

        foreach (['inbox', 'contatos', 'historico'] as $route) {
            $this->assertGreaterThan(0, $this->linksTo($html, $route), $route); // o logo também leva à Fila
        }
        $this->assertNull($this->entry($html));
        $this->assertSame(0, $this->linksTo($html, 'relatorios'));
    }

    public function test_supervisor_ve_relatorios_e_uma_entrada_que_abre_respostas_rapidas(): void
    {
        $html = $this->page(UserRole::SUPERVISOR);

        $this->assertSame(1, $this->linksTo($html, 'relatorios'));
        $this->assertSame(1, $this->linksTo($html, 'auditoria'));
        $this->assertSame(route('configuracoes.respostas'), $this->entry($html)?->getAttribute('href'));
        $this->assertSame(0, $this->linksTo($html, 'configuracoes.etiquetas'));
    }

    /** Os títulos de grupo só existem quando a pessoa tem item no grupo (atendente não vê "Acompanhamento" vazio). */
    #[DataProvider('groupsByRole')]
    public function test_grupos_do_menu_so_aparecem_com_item_para_o_papel(UserRole $role, array $groups): void
    {
        $xpath = $this->xpath($this->page($role));

        $names = [];
        foreach ($xpath->query('//ui-sidebar//*[@role="group"]') as $group) {
            $names[] = trim((string) $xpath->query('//*[@id="'.$group->getAttribute('aria-labelledby').'"]')->item(0)?->textContent);
        }

        $this->assertSame($groups, $names);
    }

    /** @return array<string, array{UserRole, list<string>}> */
    public static function groupsByRole(): array
    {
        return [
            'atendente' => [UserRole::ATENDENTE, ['Atendimento']],
            'supervisor' => [UserRole::SUPERVISOR, ['Atendimento', 'Acompanhamento']],
        ];
    }

    /** Recolhido o botão da conta só mostra o avatar: o nome acessível vem do `aria-label`, e o tooltip repete o nome para quem usa o mouse. */
    public function test_botao_da_conta_tem_nome_acessivel_e_tooltip(): void
    {
        $user = User::factory()->create(['name' => 'Ana Lima']);
        $html = (string) $this->actingAs($user)->get('/inbox')->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $this->assertSame('Ana Lima · Atendente', trim((string) $xpath->query('//ui-sidebar//*[@data-test="sidebar-identity"]')->item(0)?->textContent));
        $this->assertSame('Conta de Ana Lima', $xpath->query('//ui-sidebar//button[@data-test="sidebar-menu-button"]')->item(0)?->getAttribute('aria-label'));
        $this->assertSame(1, $xpath->query('//ui-sidebar//ui-tooltip[.//button[@data-test="sidebar-menu-button"]]//*[@data-flux-tooltip-content][contains(normalize-space(.), "Conta de Ana Lima")]')->length);
    }

    /** A Automação saiu de Configuração: em `/automacao` o item dela fica ativo e o de Configuração não. */
    public function test_na_automacao_o_item_dela_fica_ativo_e_o_de_configuracao_nao(): void
    {
        $html = $this->page(UserRole::SUPERVISOR, '/automacao');
        $link = $this->xpath($html)->query('//a[@href="'.route('automacao').'"]')->item(0);

        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame('page', $link->getAttribute('aria-current'));
        $this->assertNotSame('page', $this->entry($html)?->getAttribute('aria-current'));
    }

    public function test_configuracao_fica_ativa_so_nas_paginas_de_configuracao(): void
    {
        $this->assertSame('page', $this->entry($this->page(UserRole::ADMIN, '/configuracoes/setores'))?->getAttribute('aria-current'));
    }

    /** Fechada, o Flux esconde o texto do item (só sobra a descrição do tooltip): o nome tem de vir do `aria-label`. */
    public function test_links_do_menu_e_o_logo_tem_nome_acessivel_com_a_sidebar_fechada(): void
    {
        $html = $this->page(UserRole::ADMIN);
        $xpath = $this->xpath($html);

        $this->assertStringContainsString('Recolher ou expandir menu', $html);
        $this->assertSame(['Menu principal', 'Configuração'], array_map(fn ($nav) => $nav->getAttribute('aria-label'), iterator_to_array($xpath->query('//ui-sidebar//nav'))));

        $names = [];
        foreach ($xpath->query('//a[@data-flux-sidebar-item]') as $link) {
            $names[] = $link->getAttribute('aria-label');
        }

        $this->assertSame(['Fila', 'Contatos', 'Histórico', 'Equipe', 'Relatórios', 'Automação', 'Auditoria', 'Configuração'], $names);
        // Com a inicial do monograma (texto visível) na frente do nome: WCAG 2.5.3, o nome acessível contém o rótulo visível.
        $this->assertSame(mb_strtoupper(mb_substr((string) config('app.name'), 0, 1)).' '.config('app.name'), $xpath->query('//a[@data-flux-sidebar-brand]')->item(0)?->getAttribute('aria-label'));
    }

    public function test_contadores_de_aguardando_e_sla_estourado(): void
    {
        $channel = Channel::factory()->connected()->create();
        Ticket::factory()->count(2)->for($channel)->create(['status' => TicketStatus::AGUARDANDO]);
        Ticket::factory()->for($channel)->create([
            'status' => TicketStatus::AGUARDANDO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);

        $xpath = $this->queue();

        $this->assertSame('3', trim($xpath->query('//*[@data-test="queue-badge"]')->item(0)?->textContent ?? ''));
        // O `aria-label` do link substitui o conteúdo dele: começa pelo texto visível (WCAG 2.5.3) e leva as contagens.
        $this->assertSame('Fila 1 3: 3 aguardando, 1 com SLA estourado', $xpath->query('//a[@data-flux-sidebar-item][1]')->item(0)?->getAttribute('aria-label'));
        $this->assertSame('1 com SLA estourado', $xpath->query('//*[@data-test="sla-badge"]')->item(0)?->getAttribute('aria-label'));
    }

    public function test_sla_estourado_sem_ninguem_aguardando_ainda_mostra_o_selo_vermelho(): void
    {
        $channel = Channel::factory()->connected()->create();
        Ticket::factory()->for($channel)->create([
            'status' => TicketStatus::EM_ATENDIMENTO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);

        $xpath = $this->queue();

        $this->assertSame(1, $xpath->query('//*[@data-test="sla-badge"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-test="queue-badge"]')->length);
    }

    public function test_sem_pendencia_nao_ha_selo(): void
    {
        $xpath = $this->queue();

        $this->assertSame(0, $xpath->query('//*[@data-test="queue-badge"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-test="sla-badge"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-test="queue-dot"]')->length);
    }
}
