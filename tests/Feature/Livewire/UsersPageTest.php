<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\QuickRepliesChanged;
use App\Livewire\Settings\Users;
use App\Models\AuditLog;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function time;

class UsersPageTest extends TestCase
{
    use RefreshDatabase;

    private function as(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_supervisor_cria_atendente_com_setores_e_permissao_de_transferir(): void
    {
        $sector = Sector::factory()->create();

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('newUser')
            ->set('name', 'Ana Atendente')
            ->set('email', 'ana@fluxie.com.br')
            ->set('password', 'senha-boa-123')
            ->set('sectorIds', [$sector->id])
            ->set('canTransfer', true)
            ->call('save')
            ->assertHasNoErrors();

        $user = User::query()->where('email', 'ana@fluxie.com.br')->sole();
        $this->assertSame(UserRole::ATENDENTE, $user->role);
        $this->assertTrue($user->active);
        $this->assertTrue($user->can_transfer);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('senha-boa-123', $user->password));
        $this->assertSame([$sector->id], $user->sectors()->pluck('sectors.id')->all());
    }

    public function test_admin_cria_supervisor(): void
    {
        Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class)
            ->call('newUser')
            ->set('name', 'Sergio Supervisor')
            ->set('email', 'sergio@fluxie.com.br')
            ->set('role', 'supervisor')
            ->set('password', 'senha-boa-123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(UserRole::SUPERVISOR, User::query()->where('email', 'sergio@fluxie.com.br')->sole()->role);
    }

    public function test_usuario_novo_sem_nome_e_mail_ou_senha_mostra_o_que_falta_e_nao_grava(): void
    {
        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('newUser')
            ->call('save')
            ->assertHasErrors(['name' => 'Informe o nome.', 'email' => 'Informe o e-mail.', 'password' => 'Defina uma senha.']);

        $this->assertSame(1, User::query()->count());
    }

    public function test_setor_forjado_da_erro_e_o_nome_sai_sem_espacos_nas_pontas(): void
    {
        $target = $this->as(UserRole::ATENDENTE);
        $page = Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class)->call('edit', $target->id)->set('name', ' Ana Lima ');

        $page->set('sectorIds', ['abc'])->call('save')->assertHasErrors('sectorIds.0');

