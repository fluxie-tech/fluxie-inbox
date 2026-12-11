@php
    $reset = $state['kind'] === 'reset';
    $back = $reset ? route('instalar') : route('configuracoes.backups');
    $status = $state['status'];
    $stage = app(\App\Services\Backup\Restore\RestoreProgress::class)->stage($state);
    $filled = $stage === null ? 0 : ($status === 'done' ? $stage['total'] : $stage['done']);
    // Mesma regra de resources/js/restore-stage.js (view): concluída, só a barra e o resultado; o número lido é o das etapas feitas.
    $heading = in_array($status, ['running', 'failed'], true) ? $state['title'] : ($reset ? 'Zerar o sistema' : 'Restauração do banco');
    $barText = $stage === null ? '' : ($status === 'done' ? 'Concluído' : $filled.' de '.$stage['total'].' etapas feitas. '.($status === 'failed' ? 'Falhou em' : 'Agora').': '.$stage['label']);
@endphp
<!DOCTYPE html>
{{-- Sem `CompanySettings`, `@auth` ou qualquer consulta ao banco: esta página precisa abrir durante a troca do banco. A marca é o app.name (a da empresa está no banco). --}}
<html lang="pt-BR">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>{{ $reset ? 'Zerar o sistema' : 'Restauração do banco' }} · {{ config('app.name') }}</title>
        <link rel="icon" href="/favicon.ico" sizes="48x48">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/site.webmanifest">
        <meta name="theme-color" content="#1763D1" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0D131D" media="(prefers-color-scheme: dark)">
        <meta name="restore-state-url" content="{{ route('restauracao.estado') }}">
        <meta name="restore-done-url" content="{{ $back }}">
        @fonts
        @fluxAppearance
        @vite(['resources/css/app.css', 'resources/js/restore-progress.js'])
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        {{-- Mesmo visual do layout de Acesso (layouts/auth/simple), como as páginas de erro: sem Livewire e sem banco. --}}
        <main data-restore-progress class="flex min-h-svh flex-col items-center gap-8 px-4 py-8 sm:py-12">
            <div class="flex w-full max-w-[400px] flex-col gap-6">
                <div class="flex flex-col items-center gap-3 self-center">
                    <x-avatar :name="config('app.name')" shape="rounded" size="lg" single accent decorative />
                    <span class="text-base font-semibold tracking-tight">{{ config('app.name') }}</span>
                </div>

                <div class="w-full sm:rounded-xl sm:border sm:border-line sm:bg-surface sm:p-8 sm:shadow-xs">
                    <div class="flex flex-col gap-5">
                        <h1 data-title class="text-center text-lg font-semibold">{{ $heading }}</h1>

                        <div data-stage-box class="flex flex-col gap-3" {{ $stage === null ? 'hidden' : '' }}>
                            <div data-stage-live aria-live="polite" aria-atomic="true" class="flex flex-col gap-0.5" {{ $stage === null || $status === 'done' ? 'hidden' : '' }}>
                                <p data-stage-count class="text-xs text-ink-3">{{ $stage !== null && $status !== 'done' ? 'Etapa · '.$stage['current'].' de '.$stage['total'] : '' }}</p>
                                <p data-stage-label class="text-sm font-medium text-ink">{{ $stage !== null && $status !== 'done' ? $stage['label'] : '' }}</p>
                            </div>
                            <div data-bar role="progressbar" aria-label="Andamento" aria-valuemin="0" aria-valuemax="{{ $stage['total'] ?? 0 }}" aria-valuenow="{{ $filled }}" aria-valuetext="{{ $barText }}" class="h-2 overflow-hidden rounded-full bg-line">
                                <div data-bar-fill class="h-full rounded-full transition-[width] duration-300 motion-reduce:transition-none {{ match ($status) { 'done' => 'bg-ok', 'failed' => 'bg-danger', default => 'bg-accent' } }}" style="width: {{ $stage === null ? 0 : round($filled / $stage['total'] * 100) }}%"></div>
                            </div>
                        </div>

                        @if ($status === 'running')
                            <p data-warning class="text-center text-xs text-ink-2">Não feche esta página até terminar.</p>
                        @endif

                        <p data-idle class="text-center text-sm text-ink-2" {{ $status !== 'idle' ? 'hidden' : '' }}>Nenhuma restauração em andamento.</p>

                        <div data-ok role="status" class="flex items-start gap-2 rounded-lg bg-ok-soft px-3 py-2 text-sm text-ok" {{ $status !== 'done' ? 'hidden' : '' }}>
                            <flux:icon.check-circle variant="mini" class="mt-0.5 shrink-0" />
                            <div class="flex flex-col gap-1">
                                <p class="font-medium">{{ $reset ? 'Sistema zerado' : 'Restauração concluída' }}</p>
                                <p data-ok-message>{{ $status === 'done' ? $state['message'] : '' }}</p>
                                <p>Você será levado de volta em instantes.</p>
                            </div>
                        </div>

                        <div data-failed role="alert" class="flex items-start gap-2 rounded-lg bg-danger-soft px-3 py-2 text-sm text-danger" {{ $status !== 'failed' ? 'hidden' : '' }}>
                            <flux:icon.exclamation-circle variant="mini" class="mt-0.5 shrink-0" />
                            <div class="flex flex-col gap-1">
                                <p class="font-medium">{{ $reset ? 'O zerar não terminou' : 'A restauração não terminou' }}</p>
                                <p data-failed-message>{{ $status === 'failed' ? $state['message'] : '' }}</p>
                                <p>{{ $reset ? 'Siga a orientação acima. Se precisar, volte para o início.' : 'Volte para o Backup do banco, confira o motivo e tente de novo.' }}</p>
                            </div>
                        </div>

                        <flux:button data-back href="{{ $back }}" variant="primary" class="w-full" :hidden="$status === 'running'">{{ $reset ? 'Voltar para o início' : 'Voltar para o Backup do banco' }}</flux:button>
                    </div>
                </div>
            </div>
        </main>
    </body>
</html>
