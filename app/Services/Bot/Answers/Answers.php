<?php

namespace App\Services\Bot\Answers;

use function preg_split;
use function trim;

/** Escolhe o tipo de resposta pelo nome gravado no bloco Pergunta (`validacao`). Nome desconhecido vale o texto aparado. */
final class Answers
{
    public static function parse(string $kind, string $text): ?string
    {
        $answer = match ($kind) {
            'cnpj' => new Cnpj,
            'cpf' => new Cpf,
            'cep' => new Cep,
            'telefone' => new Telefone,
            'data' => new Data,
            'email' => new Email,
            'numero' => new Numero,
            default => null,
        };

        // Número solto numa frase é ambíguo ("são 2 notas, a 123"): só o texto inteiro ou uma linha valem.
        return $answer !== null ? self::find($answer, $text, words: ! $answer instanceof Numero) : trim($text);
    }

    /**
     * O texto inteiro, senão cada linha (cliente cujo sistema acrescenta assinatura), senão cada palavra ("meu cnpj é ..."):
     * vale o primeiro pedaço que é um valor válido.
     */
    private static function find(Answer $answer, string $text, bool $words): ?string
    {
        foreach ([[$text], preg_split('/\R/u', $text) ?: [], $words ? (preg_split('/\s+/u', $text) ?: []) : []] as $pieces) {
            foreach ($pieces as $piece) {
                $value = $answer->parse(trim($piece));

                if ($value !== null) {
                    return $value;
                }
            }
        }

        return null;
    }

    /** @return list<string> os tipos que passam por aqui (o editor oferece estes além de texto) */
    public static function kinds(): array
    {
        return ['cnpj', 'cpf', 'cep', 'telefone', 'data', 'email', 'numero'];
    }
}
