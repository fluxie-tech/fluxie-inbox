<?php

namespace App\Livewire\Concerns;

use App\Models\Tag;
use Livewire\Attributes\On;

/**
 * Filtro por etiqueta (`$tagId`, ligado à URL) que não fica preso numa etiqueta apagada: o seletor volta a "Todas" e a lista
 * também. Vale ao abrir (URL guardada) e quando as etiquetas mudam em Configurações. Quem usa diz em `FILTER_SCOPES` de quem são
 * as etiquetas que o filtro aceita.
 */
trait ForgetsMissingTag
{
    private function forgetMissingTag(): void
    {
        if ($this->tagId === null) {
            return;
        }

        if (Tag::query()->whereKey($this->tagId)->whereIn('scope', self::FILTER_SCOPES)->doesntExist()) {
            $this->tagId = null;
        }
    }

    #[On('echo-private:inbox,.tags.changed')]
    public function tagsChanged(): void
    {
        $this->forgetMissingTag();
    }
}
