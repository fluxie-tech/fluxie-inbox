<?php

namespace App\Http\Controllers;

use App\Actions\Contacts\SyncPendingContacts;
use App\Enums\AuditAction;
use App\Services\Audit\Auditor;
use App\Services\Google\GoogleAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as OAuthUser;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

use function assert;
use function in_array;

/** OAuth com o Google: autoriza o acesso aos contatos da conta da empresa (só administrador; o middleware `can:admin` das rotas protege). */
class GoogleConnectionController extends Controller
{
    private const SCOPES = ['https://www.googleapis.com/auth/contacts', 'email'];

    public function redirect(): SymfonyRedirect
    {
        // `offline` + `consent` fazem o Google devolver o refresh token também ao reconectar.
        return $this->provider()->scopes(self::SCOPES)->with(['access_type' => 'offline', 'prompt' => 'consent'])->redirect();
    }

    public function callback(Request $request, GoogleAccount $account, SyncPendingContacts $syncPending): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->back('O acesso não foi autorizado no Google.');
        }

        try {
            $user = $this->provider()->user();

            $email = $user->getEmail();

            if (! $user instanceof OAuthUser || $email === null) {
                throw new RuntimeException('Resposta do Google sem e-mail.');
            }
        } catch (Throwable) {
            return $this->back('Não foi possível concluir a conexão com o Google. Tente de novo.');
        }

        if (! in_array(self::SCOPES[0], $user->approvedScopes, true)) {
            return $this->back('Autorize o acesso aos Contatos do Google para conectar.');
        }

        $account->connect($email, $user->token, $user->refreshToken, $user->expiresIn);
        Auditor::record(AuditAction::GoogleConnected, auth()->user(), $email);

        // Contatos editados antes de a conta existir (ou depois de uma reconexão) seguem agora.
        $syncPending();

        return redirect()->route('configuracoes.google');
    }

    private function provider(): GoogleProvider
    {
        $provider = Socialite::driver('google');

        assert($provider instanceof GoogleProvider);

        return $provider;
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('configuracoes.google')->with('google_error', $message);
    }
}
