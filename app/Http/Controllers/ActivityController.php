<?php

namespace App\Http\Controllers;

use App\Services\Team\UserActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Sinal de uso mandado pelo navegador (no máximo um por minuto): grava o "último uso" de quem está logado. */
class ActivityController extends Controller
{
    public function __invoke(Request $request, UserActivity $activity): Response
    {
        $activity->touch($request->user() ?? abort(401));

        return response()->noContent();
    }
}
