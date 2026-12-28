<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Autoriza num pedido só os canais que o navegador assina juntos (o `/broadcasting/auth` do Laravel é um por canal). Cada canal passa pela
 * mesma regra de `routes/channels.php`; o negado volta nulo e não derruba os outros.
 */
class BroadcastAuthController extends Controller
{
    /** O navegador (`AUTH_BATCH_MAX` em presence-state.js) abre outro lote ao chegar aqui. */
    private const MAX_CHANNELS = 20;

    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{socket_id: string, channels: list<string>} $input */
        $input = $request->validate([
            'socket_id' => ['required', 'string'],
            'channels' => ['required', 'list', 'max:'.self::MAX_CHANNELS],
            'channels.*' => ['required', 'string'],
        ]);

        // Como na rota do Laravel: o pedido de fundo não pode gastar o aviso guardado para a próxima tela.
        $request->session()->reflash();

        $auth = [];

        foreach ($input['channels'] as $channel) {
            $auth[$channel] = $this->authorizeChannel($request, $input['socket_id'], $channel);
        }

        return response()->json($auth);
    }

    private function authorizeChannel(Request $request, string $socketId, string $channel): mixed
    {
        $single = new Request(['socket_id' => $socketId, 'channel_name' => $channel]);
        $single->setUserResolver($request->getUserResolver());

        try {
            return Broadcast::auth($single);
        } catch (AccessDeniedHttpException) {
            return null;
        }
    }
}
