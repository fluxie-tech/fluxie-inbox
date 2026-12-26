<?php

namespace Tests\Unit;

use App\Services\Inbox\MessageActionFailed;
use App\Services\Waha\WahaRequestException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MessageActionFailedTest extends TestCase
{
    private const NAO_ENCONTRADA = 'Mensagem não encontrada no WhatsApp.';

    private const RECUSOU = 'O WhatsApp recusou a ação (talvez a mensagem esteja fora do prazo).';

    private const SEM_RESPOSTA = 'O WhatsApp não respondeu agora. Tente de novo em instantes.';

    /** @return array<string, array{int, string}> código HTTP do WAHA, motivo que a tela mostra */
    public static function codigos(): array
    {
        return [
            '400 é recusa' => [400, self::RECUSOU],
            '404 não encontrada' => [404, self::NAO_ENCONTRADA],
            '500 é queda do WAHA' => [500, self::SEM_RESPOSTA],
        ];
    }

    #[DataProvider('codigos')]
    public function test_o_codigo_do_waha_vira_o_motivo_em_portugues(int $status, string $motivo): void
    {
        $origem = new WahaRequestException($status, 'detalhe técnico');

        $falha = MessageActionFailed::fromWaha($origem);

        $this->assertSame($motivo, $falha->getMessage());
        $this->assertSame($origem, $falha->getPrevious());
    }
}
