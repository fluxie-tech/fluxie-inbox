<?php

namespace Tests\Feature\Contacts;

use App\Enums\GoogleConnectionStatus;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contacts\ContactCardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function range;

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
            'inbox, encerrado que o usuário não lê' => [true, false, true, null, false, false, false],
            'histórico, encerrado que o usuário não lê' => [true, true, true, null, false, false, false],
        ];
    }

    /** @return array{Contact, Channel, Sector, User} contato, canal, setor do atendente e o atendente (só desse setor) */
    private function scene(): array
    {
        $sector = Sector::factory()->create();
        $agent = User::factory()->create();
        $agent->sectors()->attach($sector);

        return [Contact::factory()->create(), Channel::factory()->create(), $sector, $agent];
    }

    #[DataProvider('modos')]
    public function test_link_do_atendimento_anterior_segue_o_modo_da_ficha(bool $compact, bool $readonly, bool $closed, ?string $route, bool $select, bool $preview, bool $readable = true): void
    {
        [$contact, $channel, $sector, $agent] = $this->scene();
        // Fora do setor do atendente o encerrado não entra no `readableBy` dele.
        $pastSector = $readable ? $sector : Sector::factory()->create();
        $ticket = fn (array $attributes, ?Sector $in = null): Ticket => Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => ($in ?? $sector)->id, ...$attributes]);
        // AGUARDANDO só é lido no setor do atendente (`scopeVisibleTo`); ENCERRADO do setor dele entra pelo `inHistoryOf`.
        $past = $ticket($closed ? ['status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay()] : ['status' => TicketStatus::AGUARDANDO], $pastSector);
        // Encerrado: o índice `tickets_one_open_per_contact_channel` barra dois abertos do mesmo contato no mesmo canal.
        $current = $ticket(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $link = app(ContactCardData::class)->for($contact, $current->id, $agent, $compact, $readonly)['links'][$past->id];

        $expected = match ($route) {
            'historico' => route('historico', ['ticketId' => $past->id]),
            'inbox' => route('inbox', ['ticket' => $past->id]),
            null => null,
        };
        $this->assertSame(['mine' => $readable, 'href' => $expected, 'select' => $select, 'preview' => $preview], $link);
    }

    public function test_total_e_historico_contam_os_atendimentos_anteriores_alem_do_limite_com_setor_carregado(): void
    {
        [$contact, $channel, $sector, $agent] = $this->scene();
        foreach (range(1, 7) as $n) {
            Ticket::factory()->create([
                'channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => $sector->id,
                'status' => TicketStatus::ENCERRADO, 'closed_at' => now()->subDay(), 'opened_at' => now()->subDays(20 - $n),
            ]);
        }
        $current = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => $sector->id, 'status' => TicketStatus::AGUARDANDO]);

        $data = app(ContactCardData::class)->for($contact, $current->id, $agent, true, false);

        $this->assertCount(5, $data['history']);
        $this->assertSame(7, $data['historyTotal']);
        $this->assertTrue($data['hasMore']);
        $this->assertTrue($data['history']->every(fn (Ticket $past): bool => $past->relationLoaded('sector') && $past->relationLoaded('channel') && $past->relationLoaded('closeReason') && $past->relationLoaded('assignee')));
        $this->assertFalse($data['canChat'], 'em ticket ativo a conversa já está aberta');
        $this->assertSame($channel->id, $data['currentChannelId']);

        $closed = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'sector_id' => $sector->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
        $this->assertTrue(app(ContactCardData::class)->for($contact, $closed->id, $agent, true, false)['canChat'], 'em ticket encerrado dá para conversar');
    }

    /** @return array<string, array{bool, bool, bool}> ligado ao Google, conta conectada, esperado */
    public static function botaoDoGoogle(): array
    {
        return [
            'ligado e conectado' => [true, true, true],
            'ligado, sem conta conectada' => [true, false, false],
            'conta conectada, contato sem ligação' => [false, true, false],
            'nenhum dos dois' => [false, false, false],
        ];
    }

    #[DataProvider('botaoDoGoogle')]
    public function test_atualizar_do_google_exige_ligacao_do_contato_e_conta_conectada(bool $linked, bool $connected, bool $expected): void
    {
        [$contact, , , $agent] = $this->scene();
        $contact->forceFill(['google_resource_name' => $linked ? 'people/c1' : null])->save();
        if ($connected) {
            GoogleConnection::query()->create([
                'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
                'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
            ]);
        }

        $this->assertSame($expected, app(ContactCardData::class)->for($contact, null, $agent, true, false)['canPullGoogle']);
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
