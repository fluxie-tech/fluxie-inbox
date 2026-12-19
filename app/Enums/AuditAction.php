<?php

namespace App\Enums;

/** O que a auditoria do sistema registra. O valor é o que fica gravado em `audit_logs.action`. */
enum AuditAction: string
{
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case Logout = 'auth.logout';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserRoleChanged = 'user.role_changed';
    case UserPasswordSet = 'user.password_set';
    case UserDeactivated = 'user.deactivated';
    case UserActivated = 'user.activated';
    case BackupDownloaded = 'backup.downloaded';
    case BackupManualRequested = 'backup.manual_requested';
    case RestoreRequested = 'restore.requested';
    case RestoreSucceeded = 'restore.succeeded';
    case RestoreFailed = 'restore.failed';
    case RestoreSwitched = 'restore.switched';
    case GoogleConnected = 'google.connected';
    case GoogleDisconnected = 'google.disconnected';
    case GoogleAutoCreateChanged = 'google.auto_create_changed';
    case ChannelCreated = 'channel.created';
    case ChannelDeleted = 'channel.deleted';
    case RetentionPurgeRequested = 'retention.purge_requested';
    case UpdateRequested = 'update.requested';
    case UpdateSucceeded = 'update.succeeded';
    case UpdateReverted = 'update.reverted';
    case UpdateFailed = 'update.failed';
    case CallSettingsUpdated = 'calls.settings_updated';
    case SlaUpdated = 'sla.updated';
    case AccessContactUpdated = 'access_contact.updated';
    case AccentPaletteUpdated = 'accent_palette.updated';
    case CspViolation = 'csp.violation';
    case ContactPhoneChanged = 'contact.phone_changed';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'auth.login' => 'Login',
        'auth.login_failed' => 'Login recusado',
        'auth.logout' => 'Saída',
        'user.created' => 'Usuário criado',
        'user.updated' => 'Usuário alterado',
        'user.role_changed' => 'Papel alterado',
        'user.password_set' => 'Senha definida',
        'user.deactivated' => 'Usuário desativado',
        'user.activated' => 'Usuário reativado',
        'backup.downloaded' => 'Backup baixado',
        'backup.manual_requested' => 'Backup manual pedido',
        'restore.requested' => 'Restauração pedida',
        'restore.succeeded' => 'Restauração concluída',
        'restore.failed' => 'Restauração falhou',
        'restore.switched' => 'Volta ao banco guardado pedida',
        'google.connected' => 'Google conectado',
        'google.disconnected' => 'Google desconectado',
        'google.auto_create_changed' => 'Cadastro automático no Google alterado',
        'channel.created' => 'Canal criado',
        'channel.deleted' => 'Canal apagado',
        'retention.purge_requested' => 'Expurgo de anexos pedido',
        'update.requested' => 'Atualização pedida',
        'update.succeeded' => 'Atualização concluída',
        'update.reverted' => 'Atualização desfeita',
        'update.failed' => 'Atualização falhou',
        'calls.settings_updated' => 'Ligações alteradas',
        'sla.updated' => 'SLA alterado',
        'access_contact.updated' => 'Contato para acesso alterado',
        'accent_palette.updated' => 'Cor do sistema alterada',
        'csp.violation' => 'Violação da CSP',
        'contact.phone_changed' => 'Número do contato corrigido',
    ];

    private const GROUPS = [
        'auth.login' => 'Acesso',
        'auth.login_failed' => 'Acesso',
        'auth.logout' => 'Acesso',
        'user.created' => 'Usuários',
        'user.updated' => 'Usuários',
        'user.role_changed' => 'Usuários',
        'user.password_set' => 'Usuários',
        'user.deactivated' => 'Usuários',
        'user.activated' => 'Usuários',
        'backup.downloaded' => 'Backup',
        'backup.manual_requested' => 'Backup',
        'restore.requested' => 'Backup',
        'restore.succeeded' => 'Backup',
        'restore.failed' => 'Backup',
        'restore.switched' => 'Backup',
        'google.connected' => 'Configurações',
        'google.disconnected' => 'Configurações',
        'google.auto_create_changed' => 'Configurações',
        'channel.created' => 'Configurações',
        'channel.deleted' => 'Configurações',
        'retention.purge_requested' => 'Configurações',
        'update.requested' => 'Configurações',
        'update.succeeded' => 'Configurações',
        'update.reverted' => 'Configurações',
        'update.failed' => 'Configurações',
        'calls.settings_updated' => 'Configurações',
        'sla.updated' => 'Configurações',
        'access_contact.updated' => 'Configurações',
        'accent_palette.updated' => 'Configurações',
        'csp.violation' => 'Segurança',
        'contact.phone_changed' => 'Configurações',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    public function group(): string
    {
        return self::GROUPS[$this->value];
    }

    /** @return list<string> */
    public static function groups(): array
    {
        return ['Acesso', 'Usuários', 'Backup', 'Configurações', 'Segurança'];
    }
}
