<?php

namespace App\Support;

use App\Enums\ClosedReason;
use App\Models\TicketEvent;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/** Como um evento do ticket aparece em texto: o rótulo do tipo e o detalhe. Usado na auditoria e no histórico. */
final class TicketEventText
{
    public const TYPES = [
        'opened' => 'Ticket aberto',
        'claimed' => 'Assumido',
        'closed' => 'Encerrado',
        'transferred' => 'Transferido',
        'reassigned' => 'Reatribuído',
        'taken_over' => 'Conversa assumida',
        'merged' => 'Mesclado',
        'message_out' => 'Mensagem enviada',
        'message_in' => 'Mensagem recebida',
        'after_hours_reply' => 'Resposta fora do horário',
        'media_purged' => 'Mídia apagada',
        'sla_breached' => 'SLA estourado',
        'message_reacted' => 'Reação a mensagem',
        'message_edited' => 'Mensagem editada',
        'message_revoked_by_agent' => 'Mensagem apagada para todos',
        'note_deleted' => 'Nota privada apagada',
        'note_restored' => 'Nota privada restaurada',
        'tag_added' => 'Etiqueta adicionada',
        'tag_removed' => 'Etiqueta removida',
        'opened_by_agent' => 'Conversa iniciada pela equipe',
        'bot_started' => 'Automação iniciou o atendimento',
        'bot_abandoned' => 'Equipe respondeu pelo celular; a triagem da Automação acabou',
        'bot_ended_by_team' => 'A equipe encaminhou durante a triagem; a Automação encerrou',
        'bot_handoff' => 'Automação encaminhou',
        'auto_close_warned' => 'Automação avisou o cliente do encerramento por inatividade',
        'auto_close_paused' => 'Marcado para não fechar sozinho',
        'auto_close_resumed' => 'Voltou a fechar sozinho',
        'sla_alarm_muted' => 'Alarme do SLA silenciado',
        'sla_alarm_unmuted' => 'Alarme do SLA religado',
        'transfer_undone' => 'Transferência desfeita',
        'close_undone' => 'Encerramento desfeito',
        'reopened' => 'Reaberto',
        'contact_phone_changed' => 'Número do contato corrigido',
    ];

    /** A ação como verbo no passado, para ler depois do nome de quem fez ("Ana transferiu"); uma entrada por tipo de `TYPES`. */
    public const VERBS = [
        'opened' => 'abriu a conversa',
        'claimed' => 'assumiu',
        'closed' => 'encerrou',
        'transferred' => 'transferiu',
        'reassigned' => 'reatribuiu',
        'taken_over' => 'assumiu a conversa',
        'merged' => 'mesclou a conversa',
        'message_out' => 'enviou uma mensagem',
        'message_in' => 'recebeu uma mensagem',
        'after_hours_reply' => 'respondeu fora do horário',
        'media_purged' => 'apagou a mídia',
        'sla_breached' => 'teve uma conversa atrasada',
        'message_reacted' => 'reagiu a uma mensagem',
        'message_edited' => 'editou uma mensagem',
        'message_revoked_by_agent' => 'apagou uma mensagem para todos',
        'note_deleted' => 'apagou uma nota privada',
        'note_restored' => 'restaurou uma nota privada',
        'tag_added' => 'adicionou a etiqueta',
        'tag_removed' => 'removeu a etiqueta',
        'opened_by_agent' => 'iniciou a conversa',
        'bot_started' => 'iniciou o atendimento',
        'bot_abandoned' => 'encerrou a triagem porque a equipe respondeu pelo celular',
        'bot_ended_by_team' => 'encerrou a triagem porque a equipe encaminhou',
        'bot_handoff' => 'encaminhou',
        'auto_close_warned' => 'avisou o cliente do encerramento por inatividade',
        'auto_close_paused' => 'marcou para não fechar sozinho',
        'auto_close_resumed' => 'voltou a fechar sozinho',
        'sla_alarm_muted' => 'silenciou o alarme de atraso',
        'sla_alarm_unmuted' => 'religou o alarme de atraso',
        'transfer_undone' => 'desfez a transferência',
        'close_undone' => 'desfez o encerramento',
        'reopened' => 'reabriu a conversa',
        'contact_phone_changed' => 'corrigiu o número do contato',
    ];

