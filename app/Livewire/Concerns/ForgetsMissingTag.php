<?php

namespace App\Livewire\Concerns;

use App\Enums\TagScope;
use App\Models\Tag;
use Livewire\Attributes\On;

/**
 * Filtro por etiqueta (`$tagId`, ligado à URL) que não fica preso numa etiqueta apagada: o seletor volta a "Todas" e a lista
 * também. Vale ao abrir (URL guardada) e quando as etiquetas mudam em Configurações.
 */
trait ForgetsMissingTag
{
    /** Escopo que o filtro aceita; `null` aceita qualquer etiqueta. */
    private function filterTagScope(): ?TagScope
    {
        return null;
    }

    private function forgetMissingTag(): void
    {
        if ($this->tagId === null) {
            return;
        }

        $scope = $this->filterTagScope();
        $tags = Tag::query()->whereKey($this->tagId);

        if ($scope !== null) {
            $tags->where('scope', $scope->value);
        }

        $exists = $tags->exists();

        if (! $exists) {
            $this->tagId = null;
        }
    }

    #[On('echo-private:inbox,.tags.changed')]
    public function tagsChanged(): void
    {
        $this->forgetMissingTag();
    }
}
