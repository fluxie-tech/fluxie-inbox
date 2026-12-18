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

    public function label(): string
    {
        return match ($this) {
            self::ATIVO => 'Ativo',
            self::FORA_DO_MENU => 'Fora do menu',
            self::DESATIVADO => 'Desativado',
        };
    }

    /** Tom do selo (`x-status-badge`): neutral, bot, ok, warn, danger ou accent. Sem `default`: caso novo precisa de tom. */
    public function tone(): string
    {
        return match ($this) {
            self::ATIVO => 'ok',
            self::FORA_DO_MENU => 'bot',
            self::DESATIVADO => 'neutral',
        };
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
