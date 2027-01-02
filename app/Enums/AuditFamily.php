<?php

namespace App\Enums;

/**
 * A família de cada registro da Auditoria (`ticket_events.type` ou `audit_logs.action`): o grupo do filtro Ação e o ícone com a cor
 * da coluna Ação. As da aba Sistema têm o mesmo nome do grupo em `AuditAction::group()`.
 */
enum AuditFamily: string
{
    case Ticket = 'Ticket';
    case Automation = 'Automação';
    case Message = 'Mensagem';
    case Sla = 'SLA';
    case Notes = 'Etiqueta, nota e contato';
    case Access = 'Acesso';
    case Users = 'Usuários';
    case Backup = 'Backup';
    case Settings = 'Configurações';
    case Security = 'Segurança';
    /** Tipo que esta versão não conhece: neutro, e a tela segue de pé. */
    case Unknown = 'Outros';

    public static function of(string $code): self
    {
        $action = AuditAction::tryFrom($code);

        return match (true) {
            $action !== null => self::from($action->group()),
            in_array($code, ['opened', 'opened_by_agent', 'claimed', 'taken_over', 'transferred', 'reassigned', 'merged', 'closed', 'reopened', 'transfer_undone', 'close_undone'], true) => self::Ticket,
            str_starts_with($code, 'bot_'), str_starts_with($code, 'auto_close_') => self::Automation,
            str_starts_with($code, 'message_'), $code === 'after_hours_reply', $code === 'media_purged' => self::Message,
            str_starts_with($code, 'sla_') => self::Sla,
            str_starts_with($code, 'tag_'), str_starts_with($code, 'note_'), $code === 'contact_phone_changed' => self::Notes,
            default => self::Unknown,
        };
    }

    /**
     * O ícone (Heroicon) e o tom da coluna Ação. Vermelho e âmbar só para estouro, falha e aviso; o resto segue a família.
     *
     * @return array{icon: string, tone: string}
     */
    public static function mark(string $code): array
    {
        [$icon, $tone] = match ($code) {
            'sla_breached', AuditAction::RestoreFailed->value, AuditAction::UpdateFailed->value => ['exclamation-triangle', 'danger'],
            AuditAction::LoginFailed->value, AuditAction::CspViolation->value, AuditAction::UpdateReverted->value => ['exclamation-triangle', 'warn'],
            default => match (self::of($code)) {
                self::Ticket => ['arrows-right-left', 'accent'],
                self::Automation => ['cpu-chip', 'bot'],
                self::Message => ['chat-bubble-left', 'read'],
                self::Sla => ['clock', 'neutral'],
                self::Notes => ['tag', 'neutral'],
                self::Access => ['key', 'neutral'],
                self::Users => ['users', 'accent'],
                self::Backup => ['archive-box', 'read'],
                self::Settings => ['adjustments-horizontal', 'neutral'],
                self::Security => ['shield-exclamation', 'warn'],
                self::Unknown => ['question-mark-circle', 'neutral'],
            },
        };

        return ['icon' => $icon, 'tone' => $tone];
    }
}
