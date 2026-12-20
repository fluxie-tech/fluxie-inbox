<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\ResolveTypedContact;
use App\Actions\Inbox\StartConversation;
use App\Livewire\Inbox\NewConversation;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ResolveContact;
use App\Services\Inbox\SendTicketMessage;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

use function str_contains;
use function str_ends_with;

/** Incidente 16/12 (ticket 226): o WhatsApp registra o número sem o 9 e o entrega como LID; a nova conversa grava as duas identidades. */
class NewConversationLidTest extends TestCase
{
    use RefreshDatabase;

    private const PN = '553498688259@c.us';

    private const LID = '20903723315233@lid';

    private Channel $channel;

    private Sector $sector;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        CompanySettings::save(['signatureEnabled' => false]);
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->sector = Sector::factory()->create();
        $this->agent = User::factory()->create();
        $this->agent->sectors()->attach($this->sector);
    }

    /** @param  array<string, mixed>  $body */
    private function fakeLookup(array $body): void
    {
        Http::fake(fn (Request $r) => str_contains($r->url(), 'check-exists') ? Http::response($body) : Http::response(['id' => 'true_x_ABC'], 201));
    }

    private function start(Contact $contact): void
    {
        app(StartConversation::class)($this->agent, $contact, $this->channel, $this->sector, 'Olá');
    }

    private function typed(string $phone = '(34) 9 9868-8259'): Contact
    {
        $result = app(ResolveTypedContact::class)($phone, 'Cliente', $this->channel);
        $this->assertNotNull($result['contact']);

        return $result['contact'];
    }

    public function test_incidente_digitado_com_o_9_grava_o_pn_e_o_lid_e_envia_para_o_pn(): void
    {
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        Livewire::actingAs($this->agent)->test(NewConversation::class)
            ->set('phone', '(34) 9 9868-8259')->set('name', 'Cliente')
            ->set('channelId', $this->channel->id)->set('sectorId', $this->sector->id)->set('text', 'Olá')
            ->call('submit')
            ->assertHasNoErrors();

        $contact = Contact::query()->sole();
        $this->assertSame(self::PN, $contact->wa_id);
        $this->assertSame(self::LID, $contact->lid);

        $message = Message::query()->where('ticket_id', Ticket::query()->sole()->id)->sole();
        app(SendTicketMessage::class)->deliver($message);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/sendText') && $r['chatId'] === self::PN);
    }

    public function test_contato_existente_pela_variante_e_reaproveitado_e_ganha_o_lid(): void
    {
        $existing = Contact::factory()->create(['wa_id' => self::PN, 'lid' => null]);
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        $this->start($this->typed());

        $this->assertSame(1, Contact::query()->count());
        $this->assertSame(self::LID, $existing->fresh()?->lid);
    }

    public function test_registro_so_com_lid_e_fundido_no_contato_do_telefone(): void
    {
        $existing = Contact::factory()->create(['wa_id' => self::PN, 'lid' => null]);
        $lidOnly = Contact::factory()->create(['wa_id' => null, 'lid' => self::LID]);
        $ticket = Ticket::factory()->for($lidOnly)->for($this->channel)->create();
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        $contact = $this->typed();
        $this->start($contact);

        $this->assertSame($existing->id, $contact->id);
        $this->assertNull(Contact::query()->find($lidOnly->id));
        $this->assertSame(self::LID, $existing->fresh()?->lid);
        $this->assertSame($existing->id, $ticket->fresh()?->contact_id);
    }

    public function test_contato_do_telefone_criado_durante_a_consulta_vence_o_registro_so_de_lid(): void
    {
        $lidOnly = Contact::factory()->create(['wa_id' => null, 'lid' => self::LID]);
        $created = null;
        Http::fake(function (Request $r) use (&$created) {
            if (! str_contains($r->url(), 'check-exists')) {
                return Http::response(['id' => 'true_x_ABC'], 201);
            }

            $created ??= Contact::factory()->create(['wa_id' => self::PN, 'lid' => null]);

            return Http::response(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);
        });

        $contact = $this->typed();

        $this->assertSame($created?->id, $contact->id);
        $this->assertNull(Contact::query()->find($lidOnly->id));
        $this->assertSame(self::LID, $contact->fresh()?->lid);
    }

    public function test_trava_o_lid_e_o_telefone_nas_duas_formas_em_ordem_fixa(): void
    {
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);
        $locks = [];
        DB::listen(function ($query) use (&$locks): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $locks[] = $query->bindings[0];
            }
        });

        $this->typed();

        // A ação trava antes de procurar o contato; a adoção do lid trava de novo as mesmas chaves.
        $chaves = ['contact:'.self::LID, 'contact:553498688259@c.us', 'contact:5534998688259@c.us'];
        $this->assertSame([...$chaves, ...$chaves], $locks);
    }

    public function test_registro_so_com_lid_ganha_o_telefone_quando_nao_ha_contato_do_telefone(): void
    {
        $lidOnly = Contact::factory()->create(['wa_id' => null, 'lid' => self::LID]);
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        $contact = $this->typed();

        $this->assertSame($lidOnly->id, $contact->id);
        $this->assertSame(self::PN, $contact->fresh()?->wa_id);
        $this->assertSame(1, Contact::query()->count());
    }

    public function test_lid_de_outro_contato_com_telefone_nao_e_tomado(): void
    {
        $other = Contact::factory()->create(['wa_id' => '5511999990000@c.us', 'lid' => self::LID]);
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        $contact = $this->typed();

        $this->assertNotSame($other->id, $contact->id);
        $this->assertSame(self::PN, $contact->wa_id);
        $this->assertNull($contact->lid);
        $this->assertSame(self::LID, $other->fresh()?->lid);
    }

    public function test_pn_nulo_mantem_o_digitado_e_chat_id_comum_nao_vira_lid(): void
    {
        $this->fakeLookup(['numberExists' => true, 'chatId' => '5534998688259@c.us', 'pn' => null]);

        $contact = $this->typed();

        $this->assertSame('5534998688259@c.us', $contact->wa_id);
        $this->assertNull($contact->lid);
    }

    public function test_pn_nulo_com_chat_id_lid_grava_o_digitado_e_o_lid(): void
    {
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => null]);

        $contact = $this->typed();

        $this->assertSame('5534998688259@c.us', $contact->wa_id);
        $this->assertSame(self::LID, $contact->lid);
    }

    public function test_numero_estrangeiro_nao_ganha_o_55_na_frente(): void
    {
        $this->fakeLookup(['numberExists' => true, 'chatId' => '14155552671@c.us', 'pn' => '14155552671@c.us']);

        $this->assertSame('14155552671@c.us', $this->typed('+1 415 555 2671')->wa_id);
    }

    public function test_numero_estrangeiro_com_pn_nulo_grava_o_digitado(): void
    {
        $this->fakeLookup(['numberExists' => true, 'chatId' => '14155552671@c.us', 'pn' => null]);

        $this->assertSame('14155552671@c.us', $this->typed('+1 415 555 2671')->wa_id);
    }

    public function test_adotar_o_lid_que_o_proprio_contato_ja_tem_nao_registra_dono_diferente(): void
    {
        $contact = Contact::factory()->create(['wa_id' => self::PN, 'lid' => null]);
        Contact::query()->whereKey($contact->id)->update(['lid' => self::LID]);
        Log::spy();

        app(ResolveContact::class)->adoptLid($contact, self::LID);

        Log::shouldNotHaveReceived('info');
    }

    public function test_fusao_com_ticket_aberto_do_registro_so_de_lid_nao_cria_nem_envia(): void
    {
        $existing = Contact::factory()->create(['wa_id' => self::PN, 'lid' => null]);
        $lidOnly = Contact::factory()->create(['wa_id' => null, 'lid' => self::LID]);
        $ticket = Ticket::factory()->for($lidOnly)->for($this->channel)->create();
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        $result = app(StartConversation::class)($this->agent, $existing, $this->channel, $this->sector, 'Olá');

        $this->assertFalse($result['created']);
        $this->assertSame($ticket->id, $result['ticket']->id);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/sendText'));
    }

    public function test_iniciar_com_contato_existente_sem_lid_grava_o_lid_da_consulta(): void
    {
        $existing = Contact::factory()->create(['wa_id' => self::PN, 'lid' => null]);
        $this->fakeLookup(['numberExists' => true, 'chatId' => self::LID, 'pn' => self::PN]);

        $this->start($existing);

        $this->assertSame(self::LID, $existing->fresh()?->lid);
        $this->assertSame(self::PN, $existing->fresh()?->wa_id);
    }
}
