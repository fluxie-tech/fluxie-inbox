<?php

namespace App\Enums;

/** Ordem da Fila por pessoa: quem espera primeiro, ou quem o cliente escreveu por último. */
enum QueueSort: string
{
    case URGENTE = 'urgente';
    case RECENTE = 'recente';
}
