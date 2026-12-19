<?php

namespace App\Enums;

use function is_numeric;

enum DeliveryStatus: string
{
    /** Aguardando a conexão do WhatsApp: nada saiu ainda, e a caixa de saída envia quando a sessão voltar. */
    case QUEUED = 'queued';
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case READ = 'read';
    case FAILED = 'failed';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const RANKS = [
        'queued' => 0,
        'sent' => 1,
        'delivered' => 2,
        'read' => 3,
        'failed' => 0,
    ];

    /** O código `ack` do WAHA: -1 falhou, 1 enviado, 2 entregue, 3 lido, 4 reproduzido; 0 e demais não dizem nada. */
    public static function fromAck(mixed $code): ?self
    {
        return match (is_numeric($code) ? (int) $code : null) {
            -1 => self::FAILED,
            1 => self::SENT,
            2 => self::DELIVERED,
            3, 4 => self::READ,
            default => null,
        };
    }

    /** Posição na progressão de entrega; falha fica fora dela. */
    public function rank(): int
    {
        return self::RANKS[$this->value];
    }
}
