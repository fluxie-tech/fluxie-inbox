<?php

namespace App\Support;

use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Support\HtmlString;

/** O corpo da nota em HTML: o texto é escapado primeiro (WhatsAppText) e só depois o `@Nome` de quem foi mencionado ganha destaque. */
final class NoteBody
{
    public static function html(TicketNote $note): HtmlString
    {
        $html = (string) WhatsAppText::html($note->body);
        $names = ($note->mentions ?? []) === [] ? [] : User::query()->whereKey($note->mentions)->get()->map(fn (User $u): string => e($u->name))->all();

        if ($names === []) {
            return new HtmlString($html);
        }

        // Nome mais longo primeiro: "@Ana Maria" não pode virar "@Ana" + " Maria".
        usort($names, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $pattern = '/@('.implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), $names)).')(?![\p{L}\p{N}])/u';

        return new HtmlString(preg_replace($pattern, '<span data-mention class="rounded bg-accent-soft px-0.5 font-medium text-accent">$0</span>', $html) ?? $html);
    }
}
