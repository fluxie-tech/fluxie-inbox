<?php

namespace Tests\Feature\Settings;

use App\Enums\AccentPalette;
use App\Models\Setting;
use App\Settings\BackupStatus;
use App\Settings\CallSettings;
use App\Settings\CompanySettings;
use App\Settings\GoogleSettings;
use App\Settings\SettingStore;
use App\Settings\UpdateSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_intersect_key;
use function array_map;

/** O que cada leitor devolve para o que está guardado: o valor certo, e o padrão (ou `null`) para lixo, vazio e fora da faixa. */
class SettingsAccessorsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{mixed, ?string}> */
    public static function textos(): array
    {
        return ['texto' => ['abc', 'abc'], 'vazio' => ['', null], 'número' => [5, null], 'lista' => [['a'], null], 'nulo' => [null, null]];
    }

    #[DataProvider('textos')]
    public function test_leitores_de_texto_so_aceitam_texto_nao_vazio(mixed $stored, ?string $expected): void
    {
        $leitores = [
            'company.logo_path' => fn () => CompanySettings::logoPath(),
            'company.logo_version' => fn () => CompanySettings::logoVersion(),
            'google.last_account_email' => fn () => GoogleSettings::lastAccountEmail(),
            'backup.last_error' => fn () => BackupStatus::lastError(),
            'update.panel_url' => fn () => UpdateSettings::panelUrl(),
            'update.notified_version' => fn () => UpdateSettings::notifiedVersion(),
            'update.token' => fn () => UpdateSettings::token(),
        ];

        foreach ($leitores as $key => $read) {
            SettingStore::put($key, $stored);

            $this->assertSame($expected, $read(), $key);
        }
    }

    public function test_limpar_o_logo_limpa_tambem_a_versao(): void
    {
        SettingStore::put('company.logo_path', 'branding/a.webp');
        SettingStore::put('company.logo_version', 'v1');

        CompanySettings::clearLogo();

        $this->assertNull(CompanySettings::logoPath());
        $this->assertNull(CompanySettings::logoVersion());
        $this->assertNull(CompanySettings::logoUrl());
    }

    public function test_assinatura_e_consulta_de_versao_ligadas_por_padrao_e_so_o_false_desliga(): void
    {
        $this->assertTrue(CompanySettings::signatureEnabled());
        $this->assertTrue(UpdateSettings::checkEnabled());

        SettingStore::put('company.signature_enabled', false);
        UpdateSettings::setCheckEnabled(false);
        $this->assertFalse(CompanySettings::signatureEnabled());
        $this->assertFalse(UpdateSettings::checkEnabled());

        SettingStore::put('company.signature_enabled', true);
        UpdateSettings::setCheckEnabled(true);
        $this->assertTrue(CompanySettings::signatureEnabled());
        $this->assertTrue(UpdateSettings::checkEnabled());
    }

    public function test_as_cores_de_destaque_sao_os_valores_do_enum(): void
    {
        $this->assertSame(array_map(fn (AccentPalette $palette): string => $palette->value, AccentPalette::cases()), CompanySettings::accentPaletteValues());
    }

    /** @return array<string, array{mixed, int}> */
    public static function prazosDeSla(): array
    {
        return ['ausente' => [null, 10], 'zero' => [0, 10], 'negativo' => [-5, 10], 'texto' => ['7', 10], 'um' => [1, 1], 'valor' => [30, 30]];
    }

    #[DataProvider('prazosDeSla')]
    public function test_minutos_de_sla_so_valem_inteiros_positivos(mixed $stored, int $expected): void
    {
        SettingStore::put('company.sla_minutes', $stored);

        $this->assertSame($expected, CompanySettings::slaMinutes());
    }

    /** @return array<string, array{mixed, int}> */
    public static function metasDeSla(): array
    {
        return ['ausente' => [null, 90], 'zero' => [0, 90], 'um' => [1, 1], 'cem' => [100, 100], 'cento e um' => [101, 90], 'texto' => ['50', 90], 'valor' => [50, 50]];
    }

    #[DataProvider('metasDeSla')]
    public function test_meta_de_sla_vai_de_1_a_100(mixed $stored, int $expected): void
    {
        SettingStore::put('company.sla_target_percent', $stored);

        $this->assertSame($expected, CompanySettings::slaTargetPercent());
    }

    public function test_ultima_verificacao_de_versao_sem_o_resultado_conta_como_falha(): void
    {
        SettingStore::put('update.last_check', ['at' => '2026-12-19T10:00:00+00:00', 'error' => 'sem rede']);

        $this->assertFalse(UpdateSettings::lastCheck()['ok'] ?? null);

        SettingStore::put('update.last_check', ['at' => '2026-12-19T10:00:00+00:00', 'ok' => true]);
        $this->assertSame(['ok' => true, 'error' => null], array_intersect_key(UpdateSettings::lastCheck() ?? [], ['ok' => 1, 'error' => 1]));

        SettingStore::put('update.last_check', ['ok' => true]);
        $this->assertNull(UpdateSettings::lastCheck());
        SettingStore::put('update.last_check', 'texto');
        $this->assertNull(UpdateSettings::lastCheck());
    }

    /** @return array<string, array{mixed, ?array<string, string>}> */
    public static function ultimasVersoes(): array
    {
        $completa = ['tag' => 'v1.2.0', 'published_at' => '2026-12-01', 'notes_url' => 'https://n', 'compose_url' => 'https://c'];

        return [
            'completa' => [$completa, $completa],
            'só o necessário' => [['tag' => 'v1.2.0', 'compose_url' => 'https://c'], ['tag' => 'v1.2.0', 'published_at' => '', 'notes_url' => '', 'compose_url' => 'https://c']],
            'datas que não são texto' => [['tag' => 'v1.2.0', 'compose_url' => 'https://c', 'published_at' => 5, 'notes_url' => 7], ['tag' => 'v1.2.0', 'published_at' => '', 'notes_url' => '', 'compose_url' => 'https://c']],
            'sem tag' => [['compose_url' => 'https://c'], null],
            'sem compose' => [['tag' => 'v1.2.0'], null],
            'não é lista' => ['v1.2.0', null],
            'ausente' => [null, null],
        ];
    }

    /** @param  ?array<string, string>  $expected */
    #[DataProvider('ultimasVersoes')]
    public function test_ultima_versao_so_vale_com_tag_e_endereco_de_instalacao(mixed $stored, ?array $expected): void
    {
        SettingStore::put('update.latest', $stored);

        $this->assertSame($expected, UpdateSettings::latest());
    }

    public function test_ultima_restauracao_so_vale_com_data_valida_e_completa_o_que_falta(): void
    {
        SettingStore::put('backup.last_restore', ['at' => 'não é data', 'file' => 'a.dump', 'actor' => 'Ana']);
        $this->assertNull(BackupStatus::lastRestore());

        SettingStore::put('backup.last_restore', 'texto');
        $this->assertNull(BackupStatus::lastRestore());

        SettingStore::put('backup.last_restore', ['at' => '2026-12-19T10:00:00+00:00', 'file' => 5, 'actor' => null]);
        $restore = BackupStatus::lastRestore();
        $this->assertSame(['', ''], [$restore['file'] ?? null, $restore['actor'] ?? null]);

        SettingStore::put('backup.last_restore', ['at' => '2026-12-19T10:00:00+00:00', 'file' => 'a.dump', 'actor' => 'Ana']);
        $restore = BackupStatus::lastRestore();
        $this->assertSame(['a.dump', 'Ana'], [$restore['file'] ?? null, $restore['actor'] ?? null]);
    }

    public function test_textos_antigos_da_recusa_de_ligacao_sem_repeticao_e_so_os_que_sao_texto(): void
    {
        SettingStore::put('calls.message', 'A');
        SettingStore::put('calls.previous_messages', [5, 'A', null, 'B']);

        $this->assertSame(['A', 'B'], CallSettings::knownMessages());

        SettingStore::put('calls.previous_messages', 'texto');
        $this->assertSame(['A'], CallSettings::knownMessages());
    }

    public function test_salvar_a_mensagem_nova_guarda_a_atual_uma_unica_vez(): void
    {
        SettingStore::put('calls.message', 'A');
        SettingStore::put('calls.previous_messages', ['B', 'A']);

        CallSettings::save(true, 'C');

        $this->assertSame(['A', 'B'], SettingStore::get('calls.previous_messages'));
        $this->assertSame(['C', 'A', 'B'], CallSettings::knownMessages());
    }

    public function test_texto_da_resposta_automatica_e_reconhecido_mesmo_com_espacos_guardados(): void
    {
        SettingStore::put('calls.message', "  Sem ligações.  \n");

        $this->assertTrue(CallSettings::isReplyText('Sem ligações.'));
        $this->assertTrue(CallSettings::isReplyText("\tSem ligações. "));
        $this->assertFalse(CallSettings::isReplyText('Outra coisa'));
    }

    public function test_segredo_que_nao_e_texto_e_cifrado_como_texto_e_json_que_falha_vira_vazio(): void
    {
        SettingStore::put('s.int', 42, 'secret');
        SettingStore::put('s.bool', true, 'secret');
        SettingStore::put('s.lista', ['a' => 1], 'secret');
        SettingStore::put('s.quebrado', ['a' => NAN], 'secret');

        $this->assertSame('42', SettingStore::get('s.int'));
        $this->assertSame('1', SettingStore::get('s.bool'));
        $this->assertSame('{"a":1}', SettingStore::get('s.lista'));
        $this->assertSame('', SettingStore::get('s.quebrado'));
    }

    public function test_token_que_a_chave_do_app_nao_abre_mais_vale_como_nao_salvo(): void
    {
        Setting::query()->create(['key' => 'update.token', 'value' => 'cifrado-com-outra-chave', 'type' => 'secret']);

        $this->assertNull(UpdateSettings::token());
    }

    public function test_linha_sem_valor_le_nulo_e_nao_o_padrao(): void
    {
        Setting::query()->create(['key' => 'k.sem_valor', 'value' => null, 'type' => 'string']);
        Setting::query()->create(['key' => 'k.segredo_sem_valor', 'value' => null, 'type' => 'secret']);

        $this->assertNull(SettingStore::get('k.sem_valor', 'padrão'));
        $this->assertNull(SettingStore::get('k.segredo_sem_valor', 'padrão'));
    }
}
