<?php

namespace App\Support;

use Carbon\CarbonInterface;

use function intdiv;
use function max;
use function round;

/**
 * Há quanto tempo, curto para o card da fila, no mesmo texto que o navegador escreve depois (`resources/js/relative-time.js`):
 * "agora", "12 min", "3 h", "2 d". Igual de propósito: sem isso o card troca de texto ao carregar. A tabela de casos é a de
 * `tests/Fixtures/wait-label.json`, lida pelos testes dos dois lados.
 */
final class WaitLabel
{
    /** O fim da linha do cabeçalho da conversa: "Espera 13 min · SLA 15 min". O prazo vem aqui; sem prazo de SLA agendado, nada. */
    public static function slaSuffix(?int $slaMinutes): string
    {
        return $slaMinutes === null ? '' : " · SLA {$slaMinutes} min";
    }

    /** Da abertura ao encerramento no mesmo formato ("12 min", "5 h", "4 d"); menos de um minuto é "< 1 min". Vazio se ainda não encerrou. */
    public static function duration(CarbonInterface $opened, ?CarbonInterface $closed): string
    {
        if ($closed === null) {
            return '';
        }

        $label = self::narrow($opened, $closed);

        return $label === 'agora' ? '< 1 min' : $label;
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
