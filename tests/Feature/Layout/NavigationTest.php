<?php

namespace Tests\Feature\Layout;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Navigation;
use App\Support\NavItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function is_string;
use function str_starts_with;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    private function nav(): Navigation
    {
        return app(Navigation::class);
    }

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_toda_rota_da_lista_existe_e_o_portao_confere_com_o_middleware(): void
    {
        foreach (Navigation::items() as $item) {
            $route = Route::getRoutes()->getByName($item->route);
            $this->assertNotNull($route, $item->route);

            $gates = array_filter($route->gatherMiddleware(), fn ($m): bool => is_string($m) && str_starts_with($m, 'can:'));
            $this->assertSame($item->gate === null ? [] : ['can:'.$item->gate], array_values($gates), $item->route);
        }
    }

    public function test_find_devolve_o_item_pela_rota(): void
    {
        $this->assertSame('Horário e SLA', $this->nav()->find('configuracoes.horario')?->label);
        $this->assertNull($this->nav()->find('nao.existe'));
    }

    /** @return list<string> */
    private function primaryLabels(UserRole $role): array
    {
        return array_map(fn (NavItem $item): string => $item->label, $this->nav()->primary($this->user($role)));
    }

    public function test_primary_por_papel(): void
    {
        $this->assertSame(['Fila', 'Contatos', 'Histórico'], $this->primaryLabels(UserRole::ATENDENTE));
        $this->assertSame(['Fila', 'Contatos', 'Histórico', 'Equipe', 'Relatórios', 'Automação', 'Auditoria'], $this->primaryLabels(UserRole::SUPERVISOR));
        $this->assertSame(['Fila', 'Contatos', 'Histórico', 'Equipe', 'Relatórios', 'Automação', 'Auditoria'], $this->primaryLabels(UserRole::ADMIN));
    }

    /** O "Mais" da barra inferior do celular: o que a barra não mostra, só o que o papel pode abrir (Sair é o botão da folha, não um destino). A Automação só abre no computador (decisão 30): não aparece aqui. */
    #[DataProvider('moreByRole')]
    public function test_mais_lista_so_o_que_o_papel_abre(UserRole $role, array $expected): void
    {
        $more = array_map(fn (NavItem $item): array => [$item->label, $item->route], $this->nav()->more($this->user($role)));

        $this->assertSame($expected, $more);
    }

    /** @return array<string, array{UserRole, list<array{string, string}>}> */
    public static function moreByRole(): array
    {
        // A Aparência é o tema dentro da própria folha "Mais"; a página dela fica em Minha conta.
        $account = [['Minha conta', 'profile.edit']];

        return [
            'atendente' => [UserRole::ATENDENTE, $account],
            'supervisor' => [UserRole::SUPERVISOR, [['Equipe', 'team'], ['Relatórios', 'relatorios'], ['Auditoria', 'auditoria'], ['Configuração', 'configuracoes.respostas'], ...$account]],
            'admin' => [UserRole::ADMIN, [['Equipe', 'team'], ['Relatórios', 'relatorios'], ['Auditoria', 'auditoria'], ['Configuração', 'configuracoes.setores'], ...$account]],
        ];
    }

    /** O destino aberto fica marcado no "Mais", inclusive as telas de Configuração sem item próprio e as outras de Minha conta. */
    #[DataProvider('currentInMore')]
    public function test_mais_marca_o_destino_aberto(string $url, array $expected): void
    {
        $request = Request::create($url);
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        app()->instance('request', $request);

        $current = array_values(array_map(
            fn (NavItem $item): string => $item->label,
            array_filter($this->nav()->more($this->user(UserRole::ADMIN)), fn (NavItem $item): bool => $this->nav()->isCurrent($item)),
        ));

        $this->assertSame($expected, $current);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function currentInMore(): array
    {
        return [
            'configuração' => ['/configuracoes/horario', ['Configuração']],
            'retorno do Google' => ['/configuracoes/google/callback', ['Configuração']],
            'segurança' => ['/settings/security', ['Minha conta']],
            'aparência' => ['/settings/appearance', ['Minha conta']],
            'fila' => ['/inbox', []],
        ];
    }

    public function test_settings_groups_por_papel(): void
    {
        $groups = fn (UserRole $role): array => array_map(
            fn (array $items): array => array_map(fn (NavItem $item): string => $item->label, $items),
            $this->nav()->settingsGroups($this->user($role)),
        );

        $this->assertSame([], $groups(UserRole::ATENDENTE));
        $this->assertSame(['Atendimento' => ['Respostas rápidas', 'Etiquetas'], 'Equipe' => ['Usuários']], $groups(UserRole::SUPERVISOR));
        $this->assertSame([
            'Atendimento' => ['Setores', 'Horário e SLA', 'Feriados', 'Encerramento automático', 'Motivos de encerramento', 'Respostas rápidas', 'Etiquetas'],
            'Equipe' => ['Usuários'],
            'Canais e integrações' => ['Canais', 'Google Contatos'],
            'Empresa e sistema' => ['Empresa', 'Anexos e retenção', 'Backup', 'Sistema'],
        ], $groups(UserRole::ADMIN));
    }

    public function test_account_groups(): void
    {
        $groups = array_map(
            fn (array $items): array => array_map(fn (NavItem $item): array => [$item->label, $item->route, $item->icon], $items),
            $this->nav()->accountGroups(),
        );

        $this->assertSame(['Minha conta' => [
            ['Perfil', 'profile.edit', 'user'],
            ['Segurança', 'security.edit', 'shield-check'],
            ['Aparência', 'appearance.edit', 'sun'],
            ['Meus alertas', 'alerts.edit', 'bell'],
        ]], $groups);
    }

    public function test_settings_entry_e_o_primeiro_item_visivel(): void
    {
        $this->assertSame('configuracoes.setores', $this->nav()->settingsEntry($this->user(UserRole::ADMIN))?->route);
        $this->assertSame('configuracoes.respostas', $this->nav()->settingsEntry($this->user(UserRole::SUPERVISOR))?->route);
        $this->assertNull($this->nav()->settingsEntry($this->user(UserRole::ATENDENTE)));
    }

    public function test_configuracao_volta_a_ultima_tela_aberta_se_a_pessoa_ainda_a_ve(): void
    {
        $admin = $this->user(UserRole::ADMIN);
        $this->actingAs($admin)->get(route('configuracoes.etiquetas'))->assertOk();
        $this->assertSame('configuracoes.etiquetas', $this->nav()->settingsEntry($admin)?->route);

        // O supervisor não vê Canais: a lembrança de outra conta na mesma sessão não vale e ele cai na primeira tela dele.
        session([Navigation::SETTINGS_MEMORY_KEY => 'configuracoes.canais']);
        $this->assertSame('configuracoes.respostas', $this->nav()->settingsEntry($this->user(UserRole::SUPERVISOR))?->route);
    }

    public function test_so_tela_de_configuracao_aberta_com_sucesso_fica_lembrada(): void
    {
        $this->actingAs($this->user(UserRole::ADMIN));
        $this->get(route('team'))->assertOk();
        $this->assertNull(session(Navigation::SETTINGS_MEMORY_KEY));

        $this->get(route('configuracoes.backups.baixar', ['name' => 'nao-existe.dump']))->assertNotFound();
        $this->assertNull(session(Navigation::SETTINGS_MEMORY_KEY));
    }

    private function activeOn(string $url, UserRole $role = UserRole::ADMIN): bool
    {
        $request = Request::create($url);
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        app()->instance('request', $request);

        return $this->nav()->settingsActive($this->user($role));
    }

    public function test_settings_active_cobre_as_paginas_de_configuracao_e_o_retorno_do_google_mas_nao_a_automacao(): void
    {
        $this->assertTrue($this->activeOn('/configuracoes/setores'));
        $this->assertFalse($this->activeOn('/automacao'), 'a Automação tem item próprio na barra');
        $this->assertFalse($this->activeOn('/automacao/1'), 'o editor também');
        $this->assertTrue($this->activeOn('/configuracoes/google/callback'));
        $this->assertFalse($this->activeOn('/inbox'));
        $this->assertFalse($this->activeOn('/configuracoes/setores', UserRole::ATENDENTE));
    }
}
