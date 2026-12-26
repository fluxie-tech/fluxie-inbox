<?php

namespace Tests\Feature\Inbox;

use App\Models\WahaEvent;
use App\Services\Inbox\IncomingMedia;
use App\Services\Inbox\IncomingMessage;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_key_first;
use function array_merge;
use function str_repeat;

/** Como o evento do WAHA vira a mensagem que se grava: o que é lido, o que é ignorado e os limites do que vem de fora. */
class IncomingMessageTest extends TestCase
{
    private const PEER = '5516997524950@c.us';

    private const FALLBACK = '2026-12-01 12:00:00';

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'id' => 'false_5516997524950@c.us_ABC',
            'from' => self::PEER,
            'to' => '5516999990001@c.us',
            'fromMe' => false,
            'body' => 'Oi',
            'timestamp' => 1_793_000_000,
            'hasMedia' => false,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function read(array $payload): ?IncomingMessage
    {
        $event = (new WahaEvent)->forceFill([
            'waha_event_id' => 'evt_1',
            'event' => 'message',
            'session' => 'main',
            'payload' => ['event' => 'message', 'session' => 'main', 'payload' => $payload],
            'received_at' => CarbonImmutable::parse(self::FALLBACK),
        ]);

        return IncomingMessage::fromEvent($event);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function message(array $extra = []): IncomingMessage
    {
        $message = $this->read($this->payload($extra));
        $this->assertNotNull($message);

        return $message;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function media(array $extra): IncomingMedia
    {
        $media = $this->message(['hasMedia' => true, ...$extra])->media;
        $this->assertNotNull($media);

        return $media;
    }

    public function test_o_nome_do_contato_vem_do_protocolo_antes_do_notify_name_e_so_na_mensagem_do_cliente(): void
    {
        $this->assertSame('Do protocolo', $this->message(['notifyName' => 'Do notify', '_data' => ['Info' => ['PushName' => 'Do protocolo']]])->pushName);
        $this->assertSame('Do notify', $this->message(['notifyName' => 'Do notify'])->pushName);
        $this->assertNull($this->message(['notifyName' => 'Do notify', 'fromMe' => true])->pushName);
    }

    public function test_reacao_edicao_e_apagamento_nao_viram_mensagem(): void
    {
        foreach ([['type' => 'reaction'], ['reaction' => ['text' => '👍']], ['editedMessageId' => 'false_x_ID'], ['revokedMessageId' => 'false_x_ID']] as $extra) {
            $this->assertNull($this->read($this->payload($extra)), (string) array_key_first($extra));
        }

        // Os mesmos campos vazios vêm em mensagem comum, que não pode se perder.
        $this->message(['reaction' => null, 'editedMessageId' => null, 'revokedMessageId' => '']);
    }

    public function test_sem_texto_nem_midia_o_tipo_so_vale_quando_nao_e_de_texto(): void
    {
        $this->assertSame('poll_creation', $this->message(['body' => '', 'type' => 'poll_creation'])->type);
        $this->assertNull($this->read($this->payload(['body' => '', 'type' => 'chat'])));
    }

    public function test_horario_fora_da_faixa_usa_o_de_recebimento(): void
    {
        foreach ([null, 0] as $invalid) {
            $this->assertTrue($this->message(['timestamp' => $invalid])->sentAt->equalTo(self::FALLBACK));
        }

        $this->assertSame(1_793_000_000, $this->message(['timestamp' => '1793000000'])->sentAt->getTimestamp());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function nomesNoProtocolo(): array
    {
        return [
            'documentMessage' => [['documentMessage' => ['fileName' => 'Original.pdf']]],
            'DocumentMessage' => [['DocumentMessage' => ['FileName' => 'Original.pdf']]],
            'com legenda' => [['documentWithCaptionMessage' => ['message' => ['documentMessage' => ['fileName' => 'Original.pdf']]]]],
            'com legenda em PascalCase' => [['DocumentWithCaptionMessage' => ['Message' => ['DocumentMessage' => ['FileName' => 'Original.pdf']]]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    #[DataProvider('nomesNoProtocolo')]
    public function test_documento_sem_filename_usa_o_nome_do_protocolo(array $message): void
    {
        $this->assertSame('Original.pdf', $this->media(['_data' => ['Message' => $message]])->name);
        $this->assertSame('recebido.pdf', $this->media(['media' => ['filename' => 'recebido.pdf'], '_data' => ['Message' => $message]])->name);
    }

    public function test_nome_do_anexo_para_mostrar(): void
    {
        $name = fn (string $filename): ?string => $this->media(['media' => ['filename' => $filename]])->name;

        $this->assertSame('relatório.pdf', $name('  relatório.pdf '));
        $this->assertNull($name('   '));
        $this->assertSame(str_repeat('a', 255), $name(str_repeat('a', 300)));
    }
}
