<?php

namespace App\Services\Bot;

use RuntimeException;

use function implode;

/** O grafo não pode ser publicado; `$errors` traz uma mensagem por problema, começando pelo id do bloco. */
final class InvalidFlowException extends RuntimeException
{
    /** @param  list<string>  $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('A automação tem erros: '.implode(' ', $errors));
    }
}
