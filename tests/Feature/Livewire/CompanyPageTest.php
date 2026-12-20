<?php

namespace Tests\Feature\Livewire;

use App\Enums\AccentPalette;
use App\Enums\UserRole;
use App\Livewire\Settings\Company;
use App\Models\AuditLog;
use App\Models\User;
use App\Settings\CompanySettings;
use App\Settings\SettingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_combine;
use function array_map;
use function str_repeat;
use function strpos;

class CompanyPageTest extends TestCase
{
    use RefreshDatabase;

    private function page(UserRole $role = UserRole::ADMIN): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => $role]))->test(Company::class);
    }

    public function test_padroes_quando_nada_foi_salvo(): void
    {
        config(['app.name' => 'Fluxie']);

        $this->assertSame('Fluxie', CompanySettings::name());
        $this->assertTrue(CompanySettings::signatureEnabled());
        $this->assertSame('*{{atendente}} @ {{empresa}}:*', CompanySettings::signatureTemplate());
        $this->assertSame('inicio', CompanySettings::signaturePosition());
        $this->assertSame(10, CompanySettings::slaMinutes());
    }

    public function test_admin_salva_e_a_configuracao_e_relida(): void
    {
        $this->page()
            ->set('name', 'Fluxie Distribuidora')
            ->set('signatureEnabled', false)
            ->set('signatureTemplate', '_{{atendente}}_ ({{setor}})')
            ->set('signaturePosition', 'fim')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Fluxie Distribuidora', CompanySettings::name());
        $this->assertFalse(CompanySettings::signatureEnabled());
        $this->assertSame('_{{atendente}}_ ({{setor}})', CompanySettings::signatureTemplate());
        $this->assertSame('fim', CompanySettings::signaturePosition());
    }

    public function test_salvar_empresa_nao_mexe_no_sla(): void
    {
        CompanySettings::save(['slaMinutes' => 25]);

        $this->page()->set('name', 'Outra Empresa')->call('save')->assertHasNoErrors();

        $this->assertSame(25, CompanySettings::slaMinutes());
        $this->assertSame('Outra Empresa', CompanySettings::name());
    }

    public function test_o_select_do_contato_lista_so_admins_ativos(): void
    {
        User::factory()->admin()->create(['name' => 'Admin Ativo Um']);
        User::factory()->admin()->create(['name' => 'Admin Inativo', 'active' => false]);
        User::factory()->supervisor()->create(['name' => 'Supervisora Lia']);

        $this->page()->assertSee('Contato para acesso')
            ->assertSee('Automático (o administrador mais antigo)')
            ->assertSee('Admin Ativo Um')
            ->assertDontSee('Admin Inativo')
            ->assertDontSee('Supervisora Lia');
    }

    public function test_salvar_o_contato_grava_o_admin_e_o_login_mostra_o_primeiro_nome(): void
    {
        $escolhido = User::factory()->admin()->create(['name' => 'Marina Costa']);

        $this->page()->set('accessContactUserId', (string) $escolhido->id)->call('save')->assertHasNoErrors();

        $this->assertSame($escolhido->id, CompanySettings::accessContactUserId());
        auth()->logout();
        $this->get('/login')->assertSee('Fale com Marina.');
    }

    public function test_contato_vazio_volta_ao_automatico(): void
    {
        $escolhido = User::factory()->admin()->create();
        CompanySettings::save(['accessContactUserId' => $escolhido->id]);

        $this->page()->assertSet('accessContactUserId', (string) $escolhido->id)
            ->set('accessContactUserId', '')->call('save')->assertHasNoErrors();

        $this->assertNull(CompanySettings::accessContactUserId());
    }

    public function test_contato_de_supervisor_ou_inativo_e_recusado(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $inativo = User::factory()->admin()->create(['active' => false]);

        foreach ([(string) $supervisor->id, (string) $inativo->id, 'lixo'] as $value) {
            $this->page()->set('accessContactUserId', $value)->call('save')
                ->assertHasErrors(['accessContactUserId'])
                ->assertSee('Escolha um administrador ativo.');
        }

        $this->assertNull(CompanySettings::accessContactUserId());
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_contato_salvo_que_deixou_de_ser_admin_ativo_abre_em_automatico_e_nao_trava_o_salvar(): void
    {
        $escolhido = User::factory()->admin()->create();
        CompanySettings::save(['accessContactUserId' => $escolhido->id]);
        $escolhido->update(['active' => false]);

        $this->page()->assertSet('accessContactUserId', '')
            ->set('name', 'Outra Empresa')->call('save')->assertHasNoErrors();

        $this->assertSame('Outra Empresa', CompanySettings::name());
    }

    public function test_a_tela_abre_com_os_valores_salvos(): void
    {
        CompanySettings::save(['name' => 'Acme', 'signatureEnabled' => true, 'signatureTemplate' => 'x', 'signaturePosition' => 'fim']);

        $this->page()->assertSet('name', 'Acme')->assertSet('signaturePosition', 'fim');
    }

    public function test_a_previa_acompanha_a_posicao_da_assinatura(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Jessé']);
        $signature = 'Jessé @ Fluxie Distribuidora:';

        $screen = Livewire::actingAs($admin)->test(Company::class)->set('name', 'Fluxie Distribuidora');
        $ordem = fn (string $html): bool => strpos($html, 'Bom dia! Tudo bem?') < strpos($html, $signature);

        $this->assertTrue($ordem($screen->set('signaturePosition', 'fim')->html()), 'no fim: a mensagem vem antes da assinatura');
        $this->assertFalse($ordem($screen->set('signaturePosition', 'inicio')->html()), 'no início: a assinatura vem antes da mensagem');
    }

    public function test_a_previa_nao_mostra_a_assinatura_com_ela_desligada(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Jessé']);

        Livewire::actingAs($admin)->test(Company::class)
            ->assertSee('Jessé @ ')
            ->set('signatureEnabled', false)
            ->assertDontSee('Jessé @ ')
            ->assertSee('Bom dia! Tudo bem?');
    }

    /** @return array<string, array{AccentPalette}> */
    public static function paletas(): array
    {
        return array_combine(array_column(AccentPalette::cases(), 'value'), array_map(fn (AccentPalette $p) => [$p], AccentPalette::cases()));
    }

    #[DataProvider('paletas')]
    public function test_escolher_a_cor_grava_avisa_a_pagina_e_a_tela_reabre_com_ela(AccentPalette $palette): void
    {
        $this->page()->set('accentPalette', $palette->value)
            ->assertHasNoErrors()
            ->assertDispatched('accent-changed', palette: $palette->value, themeColor: $palette->themeColor());

        $this->assertSame($palette, CompanySettings::accentPalette());
        $this->page()->assertSet('accentPalette', $palette->value);
    }

    /** @return array<string, array{UserRole}> */
    public static function papeisSemAcesso(): array
    {
        return ['supervisor' => [UserRole::SUPERVISOR], 'atendente' => [UserRole::ATENDENTE]];
    }

    /** O admin rebaixado com a tela aberta não troca a cor de todos. */
    #[DataProvider('papeisSemAcesso')]
    public function test_quem_deixou_de_ser_admin_com_a_tela_aberta_nao_troca_a_cor(UserRole $role): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test(Company::class);

        $user->update(['role' => $role]);
        $page->set('accentPalette', 'roxo')->assertForbidden();

        $this->assertSame(AccentPalette::OCEANO, CompanySettings::accentPalette());
    }

    public function test_trocar_a_cor_audita_so_quando_muda(): void
    {
        $page = $this->page();

        $page->set('accentPalette', 'roxo')->set('accentPalette', 'roxo')->set('accentPalette', 'fucsia');

        $this->assertSame(['accent_palette.updated' => 2], AuditLog::query()->pluck('action')->countBy()->all());
        $this->assertSame(['Roxo', 'Fúcsia'], AuditLog::query()->orderBy('id')->pluck('subject')->all());
    }

    /** @return array<string, array{string}> */
    public static function coresRecusadas(): array
    {
        return ['fora da lista' => ['verde'], 'vazia' => [''], 'so espaco' => [' ']];
    }

    #[DataProvider('coresRecusadas')]
    public function test_cor_fora_da_lista_ou_vazia_e_recusada_e_nada_e_gravado(string $sent): void
    {
        CompanySettings::setAccentPalette(AccentPalette::ROXO);

        $this->page()->set('accentPalette', $sent)->assertHasErrors(['accentPalette'])->assertSee('Escolha uma das cores.');

        $this->assertSame(AccentPalette::ROXO, CompanySettings::accentPalette());
    }

    /** @return array<string, array{mixed}> */
    public static function coresSalvasInvalidas(): array
    {
        return ['nada salvo' => [null], 'texto fora da lista' => ['verde'], 'numero' => [42]];
    }

    #[DataProvider('coresSalvasInvalidas')]
    public function test_sem_cor_valida_salva_o_sistema_fica_no_oceano(mixed $saved): void
    {
        if ($saved !== null) {
            SettingStore::put('company.accent_palette', $saved);
        }

        $this->assertSame(AccentPalette::OCEANO, CompanySettings::accentPalette());
    }

    /** @return array<string, array{string, mixed, ?string}> */
    public static function entradasInvalidas(): array
    {
        return [
            'nome vazio' => ['name', '', 'Informe o nome da empresa.'],
            'nome longo' => ['name', str_repeat('a', 121), 'O nome pode ter até 120 caracteres.'],
            'modelo vazio' => ['signatureTemplate', '', 'Escreva o modelo da assinatura ou desligue a assinatura.'],
            'modelo longo' => ['signatureTemplate', str_repeat('a', 301), 'O modelo pode ter até 300 caracteres.'],
            'posicao invalida' => ['signaturePosition', 'meio', null],
            'posicao vazia' => ['signaturePosition', '', null],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function test_validacao(string $field, mixed $value, ?string $message): void
    {
        $page = $this->page()->set($field, $value)->call('save')->assertHasErrors([$field]);

        if ($message !== null) {
            $this->assertSame($message, $page->errors()->first($field));
        }
    }

    public function test_nome_e_modelo_no_limite_exato_sao_aceitos(): void
    {
        $this->page()->set('name', str_repeat('a', 120))->set('signatureTemplate', str_repeat('b', 300))->call('save')->assertHasNoErrors();

        $this->assertSame(str_repeat('a', 120), CompanySettings::name());
    }
}
