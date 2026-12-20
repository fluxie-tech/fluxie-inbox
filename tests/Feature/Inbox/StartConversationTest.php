<?php

namespace Tests\Feature\Inbox;

use App\Actions\Inbox\OpenTicketByAgent;
use App\Actions\Inbox\StartConversation;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Jobs\SendTicketMessageJob;
use App\Jobs\SyncContactPhotoJob;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WahaEvent;
use App\Services\Inbox\ConversationNotStarted;
use App\Services\Inbox\IngestMessage;
use App\Services\Inbox\WhatsAppNumber;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\TestCase;

use function str_contains;
use function str_repeat;
use function strtolower;

class StartConversationTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516999999999@c.us';

    private Channel $channel;

    private Contact $contact;

    private Sector $sector;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $this->fakeCheck(['numberExists' => true]);

        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->contact = Contact::factory()->create(['wa_id' => self::PEER]);
        $this->sector = Sector::factory()->create();
        CompanySettings::save(['signatureEnabled' => false]);
        $this->agent = User::factory()->create();
        $this->agent->sectors()->attach($this->sector);
    }

    /** @param  array<string, mixed>  $body */
    private function fakeCheck(array $body, int $status = 200): void
    {
        Http::swap(new HttpFactory);
        Http::fake(['*/api/contacts/check-exists*' => Http::response($body, $status)]);
    }

    /** @return array{ticket: Ticket, created: bool} */
    private function start(string $text = 'Olá, tudo bem?', ?Contact $contact = null, ?Channel $channel = null, ?Sector $sector = null, ?User $user = null): array
    {
        return app(StartConversation::class)($user ?? $this->agent, $contact ?? $this->contact, $channel ?? $this->channel, $sector ?? $this->sector, $text);
    }

    private function assertNothingCreated(): void
    {
        $this->assertSame(0, Ticket::query()->count());
        $this->assertSame(0, Message::query()->count());
        $this->assertSame(0, TicketEvent::query()->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    private function refuses(callable $attempt, string $messagePart): void
    {
        try {
            $attempt();
            $this->fail('A ação deveria recusar.');
        } catch (ConversationNotStarted $e) {
            $this->assertStringContainsString($messagePart, $e->getMessage());
        }

        $this->assertNothingCreated();
    }

    public function test_cria_ticket_em_atendimento_com_dono_setor_evento_e_mensagem(): void
    {
        Event::fake([TicketUpdated::class]);
        $result = $this->start();
        $ticket = $result['ticket'];

        $this->assertTrue($result['created']);
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame($this->agent->id, $ticket->assigned_user_id);
        $this->assertSame($this->sector->id, $ticket->sector_id);
        $this->assertNull($ticket->waiting_since);
        $this->assertNull($ticket->last_inbound_at);

        $event = TicketEvent::query()->where('type', 'opened_by_agent')->firstOrFail();
        $this->assertSame($ticket->id, $event->ticket_id);
        $this->assertSame($this->agent->id, $event->actor_user_id);

        $message = Message::query()->firstOrFail();
        $this->assertSame($ticket->id, $message->ticket_id);
        $this->assertSame(MessageDirection::OUT, $message->direction);
        $this->assertSame(MessageOrigin::PAINEL, $message->origin);
        $this->assertSame($this->agent->id, $message->author_user_id);
        $this->assertSame('Olá, tudo bem?', $message->body);

        $this->assertSame(['channel_id' => $this->channel->id, 'sector_id' => $this->sector->id], $event->payload);
        Queue::assertPushed(SendTicketMessageJob::class);
        Queue::assertPushed(SyncContactPhotoJob::class, fn (SyncContactPhotoJob $job): bool => $job->contactId === $this->contact->id);
        Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $event): bool => $event->ticketId === $ticket->id);
        $this->assertSame(0, BotSession::query()->count());
    }

    public function test_reaproveita_o_ticket_aberto_sem_criar_nem_enviar(): void
    {
        $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO]);
        Http::fake();

        $result = $this->start();

        $this->assertFalse($result['created']);
        $this->assertSame($open->id, $result['ticket']->id);
        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(0, Message::query()->count());
        Http::assertNothingSent();
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_numero_sem_whatsapp_nao_cria_nada(): void
    {
        $this->fakeCheck(['numberExists' => false]);

        $this->refuses(fn () => $this->start(), 'não tem WhatsApp');
    }

    public function test_waha_com_erro_nao_cria_nada(): void
    {
        $this->fakeCheck(['message' => 'boom'], 500);

        $this->refuses(fn () => $this->start(), 'Não foi possível confirmar o número');
    }

    public function test_canal_inativo_ou_fora_do_ar_nao_cria_nada(): void
    {
        $inactive = Channel::factory()->connected()->create(['active' => false, 'waha_session' => 'inativo']);
        $down = Channel::factory()->create(['waha_session' => 'fora-do-ar']);

        $this->refuses(fn () => $this->start(channel: $inactive), 'canal');
        $this->refuses(fn () => $this->start(channel: $down), 'canal');
    }

    public function test_contato_so_com_lid_nao_cria_nada(): void
    {
        $lidOnly = Contact::factory()->create(['wa_id' => null, 'lid' => '12345@lid']);

        $this->refuses(fn () => $this->start(contact: $lidOnly), 'telefone');
    }

    public function test_texto_vazio_ou_longo_demais_nao_cria_nada(): void
    {
        $this->refuses(fn () => $this->start('   '), 'primeira mensagem');
        $this->refuses(fn () => $this->start(str_repeat('a', 4097)), 'A mensagem passa de 4096 caracteres.');
    }

    public function test_texto_no_limite_de_4096_caracteres_passa_mesmo_com_acentos(): void
    {
        $this->assertTrue($this->start(str_repeat('é', 4096))['created']);
    }

    public function test_usuario_inativo_nao_cria_nada(): void
    {
        $inactive = User::factory()->create(['active' => false]);
        $inactive->sectors()->attach($this->sector);

        $this->refuses(fn () => $this->start(user: $inactive), 'Seu usuário está inativo.');
    }

    public function test_setor_que_nao_recebe_ou_que_o_atendente_nao_cobre_nao_cria_nada(): void
    {
        $off = Sector::factory()->desativado()->create();
        $other = Sector::factory()->create();
        $this->agent->sectors()->attach($off);

        $this->refuses(fn () => $this->start(sector: $off), 'setor');
        $this->refuses(fn () => $this->start(sector: $other), 'setor');
    }

    public function test_setor_apagado_depois_do_guard_nao_cria_nada(): void
    {
        $stale = $this->staleSector();
        Sector::query()->whereKey($stale->id)->delete();

        $this->refuses(fn () => $this->start(sector: $stale, user: $this->supervisor()), 'Escolha um setor');
        $this->assertPaceNotSpent();
    }

    public function test_setor_desativado_depois_do_guard_nao_cria_nada(): void
    {
        $stale = $this->staleSector();
        Sector::query()->whereKey($stale->id)->update(['status' => SectorStatus::DESATIVADO]);

        $this->refuses(fn () => $this->start(sector: $stale, user: $this->supervisor()), 'Escolha um setor');
        $this->assertPaceNotSpent();
    }

    /** Supervisor: apagar o setor desfaz o vínculo do atendente, e o `guard` já recusaria; o supervisor só cai na releitura. */
    private function supervisor(): User
    {
        CompanySettings::save(['signatureEnabled' => false]);

        return User::factory()->supervisor()->create();
    }

    /** O modelo é carregado ainda recebendo; o teste muda o banco depois, como outra aba faria. */
    private function staleSector(): Sector
    {
        RateLimiter::clear('start-conversation:channel:'.$this->channel->id);
        RateLimiter::clear('start-conversation:contact:'.$this->contact->id);

        return Sector::factory()->create();
    }

    /** Recusar dentro da transação não pode gastar o ritmo do canal nem o do contato. */
    private function assertPaceNotSpent(): void
    {
        $this->assertFalse(RateLimiter::tooManyAttempts('start-conversation:channel:'.$this->channel->id, 1));
        $this->assertEquals(0, RateLimiter::attempts('start-conversation:contact:'.$this->contact->id));
    }

    public function test_ticket_ja_aberto_vence_o_setor_que_sumiu_na_janela(): void
    {
        $stale = $this->staleSector();
        Sector::query()->whereKey($stale->id)->delete();
        $open = null;
        // Outra aba abre o ticket depois da checagem de fora da transação e antes da gravação.
        DB::listen(function ($query) use (&$open): void {
            if ($open === null && str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $open = Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
            }
        });

        $result = $this->start(sector: $stale, user: $this->supervisor());

        $this->assertFalse($result['created']);
        $this->assertNotNull($open);
        $this->assertSame($open->id, $result['ticket']->id);
    }

    public function test_recusa_devolve_so_o_proprio_ritmo_e_nao_o_de_outra_conversa_no_canal(): void
    {
        $stale = $this->staleSector();
        Sector::query()->whereKey($stale->id)->delete();
        $channelKey = 'start-conversation:channel:'.$this->channel->id;
        // Outra conversa reserva o canal na janela entre a nossa reserva e a recusa.
        DB::listen(function ($query) use ($channelKey): void {
            if (str_contains(strtolower($query->sql), 'for share')) {
                RateLimiter::hit($channelKey, 30);
            }
        });

        $this->refuses(fn () => $this->start(sector: $stale, user: $this->supervisor()), 'Escolha um setor');

        $this->assertEquals(1, RateLimiter::attempts($channelKey));
    }

    public function test_corrida_que_acha_ticket_aberto_devolve_o_ritmo(): void
    {
        // Outra aba abre o ticket entre a leitura de fora da transação e a trava.
        $this->mock(WhatsAppNumber::class)->shouldReceive('assertExists')->andReturnUsing(function (string $waId): array {
            if ($waId === self::PEER) {
                Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->channel->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
            }

            return ['chatId' => $waId, 'pn' => null];
        });

        $result = $this->start();

        $this->assertFalse($result['created']);
        $this->assertPaceNotSpent();
        $second = Contact::factory()->create(['wa_id' => '5516988888888@c.us']);
        $this->assertTrue($this->start(contact: $second)['created']);
    }

    public function test_falha_na_transacao_sobe_e_devolve_o_ritmo_uma_vez(): void
    {
        $this->mock(OpenTicketByAgent::class)->shouldReceive('__invoke')->once()->andThrow(new RuntimeException('falha ao abrir'));

        try {
            $this->start();
            $this->fail('A exceção deveria subir.');
        } catch (RuntimeException $e) {
            $this->assertSame('falha ao abrir', $e->getMessage());
        }

        // Duas devoluções deixariam as tentativas em -1, não em 0.
        $this->assertPaceNotSpent();
        $this->assertEquals(0, RateLimiter::attempts('start-conversation:channel:'.$this->channel->id));
    }

    public function test_supervisor_inicia_em_qualquer_setor_que_receba(): void
    {
        CompanySettings::save(['signatureEnabled' => false]);
        $supervisor = User::factory()->supervisor()->create();
        $other = Sector::factory()->create();

        $result = $this->start(sector: $other, user: $supervisor);

        $this->assertSame($other->id, $result['ticket']->sector_id);
    }

    public function test_ritmo_um_por_canal_a_cada_30_segundos(): void
    {
        $this->start();
        $second = Contact::factory()->create(['wa_id' => '5516988888888@c.us']);

        try {
            $this->start(contact: $second);
            $this->fail('Deveria pedir para aguardar.');
        } catch (ConversationNotStarted $e) {
            $this->assertStringContainsString('Aguarde', $e->getMessage());
        }

        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_ritmo_quatro_por_hora_para_o_mesmo_contato(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->start();
            Ticket::query()->update(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);
            RateLimiter::clear('start-conversation:channel:'.$this->channel->id);
        }

        try {
            $this->start();
            $this->fail('O quinto início na hora deveria recusar.');
        } catch (ConversationNotStarted $e) {
            $this->assertStringContainsString('Aguarde', $e->getMessage());
        }

        $this->assertSame(4, Ticket::query()->count());
    }

    public function test_duas_chamadas_seguidas_geram_um_ticket_so(): void
    {
        $first = $this->start();
        $second = $this->start('de novo');

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertSame($first['ticket']->id, $second['ticket']->id);
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_resposta_do_cliente_cai_no_mesmo_ticket_e_comeca_o_sla(): void
    {
        $ticket = $this->start()['ticket'];

        $event = WahaEvent::create([
            'waha_event_id' => 'evt_reply',
            'channel_id' => $this->channel->id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['payload' => [
                'id' => 'false_'.self::PEER.'_REPLY1',
                'from' => self::PEER,
                'to' => '5516999990001@c.us',
                'fromMe' => false,
                'body' => 'Oi! Pode falar.',
                'timestamp' => now()->timestamp,
            ]],
            'received_at' => now(),
        ]);
        app(IngestMessage::class)($event);

        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame($ticket->id, Message::query()->where('body', 'Oi! Pode falar.')->firstOrFail()->ticket_id);
        $this->assertNotNull($ticket->fresh()->waiting_since);
    }
}
