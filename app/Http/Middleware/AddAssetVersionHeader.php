<?php

namespace App\Http\Middleware;

use App\Support\AssetVersion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddAssetVersionHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (($version = AssetVersion::current()) !== null) {
            $response->headers->set('X-App-Version', $version);
        }

        return $response;
    }
}
