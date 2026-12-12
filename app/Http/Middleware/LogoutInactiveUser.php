<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Desativado sai na próxima requisição, venha pela sessão ou pelo "lembrar de mim", seja qual for o driver de sessão.
 * Segue como visitante: `auth` manda para o login e a autorização do broadcast nega com 403.
 */
class LogoutInactiveUser
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
