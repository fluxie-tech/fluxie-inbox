<?php

namespace App\Policies;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Message;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\Response;

use function intdiv;

/**
 * O menu da bolha. Tudo que vai ao cliente (reagir, citar, reenviar, editar, apagar) exige poder responder, ou seja, ser o dono do ticket. Reagir vale para qualquer mensagem já enviada; editar e apagar só
 * para a mensagem do painel e só para quem a escreveu (nem supervisor nem admin mexem na de outro).
 */
class MessagePolicy
{
    /** O código da negação por prazo: a tela mostra o texto em vez de 403. */
    public const DEADLINE = 'prazo';

    public function reply(User $user, Message $message): bool
    {
        $ticket = $message->ticket;

        return $ticket !== null && $user->can('reply', $ticket);
    }

    public function react(User $user, Message $message): bool
    {
        return self::reactable($message, $this->reply($user, $message));
    }

    public function edit(User $user, Message $message): Response
    {
        return self::editable($user, $message, $this->reply($user, $message), now());
    }

    public function revoke(User $user, Message $message): Response
    {
        return self::revocable($user, $message, $this->reply($user, $message), now());
    }

    /** As regras puras, sem Gate: a policy e a tela (`MessageView`) leem as mesmas. `$replies` é "pode responder ao ticket". */
    public static function reactable(Message $message, bool $replies): bool
    {
        return $replies && $message->wa_message_id !== null && $message->revoked_at === null;
    }

    /** Texto do painel, do próprio atendente, dentro da janela de edição do WhatsApp (15 min). */
    public static function editable(User $user, Message $message, bool $replies, CarbonInterface $now): Response
    {
        if ($message->type !== 'text' || ! self::owns($user, $message, $replies)) {
            return Response::deny();
        }

        return $message->sent_at->gte($now->toImmutable()->subMinutes(Message::EDIT_WINDOW_MINUTES))
            ? Response::allow()
            : Response::deny('O WhatsApp só permite editar até '.Message::EDIT_WINDOW_MINUTES.' minutos depois do envio.', self::DEADLINE);
    }

    /** A própria mensagem do painel, até 48 h depois do envio (prazo do WhatsApp para apagar para todos). */
    public static function revocable(User $user, Message $message, bool $replies, CarbonInterface $now): Response
    {
        if (! self::owns($user, $message, $replies)) {
            return Response::deny();
        }

        return $message->sent_at->gte($now->toImmutable()->subHours(Message::REVOKE_WINDOW_HOURS))
            ? Response::allow()
            : Response::deny('O WhatsApp só permite apagar para todos até '.self::windowLabel(Message::REVOKE_WINDOW_HOURS).' depois do envio.', self::DEADLINE);
    }

    /** O prazo por extenso: "2 dias" quando é múltiplo de 24 h, senão "36 horas". */
    public static function windowLabel(int $hours): string
    {
        if ($hours % 24 === 0) {
            $days = intdiv($hours, 24);

            return $days.($days === 1 ? ' dia' : ' dias');
        }

        return $hours.($hours === 1 ? ' hora' : ' horas');
    }

    private static function owns(User $user, Message $message, bool $replies): bool
    {
        return $message->direction === MessageDirection::OUT
            && $message->origin === MessageOrigin::PAINEL
            && $message->author_user_id === $user->id
            && self::reactable($message, $replies);
    }
}
