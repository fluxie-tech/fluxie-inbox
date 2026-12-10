<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Há quanto tempo, curto para o card da fila, no mesmo texto que o navegador escreve depois (`resources/js/relative-time.js`):
 * "agora", "12 min", "3 h", "2 d". Igual de propósito: sem isso o card troca de texto ao carregar. A tabela de casos é a de
 * `tests/Fixtures/wait-label.json`, lida pelos testes dos dois lados.
 */
final class WaitLabel
{
    /** A linha do cabeçalho da conversa: "Espera 13 min · SLA 15 min" (sem prazo de SLA agendado, só a espera). */
    public static function header(CarbonInterface $since, CarbonInterface $now, ?int $slaMinutes): string
    {
        return 'Espera '.self::narrow($since, $now).($slaMinutes === null ? '' : " · SLA {$slaMinutes} min");
    }

    public static function narrow(CarbonInterface $since, CarbonInterface $now): string
    {
        $seconds = (int) max(0, round($since->diffInSeconds($now, false)));

        return match (true) {
            $seconds >= 86400 => intdiv($seconds, 86400).' d',
            $seconds >= 3600 => intdiv($seconds, 3600).' h',
            $seconds >= 60 => intdiv($seconds, 60).' min',
            default => 'agora',
        };
    }
}
