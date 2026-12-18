<?php

namespace App\Http\Middleware;

use App\Support\FluxAppearanceHash;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_filter;
use function implode;
use function is_string;
use function parse_url;

/**
 * Cabeçalhos de segurança que o servidor web não envia. HSTS, `X-Frame-Options` e `nosniff` já vêm do nginx da imagem.
 */
class SecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        $header = match (config('security.csp_mode')) {
            'enforce' => 'Content-Security-Policy',
            'report-only' => 'Content-Security-Policy-Report-Only',
            default => null,
        };

        if ($header !== null) {
            $response->headers->set($header, $this->policy($request));
            $response->headers->set('Reporting-Endpoints', 'csp="/csp-report"');
        }

        return $response;
    }

    private function policy(Request $request): string
    {
        return implode('; ', array_filter([
            "default-src 'self'",
            // O hash libera só o script de aparência do Flux (evita o piscar de tema). `unsafe-eval` é do Alpine normal, que avalia as
            // expressões dos atributos com `new Function`; com `livewire.csp_safe` (LIVEWIRE_CSP_SAFE) o Livewire serve o build CSP do
            // Alpine, que não avalia strings, e a política deixa de liberá-lo.
            "script-src 'self' '".FluxAppearanceHash::value()."'".(config('livewire.csp_safe') ? '' : " 'unsafe-eval'"),
            // Flux e Livewire usam estilos inline (atributo `style`); o risco de XSS por estilo é bem menor que o de script.
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            // Sem `media-src` valeria o `default-src` e o áudio por `blob:` (player e prévia da gravação) ficaria mudo.
            "media-src 'self' blob:",
            "font-src 'self' data:",
            'connect-src '.implode(' ', ["'self'", ...$this->websocketOrigins($request)]),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            $request->isSecure() ? 'upgrade-insecure-requests' : null,
            'report-uri /csp-report',
            'report-to csp',
        ]));
    }

    /**
     * O websocket do Reverb: o mesmo domínio do app (sai por `/app` no proxy) ou o endereço de desenvolvimento.
     *
     * @return list<string>
     */
    private function websocketOrigins(Request $request): array
    {
        $public = config('broadcasting.connections.reverb.public_url');
        $url = is_string($public) && $public !== '' ? $public : $request->getSchemeAndHttpHost();

        $parts = parse_url($url);
        $host = $parts['host'] ?? $request->getHost();
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $scheme = ($parts['scheme'] ?? $request->getScheme()) === 'https' ? 'wss' : 'ws';

        return ["{$scheme}://{$host}{$port}"];
    }
}
