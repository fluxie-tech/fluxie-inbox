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
        $a = User::factory()->create();
        $b = User::factory()->create();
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
        $sup = User::factory()->supervisor()->create();
        $inativo = User::factory()->admin()->create(['active' => false]);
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
        $this->assertFalse(User::factory()->create()->can('reply', $this->ticket(TicketStatus::AGUARDANDO)));
    }

    public function test_claim_so_sem_responsavel_e_nao_encerrado(): void
    {
        $u = User::factory()->create();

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
        $user = User::factory()->create(['active' => $active]);
        $actor = $isActor ? $user : User::factory()->create();
        $event = TicketEvent::create(['ticket_id' => $this->ticket(TicketStatus::AGUARDANDO)->id, 'type' => 'closed', 'actor_user_id' => $actor->id]);

        $this->assertSame($expected, $user->can('undo', $event));
    }

    public function test_undo_nao_vale_para_evento_sem_ator(): void
    {
        $event = TicketEvent::create(['ticket_id' => $this->ticket(TicketStatus::AGUARDANDO)->id, 'type' => 'closed']);

        $this->assertFalse(User::factory()->admin()->create()->can('undo', $event));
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
        $user = User::factory()->create(['active' => $cenario !== 'inativo']);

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
        $user = User::factory()->create();
        $ticket = $this->ticket(TicketStatus::ENCERRADO);
        $ticket->forceFill(['closed_at' => now(), 'closed_reason' => ClosedReason::MANUAL])->save();

        $this->assertFalse($user->can('reopen', $ticket));
    }

    public function test_close_pelo_responsavel_ou_supervisor(): void
    {
        $dono = User::factory()->create();
        $sup = User::factory()->supervisor()->create();
        $t = $this->ticket(TicketStatus::EM_ATENDIMENTO, $dono);

        $this->assertTrue($dono->can('close', $t));
        $this->assertTrue($sup->can('close', $t));
        $this->assertFalse(User::factory()->create()->can('close', $t));
    }

    /** @return array<string, array{string, UserRole, bool, TicketStatus, string, bool}> ação, papel, ativo, status, dono ('nenhum', 'o proprio' ou 'outro'), apaga o canal antes */
    public static function acoesNegadas(): array
    {
        return [
            'inativo não assume conversa da fila, mesmo podendo atender o setor' => ['claim', UserRole::ATENDENTE, false, TicketStatus::AGUARDANDO, 'nenhum', false],
            'canal apagado com a conversa aberta nega a resposta, sem erro' => ['reply', UserRole::ATENDENTE, true, TicketStatus::EM_ATENDIMENTO, 'o proprio', true],
            'supervisor inativo não toma conversa de ninguém' => ['takeover', UserRole::SUPERVISOR, false, TicketStatus::EM_ATENDIMENTO, 'outro', false],
            'conversa encerrada continua com o responsável, nem supervisor a toma' => ['takeover', UserRole::SUPERVISOR, true, TicketStatus::ENCERRADO, 'outro', false],
        ];
    }

    #[DataProvider('acoesNegadas')]
    public function test_acao_negada_em_casos_de_borda(string $ability, UserRole $role, bool $active, TicketStatus $status, string $dono, bool $apagaCanal): void
    {
        $user = User::factory()->create(['role' => $role, 'active' => $active]);
        $ticket = $this->ticket($status, match ($dono) {
            'o proprio' => $user,
            'outro' => User::factory()->create(),
            default => null,
        });
        if ($apagaCanal) {
            Channel::query()->whereKey($ticket->channel_id)->delete();
        }

        $this->assertFalse($user->can($ability, $ticket));
    }
}
