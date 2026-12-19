<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

use function mb_strtolower;

/** Listas de etiquetas como as telas as mostram. */
final class TagList
{
    /**
     * As etiquetas em ordem alfabética sem diferenciar acento nem caixa (o banco ordena pela collation dele, que muda de
     * instalação para instalação: "Ágil" cairia depois de "Zebra" numa collation C).
     *
     * @param  Collection<int, Tag>  $tags
     * @return Collection<int, Tag>
     */
    public static function sortedByName(Collection $tags): Collection
    {
        return $tags->sortBy(fn (Tag $tag): string => Str::ascii(mb_strtolower($tag->name)), SORT_STRING)->values();
    }

    /**
     * O que a tela mostra de cada etiqueta (id, nome, cor): base das assinaturas que decidem se há o que redesenhar.
     *
     * @param  Collection<int, Tag>  $tags
     * @return array<int, array{int, string, string}>
     */
    public static function visible(Collection $tags): array
    {
        return $tags->map(fn (Tag $tag): array => [$tag->id, $tag->name, $tag->color->value])->values()->all();
    }
}
