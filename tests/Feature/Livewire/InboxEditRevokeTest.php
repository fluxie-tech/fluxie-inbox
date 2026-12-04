<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** O menu da bolha: Editar e Apagar só aparecem na própria mensagem do painel e agem pelo WhatsApp. */
class InboxEditRevokeTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    private Message $mine;

    private Message $client;

    private int $wahaStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Http::fake(fn () => Http::response([], $this->wahaStatus));
        // Os jobs de apoio (visto, presença offline) não são o objeto deste teste e, com a fila `sync` do phpunit.xml, rodariam na hora e
        // chegariam ao WAHA falso; no CI (fila Redis) eles só ficam na fila. Faz o teste valer igual nos dois.
        Queue::fake();

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        RateLimiter::clear('message-action:'.$this->me->id);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create(['waha_session' => 'main'])->id,
            'contact_id' => Contact::factory()->create(['wa_id' => '5516997524950@c.us'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
        $this->mine = $this->own();
        $this->client = Message::factory()->for($this->ticket)->create(['wa_message_id' => 'CLI1', 'body' => 'Oi']);
    }

    /** @param array<string, mixed> $attributes */
    private function own(array $attributes = []): Message
    {
        return Message::factory()->for($this->ticket)->create([
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id,
            'wa_message_id' => 'MINE1', 'body' => 'Texto original', 'sent_at' => now(), ...$attributes,
        ]);
    }

    /** A tag da bolha (onde ficam os `data-*` do menu): `data-edit` e `data-revoke` dizem o que o menu único oferece. */
    private function bubbleTag(string $html, int $id): string
    {
        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu="'.$id.'"[^>]*>/', $html, $m), "bolha {$id} sem menu");

        return $m[0];
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    public function test_menu_so_mostra_editar_e_apagar_nas_proprias_do_painel(): void
    {
        $html = $this->inbox()->html();

        $mine = $this->bubbleTag($html, $this->mine->id);
        $client = $this->bubbleTag($html, $this->client->id);

        $this->assertStringContainsString(' data-revoke', $mine);
        $this->assertStringContainsString(' data-edit', $mine);
        $this->assertStringContainsString('x-show="editingId === '.$this->mine->id.'"', $html);
        $this->assertStringNotContainsString(' data-revoke', $client);
        $this->assertStringNotContainsString(' data-edit', $client);
        $this->assertStringNotContainsString('editingId === '.$this->client->id.'"', $html);
    }

    public function test_item_editar_some_depois_de_15_min_mas_apagar_continua(): void
    {
        $this->mine->update(['sent_at' => now()->subSeconds(901)]);

        $html = $this->inbox()->html();

        $tag = $this->bubbleTag($html, $this->mine->id);

        $this->assertStringNotContainsString(' data-edit', $tag);
        $this->assertStringNotContainsString('editingId === '.$this->mine->id.'"', $html);
        $this->assertStringContainsString(' data-revoke', $tag);
    }

    public function test_editar_pela_tela_chama_o_waha_e_o_texto_so_muda_pelo_eco(): void
    {
        $this->inbox()->call('editMessage', $this->mine->id, 'Texto novo')->assertSet('notice', null);

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['text'] === 'Texto novo');
        $this->assertSame('Texto original', $this->mine->refresh()->body);
    }

    public function test_apagar_pela_tela_chama_delete_e_nao_marca_apagada(): void
    {
        $this->inbox()->call('revoke', $this->mine->id);

        Http::assertSent(fn ($r) => $r->method() === 'DELETE');
        $this->assertNull($this->mine->refresh()->revoked_at);
        $this->assertSame(1, TicketEvent::query()->where('type', 'message_revoked_by_agent')->count());
    }

    public function test_recusa_mostra_o_motivo_na_tela(): void
    {
        $this->wahaStatus = 400;

        $this->inbox()->call('editMessage', $this->mine->id, 'Texto novo')->assertSee('recusou');
    }

    public function test_mensagem_de_outro_atendente_ou_do_cliente_e_proibida(): void
    {
        $this->inbox()->call('editMessage', $this->client->id, 'x')->assertForbidden();
        $this->inbox()->call('revoke', $this->client->id)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_botao_apagar_some_depois_de_2_dias(): void
    {
        $old = $this->own(['wa_message_id' => 'OLD1', 'sent_at' => now()->subHours(49)]);

        $html = $this->inbox()->html();

        $this->assertStringNotContainsString(' data-revoke', $this->bubbleTag($html, $old->id));
        $new = $this->own(['wa_message_id' => 'NEW1', 'sent_at' => now()->subHour()]);
        $this->assertStringContainsString(' data-revoke', $this->bubbleTag($this->inbox()->html(), $new->id));
    }

    public function test_apagar_fora_do_prazo_avisa_sem_chamar_o_whatsapp(): void
    {
        $old = $this->own(['wa_message_id' => 'OLD1', 'sent_at' => now()->subHours(49)]);

        $this->inbox()->call('revoke', $old->id)->assertOk(); // o texto do aviso, pela constante, fica em test_aviso_de_apagar_usa_o_prazo_da_constante

        Http::assertNothingSent();
    }

    public function test_editar_fora_do_prazo_avisa(): void
    {
        $late = $this->own(['wa_message_id' => 'LATE1', 'sent_at' => now()->subMinutes(16)]);

        $this->inbox()->call('editMessage', $late->id, 'Texto novo')
            ->assertSet('notice', 'O WhatsApp só permite editar até 15 minutos depois do envio.')
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_aviso_de_apagar_usa_o_prazo_da_constante(): void
    {
        $old = $this->own(['wa_message_id' => 'OLD1', 'sent_at' => now()->subHours(Message::REVOKE_WINDOW_HOURS + 1)]);
        $dias = intdiv(Message::REVOKE_WINDOW_HOURS, 24);

        $this->inbox()->call('revoke', $old->id)
            ->assertSet('notice', 'O WhatsApp só permite apagar para todos até '.$dias.($dias === 1 ? ' dia' : ' dias').' depois do envio.');
    }

    public function test_apagar_vale_com_48_horas_exatas(): void
    {
        $this->travelTo(now()->startOfSecond());
        $msg = $this->own(['wa_message_id' => 'EDGE1', 'sent_at' => now()->subHours(Message::REVOKE_WINDOW_HOURS)]);

        $this->assertStringContainsString(' data-revoke', $this->bubbleTag($this->inbox()->html(), $msg->id));
    }

    public function test_editar_vale_com_15_minutos_exatos(): void
    {
        $this->travelTo(now()->startOfSecond());
        $msg = $this->own(['wa_message_id' => 'EDGE2', 'sent_at' => now()->subMinutes(Message::EDIT_WINDOW_MINUTES)]);

        $html = $this->inbox()->html();

        $this->assertStringContainsString(' data-edit', $this->bubbleTag($html, $msg->id));
        $this->assertStringContainsString('x-show="editingId === '.$msg->id.'"', $html);
    }

    public function test_rotulo_de_apagada_diz_quem_apagou(): void
    {
        $this->mine->update(['revoked_at' => now()]);
        $this->client->update(['revoked_at' => now()]);
        $phone = $this->own(['wa_message_id' => 'PH1', 'origin' => MessageOrigin::FORA_DO_PAINEL, 'author_user_id' => null, 'revoked_at' => now()]);

        $html = $this->inbox()->html();

        $this->assertStringContainsString('Mensagem apagada pelo atendente', $html);
        $this->assertStringContainsString('Mensagem apagada pelo cliente', $html);
        $this->assertStringContainsString('Mensagem apagada no celular', $html);
        $this->assertNotNull($phone->id);
    }
}
