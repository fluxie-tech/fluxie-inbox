<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function json_decode;

class PresenceChannelsTest extends TestCase
{
    use RefreshDatabase;

    private function entrar(User $user, string $canal)
    {
        // Só depois de criar os dados: com o driver real, os eventos de modelo tentariam falar com o Reverb.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        Broadcast::purge();
        require base_path('routes/channels.php');

        return $this->actingAs($user)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $canal]);
    }

    private function membro(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'initials' => $user->initials()];
    }

    public function test_quem_ve_o_ticket_entra_no_canal_da_conversa(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);

        $response = $this->entrar($user, 'presence-ticket.'.$ticket->id)->assertOk();

        $this->assertSame($this->membro($user), json_decode($response->json('channel_data'), true)['user_info']);
    }

    public function test_quem_nao_ve_o_ticket_nao_entra(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()]);

        $this->entrar($user, 'presence-ticket.'.$ticket->id)->assertForbidden();
    }

    public function test_usuario_inativo_nao_entra_em_nenhum(): void
    {
        $user = User::factory()->create(['active' => false]);
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);

        $this->entrar($user, 'presence-ticket.'.$ticket->id)->assertForbidden();
        $this->entrar($user, 'presence-team')->assertForbidden();
    }

    public function test_todo_ativo_entra_no_canal_da_equipe(): void
    {
        $user = User::factory()->create();

        $response = $this->entrar($user, 'presence-team')->assertOk();

        $this->assertSame($this->membro($user), json_decode($response->json('channel_data'), true)['user_info']);
    }

    /** @return array<string, array{string}> */
    public static function canaisDeTicketInvalidos(): array
    {
        return ['inexistente' => ['999999'], 'não numérico' => ['abc'], 'grande demais para inteiro' => ['99999999999999999999']];
    }

    #[DataProvider('canaisDeTicketInvalidos')]
    public function test_ticket_inexistente_ou_id_invalido_nega_sem_erro(string $id): void
    {
        $this->entrar(User::factory()->create(), 'presence-ticket.'.$id)->assertForbidden();
    }

    public function test_supervisor_entra_em_ticket_de_outro_atendente(): void
    {
        $sup = User::factory()->supervisor()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()]);

        $this->entrar($sup, 'presence-ticket.'.$ticket->id)->assertOk();
    }

    public function test_supervisor_de_outro_setor_e_admin_entram_em_ticket_de_outro_atendente(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory(), 'sector_id' => Sector::factory()]);
        $sup = User::factory()->supervisor()->create();
        $sup->sectors()->attach(Sector::factory()->create());
        $admin = User::factory()->admin()->create();

        $this->entrar($sup, 'presence-ticket.'.$ticket->id)->assertOk();
        $this->entrar($admin, 'presence-ticket.'.$ticket->id)->assertOk();
    }

    public function test_canal_privado_do_ticket_autoriza_quem_ve_e_nega_quem_nao_ve(): void
    {
        $user = User::factory()->create();
        $livre = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO]);
        $alheio = Ticket::factory()->create(['channel_id' => $livre->channel_id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => User::factory()]);

        $this->entrar($user, 'private-ticket.'.$livre->id)->assertOk()->assertJsonStructure(['auth']);
        $this->entrar($user, 'private-ticket.'.$alheio->id)->assertForbidden();
        $this->entrar($user, 'private-ticket.999999')->assertForbidden();
        $this->entrar($user, 'private-ticket.abc')->assertForbidden();
        $this->entrar(User::factory()->create(['active' => false]), 'private-ticket.'.$livre->id)->assertForbidden();
    }

    public function test_atendente_entra_em_ticket_atribuido_a_ele(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $user->id]);

        $this->entrar($user, 'presence-ticket.'.$ticket->id)->assertOk();
    }
}
