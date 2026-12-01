<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Settings\Company;
use App\Models\AuditLog;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportComputed\CannotCallComputedDirectlyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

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

    public function test_a_lista_de_admins_nao_e_uma_acao_chamavel_pelo_cliente(): void
    {
        $this->expectException(CannotCallComputedDirectlyException::class);

        $this->page()->call('admins');
    }

    public function test_o_select_do_contato_lista_so_admins_ativos(): void
    {
        User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Admin Ativo Um']);
        User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Admin Inativo', 'active' => false]);
        User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Supervisora Lia']);

        $this->page()->assertSee('Contato para acesso')
            ->assertSee('Automático (o administrador mais antigo)')
            ->assertSee('Admin Ativo Um')
            ->assertDontSee('Admin Inativo')
            ->assertDontSee('Supervisora Lia');
    }

    public function test_salvar_o_contato_grava_o_admin_e_o_login_mostra_o_primeiro_nome(): void
    {
        $escolhido = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Marina Costa']);

        $this->page()->set('accessContactUserId', (string) $escolhido->id)->call('save')->assertHasNoErrors();

        $this->assertSame($escolhido->id, CompanySettings::accessContactUserId());
        auth()->logout();
        $this->get('/login')->assertSee('Fale com Marina.');
    }

    public function test_contato_vazio_volta_ao_automatico(): void
    {
        $escolhido = User::factory()->create(['role' => UserRole::ADMIN]);
        CompanySettings::save(['accessContactUserId' => $escolhido->id]);

        $this->page()->assertSet('accessContactUserId', (string) $escolhido->id)
            ->set('accessContactUserId', '')->call('save')->assertHasNoErrors();

        $this->assertNull(CompanySettings::accessContactUserId());
    }

    public function test_contato_de_supervisor_ou_inativo_e_recusado(): void
    {
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $inativo = User::factory()->create(['role' => UserRole::ADMIN, 'active' => false]);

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
        $escolhido = User::factory()->create(['role' => UserRole::ADMIN]);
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

    public function test_a_previa_mostra_a_assinatura_formatada_com_o_nome_de_quem_edita(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Jessé']);

        Livewire::actingAs($admin)->test(Company::class)
            ->set('name', 'Fluxie Distribuidora')
            ->assertSeeHtml('<strong>Jessé @ Fluxie Distribuidora:</strong>')
            ->set('signaturePosition', 'fim')
            ->assertSeeHtml('Bom dia! Tudo bem?');
    }

    public function test_a_previa_acompanha_a_posicao_da_assinatura(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Jessé']);
        $signature = '<strong>Jessé @ Fluxie Distribuidora:</strong>';

        Livewire::actingAs($admin)->test(Company::class)
            ->set('name', 'Fluxie Distribuidora')
            ->set('signaturePosition', 'fim')
            ->assertSeeHtmlInOrder(['Bom dia! Tudo bem?', $signature])
            ->set('signaturePosition', 'inicio')
            ->assertSeeHtmlInOrder([$signature, 'Bom dia! Tudo bem?']);
    }

    public function test_a_previa_nao_mostra_a_assinatura_com_ela_desligada(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Jessé']);

        Livewire::actingAs($admin)->test(Company::class)
            ->assertSeeHtml('<strong>Jessé @ ')
            ->set('signatureEnabled', false)
            ->assertDontSeeHtml('<strong>Jessé @ ')
            ->assertSeeHtml('Bom dia! Tudo bem?');
    }

    public function test_os_campos_que_mudam_a_previa_atualizam_ao_vivo(): void
    {
        $this->page()
            ->assertSeeHtml('wire:model.live="signaturePosition"')
            ->assertSeeHtml('wire:model.live="signatureEnabled"')
            ->assertSeeHtml('wire:model.live.debounce.300ms="name"')
            ->assertSeeHtml('wire:model.live.debounce.300ms="signatureTemplate"');
    }

    public function test_so_admin_entra(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->get('/configuracoes/empresa')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->get('/configuracoes/empresa')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->get('/configuracoes/empresa')->assertOk();
    }

    /** @return array<string, array{string, mixed}> */
    public static function entradasInvalidas(): array
    {
        return [
            'nome vazio' => ['name', ''],
            'nome longo' => ['name', str_repeat('a', 121)],
            'modelo longo' => ['signatureTemplate', str_repeat('a', 301)],
            'posicao invalida' => ['signaturePosition', 'meio'],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function test_validacao(string $field, mixed $value): void
    {
        $this->page()->set($field, $value)->call('save')->assertHasErrors([$field]);
    }

    public function test_o_menu_do_atendente_lista_a_fila(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->get('/inbox')
            ->assertSee('Fila')
            ->assertDontSee('Fila do setor');
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_empresa_no_painel_do_desenho(): void
    {
        $xpath = $this->xpath($this->page()->html());
        $panel = '//*[@data-panel][./*[@data-panel-header]//h2[normalize-space()="%s"]]';

        $this->assertSame(1, $xpath->query(sprintf($panel, 'Logotipo').'//*[@data-panel-subtitle]')->length);
        $form = sprintf($panel, 'Nome e assinatura').'//form[@*[name()="wire:submit"]="save"]';
        $this->assertSame(1, $xpath->query($form.'//*[@x-data="signatureToolbar"]')->length);
        $this->assertSame(1, $xpath->query($form.'//*[@data-switch-row][.//*[normalize-space()="Assinatura das mensagens"]]//*[@*[name()="wire:model.live"]="signatureEnabled"]')->length);
        $this->assertSame(1, $xpath->query($form.'//*[@data-preview]')->length);
        $this->assertSame(1, $xpath->query($form.'//*[@data-panel-footer]//button[@type="submit"]')->length);
    }
}
