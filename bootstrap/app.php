<?php

use App\Http\Middleware\AddAssetVersionHeader;
use App\Http\Middleware\LogoutInactiveUser;
use App\Http\Middleware\RedirectToSetup;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // O Coolify expõe o app atrás do proxy/Traefik dele. Sem confiar no proxy, o Laravel
        // acha que o request chegou por HTTP: gera URLs http://, marca cookie como inseguro e
        // o redirect pós-login volta para http. Só as faixas privadas da rede Docker, onde fica o Traefik, são
        // confiáveis: quem chegar direto ao container não falsifica o próprio IP, que alimenta o limite do login.
        // Literal aqui porque a configuração ainda não existe quando este callback roda.
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7']);

        // Global (não só `web`): as respostas de erro e as rotas fora do grupo `web` também levam os cabeçalhos.
        $middleware->append(SecurityHeaders::class);

        // AuthenticateSession: trocar a senha derruba as sessões dos outros aparelhos (vale para qualquer driver, inclusive o Redis).
        // No grupo `web` (e não por rota) para valer também no /livewire/update.
        $middleware->web(append: [RedirectToSetup::class, AddAssetVersionHeader::class, AuthenticateSession::class, LogoutInactiveUser::class]);
        // Antes do `auth`: o desativado já chega a ele como visitante (login na tela, 403 no broadcast).
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: LogoutInactiveUser::class);

        $middleware->validateCsrfTokens(except: [
            'webhooks/waha',
        ]);

        // A restauração do banco põe o sistema em manutenção por alguns segundos; a página de andamento e o JSON do estado
        // continuam no ar para o admin acompanhar (ver `RestorePageController`). O coletor da CSP também: a página de andamento
        // pode gerar violação, e o navegador não repete o envio.
        $middleware->preventRequestsDuringMaintenance(except: ['restauracao', 'restauracao/estado', 'csp-report']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
