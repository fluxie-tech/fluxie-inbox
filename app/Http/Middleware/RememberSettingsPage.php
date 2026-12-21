<?php

namespace App\Http\Middleware;

use App\Support\Navigation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

use function is_string;
use function str_starts_with;

/**
 * Guarda na sessão a última tela de Configuração aberta: o item "Configuração" do menu volta a ela ({@see Navigation::settingsEntry}),
 * em vez de abrir sempre a primeira. Só a tela que abriu (GET com sucesso); o Navigation confere se ela ainda é um item que a pessoa vê.
 */
class RememberSettingsPage
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $name = $request->route()?->getName();

        // Só tela do menu: o download de backup também é um GET com sucesso em `configuracoes.*`.
        if ($request->isMethod('GET') && $response->isSuccessful() && is_string($name) && str_starts_with($name, 'configuracoes.') && app(Navigation::class)->find($name) !== null) {
            $request->session()->put(Navigation::SETTINGS_MEMORY_KEY, $name);
        }

        return $response;
    }
}