        // Campo de limite apagado na tela chega como null: vale "sem limite".
        $page->set('sectorIds', [])->set('maxTickets', null)->call('save')->assertHasNoErrors();
        $this->assertSame('Ana Lima', $target->refresh()->name);
    }

    public function test_supervisor_forjando_o_papel_admin_leva_403_e_nada_e_criado(): void
    {
        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('newUser')
            ->set('name', 'Intruso')
            ->set('email', 'intruso@fluxie.com.br')
            ->set('role', 'admin')
            ->set('password', 'senha-boa-123')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, User::query()->where('email', 'intruso@fluxie.com.br')->count());
    }

    public function test_supervisor_nao_abre_para_editar_admin_nem_supervisor(): void
    {
        $actor = $this->as(UserRole::SUPERVISOR);

        Livewire::actingAs($actor)->test(Users::class)->call('edit', $this->as(UserRole::ADMIN)->id)->assertForbidden();
        Livewire::actingAs($actor)->test(Users::class)->call('edit', $this->as(UserRole::SUPERVISOR)->id)->assertForbidden();
    }

    public function test_supervisor_nao_promove_um_atendente_forjando_o_papel(): void
    {
        $actor = $this->as(UserRole::SUPERVISOR);
        $target = $this->as(UserRole::ATENDENTE);

        Livewire::actingAs($actor)->test(Users::class)
            ->call('edit', $target->id)
            ->set('role', 'admin')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(UserRole::ATENDENTE, $target->fresh()?->role);
    }

    public function test_cancelar_fecha_o_formulario_e_limpa_o_que_foi_digitado_e_os_erros(): void
    {
        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('newUser')
            ->set('name', 'Meio digitado')
            ->set('email', 'nao-e-email')
            ->call('save')
            ->assertHasErrors('email')
            ->call('cancel')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('name', '')
            ->assertSet('email', '');
    }

    public function test_papel_inexistente_e_recusado_com_erro_no_campo_e_nada_e_criado(): void
    {
        $page = Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class)
            ->call('newUser')
            ->set('name', 'Fulano')
            ->set('email', 'fulano@exemplo.com')
            ->set('password', 'Nova-senha-123!')
            ->set('role', 'dono')
            ->call('save')
            ->assertHasErrors('role');

        $this->assertSame('Papel inválido.', $page->errors()->first('role'));
        $this->assertNull(User::query()->where('email', 'fulano@exemplo.com')->first());
    }

    public function test_email_duplicado_e_senha_curta_mostram_erro(): void
    {
        $existing = $this->as(UserRole::ATENDENTE);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('newUser')
            ->set('name', 'Dup')
            ->set('email', $existing->email)
            ->set('password', 'curta')
            ->call('save')
            ->assertHasErrors(['email', 'password']);
    }

    public function test_editar_sem_senha_mantem_a_senha_e_troca_setores_e_nome(): void
    {
        $target = User::factory()->create(['password' => 'senha-antiga-1']);
        $old = Sector::factory()->create();
        $new = Sector::factory()->create();
        $target->sectors()->attach($old);
        $hash = $target->password;

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('edit', $target->id)
            ->set('name', 'Novo Nome')
            ->set('sectorIds', [$new->id])
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $target->fresh();
        $this->assertSame('Novo Nome', $fresh?->name);
        $this->assertSame($hash, $fresh?->password);
        $this->assertSame([$new->id], $fresh?->sectors()->pluck('sectors.id')->all());
    }

    public function test_admin_grava_e_limpa_o_limite_de_conversas_da_pessoa(): void
    {
        $target = $this->as(UserRole::ATENDENTE);
        $admin = $this->as(UserRole::ADMIN);

        $page = Livewire::actingAs($admin)->test(Users::class)
            ->call('edit', $target->id)
            ->set('maxTickets', '5')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(5, $target->fresh()?->max_tickets);
        $this->assertSame(['fields' => ['max_tickets']], AuditLog::query()->sole()->detail);

        $page->call('edit', $target->id)->assertSet('maxTickets', '5')->set('maxTickets', '')->call('save')->assertHasNoErrors();
        $this->assertNull($target->fresh()?->max_tickets);
    }

    #[DataProvider('limitesInvalidos')]
    public function test_limite_de_conversas_fora_de_1_a_99_da_erro_e_nao_grava(string $valor): void
    {
        $target = $this->as(UserRole::ATENDENTE);

        Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class)
            ->call('edit', $target->id)->set('maxTickets', $valor)->call('save')
            ->assertHasErrors(['maxTickets']);

        $this->assertNull($target->fresh()?->max_tickets);
    }

    /** @return array<string, array{string}> */
    public static function limitesInvalidos(): array
    {
        return ['zero' => ['0'], 'cem' => ['100'], 'negativo' => ['-1'], 'texto' => ['muitas']];
    }

    public function test_supervisor_nao_altera_o_limite_nem_forjando_o_campo(): void
    {
        $target = User::factory()->create(['max_tickets' => 4]);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('edit', $target->id)
            ->set('name', 'Outro Nome')
            ->set('maxTickets', '9')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(4, $target->fresh()?->max_tickets);
        $this->assertSame('Outro Nome', $target->fresh()?->name);
    }

    public function test_mudar_setores_do_usuario_avisa_as_respostas_rapidas(): void
    {
        $target = User::factory()->create();
        $sector = Sector::factory()->create();
        Event::fake([QuickRepliesChanged::class]);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('edit', $target->id)
            ->set('sectorIds', [$sector->id])
            ->call('save')
            ->assertHasNoErrors();

        Event::assertDispatchedTimes(QuickRepliesChanged::class, 1);
    }

    public function test_mudar_o_papel_do_usuario_avisa_as_respostas_rapidas(): void
    {
        $target = User::factory()->create();
        Event::fake([QuickRepliesChanged::class]);

        Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class)
            ->call('edit', $target->id)
            ->set('role', 'supervisor')
            ->call('save')
            ->assertHasNoErrors();

        Event::assertDispatchedTimes(QuickRepliesChanged::class, 1);
    }

    public function test_salvar_sem_mudar_setores_nem_papel_nao_avisa(): void
    {
        $target = User::factory()->create();
        $sector = Sector::factory()->create();
        $target->sectors()->attach($sector);
        Event::fake([QuickRepliesChanged::class]);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('edit', $target->id)
            ->set('name', 'Outro Nome')
            ->call('save')
            ->assertHasNoErrors();

        Event::assertNotDispatched(QuickRepliesChanged::class);
    }

    public function test_senha_nova_na_edicao_troca_a_senha(): void
    {
        $target = $this->as(UserRole::ATENDENTE);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)
            ->call('edit', $target->id)
            ->set('password', 'outra-senha-456')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('outra-senha-456', (string) $target->fresh()?->password));
    }

    public function test_desativar_apaga_as_sessoes_da_pessoa_e_mantem_os_tickets(): void
    {
        $target = $this->as(UserRole::ATENDENTE);
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $target->id]);
        DB::table('sessions')->insert([
            ['id' => 's1', 'user_id' => $target->id, 'payload' => 'x', 'last_activity' => time()],
            ['id' => 's2', 'user_id' => $this->as(UserRole::ATENDENTE)->id, 'payload' => 'x', 'last_activity' => time()],
        ]);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)->call('toggleActive', $target->id);

        $this->assertFalse((bool) $target->fresh()?->active);
        $this->assertSame(['s2'], DB::table('sessions')->pluck('id')->all());
        $this->assertSame($target->id, $ticket->fresh()?->assigned_user_id);
    }

    public function test_reativar_nao_mexe_em_sessoes(): void
    {
        $target = User::factory()->create(['active' => false]);

        Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)->call('toggleActive', $target->id);

        $this->assertTrue((bool) $target->fresh()?->active);
    }

    public function test_ninguem_desativa_a_si_mesmo(): void
    {
        $admin = $this->as(UserRole::ADMIN);
        $this->as(UserRole::ADMIN);

        Livewire::actingAs($admin)->test(Users::class)->call('toggleActive', $admin->id)->assertForbidden();

        $this->assertTrue((bool) $admin->fresh()?->active);
    }

    public function test_ultimo_admin_nao_se_rebaixa(): void
    {
        $admin = $this->as(UserRole::ADMIN);

        Livewire::actingAs($admin)->test(Users::class)
            ->call('edit', $admin->id)
            ->set('role', 'supervisor')
            ->call('save')
            ->assertHasErrors('role');

        $this->assertSame(UserRole::ADMIN, $admin->fresh()?->role);
    }

    public function test_a_lista_mostra_quantos_tickets_abertos_cada_pessoa_tem(): void
    {
        $target = User::factory()->create(['name' => 'Carlos Ocupado']);
        $channel = Channel::factory()->create();
        Ticket::factory()->count(2)->create(['channel_id' => $channel->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $target->id]);

        $users = Livewire::actingAs($this->as(UserRole::SUPERVISOR))->test(Users::class)->viewData('users');

        $this->assertSame(2, $users->firstWhere('id', $target->id)->open_tickets_count);
    }

    public function test_abrir_o_formulario_abre_limpo_e_salvar_conta_o_envio_fecha_e_limpa(): void
    {
        $target = $this->as(UserRole::ATENDENTE);
        $page = Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class)
            ->assertViewHas('editing', null)
            ->call('edit', $target->id)
            ->assertSet('showForm', true)
            ->assertSet('editingId', $target->id)
            ->assertViewHas('editing', fn (User $editing): bool => $editing->is($target));

        $page->call('newUser')
            ->assertSet('showForm', true)
            ->assertSet('editingId', null)
            ->assertSet('name', '')
            ->assertSet('email', '')
            ->assertViewHas('editing', null);

        // Abrir outra pessoa para editar descarta o erro do formulário anterior.
        $page->call('save')->assertHasErrors()->call('edit', $target->id)->assertHasNoErrors();
        $page->call('newUser')->assertSet('attempt', 1)->call('save')->assertHasErrors()->assertSet('attempt', 2)->call('save')->assertSet('attempt', 3);

        $page->set('name', 'Nova Pessoa')->set('email', 'nova@example.com')->set('password', 'senha-boa-123')->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('name', '')
            ->assertSet('email', '')
            ->assertSet('password', '');
    }

    public function test_o_limite_de_conversas_volta_ao_formulario_como_texto_e_o_vazio_e_sem_limite(): void
    {
        $com = User::factory()->create(['max_tickets' => 7]);
        $sem = User::factory()->create(['max_tickets' => null]);
        $page = Livewire::actingAs($this->as(UserRole::ADMIN))->test(Users::class);

        $this->assertSame('7', $page->call('edit', $com->id)->get('maxTickets'));
        $this->assertSame('', $page->call('edit', $sem->id)->get('maxTickets'));

        $page->set('maxTickets', '12')->call('save')->assertHasNoErrors();
        $this->assertSame(12, $sem->fresh()?->max_tickets);
    }

    public function test_cada_papel_so_oferece_os_papeis_que_pode_criar(): void
    {
        $papeis = fn (UserRole $role): array => Livewire::actingAs($this->as($role))->test(Users::class)->viewData('roles');

        $this->assertSame([UserRole::ATENDENTE], $papeis(UserRole::SUPERVISOR));
        $this->assertSame([UserRole::ADMIN, UserRole::SUPERVISOR, UserRole::ATENDENTE], $papeis(UserRole::ADMIN));
    }
}
