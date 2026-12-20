<?php

namespace Tests\Feature\Setup;

use App\Enums\UserRole;
use App\Livewire\Setup\Install;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Setup\SetupState;
use Illuminate\Cache\RateLimiter as Limiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function html_entity_decode;
use function preg_match;
use function str_contains;
use function str_repeat;
use function substr_count;

class InstallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startFreshInstall();
        config(['setup.code' => 'abc123']);
        RateLimiter::clear('setup-code:127.0.0.1');
    }

    private function preencher(string $code = 'abc123')
    {
        return Livewire::test(Install::class)
            ->set('code', $code)
            ->set('name', 'Maria Admin')
            ->set('email', 'maria@exemplo.com')
            ->set('password', 'Senha-forte-123!')
            ->set('password_confirmation', 'Senha-forte-123!');
    }

    public function test_codigo_certo_cria_admin_loga_e_vai_para_primeiros_passos(): void
    {
        $this->preencher()->call('save')->assertRedirect('/primeiros-passos');

        $user = User::firstOrFail();
        $this->assertSame(UserRole::ADMIN, $user->role);
        $this->assertTrue($user->active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, AuditLog::where('action', 'user.created')->where('actor_label', 'Instalação')->count());
    }

    public function test_em_producao_a_senha_do_primeiro_admin_so_exige_12_caracteres(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Http::fake();

        $this->preencher()->set('password', 'senhasimples')->set('password_confirmation', 'senhasimples')
            ->call('save')->assertHasNoErrors()->assertRedirect('/primeiros-passos');
        Http::assertNothingSent();
    }

    public function test_senha_do_primeiro_admin_com_menos_de_12_caracteres_e_recusada(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->preencher()->set('password', 'senhasimple')->set('password_confirmation', 'senhasimple')
            ->call('save')->assertHasErrors('password')
            ->assertSee('no mínimo 12 caracteres');

        $this->assertSame(0, User::count());
    }

    public function test_codigo_errado_nao_cria_nada(): void
    {
        $component = $this->preencher('errado')->call('save')->assertHasErrors('code');
        $this->assertSame(1, substr_count($component->html(), 'Código não reconhecido. Confira o código de instalação.'));

        $this->assertSame(0, User::count());
    }

    /** O freio conta no relógio simulado e no cache em memória: o Redis do CI não acompanha o tempo. */
    private function freioEmMemoria(): void
    {
        config(['cache.default' => 'array']);
        RateLimiter::swap(new Limiter(Cache::store('array')));
        $this->travelTo('2026-12-11 15:00:00');
    }

    public function test_save_depois_de_concluida_responde_404_e_nao_cria_nada(): void
    {
        $componente = $this->preencher();
        SetupState::markConcluded();

        $componente->call('save')->assertNotFound();

        $this->assertSame(0, User::count());
    }

    public function test_cada_tentativa_errada_conta_na_chave_do_ip(): void
    {
        $this->freioEmMemoria();

        $this->preencher('errado')->call('save');

        $this->assertSame(1, RateLimiter::attempts('setup-code:127.0.0.1'));
    }

    public function test_barrado_diz_em_quantos_segundos_tentar_de_novo_e_libera_depois_de_um_minuto(): void
    {
        $this->freioEmMemoria();
        for ($i = 0; $i < 5; $i++) {
            $this->preencher('errado')->call('save');
        }

        $barrado = $this->preencher()->call('save')->assertHasErrors('code');

        $this->assertSame('Muitas tentativas. Tente de novo em 60 segundos.', $barrado->errors()->first('code'));
        $this->assertSame(0, User::count());

        $this->travelTo(now()->addSeconds(61));
        $this->preencher()->call('save')->assertHasNoErrors()->assertRedirect('/primeiros-passos');
    }

    public function test_quatro_erros_ainda_deixam_a_quinta_tentativa_valer(): void
    {
        $this->freioEmMemoria();
        for ($i = 0; $i < 4; $i++) {
            $this->preencher('errado')->call('save');
        }

        $this->preencher()->call('save')->assertHasNoErrors()->assertRedirect('/primeiros-passos');

        $this->assertSame(1, User::count());
    }

    /** @return array<string, array{string, string}> */
    public static function camposInvalidos(): array
    {
        return [
            'nome vazio' => ['name', ''],
            'nome com 256 caracteres' => ['name', str_repeat('a', 256)],
            'e-mail vazio' => ['email', ''],
            'e-mail sem formato' => ['email', 'maria'],
            'e-mail já usado' => ['email', 'usado@exemplo.com'],
            'senha vazia' => ['password', ''],
            'senha com 11 caracteres' => ['password', 'senhasimple'],
        ];
    }

    #[DataProvider('camposInvalidos')]
    public function test_campo_invalido_nao_cria_o_admin(string $campo, string $valor): void
    {
        User::factory()->create(['email' => 'usado@exemplo.com']);
        $senha = $campo === 'password' ? $valor : 'Senha-forte-123!';

        $this->preencher()->set($campo, $valor)->set('password_confirmation', $senha)->call('save')->assertHasErrors($campo)->assertNoRedirect();

        $this->assertSame(1, User::count());
    }

    public function test_senha_sem_confirmacao_igual_nao_cria_o_admin(): void
    {
        $this->preencher()->set('password_confirmation', 'outra-senha-123!')->call('save')->assertHasErrors('password');

        $this->assertSame(0, User::count());
    }

    public function test_nome_com_255_caracteres_e_senha_com_12_valem(): void
    {
        $this->preencher()->set('name', str_repeat('a', 255))->set('password', 'doze-chars-1')->set('password_confirmation', 'doze-chars-1')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(1, User::count());
    }

    public function test_o_admin_nasce_dentro_da_trava_e_com_o_papel_no_detalhe_da_auditoria(): void
    {
        $consultas = [];
        DB::listen(function ($query) use (&$consultas): void {
            $consultas[] = $query->sql;
        });

        $this->preencher()->call('save');

        $lock = null;
        $insert = null;
        foreach ($consultas as $i => $sql) {
            $lock ??= str_contains($sql, 'pg_advisory_xact_lock(hashtext(\'setup.admin\'))') ? $i : null;
            $insert ??= str_contains($sql, 'insert into "users"') ? $i : null;
        }

        $this->assertNotNull($lock);
        $this->assertNotNull($insert);
        $this->assertLessThan($insert, $lock);
        $this->assertSame(['role' => 'admin'], AuditLog::where('action', 'user.created')->firstOrFail()->detail);
    }

    public function test_o_login_troca_o_id_da_sessao(): void
    {
        $antes = session()->getId();

        $this->preencher()->call('save');

        $this->assertNotSame($antes, session()->getId());
    }

    public function test_sexta_tentativa_no_minuto_e_barrada_mesmo_com_codigo_certo(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->preencher('errado')->call('save');
        }

        $this->preencher()->call('save')->assertHasErrors('code');

        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    public function test_sem_codigo_configurado_mostra_o_comando_e_nao_tem_formulario(): void
    {
        config(['setup.code' => '']);

        Livewire::test(Install::class)
            ->assertSee('app:create-user')
            ->assertDontSee('Criar administrador');
    }

    public function test_salvar_sem_codigo_configurado_nao_cria_nada_nem_com_o_formulario_forjado(): void
    {
        config(['setup.code' => '']);

        Livewire::test(Install::class)
            ->set('name', 'Dona')
            ->set('email', 'dona@exemplo.com')
            ->set('password', 'Nova-senha-123!')
            ->set('password_confirmation', 'Nova-senha-123!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $this->assertSame(0, User::count());
    }

    public function test_com_admin_vai_para_o_login(): void
    {
        User::factory()->admin()->create();

        Livewire::test(Install::class)->assertRedirect('/login');
    }

    public function test_concluida_responde_404(): void
    {
        SetupState::markConcluded();

        Livewire::test(Install::class)->assertNotFound();
    }

    public function test_admin_criado_entre_a_tela_e_o_salvar_e_recusado(): void
    {
        $componente = $this->preencher();
        User::factory()->admin()->create();

        $componente->call('save')->assertHasErrors('code');

        $this->assertSame(1, User::where('role', UserRole::ADMIN)->count());
    }

    public function test_atualizacao_livewire_da_tela_passa_pelo_middleware_sem_redirecionar(): void
    {
        $html = $this->get('/instalar')->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', $html, $m);
        $snapshot = html_entity_decode($m[1]);

        $this->withHeader('X-Livewire', '1')->postJson(route('default-livewire.update'), [
            '_token' => csrf_token(),
            'components' => [['snapshot' => $snapshot, 'updates' => ['name' => 'Maria'], 'calls' => []]],
        ])->assertOk();
    }
}
