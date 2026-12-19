<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Team\UserActivity;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

/** Sinal de uso mandado pelo navegador (no máximo um por minuto): grava o "último uso" de quem está logado. */
class ActivityController extends Controller
{
    public function __invoke(#[CurrentUser] User $user, UserActivity $activity): Response
    {
        $activity->touch($user);

        return response()->noContent();
    }
}
