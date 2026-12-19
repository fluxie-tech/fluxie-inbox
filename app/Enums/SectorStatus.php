<?php

namespace App\Enums;

use function array_filter;
use function array_map;
use function array_values;

enum SectorStatus: string
{
    case ATIVO = 'ativo';
    case FORA_DO_MENU = 'fora_do_menu';
    case DESATIVADO = 'desativado';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'ativo' => 'Ativo',
        'fora_do_menu' => 'Fora do menu',
        'desativado' => 'Desativado',
    ];

    private const TONES = [
        'ativo' => 'ok',
        'fora_do_menu' => 'bot',
        'desativado' => 'neutral',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    /** Tom do selo (`x-status-badge`): neutral, bot, ok, warn, danger ou accent. Sem `default`: caso novo precisa de tom. */
    public function tone(): string
    {
        return self::TONES[$this->value];
    }

    public function receivesTickets(): bool
    {
        return $this !== self::DESATIVADO;
    }

    /** @return list<string> */
    public static function receiving(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->receivesTickets()),
        ));
    }
}
