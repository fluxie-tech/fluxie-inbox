<?php

namespace Tests\Feature\Inbox;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Settings\AutoCloseSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TicketPolicyTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private function ticket(TicketStatus $status, ?User $owner = null): Ticket
    {
        return Ticket::factory()->create(['channel_id' => ($this->channel ??= Channel::factory()->create())->id, 'status' => $status, 'assigned_user_id' => $owner?->id]);
    }

    public function test_atendente_ve_aguardando_e_os_proprios_mas_nao_os_de_outro(): void
    {
        $a = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $b = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $fila = $this->ticket(TicketStatus::AGUARDANDO);
        $meu = $this->ticket(TicketStatus::EM_ATENDIMENTO, $a);
        $dele = $this->ticket(TicketStatus::EM_ATENDIMENTO, $b);

        $this->assertTrue($a->can('view', $fila));
        $this->assertTrue($a->can('view', $meu));
        $this->assertFalse($a->can('view', $dele));
        $this->assertEqualsCanonicalizing([$fila->id, $meu->id], Ticket::visibleTo($a)->pluck('id')->all());
    }

    public function test_supervisor_ve_tudo_e_inativo_nada(): void
    {
        $sup = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $inativo = User::factory()->create(['role' => UserRole::ADMIN, 'active' => false]);
        $t = $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create());

        $this->assertTrue($sup->can('view', $t));
        $this->assertFalse($inativo->can('view', $t));
        $this->assertSame(0, Ticket::visibleTo($inativo)->count());
    }

    /** @return array<string, array{UserRole, bool, bool, TicketStatus, bool, bool}> papel, é o dono, ativo, status, canal ligado, esperado */
    public static function replyScenarios(): array
    {
        $em = TicketStatus::EM_ATENDIMENTO;

        return [
            'dono atendente' => [UserRole::ATENDENTE, true, true, $em, true, true],
            'dono supervisor' => [UserRole::SUPERVISOR, true, true, $em, true, true],
            'dono admin' => [UserRole::ADMIN, true, true, $em, true, true],
            'outro atendente' => [UserRole::ATENDENTE, false, true, $em, true, false],
            'supervisor em ticket de outro' => [UserRole::SUPERVISOR, false, true, $em, true, false],
            'admin em ticket de outro' => [UserRole::ADMIN, false, true, $em, true, false],
            'dono inativo' => [UserRole::ATENDENTE, true, false, $em, true, false],
            'canal desligado' => [UserRole::ATENDENTE, true, true, $em, false, false],
            'ticket pendente' => [UserRole::ATENDENTE, true, true, TicketStatus::PENDENTE, true, false],
            'ticket encerrado' => [UserRole::ATENDENTE, true, true, TicketStatus::ENCERRADO, true, false],
        ];
    }

    #[DataProvider('replyScenarios')]
    public function test_reply_so_para_o_dono_do_ticket(UserRole $role, bool $isOwner, bool $active, TicketStatus $status, bool $channelOn, bool $expected): void
    {
        $user = User::factory()->create(['role' => $role, 'active' => $active]);
        $this->channel = Channel::factory()->create(['active' => $channelOn]);
        $ticket = $this->ticket($status, $isOwner ? $user : User::factory()->create());

        $this->assertSame($expected, $user->can('reply', $ticket));
    }

    public function test_reply_nao_vale_para_ticket_sem_dono(): void
    {
        $this->assertFalse(User::factory()->create(['role' => UserRole::ATENDENTE])->can('reply', $this->ticket(TicketStatus::AGUARDANDO)));
    }

    public function test_claim_so_sem_responsavel_e_nao_encerrado(): void
    {
        $u = User::factory()->create(['role' => UserRole::ATENDENTE]);

        $this->assertTrue($u->can('claim', $this->ticket(TicketStatus::AGUARDANDO)));
        $this->assertFalse($u->can('claim', $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create())));
        $this->assertFalse($u->can('claim', $this->ticket(TicketStatus::ENCERRADO)));
    }

    /** @return array<string, array{bool, bool, bool}> */
    public static function desfazedores(): array
    {
        return [
            'quem fez, ativo' => [true, true, true],
            'quem fez, inativo' => [true, false, false],
            'outra pessoa' => [false, true, false],
        ];
    }

    #[DataProvider('desfazedores')]
    public function test_undo_so_para_quem_fez_a_acao(bool $isActor, bool $active, bool $expected): void
    {
        $user = User::factory()->create(['role' => UserRole::ATENDENTE, 'active' => $active]);
        $actor = $isActor ? $user : User::factory()->create();
        $event = TicketEvent::create(['ticket_id' => $this->ticket(TicketStatus::AGUARDANDO)->id, 'type' => 'closed', 'actor_user_id' => $actor->id]);

        $this->assertSame($expected, $user->can('undo', $event));
    }

    public function test_undo_nao_vale_para_evento_sem_ator(): void
    {
        $event = TicketEvent::create(['ticket_id' => $this->ticket(TicketStatus::AGUARDANDO)->id, 'type' => 'closed']);

        $this->assertFalse(User::factory()->create(['role' => UserRole::ADMIN])->can('undo', $event));
    }

    /** @return array<string, array{string, bool}> */
    public static function reabrir(): array
    {
        return [
            'encerrado dentro da janela' => ['ok', true],
            'fora da janela' => ['fora_da_janela', false],
            'ainda aberto' => ['aberto', false],
            'usuario inativo' => ['inativo', false],
            'mesclado' => ['mesclado', false],
            'ticket mais novo do par' => ['mais_novo', false],
            'atendente de outro setor' => ['outro_setor', false],
            'setor desativado' => ['setor_desativado', false],
        ];
    }

    #[DataProvider('reabrir')]
    public function test_reopen_segue_a_regra_da_janela_do_par_e_do_setor(string $cenario, bool $expected): void
    {
        $vendas = $cenario === 'setor_desativado' ? Sector::factory()->desativado()->create() : Sector::factory()->create();
        $user = User::factory()->create(['role' => UserRole::ATENDENTE, 'active' => $cenario !== 'inativo']);

        if ($cenario !== 'outro_setor') {
            $user->sectors()->attach($vendas->id);
        }

        $ticket = $this->ticket($cenario === 'aberto' ? TicketStatus::EM_ATENDIMENTO : TicketStatus::ENCERRADO);
        $ticket->forceFill([
            'sector_id' => $vendas->id,
            'closed_at' => now()->subHours($cenario === 'fora_da_janela' ? 25 : 1),
            'closed_reason' => $cenario === 'mesclado' ? ClosedReason::MESCLADO : ClosedReason::MANUAL,
        ])->save();

        if ($cenario === 'mais_novo') {
            Ticket::factory()->create(['contact_id' => $ticket->contact_id, 'channel_id' => $ticket->channel_id, 'status' => TicketStatus::AGUARDANDO]);
        }

        $this->assertSame($expected, $user->can('reopen', $ticket));
    }

    public function test_reopen_com_janela_zero_fica_desligado_mesmo_para_encerrado_agora(): void
    {
        $this->freezeSecond(); // sem isto o instante do encerramento já ficou para trás e a janela 0 negaria por outro motivo
        AutoCloseSettings::save(['reopen_hours' => 0]);
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['closed_at' => now(), 'closed_reason' => ClosedReason::MANUAL])->save();

        $this->assertFalse($user->can('reopen', $ticket));
    }

    public function test_close_pelo_responsavel_ou_supervisor(): void
    {
        $dono = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $sup = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $t = $this->ticket(TicketStatus::EM_ATENDIMENTO, $dono);

        $this->assertTrue($dono->can('close', $t));
        $this->assertTrue($sup->can('close', $t));
        $this->assertFalse(User::factory()->create(['role' => UserRole::ATENDENTE])->can('close', $t));
    }

    /** Inativo não assume conversa da fila, mesmo podendo atender o setor. */
    public function test_claim_nega_usuario_inativo(): void
    {
        $inativo = User::factory()->create(['role' => UserRole::ATENDENTE, 'active' => false]);

        $this->assertFalse($inativo->can('claim', $this->ticket(TicketStatus::AGUARDANDO)));
    }

    /** Canal apagado com a conversa aberta: o ticket em memória fica sem canal e a resposta é negada, sem erro. */
    public function test_reply_nega_quando_o_canal_foi_apagado(): void
    {
        $dono = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, $dono);
        Channel::query()->whereKey($ticket->channel_id)->delete();

        $this->assertFalse($dono->can('reply', $ticket));
    }

    /** Supervisor inativo não toma conversa de ninguém. */
    public function test_takeover_nega_supervisor_inativo(): void
    {
        $inativo = User::factory()->create(['role' => UserRole::SUPERVISOR, 'active' => false]);

        $this->assertFalse($inativo->can('takeover', $this->ticket(TicketStatus::EM_ATENDIMENTO, User::factory()->create())));
    }

    /** Só se toma conversa em atendimento: encerrada continua com o responsável, e nem supervisor a toma. */
    public function test_takeover_nega_conversa_encerrada_mesmo_com_responsavel(): void
    {
        $sup = User::factory()->create(['role' => UserRole::SUPERVISOR]);

        $this->assertFalse($sup->can('takeover', $this->ticket(TicketStatus::ENCERRADO, User::factory()->create())));
    }
}
