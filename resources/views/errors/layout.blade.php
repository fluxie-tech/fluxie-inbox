@php
    // A página de erro não pode depender do banco (o 500 com o banco fora tem de abrir): a marca da empresa é lida
    // dentro de um try e, se falhar (ou durante uma restauração, quando o banco está sendo trocado), cai no app.name com monograma.
    $marca = config('app.name');
    $logo = null;
    $accent = \App\Enums\AccentPalette::OCEANO;

    // Erro de banco (consulta, PDO ou conexão perdida): nem tenta ler a marca, para não esperar o timeout de conexão de novo.
    $erroDeBanco = false;
    for ($e = $exception ?? null; $e; $e = $e->getPrevious()) {
        if ($e instanceof \PDOException || $e instanceof \Illuminate\Database\LostConnectionException) {
            $erroDeBanco = true;
            break;
        }
    }

    if (! $erroDeBanco && ! View::hasSection('sem_banco')) {
        try {
            $marca = \App\Settings\CompanySettings::name();
            $logo = \App\Settings\CompanySettings::logoUrl();
            $accent = \App\Settings\CompanySettings::accentPalette();
        } catch (\Throwable) {
            $marca = config('app.name');
            $logo = null;
            $accent = \App\Enums\AccentPalette::OCEANO;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="pt-BR" data-accent="{{ $accent->value }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        @yield('head')
        <title>@yield('title') · {{ $marca }}</title>
        <link rel="icon" href="/favicon.ico" sizes="48x48">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/site.webmanifest">
        <meta name="theme-color" content="{{ $accent->themeColor() }}" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0D131D" media="(prefers-color-scheme: dark)">
        @fonts
        @fluxAppearance
        @vite('resources/css/app.css')
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        {{-- Mesmo visual do layout de Acesso (layouts/auth/simple), sem `partials.head`, sem Livewire e sem banco. --}}
        <main class="flex min-h-svh flex-col items-center gap-8 px-4 py-8 sm:py-12">
            <div class="flex w-full max-w-[400px] flex-col gap-6">
                <div class="flex flex-col items-center gap-3 self-center">
                    <x-avatar :src="$logo" :name="$marca" shape="rounded" size="lg" single accent decorative />
                    <span class="text-base font-semibold tracking-tight">{{ $marca }}</span>
                </div>

                <div class="w-full sm:rounded-xl sm:border sm:border-line sm:bg-surface sm:p-8 sm:shadow-xs">
                    <div class="flex flex-col items-center gap-4 text-center">
                        {{-- Dois balões de conversa, o da direita com o contorno interrompido (quebrado). --}}
                        <svg viewBox="0 0 120 80" class="h-20 w-30 text-ink-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M14 14h46a8 8 0 0 1 8 8v20a8 8 0 0 1-8 8H34l-12 10V50h-8a8 8 0 0 1-8-8V22a8 8 0 0 1 8-8Z" class="text-accent" />
                            <path d="M78 34h28a8 8 0 0 1 8 8v16a8 8 0 0 1-8 8h-6v10L88 66h-10" stroke-dasharray="4 6" />
                            <path d="M84 20l-5 7 7 3-5 8" class="text-danger" />
                        </svg>

                        <div class="flex flex-col gap-2">
                            <h1 class="text-lg font-semibold">@yield('title')</h1>
                            <p class="text-sm text-ink-2">@yield('message')</p>
                        </div>

                        @hasSection('action_href')
                            <flux:button variant="primary" href="{{ View::yieldContent('action_href') }}" class="mt-2 w-full">@yield('action_label')</flux:button>
                        @endif

                        @hasSection('code')
                            <p class="font-mono text-xs text-ink-3">Erro @yield('code')</p>
                        @endif
                    </div>
                </div>
            </div>
        </main>
    </body>
</html>
