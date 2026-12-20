<?php

namespace Tests\Feature\Inbox;

use App\Models\WahaEvent;
use App\Services\Inbox\IncomingMedia;
use App\Services\Inbox\IncomingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_merge;
use function str_repeat;

/** Como o evento do WAHA vira a mensagem que se grava: o que é lido, o que é ignorado e os limites do que vem de fora. */
class IncomingMessageTest extends TestCase
{
    private const PEER = '5516997524950@c.us';

    private const FALLBACK = '2026-12-01 12:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Log::spy();
    }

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

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function valoresDeFromMe(): array
    {
        return [
            'ausente é do cliente' => [[], false],
            'zero' => [['fromMe' => 0], false],
            'lista vazia' => [['fromMe' => []], false],
            'um' => [['fromMe' => 1], true],
            'lista com algo' => [['fromMe' => ['x']], true],
            'verdadeiro' => [['fromMe' => true], true],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('valoresDeFromMe')]
    public function test_from_me_vira_booleano_e_ausente_e_do_cliente(array $extra, bool $fromMe): void
    {
        $payload = $this->payload($extra);

        if ($extra === []) {
            unset($payload['fromMe']);
        }

        $this->assertSame($fromMe, $this->read($payload)?->fromMe);
    }

    public function test_o_nome_do_contato_vem_do_protocolo_antes_do_notify_name_e_so_na_mensagem_do_cliente(): void
    {
        $this->assertSame('Do protocolo', $this->message(['notifyName' => 'Do notify', '_data' => ['Info' => ['PushName' => 'Do protocolo']]])->pushName);
        $this->assertSame('Do notify', $this->message(['notifyName' => 'Do notify'])->pushName);
        $this->assertNull($this->message(['notifyName' => 'Do notify', 'fromMe' => true])->pushName);
    }

    /** @return array<string, array{mixed, ?int}> */
    public static function confirmacoes(): array
    {
        return [
            'ausente' => [null, null],
            'menos dois' => [-2, null],
            'menos um' => [-1, -1],
            'zero' => [0, 0],
            'quatro' => ['4', 4],
            '127' => [127, 127],
            '128' => [128, null],
        ];
    }

    #[DataProvider('confirmacoes')]
    public function test_a_confirmacao_so_vale_de_menos_um_a_127(mixed $ack, ?int $expected): void
    {
        $this->assertSame($expected, $this->message(['ack' => $ack])->ack);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function eventosQueNaoSaoMensagem(): array
    {
        return [
            'reação' => [['type' => 'reaction']],
            'campo reaction' => [['reaction' => ['text' => '👍']]],
            'edição' => [['editedMessageId' => 'false_x_ID']],
            'apagamento' => [['revokedMessageId' => 'false_x_ID']],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('eventosQueNaoSaoMensagem')]
    public function test_reacao_edicao_e_apagamento_nao_viram_mensagem(array $extra): void
    {
        $this->assertNull($this->read($this->payload($extra)));
    }

    /** @return array<string, array{string, mixed}> */
    public static function camposDeMudancaVazios(): array
    {
        $campos = [];

        foreach (['reaction', 'editedMessageId', 'revokedMessageId'] as $campo) {
            foreach ([null, '', 0, []] as $vazio) {
                $campos["{$campo} vazio"] = [$campo, $vazio];
            }
        }

        return $campos;
    }

    #[DataProvider('camposDeMudancaVazios')]
    public function test_campo_de_mudanca_vazio_nao_impede_a_mensagem(string $campo, mixed $vazio): void
    {
        $this->assertNotNull($this->read($this->payload([$campo => $vazio])));
    }

    public function test_sem_id_ou_com_id_que_nao_e_texto_nao_ha_mensagem(): void
    {
        $this->assertNull($this->read($this->payload(['id' => ''])));
        $this->assertNull($this->read($this->payload(['id' => 123])));
    }

    public function test_grupo_e_ignorado_e_o_log_leva_o_chat_e_o_evento(): void
    {
        $this->assertNull($this->read($this->payload(['from' => '120363@g.us'])));

        Log::shouldHaveReceived('info')->once()->with(Mockery::type('string'), ['peer' => '120363@g.us', 'event' => 'evt_1']);
    }

    /** @return array<string, array{mixed, string}> */
    public static function valoresDeHasMedia(): array
    {
        return [
            'lista vazia é sem mídia' => [[], 'text'],
            'zero é sem mídia' => [0, 'text'],
            'lista com algo é com mídia' => [['x'], 'media'],
            'um é com mídia' => [1, 'media'],
        ];
    }

    #[DataProvider('valoresDeHasMedia')]
    public function test_has_media_vira_booleano(mixed $hasMedia, string $type): void
    {
        $this->assertSame($type, $this->message(['hasMedia' => $hasMedia])->type);
    }

    public function test_evento_sem_conteudo_e_ignorado_e_o_aviso_leva_os_campos_recebidos(): void
    {
        $this->assertNull($this->read($this->payload(['body' => '', 'type' => 'chat', '_data' => ['Info' => ['PushName' => 'Maria'], 'Outro' => 1]])));
        $this->assertNull($this->read($this->payload(['body' => null])));

        Log::shouldHaveReceived('warning')->with(Mockery::type('string'), [
            'id' => 'false_5516997524950@c.us_ABC',
            'event' => 'evt_1',
            'type' => 'chat',
            'campos' => ['id', 'from', 'to', 'fromMe', 'body', 'timestamp', 'hasMedia', 'type', '_data'],
            'campos_data' => ['Info', 'Outro'],
        ]);
        Log::shouldHaveReceived('warning')->with(Mockery::type('string'), [
            'id' => 'false_5516997524950@c.us_ABC',
            'event' => 'evt_1',
            'type' => null,
            'campos' => ['id', 'from', 'to', 'fromMe', 'body', 'timestamp', 'hasMedia'],
            'campos_data' => [],
        ]);
    }

    /** @return array<string, array{mixed, ?string}> */
    public static function tiposSemTexto(): array
    {
        return [
            'tipo próprio' => ['poll_creation', 'poll_creation'],
            'chat' => ['chat', null],
            'text' => ['text', null],
            'vazio' => ['', null],
            'número' => [123, null],
            'ausente' => [null, null],
        ];
    }

    #[DataProvider('tiposSemTexto')]
    public function test_sem_texto_nem_midia_o_tipo_so_vale_quando_nao_e_de_texto(mixed $type, ?string $expected): void
    {
        $this->assertSame($expected, $this->read($this->payload(['body' => '', 'type' => $type]))?->type);
    }

    /** @return array<string, array{mixed, ?int}> */
    public static function horarios(): array
    {
        $fallback = CarbonImmutable::parse(self::FALLBACK, 'UTC')->getTimestamp();

        return [
            'ausente' => [null, $fallback],
            'zero' => [0, $fallback],
            'negativo' => [-5, $fallback],
            'um segundo depois de 1970' => [1, 1],
            'em texto' => ['1793000000', 1_793_000_000],
            'último segundo de 9999' => [253402300799, 253402300799],
            'depois de 9999' => [253402300800, $fallback],
        ];
    }

    #[DataProvider('horarios')]
    public function test_horario_fora_da_faixa_usa_o_de_recebimento(mixed $timestamp, int $expected): void
    {
        $payload = $this->payload(['timestamp' => $timestamp]);

        if ($timestamp === null) {
            unset($payload['timestamp']);
        }

        $this->assertSame($expected, $this->read($payload)?->sentAt->getTimestamp());
    }

    public function test_o_nome_do_arquivo_vence_o_nome_do_protocolo(): void
    {
        $media = $this->media([
            'media' => ['filename' => 'recebido.pdf'],
            '_data' => ['Message' => ['documentMessage' => ['fileName' => 'Original.pdf']]],
        ]);

        $this->assertSame('recebido.pdf', $media->name);
        $this->assertSame('recebido.pdf', $media->ref);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function nomesNoProtocolo(): array
    {
        return [
            'documentMessage' => [['documentMessage' => ['fileName' => 'Original.pdf']]],
            'DocumentMessage' => [['DocumentMessage' => ['FileName' => 'Original.pdf']]],
            'com legenda' => [['documentWithCaptionMessage' => ['message' => ['documentMessage' => ['fileName' => 'Original.pdf']]]]],
            'com legenda em PascalCase' => [['DocumentWithCaptionMessage' => ['Message' => ['DocumentMessage' => ['FileName' => 'Original.pdf']]]]],
            'o vazio do primeiro não esconde o do segundo' => [['documentMessage' => ['fileName' => ''], 'DocumentMessage' => ['FileName' => 'Original.pdf']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    #[DataProvider('nomesNoProtocolo')]
    public function test_documento_sem_filename_usa_o_nome_do_protocolo(array $message): void
    {
        $media = $this->media(['_data' => ['Message' => $message]]);

        $this->assertSame('Original.pdf', $media->name);
        $this->assertNull($media->ref);
    }

    /** @return array<string, array{mixed, ?string}> */
    public static function nomesParaMostrar(): array
    {
        return [
            'espaços nas bordas saem' => ['  relatório.pdf ', 'relatório.pdf'],
            'só espaços não é nome' => ['   ', null],
            'vazio não é nome' => ['', null],
            'ausente' => [null, null],
            'grande é cortado em 255' => [str_repeat('a', 300), str_repeat('a', 255)],
            'com 255 fica inteiro' => [str_repeat('a', 255), str_repeat('a', 255)],
        ];
    }

    #[DataProvider('nomesParaMostrar')]
    public function test_nome_do_anexo_para_mostrar(mixed $filename, ?string $expected): void
    {
        $this->assertSame($expected, $this->media(['media' => ['filename' => $filename]])->name);
    }

    /** @return array<string, array{mixed, ?string}> */
    public static function tiposDeArquivo(): array
    {
        return [
            'com parâmetros' => ['audio/ogg; codecs=opus', 'audio/ogg'],
            'com espaços' => ['  image/png ; q=1', 'image/png'],
            'simples' => ['image/jpeg', 'image/jpeg'],
            'ausente' => [null, null],
        ];
    }

    #[DataProvider('tiposDeArquivo')]
    public function test_tipo_do_arquivo_fica_sem_parametros_e_sem_espacos(mixed $mime, ?string $expected): void
    {
        $this->assertSame($expected, $this->media(['media' => ['mimetype' => $mime]])->mime);
    }

    /** @return array<string, array{mixed, ?int}> */
    public static function tamanhos(): array
    {
        return [
            'zero' => [0, 0],
            'positivo' => [2048, 2048],
            'negativo' => [-1, null],
            'texto' => ['2048', null],
            'ausente' => [null, null],
        ];
    }

    #[DataProvider('tamanhos')]
    public function test_tamanho_do_arquivo_so_vale_inteiro_e_nao_negativo(mixed $size, ?int $expected): void
    {
        $this->assertSame($expected, $this->media(['media' => ['size' => $size]])->size);
    }
}
