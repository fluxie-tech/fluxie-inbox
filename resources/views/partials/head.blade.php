<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />

@php
    // "(N) " na frente: as conversas com selo de não lidas (decisão 6); some com zero. O resources/js/tab-title.js o mantém ao vivo.
    // Acesso e erros (`$semFila`) não carregam nada da Fila: sem contador no título e sem o módulo de alertas.
    $unread = ! ($semFila ?? false) && auth()->user() ? app(\App\Support\SidebarState::class)->unread(auth()->user()) : 0;
@endphp
<title>
    {{ $unread > 0 ? '('.($unread > 99 ? '99+' : $unread).') ' : '' }}{{ filled($title ?? null) ? $title.' · '.\App\Settings\CompanySettings::name() : \App\Settings\CompanySettings::name() }}
</title>

<meta name="description" content="Atendimento via WhatsApp da {{ \App\Settings\CompanySettings::name() }}">

<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="{{ \App\Settings\CompanySettings::accentPalette()->themeColor() }}" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0D131D" media="(prefers-color-scheme: dark)">

<meta name="reverb-key" content="{{ config('broadcasting.connections.reverb.key') }}">
<meta name="reverb-url" content="{{ config('broadcasting.connections.reverb.public_url') }}">
@if (($appVersion = \App\Support\AssetVersion::current()) !== null)
    <meta name="app-version" content="{{ $appVersion }}">
@endif

@fonts

@fluxAppearance

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- shortcut: fora do app.css porque o lightningcss 1.33 (minificação do build) não conhece o pseudo-elemento e avisa a cada build; volta para o app.css, ao lado do .vt-talk-list, quando ele conhecer. Corta a bolha que anima dentro da conversa (view-transition-group: contain, só no Chromium). --}}
<style>::view-transition-group-children(talk-list) { overflow: clip; }</style>
@stack('head')

@if (auth()->check() && ! ($semFila ?? false))
    {{-- O servidor entrega as preferências; o módulo de alertas decide no navegador (resources/js/alerts.js). --}}
    <meta name="alert-user" content="{{ auth()->id() }}">
    <meta name="alert-settings" content="{{ json_encode(auth()->user()->alertSettings()->toArray(), JSON_THROW_ON_ERROR) }}">
@endif
