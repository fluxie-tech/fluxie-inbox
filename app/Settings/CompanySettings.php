<?php

namespace App\Settings;

use App\Enums\AccentPalette;
use App\Services\Media\AvatarStorage;

use function array_column;
use function array_key_exists;
use function in_array;
use function is_int;
use function is_string;

/** Dados da empresa em `settings`: nome (usado na assinatura), modelo da assinatura e o SLA de primeira resposta. */
final class CompanySettings
{
    public const DEFAULT_TEMPLATE = '*{{atendente}} @ {{empresa}}:*';

    public const POSITIONS = ['inicio', 'fim'];

    public static function name(): string
    {
        $name = SettingStore::get('company.name');

        if (is_string($name) && $name !== '') {
            return $name;
        }

        $app = config('app.name');

        return is_string($app) && $app !== '' ? $app : 'Laravel';
    }

    public static function logoPath(): ?string
    {
        $path = SettingStore::get('company.logo_path');

        return is_string($path) && $path !== '' ? $path : null;
    }

    public static function logoVersion(): ?string
    {
        $version = SettingStore::get('company.logo_version');

        return is_string($version) && $version !== '' ? $version : null;
    }

    /** URL pública do logo (a tela de login o mostra); a versão na URL força o navegador a buscar de novo ao trocar a imagem. */
    public static function logoUrl(): ?string
    {
        return self::logoPath() === null ? null : route('logo', ['v' => self::logoVersion()]);
    }

    /** Grava o logo novo e só depois apaga o antigo. */
    public static function setLogo(string $webp): void
    {
        $storage = app(AvatarStorage::class);
        $old = self::logoPath();
        $stored = $storage->store('branding', $webp);

        SettingStore::put('company.logo_path', $stored['path']);
        SettingStore::put('company.logo_version', $stored['version']);
        $storage->delete($old);
    }

    public static function clearLogo(): void
    {
        $old = self::logoPath();

        SettingStore::put('company.logo_path', null);
        SettingStore::put('company.logo_version', null);
        app(AvatarStorage::class)->delete($old);
    }

    public static function signatureEnabled(): bool
    {
        return SettingStore::get('company.signature_enabled', true) !== false;
    }

    public static function signatureTemplate(): string
    {
        $template = SettingStore::get('company.signature_template');

        return is_string($template) && $template !== '' ? $template : self::DEFAULT_TEMPLATE;
    }

    /** `inicio` (estilo Chatwoot: a assinatura abre a mensagem) ou `fim`. */
    public static function signaturePosition(): string
    {
        $position = SettingStore::get('company.signature_position');

        return in_array($position, self::POSITIONS, true) ? $position : 'inicio';
    }

    /** Cor de destaque do sistema; ausente ou inválida volta ao Oceano. Grava na hora (fora de `save`). */
    public static function accentPalette(): AccentPalette
    {
        $value = SettingStore::get('company.accent_palette');

        return (is_string($value) ? AccentPalette::tryFrom($value) : null) ?? AccentPalette::OCEANO;
    }

    /** @return list<string> */
    public static function accentPaletteValues(): array
    {
        return array_column(AccentPalette::cases(), 'value');
    }

    /** Aceita o texto da tela já validado (`from` lança se vier lixo). */
    public static function setAccentPalette(AccentPalette|string $palette): void
    {
        SettingStore::put('company.accent_palette', AccentPalette::from($palette instanceof AccentPalette ? $palette->value : $palette)->value);
    }

    public static function slaMinutes(): int
    {
        $minutes = SettingStore::get('company.sla_minutes');

        return is_int($minutes) && $minutes > 0 ? $minutes : 10;
    }

    /** Meta de SLA cumprido, em % (1 a 100). */
    public static function slaTargetPercent(): int
    {
        $target = SettingStore::get('company.sla_target_percent');

        return is_int($target) && $target >= 1 && $target <= 100 ? $target : 90;
    }

    /** Admin que o login cita em "Fale com …"; `null` deixa a escolha com o admin ativo mais antigo. */
    public static function accessContactUserId(): ?int
    {
        $id = SettingStore::get('company.access_contact_user_id');

        return is_int($id) ? $id : null;
    }

    private const KEYS = [
        'accessContactUserId' => 'company.access_contact_user_id',
        'name' => 'company.name',
        'signatureEnabled' => 'company.signature_enabled',
        'signatureTemplate' => 'company.signature_template',
        'signaturePosition' => 'company.signature_position',
        'slaMinutes' => 'company.sla_minutes',
        'slaTargetPercent' => 'company.sla_target_percent',
    ];

    /**
     * Grava só o que vier em `$values`: Empresa e Horário e SLA salvam partes diferentes e não se sobrescrevem.
     *
     * @param  array{name?: string, signatureEnabled?: bool, signatureTemplate?: string, signaturePosition?: string, slaMinutes?: int, slaTargetPercent?: int, accessContactUserId?: int|null}  $values
     */
    public static function save(array $values): void
    {
        foreach (self::KEYS as $field => $key) {
            if (array_key_exists($field, $values)) {
                SettingStore::put($key, $values[$field]);
            }
        }
    }
}
