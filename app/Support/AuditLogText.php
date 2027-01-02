<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;

/** Uma linha da auditoria do sistema em texto: quem fez e o que mudou. Só usa campos conhecidos do `detail`: o resto nunca vira texto. */
final class AuditLogText
{
    private const USER_FIELDS = ['name' => 'nome', 'email' => 'e-mail', 'can_transfer' => 'permissão de transferir', 'max_tickets' => 'limite de conversas', 'sectors' => 'setores'];

    /**
     * Quem fez, do rótulo gravado ("Nome <e-mail>"). Login recusado não tem autor: a conta tentada vai no detalhe.
     *
     * @return array{name: string, email: string|null}
     */
    public static function actor(AuditLog $log): array
    {
        $label = $log->action === AuditAction::LoginFailed->value ? '—' : $log->actor_label ?? 'Sistema';

        return preg_match('/^(.+) <([^<>]+)>$/u', $label, $match) === 1
            ? ['name' => $match[1], 'email' => $match[2]]
            : ['name' => $label, 'email' => null];
    }

    /** O que mudou, sem repetir quem fez nem a ação, que têm coluna própria. */
    public static function detail(AuditLog $log): string
    {
        $subject = $log->subject ?? '';

        return match (AuditAction::tryFrom($log->action)) {
            null => '',
            AuditAction::UserCreated => trim($subject.' '.self::role($log)),
            AuditAction::UserUpdated => trim($subject.' '.self::fields($log)),
            AuditAction::UserRoleChanged => "{$subject}: ".(self::roleLabel($log, 'from') ?? '?').' → '.(self::roleLabel($log, 'to') ?? '?'),
            AuditAction::RestoreSucceeded, AuditAction::RestoreFailed, AuditAction::UpdateReverted, AuditAction::UpdateFailed => implode(' · ', array_filter([$subject, self::detailText($log, 'message')])),
            AuditAction::SlaUpdated => self::sla($log),
            AuditAction::ContactPhoneChanged => "{$subject}: ".PhoneFormat::display(self::detailText($log, 'from')).' → '.PhoneFormat::display(self::detailText($log, 'to')),
            AuditAction::CspViolation => self::detailText($log, 'blocked')." ({$subject}) em ".self::detailText($log, 'document'),
            default => $subject,
        };
    }

    private static function roleLabel(AuditLog $log, string $key): ?string
    {
        $value = $log->detail[$key] ?? null;

        return is_string($value) ? UserRole::tryFrom($value)?->label() : null;
    }

    private static function role(AuditLog $log): string
    {
        $label = self::roleLabel($log, 'role');

        return $label === null ? '' : "({$label})";
    }

    /** "(nome, setores)": só os campos que a tela conhece. */
    private static function fields(AuditLog $log): string
    {
        $fields = $log->detail['fields'] ?? null;
        $names = [];

        foreach (is_array($fields) ? $fields : [] as $field) {
            if (is_string($field) && isset(self::USER_FIELDS[$field])) {
                $names[] = self::USER_FIELDS[$field];
            }
        }

        return $names === [] ? '' : '('.implode(', ', $names).')';
    }

    private static function sla(AuditLog $log): string
    {
        $parts = array_filter([
            self::detailText($log, 'minutos') === '' ? '' : self::detailText($log, 'minutos').' min',
            self::detailText($log, 'meta') === '' ? '' : 'meta de '.self::detailText($log, 'meta').'%',
        ]);

        return implode(', ', $parts);
    }

    private static function detailText(AuditLog $log, string $key): string
    {
        $value = $log->detail[$key] ?? null;

        return is_string($value) || is_int($value) ? (string) $value : '';
    }
}
