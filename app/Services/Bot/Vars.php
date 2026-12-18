<?php

namespace App\Services\Bot;

use Closure;

use function array_key_exists;
use function preg_replace_callback;
use function strtolower;

/** Troca `{{chave}}` pelo valor conhecido; chave desconhecida fica como está. Uma passada só: o valor inserido não é reinterpretado. */
final class Vars
{
    /** As variáveis que o bot sempre resolve (`BotRun::vars()`), com a descrição que o editor mostra no "Inserir variável". */
    public const BUILTIN = [
        'nome' => 'Nome do contato',
        'empresa' => 'Nome da empresa',
        'protocolo' => 'Protocolo do atendimento',
        'setor' => 'Setor escolhido',
        'horario' => 'Horário de funcionamento',
        'proximo_horario' => 'Próxima abertura',
        'espera' => 'Tempo de espera do setor',
    ];

    /** Degraus do `{{espera}}` em segundos: arredonda para cima, para nunca prometer menos que a mediana. */
    private const WAIT_STEPS = [60 => 'cerca de 1 min', 300 => 'cerca de 5 min', 600 => 'cerca de 10 min', 900 => 'cerca de 15 min', 1800 => 'cerca de 30 min', 3600 => 'cerca de 1 hora'];

    /** O texto de `{{espera}}`: fechado diz quando abre (o número é ignorado), aberto sem dados diz "em breve". */
    public static function wait(?int $seconds, bool $open, string $nextOpening): string
    {
        if (! $open) {
            return $nextOpening !== '' ? "a partir de {$nextOpening}" : 'em breve';
        }

        if ($seconds === null) {
            return 'em breve';
        }

        foreach (self::WAIT_STEPS as $limit => $label) {
            if ($seconds <= $limit) {
                return $label;
            }
        }

        return 'mais de 1 hora';
    }

    /** @param  array<string, string|int|Closure(): string>  $vars  valores `Closure` só são calculados quando usados */
    public static function render(string $template, array $vars): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function (array $m) use ($vars): string {
            $key = strtolower($m[1]);

            if (! array_key_exists($key, $vars)) {
                return $m[0];
            }

            $value = $vars[$key];

            return (string) ($value instanceof Closure ? $value() : $value);
        }, $template);
    }
}
