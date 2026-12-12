<?php

namespace Tests\Feature\Contacts;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contacts\ContactCardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactCardDataTest extends TestCase
{
    use RefreshDatabase;

    public static function modos(): array
    {
        return [
            'inbox, aberto' => [true, false, false, null, true, false],
            'inbox, encerrado' => [true, false, true, null, false, true],
            'histórico, aberto' => [true, true, false, 'inbox', false, false],
            'histórico, encerrado' => [true, true, true, 'historico', false, false],
            'contatos, aberto' => [false, false, false, 'inbox', false, false],
            'contatos, encerrado' => [false, false, true, 'historico', false, false],
        ];
    }

    /** @return array{Contact, Channel, Sector, User} contato, canal, setor do atendente e o atendente (só desse setor) */
    private function scene(): array
    {
        $sector = Sector::factory()->create();
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $agent->sectors()->attach($sector);

        return [Contact::factory()->create(), Channel::factory()->create(), $sector, $agent];
    }

    #[DataProvider('modos')]
    public function test_link_do_atendimento_anterior_segue_o_modo_da_ficha(bool $compact, bool $readonly, bool $closed, ?string $route, bool $select, bool $preview): void
    {
        [$contact, $channel, $sector, $agent] = $this->scene();
        $ticket = fn (array $attributes): Ticket => Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => $sector->id, ...$attributes]);
        // AGUARDANDO só é lido no setor do atendente (`scopeVisibleTo`); ENCERRADO do setor dele entra pelo `inHistoryOf`.
        $past = $ticket($closed ? ['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay()] : ['status' => TicketStatus::AGUARDANDO]);
        // Encerrado: o índice `tickets_one_open_per_contact_channel` barra dois abertos do mesmo contato no mesmo canal.
        $current = $ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $link = app(ContactCardData::class)->for($contact, $current->id, $agent, $compact, $readonly)['links'][$past->id];

        $expected = match ($route) {
            'historico' => route('historico', ['ticketId' => $past->id]),
            'inbox' => route('inbox', ['ticket' => $past->id]),
            null => null,
        };
        $this->assertSame(['mine' => true, 'href' => $expected, 'select' => $select, 'preview' => $preview], $link);
    }

    public function test_ticket_que_o_usuario_nao_le_nao_tem_link(): void
    {
        [$contact, $channel, , $agent] = $this->scene();
        // Encerrado de outro setor, que o atendente não atendeu: fora do `readableBy` dele.
        $hidden = Ticket::factory()->create([
            'channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => Sector::factory()->create()->id,
            'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay(),
        ]);

        $data = app(ContactCardData::class)->for($contact, null, $agent, false, false);

        $this->assertSame(['mine' => false, 'href' => null, 'select' => false, 'preview' => false], $data['links'][$hidden->id]);
    }

    public static function atendentes(): array
    {
        return [
            'atendeu e o usuário lê o ticket' => [true, true, 'Paula Souza Lima'],
            'sem responsável' => [true, false, null],
            'o usuário não lê o ticket' => [false, true, null],
        ];
    }

    #[DataProvider('atendentes')]
    public function test_atendimento_anterior_traz_quem_atendeu_so_para_quem_le_o_ticket(bool $readable, bool $assigned, ?string $expected): void
    {
        [$contact, $channel, $sector, $agent] = $this->scene();
        $past = Ticket::factory()->create([
            'channel_id' => $channel->id, 'contact_id' => $contact->id,
            'sector_id' => $readable ? $sector->id : Sector::factory()->create()->id,
            'assigned_user_id' => $assigned ? User::factory()->create(['name' => 'Paula Souza Lima'])->id : null,
            'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay(),
        ]);

        $data = app(ContactCardData::class)->for($contact, null, $agent, true, false);

        $this->assertSame($expected, $data['attendants'][$past->id]);
    }
}
