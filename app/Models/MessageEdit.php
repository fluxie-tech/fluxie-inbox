<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma versão anterior de uma mensagem editada pelo cliente (ou pelo celular da empresa).
 *
 * @property int $id
 * @property int $message_id
 * @property string $previous_body
 * @property CarbonImmutable $edited_at
 * @property string|null $action_id
 */
#[Fillable(['message_id', 'previous_body', 'edited_at', 'action_id'])]
class MessageEdit extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }
}
