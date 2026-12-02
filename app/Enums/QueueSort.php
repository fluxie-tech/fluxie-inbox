<?php

namespace App\Enums;

/** Ordem da Fila por pessoa: quem espera primeiro, ou quem o cliente escreveu por último. */
enum QueueSort: string
{
    case URGENTE = 'urgente';
    case RECENTE = 'recente';

    public function label(): string
    {
        return match ($this) {
            self::URGENTE => 'Mais urgente',
            self::RECENTE => 'Mais recente',
        };
    }

    public function other(): self
    {
        return $this === self::URGENTE ? self::RECENTE : self::URGENTE;
    }
}
