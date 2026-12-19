<?php

namespace App\Support;

use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Support\HtmlString;

use function array_filter;
use function array_map;
use function implode;
use function is_array;
use function preg_quote;
use function preg_replace;
use function strlen;
use function usort;

/** O corpo da nota em HTML: o texto é escapado primeiro (WhatsAppText) e só depois o `@Nome` de quem foi mencionado ganha destaque. */
final class NoteBody
{
    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function namesOf(array $ids): array
    {
        return $ids === [] ? [] : User::query()->whereKey($ids)->get(['name'])->map(fn (User $u): string => $u->name)->all();
    }

    public static function html(TicketNote $note): HtmlString
    {
        $html = WhatsAppText::html($note->body)->toHtml();
        // Os nomes já vêm junto das notas da página (ver TranscriptQuery); sem isso, uma consulta só para esta nota.
        $loaded = $note->relationLoaded('mentionedNames') ? $note->getRelation('mentionedNames') : null;
        $names = array_map(fn (string $n): string => e($n), is_array($loaded) ? array_filter($loaded, 'is_string') : self::namesOf($note->mentions ?? []));

        if ($names === []) {
            return new HtmlString($html);
        }

        // shortcut: nome com `*`, `_` ou `~` nas pontas perde o destaque (o WhatsAppText roda antes); subir com marcador opaco se alguém reclamar.
        // Nome mais longo primeiro: "@Ana Maria" não pode virar "@Ana" + " Maria".
        usort($names, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $pattern = '/(?<![\p{L}\p{N}])@('.implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), $names)).')(?![\p{L}\p{N}])/u';

        return new HtmlString(preg_replace($pattern, '<span data-mention class="rounded bg-accent-soft px-0.5 font-medium text-accent-content">$0</span>', $html) ?? $html);
    }
}
