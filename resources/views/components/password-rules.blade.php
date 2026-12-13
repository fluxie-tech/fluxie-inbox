@props(['for', 'field' => 'password', 'hideWhenBlank' => false, 'attempt' => 0])

{{-- Requisitos da senha ao vivo (resources/js/password-rules-ui.js lê o campo `for`). O servidor continua validando; o erro dele ocupa o lugar da lista, na mesma célula, sem mexer na altura. A `wire:key` leva o contador de tentativas de envio (`attempt`): cada envio recusado refaz o componente e o erro volta mesmo que seja o mesmo texto; outros renders (busca, foto, tabela) mantêm o nó e o erro não se repete para o leitor de tela. --}}
@php
    $labels = [
        'min' => fn ($min) => "Pelo menos {$min} caracteres",
        'mixedCase' => fn () => 'Letras maiúsculas e minúsculas',
        'letters' => fn () => 'Pelo menos uma letra',
        'numbers' => fn () => 'Pelo menos um número',
        'symbols' => fn () => 'Pelo menos um símbolo',
    ];
    $rules = \App\Support\PasswordRequirements::current();
    $error = $errors->first($field);
    $total = count($rules);
@endphp
<div
    wire:key="password-rules-{{ $field }}-{{ $hideWhenBlank ? 'blank-hides' : 'always' }}-{{ $error !== '' ? $attempt : 'ok' }}"
    x-data="passwordRules"
    x-show="visible"
    x-bind:data-error="errorFlag"
    data-hide-when-blank="{{ $hideWhenBlank ? 'true' : 'false' }}"
    data-for="{{ $for }}"
    data-rules='@json($rules)'
    data-has-error="{{ $error !== '' ? 'true' : 'false' }}"
    {{ $attributes->class('group grid min-h-10 content-start text-sm') }}
>
    <p class="sr-only" role="status" aria-live="polite" aria-atomic="true" x-ref="status" x-text="announced">0 de {{ $total }} {{ $total === 1 ? 'requisito atendido' : 'requisitos atendidos' }}</p>

    <ul id="{{ $for }}-rules" class="col-start-1 row-start-1 grid gap-1 transition-[opacity,visibility] duration-(--duration-fast) group-data-[error]:invisible group-data-[error]:opacity-0" aria-label="Requisitos da senha">
        @foreach ($rules as $key => $value)
            <li class="group/rule flex items-center gap-2 text-ink-3 data-[met]:text-ink" data-rule="{{ $key }}" x-bind:data-met="isMet('{{ $key }}')">
                <span class="grid size-4 shrink-0 place-items-center rounded-full border border-line-strong text-ok transition-colors duration-(--duration-fast) group-data-[met]/rule:border-ok group-data-[met]/rule:bg-ok-soft" aria-hidden="true">
                    <flux:icon.check variant="micro" class="size-3 scale-50 opacity-0 transition-[opacity,scale] duration-(--duration-fast) ease-(--ease-spring) group-data-[met]/rule:scale-100 group-data-[met]/rule:opacity-100" />
                </span>
                <span>{{ $labels[$key]($value) }}<span class="sr-only group-data-[met]/rule:not-sr-only"> (atendido)</span></span>
            </li>
        @endforeach
    </ul>

    @if ($error !== '')
        <p id="{{ $for }}-error" role="alert" class="col-start-1 row-start-1 flex items-start gap-2 text-danger transition-[opacity,visibility] duration-(--duration-fast) group-not-data-[error]:invisible group-not-data-[error]:opacity-0">
            <flux:icon.exclamation-circle variant="micro" class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