    /** Nas telas do atendente estes rótulos de `TYPES` falam da conversa (feminino, sem "ticket" nem "SLA"); a Auditoria fica com `TYPES`. */
    private const SCREEN_NAMES = [
        'opened' => 'Conversa aberta',
        'claimed' => 'Assumida',
        'closed' => 'Encerrada',
        'transferred' => 'Transferida',
        'reassigned' => 'Reatribuída',
        'merged' => 'Mesclada',
        'reopened' => 'Reaberta',
        'auto_close_paused' => 'Marcada para não fechar sozinha',
        'auto_close_resumed' => 'Voltou a fechar sozinha',
        'sla_breached' => 'Conversa atrasada',
        'sla_alarm_muted' => 'Alarme de atraso silenciado',
        'sla_alarm_unmuted' => 'Alarme de atraso religado',
    ];

    /** Na Auditoria a coluna Ação leva só o nome: estes rótulos de `TYPES` já trazem quem fez ou o motivo, que lá têm coluna própria. */
    private const AUDIT_NAMES = [
        'bot_started' => 'Triagem iniciada',
        'bot_abandoned' => 'Triagem encerrada',
        'bot_ended_by_team' => 'Triagem encerrada por encaminhamento',
        'bot_handoff' => 'Encaminhado',
        'auto_close_warned' => 'Aviso de inatividade',
    ];

    public static function verb(string $type): string
    {
        return self::VERBS[$type] ?? $type;
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    /** O rótulo na linha do tempo da conversa, que o atendente lê: "conversa" e "atrasada" no lugar de "ticket" e "SLA". */
    public static function screenLabel(string $type): string
    {
        return self::SCREEN_NAMES[$type] ?? self::label($type);
    }

    /** O nome da ação na Auditoria, igual na coluna e no filtro. */
    public static function auditName(string $type): string
    {
        return self::AUDIT_NAMES[$type] ?? self::label($type);
    }

    /** O motivo que `auditName` tirou do rótulo. Só na Auditoria: na linha do tempo o rótulo já o diz. */
    public static function auditReason(string $type): string
    {
        return match ($type) {
            'bot_abandoned' => 'a equipe respondeu pelo celular',
            'bot_ended_by_team' => 'a equipe encaminhou durante a triagem',
            default => '',
        };
    }

    /**
     * Quem fez, para a Auditoria. Sem ator gravado, só diz "Cliente" ou "Automação" quando o tipo ou o payload prova: `message_out` também
     * vem do celular da empresa, e transferência com setor pode ser de um usuário apagado. Payload vazio só a Automação grava (`LiveQueue`).
     */
    public static function author(TicketEvent $event): string
    {
        $payload = $event->payload ?? [];

        return match (true) {
            $event->actor !== null => $event->actor->name,
            $event->type === 'message_in' => 'Cliente',
            str_starts_with($event->type, 'bot_'),
            $event->type === 'auto_close_warned',
            $event->type === 'transferred' && $payload === [],
            $event->type === 'closed' && ($payload['reason'] ?? null) === ClosedReason::BOT->value => 'Automação',
            default => 'Sistema',
        };
    }

    /** O que aconteceu, em texto: a espera do SLA; os demais não têm detalhe aqui (o encerramento é da TicketTimeline). */
    public static function detail(TicketEvent $event): string
    {
        $payload = $event->payload ?? [];

        if ($event->type === 'sla_breached') {
            return self::slaDetail($payload);
        }

        if ($event->type === 'contact_phone_changed') {
            return 'de '.PhoneFormat::display(is_string($payload['from'] ?? null) ? $payload['from'] : null).' para '.PhoneFormat::display(is_string($payload['to'] ?? null) ? $payload['to'] : null);
        }

        // O payload dos demais tipos é dado interno: nunca vira texto na tela.
        return '';
    }

    /**
     * "esperando desde 30/10 10:00, limite 30/10 10:10" no fuso de exibição; vazio se o payload não traz as duas datas válidas.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function slaDetail(array $payload): string
    {
        $since = self::localTime($payload['waiting_since'] ?? null);
        $due = self::localTime($payload['due_at'] ?? null);

        return $since === null || $due === null ? '' : "esperando desde {$since}, limite {$due}";
    }

    private static function localTime(mixed $iso): ?string
    {
        if (! is_string($iso)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($iso)->setTimezone(config()->string('app.display_timezone'))->format('d/m H:i');
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
