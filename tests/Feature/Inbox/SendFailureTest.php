<?php

namespace Tests\Feature\Inbox;

use App\Services\Inbox\SendFailure;
use App\Services\Waha\WahaRequestException;
use Illuminate\Http\Client\ConnectionException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

use function str_repeat;

class SendFailureTest extends TestCase
{
    /** @return array<string, array{Throwable, string}> */
    public static function cases(): array
    {
        return [
            'sessao fora de WORKING (422)' => [new WahaRequestException(422, 'WAHA respondeu 422: Session status is not as expected. Try again later or restart the session'), SendFailure::SESSION_DOWN],
            'conexao recusada' => [new ConnectionException('cURL error 7: Failed to connect to waha-beta port 3000: Connection refused'), SendFailure::SESSION_DOWN],
            'dns' => [new ConnectionException('cURL error 6: Could not resolve host: waha-beta'), SendFailure::SESSION_DOWN],
            'timeout pode ter saido' => [new ConnectionException('cURL error 28: Operation timed out after 15001 milliseconds with 0 bytes received'), SendFailure::UNKNOWN],
            'conexao resetada' => [new ConnectionException('cURL error 56: Recv failure: Connection reset by peer'), SendFailure::UNKNOWN],
            'resposta vazia' => [new ConnectionException('cURL error 52: Empty reply from server'), SendFailure::UNKNOWN],
            'gateway' => [new WahaRequestException(502, 'WAHA respondeu 502: Bad Gateway'), SendFailure::UNKNOWN],
            '503' => [new WahaRequestException(503, 'WAHA respondeu 503: Service Unavailable'), SendFailure::UNKNOWN],
            '504' => [new WahaRequestException(504, 'WAHA respondeu 504: Gateway Timeout'), SendFailure::UNKNOWN],
            '501 é recusa' => [new WahaRequestException(501, 'WAHA respondeu 501: Not Implemented'), SendFailure::REFUSED],
            '505 é recusa' => [new WahaRequestException(505, 'WAHA respondeu 505: HTTP Version'), SendFailure::REFUSED],
            'curl 7 em maiúsculas' => [new ConnectionException('CURL ERROR 7: failed'), SendFailure::SESSION_DOWN],
            'dns em maiúsculas' => [new ConnectionException('COULD NOT RESOLVE HOST: waha'), SendFailure::SESSION_DOWN],
            '422 de sessão em maiúsculas' => [new WahaRequestException(422, 'WAHA respondeu 422: SESSION STATUS is wrong'), SendFailure::SESSION_DOWN],
            '463' => [new WahaRequestException(500, 'WAHA respondeu 500: 2 UNKNOWN: error 463 tc-token'), SendFailure::RATE_LIMIT],
            '475' => [new WahaRequestException(500, 'WAHA respondeu 500: error 475'), SendFailure::RATE_LIMIT],
            'recusa com motivo' => [new WahaRequestException(500, 'WAHA respondeu 500: recipient is not on WhatsApp'), SendFailure::REFUSED],
            '422 que nao e de sessao' => [new WahaRequestException(422, 'WAHA respondeu 422: chatId must be a string'), SendFailure::REFUSED],
            'erro qualquer' => [new RuntimeException('boom'), SendFailure::UNKNOWN],
        ];
    }

    #[DataProvider('cases')]
    public function test_classifica_a_falha_pelo_que_se_sabe_sobre_ter_saido_ou_nao(\Throwable $error, string $expected): void
    {
        $this->assertSame($expected, SendFailure::kind($error));
    }

