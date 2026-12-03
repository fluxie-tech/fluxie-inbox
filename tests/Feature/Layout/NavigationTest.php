<?php

namespace Tests\Feature\Layout;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Navigation;
use App\Support\NavItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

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

    public function test_settings_groups_por_papel(): void
    {
        $groups = fn (UserRole $role): array => array_map(
            fn (array $items): array => array_map(fn (NavItem $item): string => $item->label, $items),
            $this->nav()->settingsGroups($this->user($role)),
        );

        $this->assertSame([], $groups(UserRole::ATENDENTE));
        $this->assertSame(['Atendimento' => ['Respostas rápidas', 'Etiquetas'], 'Equipe' => ['Usuários']], $groups(UserRole::SUPERVISOR));
        $this->assertSame([
            'Atendimento' => ['Setores', 'Horário e SLA', 'Encerramento', 'Respostas rápidas', 'Etiquetas'],
            'Equipe' => ['Usuários'],
            'Conexões' => ['Canais', 'Google Contatos'],
            'Empresa' => ['Empresa e assinatura', 'Anexos e retenção', 'Backup do banco', 'Sistema'],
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
