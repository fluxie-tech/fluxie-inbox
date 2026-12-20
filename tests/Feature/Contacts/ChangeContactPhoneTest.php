<?php

namespace Tests\Feature\Contacts;

use App\Actions\Contacts\ChangeContactPhone;
use App\Enums\AuditAction;
use App\Enums\GoogleConnectionStatus;
use App\Enums\TicketStatus;
use App\Jobs\SyncContactToGoogleJob;
use App\Models\AuditLog;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\AuditLogText;
use App\Support\TicketTimeline;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

use function explode;
use function str_contains;

class ChangeContactPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Contact $contact;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->contact = Contact::factory()->create(['wa_id' => '5516911111111@c.us', 'name' => 'Cliente']);
        $this->admin = User::factory()->admin()->create();
    }

    /** @param  array<string, mixed>  $body */
    private function fakeCheck(array $body, int $status = 200): void
    {
        Http::swap(new HttpFactory);
        Http::fake(['*/api/contacts/check-exists*' => Http::response($body, $status)]);
    }

    private function change(string $phone, ?User $actor = null): Contact
    {
        return app(ChangeContactPhone::class)($actor ?? $this->admin, $this->contact, $phone);
    }

    private function assertRefused(string $phone, string $message, ?User $actor = null): void
    {
        try {
            $this->change($phone, $actor);
            $this->fail('A correção deveria ter sido recusada.');
        } catch (ValidationException $e) {
            $this->assertSame([$message], $e->errors()['phone']);
        }

        $this->assertSame('5516911111111@c.us', $this->contact->fresh()?->wa_id);
        $this->assertSame(0, AuditLog::query()->count());
        $this->assertSame(0, TicketEvent::query()->count());
    }

    public function test_policy_so_admin_e_supervisor_ativos(): void
    {
        $this->assertTrue($this->admin->can('updatePhone', $this->contact));
        $this->assertTrue(User::factory()->supervisor()->create()->can('updatePhone', $this->contact));
        $this->assertFalse(User::factory()->create()->can('updatePhone', $this->contact));
        $this->assertFalse(User::factory()->admin()->create(['active' => false])->can('updatePhone', $this->contact));
    }

    public function test_atendente_nao_corrige_nem_chamando_a_acao_direto(): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516922222222@c.us']);

        $this->expectException(AuthorizationException::class);

        try {
            $this->change('16 92222-2222', User::factory()->create());
        } finally {
            $this->assertSame('5516911111111@c.us', $this->contact->fresh()?->wa_id);
            Http::assertNothingSent();
        }
    }

    public function test_telefone_invalido(): void
    {
        $this->assertRefused('123', 'Telefone inválido: informe o DDD e o número.');
    }

    public function test_numero_sem_whatsapp(): void
    {
        $this->fakeCheck(['numberExists' => false]);

        $this->assertRefused('16 92222-2222', 'Este número não tem WhatsApp.');
    }

    public function test_consulta_indisponivel(): void
    {
        $this->fakeCheck([], 500);
        $this->assertRefused('16 92222-2222', 'Não foi possível confirmar o número agora. Tente de novo em instantes.');

        Http::swap(new HttpFactory);
        Http::fake(fn () => throw new ConnectionException('fora'));
        $this->assertRefused('16 92222-2222', 'Não foi possível confirmar o número agora. Tente de novo em instantes.');
    }

    public function test_sem_canal_para_consultar(): void
    {
        $this->channel->update(['active' => false]);

        $this->assertRefused('16 92222-2222', 'Não foi possível confirmar o número agora. Tente de novo em instantes.');
    }

    public function test_outro_contato_com_o_numero_inclusive_sem_o_nono_digito(): void
    {
        Contact::factory()->create(['wa_id' => '551696222222@c.us', 'name' => 'Dono do número']);
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516996222222@c.us']);

        $this->assertRefused('16 99622-2222', 'Outro contato já usa este número: Dono do número.');
    }

    public function test_outro_contato_com_o_mesmo_lid(): void
    {
        Contact::factory()->create(['wa_id' => '5511933333333@c.us', 'lid' => '999@lid', 'name' => 'Dono do lid']);
        $this->fakeCheck(['numberExists' => true, 'chatId' => '999@lid', 'pn' => '5516922222222@c.us']);

        $this->assertRefused('16 92222-2222', 'Outro contato já usa este número: Dono do lid.');
    }

    public function test_grava_pn_e_lid_envia_ao_google_audita_e_cria_evento_so_nos_tickets_abertos(): void
    {
        GoogleConnection::query()->create([
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ]);
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $closed = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::ENCERRADO]);
        // Digitado com o 9; o WhatsApp registra sem ele (caso do ticket 226).
        $this->fakeCheck(['numberExists' => true, 'chatId' => '123@lid', 'pn' => '551692222222@c.us']);

        $this->change('(16) 99222-2222');

        $fresh = $this->contact->fresh();
        $this->assertSame('551692222222@c.us', $fresh?->wa_id);
        $this->assertSame('123@lid', $fresh?->lid);
        Queue::assertPushed(SyncContactToGoogleJob::class);

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::ContactPhoneChanged->value, $log->action);
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertSame('Cliente', $log->subject);
        $this->assertSame(['from' => '5516911111111@c.us', 'to' => '551692222222@c.us'], $log->detail);
        $this->assertSame('Cliente: (16) 91111-1111 → (16) 9222-2222', explode(' corrigiu o número de ', AuditLogText::sentence($log))[1] ?? '');

        $event = TicketEvent::query()->sole();
        $this->assertSame($open->id, $event->ticket_id);
        $this->assertSame('contact_phone_changed', $event->type);
        $this->assertSame($this->admin->id, $event->actor_user_id);
        $this->assertSame(['from' => '5516911111111@c.us', 'to' => '551692222222@c.us'], $event->payload);
        $this->assertSame(0, TicketEvent::query()->where('ticket_id', $closed->id)->count());
        $this->assertSame('de (16) 91111-1111 para (16) 9222-2222', (new TicketTimeline(collect([$event])))->detail($event));
    }

    public function test_numero_estrangeiro_com_mais_nao_ganha_o_55(): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '14155552671@c.us']);

        $this->change('+1 415 555 2671');

        $this->assertSame('14155552671@c.us', $this->contact->fresh()?->wa_id);
    }

    public function test_canal_do_ticket_mais_recente_tem_preferencia(): void
    {
        $other = Channel::factory()->connected()->create(['waha_session' => 'segundo']);
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $other->id, 'status' => TicketStatus::ENCERRADO]);
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516922222222@c.us']);

        $this->change('16 92222-2222');

        Http::assertSent(fn ($request) => $request['session'] === 'segundo');
    }

    public function test_mesmo_numero_com_lid_novo_grava_so_o_lid_sem_auditar(): void
    {
        $this->contact->update(['lid' => '111@lid']);
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id]);
        $this->fakeCheck(['numberExists' => true, 'chatId' => '222@lid', 'pn' => '5516911111111@c.us']);

        $this->change('16 91111-1111');

        $this->assertSame('222@lid', $this->contact->fresh()?->lid);
        $this->assertSame(0, AuditLog::query()->count());
        $this->assertSame(0, TicketEvent::query()->count());
        Queue::assertNotPushed(SyncContactToGoogleJob::class);
    }

    public function test_consulta_sem_lid_mantem_o_lid_atual(): void
    {
        $this->contact->update(['lid' => '111@lid']);
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516922222222@c.us']);

        $this->change('16 92222-2222');

        $this->assertSame('5516922222222@c.us', $this->contact->fresh()?->wa_id);
        $this->assertSame('111@lid', $this->contact->fresh()?->lid);
    }

    public function test_mesmo_numero_nao_recusa_por_outro_contato_com_a_variante_dele(): void
    {
        $this->contact->update(['wa_id' => '5516992222222@c.us']);
        Contact::factory()->create(['wa_id' => '551692222222@c.us']);
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516992222222@c.us']);

        $this->assertSame($this->contact->id, $this->change('16 99222-2222')->id);
        $this->assertSame('5516992222222@c.us', $this->contact->fresh()?->wa_id);
    }

    public function test_trava_o_lid_e_o_telefone_nas_duas_formas_em_ordem_fixa(): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '123@lid', 'pn' => '5516992222222@c.us']);
        $locks = [];
        DB::listen(function ($query) use (&$locks): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $locks[] = $query->bindings[0];
            }
        });

        $this->change('16 99222-2222');

        $this->assertSame(['contact:123@lid', 'contact:551692222222@c.us', 'contact:5516992222222@c.us'], $locks);
    }

    public function test_sem_lid_trava_so_o_telefone_nas_duas_formas(): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516992222222@c.us']);
        $locks = [];
        DB::listen(function ($query) use (&$locks): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $locks[] = $query->bindings[0];
            }
        });

        $this->change('16 99222-2222');

        $this->assertSame(['contact:551692222222@c.us', 'contact:5516992222222@c.us'], $locks);
    }

    public function test_mesmo_numero_nao_grava_nem_audita(): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516911111111@c.us']);
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id]);

        $this->change('16 91111-1111');

        $this->assertSame(0, AuditLog::query()->count());
        $this->assertSame(0, TicketEvent::query()->count());
        Queue::assertNotPushed(SyncContactToGoogleJob::class);
    }
}
