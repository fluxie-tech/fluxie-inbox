<?php

namespace Tests\Feature\Search;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Search\PaletteActions;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_filter;
use function array_is_list;
use function array_map;
use function array_slice;
use function array_values;
use function in_array;
use function trim;

/** As ações da paleta Ctrl+K: o que o usuário pode fazer agora, sempre pela política e pelo papel. */
class PaletteActionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{label: string, url?: string, action?: string, phone?: string}> */
    private function actions(User $user, string $term = '', ?int $ticketId = null): array
    {
        return app(PaletteActions::class)->for($user, $term, $ticketId);
    }

    /** @return list<string> */
    private function labels(User $user, string $term = '', ?int $ticketId = null): array
    {
        return array_column($this->actions($user, $term, $ticketId), 'label');
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(Sector $sector, array $attributes = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'sector_id' => $sector->id,
            'status' => TicketStatus::AGUARDANDO,
            'assigned_user_id' => null,
            'protocol' => '2026-000901',
            ...$attributes,
        ]);
    }

    private function user(UserRole $role, ?Sector $sector = null): User
    {
        $user = User::factory()->create(['role' => $role]);
        $sector === null || $user->sectors()->attach($sector);

        return $user;
    }

    /** @return array<string, array{UserRole}> */
    public static function papeis(): array
    {
        return [
            'atendente' => [UserRole::ATENDENTE],
            'supervisor' => [UserRole::SUPERVISOR],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('papeis')]
    public function test_ir_para_lista_so_os_destinos_que_o_papel_abre(UserRole $role): void
    {
        $user = $this->user($role);

        $expected = array_map(
            fn ($item): string => 'Ir para '.($item->section === Navigation::SECTION_CONFIGURACAO ? 'Configuração › ' : '').$item->label,
            app(Navigation::class)->visible($user),
        );

        $goTo = array_values(array_filter($this->actions($user), fn (array $a): bool => isset($a['url'])));

        $this->assertSame($expected, array_column($goTo, 'label'));
        $this->assertSame(route('inbox'), $goTo[0]['url']);
    }

    public function test_usuario_inativo_nao_ve_nova_conversa(): void
    {
        $active = $this->user(UserRole::ATENDENTE);
        $inactive = User::factory()->create(['active' => false]);

        $this->assertContains('Nova conversa', $this->labels($active));
        $this->assertNotContains('Nova conversa', $this->labels($inactive));
    }

    /** @return array<string, array{string}> */
    public static function telefones(): array
    {
        return [
            'com hífen' => ['16 99999-9999'],
            'com parênteses' => ['(16) 99999-9999'],
            'internacional' => ['+55 16 99999 9999'],
        ];
    }

    #[DataProvider('telefones')]
    public function test_termo_de_telefone_vira_nova_conversa_com_o_numero(string $term): void
    {
        $new = array_values(array_filter($this->actions($this->user(UserRole::ATENDENTE), $term), fn (array $a): bool => ($a['action'] ?? '') === 'new'));

        $this->assertCount(1, $new);
        $this->assertSame('Nova conversa com (16) 99999-9999', $new[0]['label']);
        $this->assertSame($term, $new[0]['phone'] ?? null);
    }

    /** @return array<string, array{string}> */
    public static function naoTelefones(): array
    {
        return [
            'poucos dígitos' => ['123'],
            'protocolo completo' => ['2026-000901'],
            'protocolo parcial' => ['2026-0009'],
            'menos de 10 dígitos' => ['16 9999'],
            'com letras' => ['16 99999-999a'],
            'letras antes' => ['ab 16 99999-9999'],
            'nove dígitos' => ['16 3333-444'],
        ];
    }

    #[DataProvider('naoTelefones')]
    public function test_termo_que_nao_e_telefone_nao_leva_numero(string $term): void
    {
        $actions = $this->actions($this->user(UserRole::ATENDENTE), $term);

        $this->assertSame([], array_filter($actions, fn (array $a): bool => isset($a['phone'])));
    }

    /** @return array<string, array{string, string, ?string, bool, bool}> */
    public static function politicas(): array
    {
        // [papel, status, dono ('me', 'other' ou null), assume, encerra]
        return [
            'sem dono' => ['atendente', 'aguardando', null, true, false],
            'da dona' => ['atendente', 'em_atendimento', 'me', false, true],
            'de outro, atendente' => ['atendente', 'em_atendimento', 'other', false, false],
            'de outro, supervisor' => ['supervisor', 'em_atendimento', 'other', false, true],
            'encerrado' => ['atendente', 'encerrado', null, false, false],
        ];
    }

    #[DataProvider('politicas')]
    public function test_assumir_e_encerrar_seguem_a_politica(string $role, string $status, ?string $owner, bool $claims, bool $closes): void
    {
        $sector = Sector::factory()->create();
        $me = $this->user(UserRole::from($role), $sector);
        $other = $this->user(UserRole::ATENDENTE, $sector);
        $ticket = $this->ticket($sector, [
            'status' => TicketStatus::from($status),
            'assigned_user_id' => match ($owner) {
                'me' => $me->id,
                'other' => $other->id,
                default => null,
            },
        ]);

        $labels = $this->labels($me, '', $ticket->id);

        $this->assertSame($claims, in_array('Assumir 2026-000901', $labels, true));
        $this->assertSame($closes, in_array('Encerrar 2026-000901', $labels, true));
    }

    public function test_ticket_que_o_usuario_nao_ve_nao_gera_assumir_nem_encerrar(): void
    {
        $ticket = $this->ticket(Sector::factory()->create());
        $user = $this->user(UserRole::ATENDENTE, Sector::factory()->create());

        $labels = $this->labels($user, '', $ticket->id);

        $this->assertNotContains('Assumir 2026-000901', $labels);
        $this->assertNotContains('Encerrar 2026-000901', $labels);
    }

    public function test_o_filtro_ignora_acento_e_caixa(): void
    {
        $this->assertContains('Ir para Configuração › Setores', $this->labels($this->user(UserRole::ADMIN), 'CONFIGURACAO'));
    }

    public function test_a_ordem_e_ticket_nova_conversa_tema_e_ir_para(): void
    {
        $sector = Sector::factory()->create();
        $me = $this->user(UserRole::ATENDENTE, $sector);
        $ticket = $this->ticket($sector);

        $labels = $this->labels($me, '', $ticket->id);

        $this->assertSame(['Assumir 2026-000901', 'Nova conversa', 'Trocar tema (claro/escuro)', 'Ir para Fila'], array_slice($labels, 0, 4));
        $this->assertSame($ticket->id, $this->actions($me, '', $ticket->id)[0]['ticket'] ?? null);
    }

    /** @return array<string, array{string}> */
    public static function telefonesLimite(): array
    {
        return [
            'dez dígitos' => ['16 3333-4444'],
            'protocolo seguido de outro número' => ['2026-0009 0111'],
            'com espaços em volta' => ['  16 99999-9999 '],
        ];
    }

    #[DataProvider('telefonesLimite')]
    public function test_telefone_no_limite_vira_nova_conversa_com_o_termo_sem_espacos_em_volta(string $term): void
    {
        $new = array_values(array_filter($this->actions($this->user(UserRole::ATENDENTE), $term), fn (array $a): bool => ($a['action'] ?? '') === 'new'));

        $this->assertCount(1, $new);
        $this->assertStringStartsWith('Nova conversa com ', $new[0]['label']);
        $this->assertSame(trim($term), $new[0]['phone'] ?? null);
    }

    public function test_termo_so_de_espacos_lista_tudo_e_o_filtro_devolve_lista(): void
    {
        $user = $this->user(UserRole::ADMIN);

        $this->assertSame($this->labels($user), $this->labels($user, '   '));
        $this->assertSame($this->labels($user, 'tema'), $this->labels($user, 'tema '));
        $this->assertContains('Trocar tema (claro/escuro)', $this->labels($user, 'tema '));
        $this->assertTrue(array_is_list($this->actions($user, 'configuracao')));
        $this->assertTrue(array_is_list($this->actions($user, 'tema')));
    }

    public function test_assumir_e_encerrar_trazem_o_ticket_na_acao(): void
    {
        $sector = Sector::factory()->create();
        $me = $this->user(UserRole::SUPERVISOR, $sector);
        $ticket = $this->ticket($sector, ['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        $porAcao = array_column($this->actions($me, '', $ticket->id), null, 'action');

        $this->assertSame(['label' => 'Encerrar 2026-000901', 'action' => 'close', 'ticket' => $ticket->id], $porAcao['close']);
        $this->assertArrayNotHasKey('claim', $porAcao);
    }
}
