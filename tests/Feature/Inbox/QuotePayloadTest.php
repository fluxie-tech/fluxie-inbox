<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Inbox\Quote;
use App\Support\WaMessageId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_repeat;

class QuotePayloadTest extends TestCase
{
    use RefreshDatabase;

    private const ANTERIOR = 'Mensagem anterior';

    /** @return array<string, mixed> */
    private function contexto(string $id, mixed $quotedMessage = null): array
    {
        return ['_data' => ['Message' => ['extendedTextMessage' => ['contextInfo' => ['stanzaID' => $id, 'quotedMessage' => $quotedMessage]]]]];
    }

    public function test_sem_citacao_no_evento_nao_ha_citacao(): void
    {
        $this->assertNull(Quote::fromPayload([], null));
        $this->assertNull(Quote::fromPayload(['replyTo' => ['id' => ''], '_data' => ['Message' => ['conversation' => 'oi']]], null));
        $this->assertNull(Quote::fromPayload(['replyTo' => 'texto'], null));
    }

    public function test_citacao_normalizada_do_waha_usa_o_corpo_do_evento_quando_a_citada_nao_existe_aqui(): void
    {
        $quote = Quote::fromPayload(['replyTo' => ['id' => 'true_5516997524950@c.us_Q1', 'body' => 'Quero 10 chapas']], null);

        $this->assertSame([
            'wa_id' => WaMessageId::key('true_5516997524950@c.us_Q1'),
            'snapshot' => ['author' => self::ANTERIOR, 'type' => 'text', 'excerpt' => 'Quero 10 chapas'],
        ], $quote);
    }

    public function test_citada_sem_texto_vira_mensagem_generica_e_o_trecho_e_cortado_em_200(): void
    {
        $semTexto = Quote::fromPayload(['replyTo' => ['id' => 'Q2']], null);
        $longa = Quote::fromPayload(['replyTo' => ['id' => 'Q3', 'body' => str_repeat('a', 300)]], null);

        $this->assertSame('Mensagem', $semTexto['snapshot']['excerpt'] ?? null);
        $this->assertSame(str_repeat('a', 200), $longa['snapshot']['excerpt'] ?? null);
    }

    public function test_citacao_normalizada_vale_mais_que_o_contexto_cru(): void
    {
        $quote = Quote::fromPayload(['replyTo' => ['id' => 'NORMAL', 'body' => 'a'], ...$this->contexto('CRU', ['conversation' => 'b'])], null);

        $this->assertSame('NORMAL', $quote['wa_id'] ?? null);
        $this->assertSame('a', $quote['snapshot']['excerpt'] ?? null);
    }

    /** @return array<string, array{mixed, string}> mensagem citada no evento cru, trecho esperado */
    public static function mensagensCitadas(): array
    {
        return [
            'conversa' => [['conversation' => 'oi tudo bem'], 'oi tudo bem'],
            'texto estendido' => [['extendedTextMessage' => ['text' => 'texto longo']], 'texto longo'],
            'legenda de foto' => [['imageMessage' => ['caption' => 'foto legenda']], 'foto legenda'],
            'legenda depois de parte sem legenda' => [['stickerMessage' => ['url' => 'x'], 'videoMessage' => ['caption' => 'video legenda']], 'video legenda'],
            'conversa vazia cai na legenda' => [['conversation' => '', 'imageMessage' => ['caption' => 'foto legenda']], 'foto legenda'],
            'só texto vazio' => [['conversation' => ''], 'Mensagem'],
            'sem nada' => [null, 'Mensagem'],
            'não é lista' => ['texto solto', 'Mensagem'],
        ];
    }

    #[DataProvider('mensagensCitadas')]
    public function test_contexto_cru_do_gows_traz_o_texto_da_citada(mixed $citada, string $trecho): void
    {
        $quote = Quote::fromPayload($this->contexto('CRU1', $citada), null);

        $this->assertSame(WaMessageId::key('CRU1'), $quote['wa_id'] ?? null);
        $this->assertSame($trecho, $quote['snapshot']['excerpt'] ?? null);
    }

    public function test_contexto_cru_procura_em_todas_as_partes_e_ignora_as_sem_id(): void
    {
        $data = ['_data' => ['Message' => [
            'senderKeyDistribution' => 'x',
            'imageMessage' => ['contextInfo' => ['stanzaID' => '']],
            'extendedTextMessage' => ['contextInfo' => ['stanzaID' => 'ACHADO', 'quotedMessage' => ['conversation' => 'citada']]],
        ]]];

        $this->assertSame(WaMessageId::key('ACHADO'), Quote::fromPayload($data, null)['wa_id'] ?? null);
        $this->assertNull(Quote::fromPayload(['_data' => ['Message' => 'texto']], null));
    }

    public function test_citada_que_ja_esta_no_canal_usa_o_retrato_dela(): void
    {
        $canal = Channel::factory()->create();
        $ticket = Ticket::factory()->for($canal)->for(Contact::factory()->create(['name' => 'Maria Souza']))->create();
        Message::factory()->for($ticket)->create(['wa_message_id' => WaMessageId::key('true_x@c.us_LOCAL'), 'body' => 'texto local']);

        $quote = Quote::fromPayload(['replyTo' => ['id' => 'true_x@c.us_LOCAL', 'body' => 'do evento']], $canal);

        $this->assertSame(['author' => 'Maria Souza', 'type' => 'text', 'excerpt' => 'texto local'], $quote['snapshot'] ?? null);
    }

    public function test_citada_de_outro_canal_nao_conta_como_local(): void
    {
        $outro = Channel::factory()->create(['waha_session' => 'outro']);
        $canal = Channel::factory()->create(['waha_session' => 'canal']);
        $ticket = Ticket::factory()->for($outro)->create();
        Message::factory()->for($ticket)->create(['wa_message_id' => WaMessageId::key('true_x@c.us_LOCAL'), 'body' => 'texto local']);

        $quote = Quote::fromPayload(['replyTo' => ['id' => 'true_x@c.us_LOCAL', 'body' => 'do evento']], $canal);

        $this->assertSame(self::ANTERIOR, $quote['snapshot']['author'] ?? null);
    }

    public function test_mensagem_sem_texto_nem_midia_mostra_o_tipo_entre_colchetes(): void
    {
        $ticket = Ticket::factory()->create();
        $message = Message::factory()->for($ticket)->create(['type' => 'location', 'body' => '', 'media_mime' => null, 'media_name' => null]);

        $this->assertSame('[location]', Quote::snapshot($message)['excerpt']);
    }

    public function test_autor_cliente_sem_contato_aparece_como_cliente(): void
    {
        $message = Message::factory()->for(Ticket::factory()->create())->create();
        $message = Message::query()->findOrFail($message->id);
        Contact::query()->delete();

        $this->assertSame('Cliente', Quote::snapshot($message)['author']);
    }
}
