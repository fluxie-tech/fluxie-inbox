<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_interno_mostra_a_marca_e_nao_oferece_cadastro(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Fluxie Inbox')
            ->assertSee('Entrar')
            ->assertDontSee('Criar conta')
            ->assertDontSee('Esqueci minha senha');
    }

    public function test_login_no_desenho(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('data-auth-brand', false)
            ->assertSee(CompanySettings::name())
            ->assertSee('data-auth-card', false)
            ->assertSee('data-flux-input', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('Manter conectado')
            ->assertSee('data-test="login-button"', false)
            ->assertSeeInOrder(['data-auth-help', 'Sem acesso?', 'O acesso é criado pelo administrador. Precisa de um novo? Fale com o administrador do sistema.'], false)
            ->assertSeeInOrder(['data-auth-footer', 'Todo acesso é registrado na auditoria'], false)
            ->assertDontSee('Esqueci');
    }

    public function test_entrar_oferece_a_chave_de_acesso_depois_do_formulario_de_senha(): void
    {
        $this->get('/login')->assertOk()->assertSeeInOrder(['Manter conectado', 'Entrar com chave de acesso', 'Sem acesso?']);
    }

    public function test_manter_conectado_tem_alvo_de_ao_menos_24px(): void
    {
        $this->get('/login')->assertOk()->assertSeeHtml('min-h-6')->assertSeeInOrder(['<ui-label', 'min-h-6', 'Manter conectado'], false);
    }

    public function test_login_cita_o_primeiro_nome_do_administrador(): void
    {
        User::factory()->create(['name' => ' Jessé Pasqualin', 'role' => UserRole::ADMIN, 'active' => true]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Fale com Jessé.')
            ->assertDontSee('Pasqualin')
            ->assertDontSee('Rafael Costa');
    }

    public function test_credencial_errada_avisa_no_topo_sem_marcar_nenhum_campo(): void
    {
        $user = User::factory()->create();

        $html = $this->from('/login')
            ->followingRedirects()
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'senha-errada'])
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $this->assertStringContainsString(__('auth.failed'), $xpath->query('//*[@role="alert"]')->item(0)?->textContent ?? '');
        $this->assertSame(1, substr_count($html, __('auth.failed')), 'a mensagem aparece uma vez só, no topo');
        $this->assertSame(0, $xpath->query('//*[@aria-invalid]')->length);
        $this->assertSame($user->email, $xpath->query('//input[@name="email"]')->item(0)?->getAttribute('value'));
    }

    public function test_cadastro_publico_nao_existe(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
