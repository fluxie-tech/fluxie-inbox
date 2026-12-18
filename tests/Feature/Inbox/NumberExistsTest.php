<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Services\Inbox\ConversationNotStarted;
use App\Services\Inbox\WhatsAppNumber;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaContacts;
use App\Services\Waha\WahaRequestException;
use App\Support\TicketEventText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

use function str_contains;

class NumberExistsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    public function test_numero_com_whatsapp_e_enviado_so_com_digitos_e_a_sessao(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '5516999999999@c.us'])]);
        $channel = Channel::factory()->create(['waha_session' => 'main']);

        $this->assertTrue((new WahaContacts(new WahaClient($channel)))->numberExists('5516999999999@c.us'));

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/contacts/check-exists')
            && $request['phone'] === '5516999999999'
            && $request['session'] === 'main'
            && $request->hasHeader('X-Api-Key', 'test-key'));
    }

    public function test_numero_sem_whatsapp_e_falso(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['numberExists' => false])]);

        $this->assertFalse((new WahaContacts(new WahaClient(Channel::factory()->create())))->numberExists('5516999999999@c.us'));
    }

    public function test_consulta_devolve_o_chat_id_e_o_pn_do_incidente(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '20903723315233@lid', 'pn' => '553498688259@c.us'])]);

        $lookup = (new WahaContacts(new WahaClient(Channel::factory()->create())))->lookup('5534998688259@c.us');

        $this->assertSame(['chatId' => '20903723315233@lid', 'pn' => '553498688259@c.us'], $lookup);
    }

    public function test_pn_em_s_whatsapp_net_vira_c_us(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '20903723315233@lid', 'pn' => '553498688259@s.whatsapp.net'])]);

        $lookup = (new WahaContacts(new WahaClient(Channel::factory()->create())))->lookup('5534998688259@c.us');

        $this->assertSame('553498688259@c.us', $lookup['pn'] ?? null);
    }

    public function test_consulta_sem_pn_devolve_pn_nulo_e_sem_conta_devolve_nulo(): void
    {
        $contacts = new WahaContacts(new WahaClient(Channel::factory()->create()));

        Http::fake(['*/api/contacts/check-exists*' => Http::sequence()
            ->push(['numberExists' => true, 'chatId' => '5516999999999@c.us', 'pn' => null])
            ->push(['numberExists' => false])]);
        $this->assertSame(['chatId' => '5516999999999@c.us', 'pn' => null], $contacts->lookup('5516999999999@c.us'));
        $this->assertNull($contacts->lookup('5516999999999@c.us'));
    }

    public function test_assert_exists_devolve_o_resultado_da_consulta(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '20903723315233@lid', 'pn' => '553498688259@c.us'])]);

        $lookup = app(WhatsAppNumber::class)->assertExists('5534998688259@c.us', Channel::factory()->create());

        $this->assertSame(['chatId' => '20903723315233@lid', 'pn' => '553498688259@c.us'], $lookup);
    }

    public function test_erro_do_waha_vira_excecao(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => Http::response(['message' => 'Session not found'], 500)]);

        $this->expectException(WahaRequestException::class);

        (new WahaContacts(new WahaClient(Channel::factory()->create())))->numberExists('5516999999999@c.us');
    }

    public function test_waha_que_nao_responde_vira_aviso_e_nao_erro_500(): void
    {
        Http::fake(['*/api/contacts/check-exists*' => fn () => throw new ConnectionException('timeout')]);

        $this->expectException(ConversationNotStarted::class);
        $this->expectExceptionMessage('Não foi possível confirmar o número agora.');

        app(WhatsAppNumber::class)->assertExists('5516999999999@c.us', Channel::factory()->create());
    }

    public function test_evento_de_conversa_iniciada_tem_rotulo(): void
    {
        $this->assertSame('Conversa iniciada pela equipe', TicketEventText::label('opened_by_agent'));
    }
}
