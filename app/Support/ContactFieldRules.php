<?php

namespace App\Support;

use App\Rules\NoControlChars;
use Closure;

use function in_array;
use function is_string;
use function parse_url;
use function trim;

/** Regras dos campos editáveis do contato: valem para a ficha (`ContactForm`) e para o que vem do Google (`GoogleToContact`). */
final class ContactFieldRules
{
    public const MAX_URLS = 5;

    /**
     * @return array<string, mixed> por chave do formulário (`jobTitle`, `urls.*`)
     */
    public static function all(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', new NoControlChars],
            'nickname' => ['nullable', 'string', 'max:120', new NoControlChars],
            'phone2' => ['nullable', 'string', 'max:32', new NoControlChars],
            'email' => ['nullable', 'email', 'max:255', new NoControlChars],
            'company' => ['nullable', 'string', 'max:120', new NoControlChars],
            'jobTitle' => ['nullable', 'string', 'max:120', new NoControlChars],
            'address' => ['nullable', 'string', 'max:500', new NoControlChars(allowNewlines: true)],
            'notes' => ['nullable', 'string', 'max:4000', new NoControlChars(allowNewlines: true)],
            'birthday' => ['nullable', 'date_format:Y-m-d'],
            'urls' => ['array', 'max:'.self::MAX_URLS],
            'urls.*' => ['nullable', 'string', 'max:2048', new NoControlChars, fn (string $attribute, mixed $value, Closure $fail) => self::plainWebAddress($attribute, $value, $fail)],
        ];
    }

    /**
     * Só http(s), sem usuário e senha na URL. A assinatura da regra em closure traz o atributo.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    private static function plainWebAddress(string $attribute, mixed $value, Closure $fail): void
    {
        // Texto vazio ou só espaços nem chega aqui: o Validator pula as regras que não são implícitas.
        if (! is_string($value)) {
            return;
        }

        $parts = parse_url(trim($value));

        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            $fail('Endereço de site inválido: use http:// ou https:// e sem usuário e senha.');
        }
    }
}