    public function test_motivos_para_o_atendente(): void
    {
        $this->assertStringContainsString('pode ter sido enviada', SendFailure::reason(SendFailure::UNKNOWN, new RuntimeException('x')));
        $this->assertStringContainsString('não reinicie a sessão', SendFailure::reason(SendFailure::RATE_LIMIT, new RuntimeException('x')));
        $this->assertSame('recipient is not on WhatsApp', SendFailure::reason(SendFailure::REFUSED, new WahaRequestException(500, 'recipient is not on WhatsApp')));
        $this->assertStringContainsString('24 h', SendFailure::reason(SendFailure::EXPIRED, new RuntimeException('x')));
        $this->assertSame(
            'Não foi enviada: o atendimento foi encerrado antes de a mensagem automática sair.',
            SendFailure::reason(SendFailure::CANCELLED, new RuntimeException('x')),
        );
    }

    public function test_motivo_de_recusa_vai_ate_250_caracteres(): void
    {
        $this->assertSame('', SendFailure::reason(SendFailure::REFUSED));
        $this->assertSame(str_repeat('a', 250), SendFailure::reason(SendFailure::REFUSED, new WahaRequestException(500, str_repeat('a', 250))));
        $this->assertSame(str_repeat('a', 250).'...', SendFailure::reason(SendFailure::REFUSED, new WahaRequestException(500, str_repeat('a', 251))));
    }

    /** @return array<string, array{?string, ?string, ?string}> */
    public static function screenCases(): array
    {
        $semWhatsapp = 'Este número não tem WhatsApp ou mudou. Corrija o número na ficha do contato e reenvie.';

        return [
            'sem WhatsApp em maiúsculas' => [SendFailure::REFUSED, 'WAHA respondeu 500: NOT ON WHATSAPP', $semWhatsapp],
            'incidente 226' => [SendFailure::REFUSED, 'WAHA respondeu 500: 2 UNKNOWN: recipient is not on WhatsApp: no LID found for 5534998688259@s.whatsapp.net from server', $semWhatsapp],
            'sem LID' => [SendFailure::REFUSED, 'WAHA respondeu 500: no LID found for 1@s.whatsapp.net', $semWhatsapp],
            '422 inexistente no strict' => [SendFailure::REFUSED, 'WAHA respondeu 422: The number 5534998688259 does not exist on WhatsApp', $semWhatsapp],
            'strict do WAHA (texto real)' => [SendFailure::REFUSED, "WAHA respondeu 422: Phone number '5534998688259@c.us' does not exist on WhatsApp.", $semWhatsapp],
            'sem codigo (mensagem antiga)' => [null, 'WAHA respondeu 500: recipient is not on WhatsApp: no LID found for 1@s.whatsapp.net', $semWhatsapp],
            'recusa generica' => [SendFailure::REFUSED, 'WAHA respondeu 422: chatId must be a string', 'O WhatsApp recusou o envio. Tente reenviar; se continuar, avise o administrador.'],
            'arquivo sumido (ja em portugues)' => [SendFailure::REFUSED, 'O arquivo deste anexo não está mais disponível no servidor. Envie-o de novo.', 'O arquivo deste anexo não está mais disponível no servidor. Envie-o de novo.'],
            'limite (ja em portugues)' => [SendFailure::RATE_LIMIT, 'Limite do WhatsApp (463/475): x', 'Limite do WhatsApp (463/475): x'],
            'sem motivo' => [SendFailure::REFUSED, null, null],
        ];
    }

    #[DataProvider('screenCases')]
    public function test_motivo_na_tela_em_portugues(?string $code, ?string $reason, ?string $expected): void
    {
        $this->assertSame($expected, SendFailure::forScreen($reason));
    }

    public function test_so_nao_confirma_antes_de_reenviar_o_que_certamente_nao_saiu_ou_expirou(): void
    {
        $this->assertSame('safe', SendFailure::resend(SendFailure::EXPIRED));
        $this->assertSame('confirm', SendFailure::resend(SendFailure::UNKNOWN));
        $this->assertSame('confirm', SendFailure::resend(SendFailure::REFUSED));
        $this->assertSame('none', SendFailure::resend(SendFailure::RATE_LIMIT));
        $this->assertSame('confirm', SendFailure::resend(null));
    }
}
