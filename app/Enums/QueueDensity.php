<?php

namespace App\Enums;

/** Quanto cabe da fila de conversas na tela: o card compacto some com a prévia da mensagem. */
enum QueueDensity: string
{
    case COMPACTO = 'compacto';
    case CONFORTAVEL = 'confortavel';
}
