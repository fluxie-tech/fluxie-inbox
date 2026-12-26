<?php

namespace Tests\Feature\Google;

use App\Models\Contact;
use App\Services\Google\ContactSyncStatus;
use App\Settings\GoogleSettings;
use Database\Factories\GoogleConnectionFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function str_replace;

class ContactSyncStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        GoogleConnectionFactory::new()->create();
    }

    /** @param array<string, mixed> $attributes */
    private function text(array $attributes, bool $auto = true): string
    {
        $contact = Contact::factory()->create($attributes + ['wa_id' => '5516997524950@c.us']);

        if ($auto) {
            $contact->forceFill(['google_auto_at' => now()])->save();
        }

        return app(ContactSyncStatus::class)->describe($contact->fresh() ?? $contact)['text'];
    }

    /** @return array<string, array{array<string, mixed>, bool, bool, string}> */
    public static function estados(): array
    {
        $velho = '2026-01-01 10:00:00';

        return [
            'automático sem nome, chave ligada' => [['name' => null, 'google_link_only' => true], true, true, 'Será procurado no Google'],
            'automático pendente, chave desligada' => [[], true, false, 'Cadastro automático desligado: vai ao Google depois da primeira edição'],
            'nunca editado e fora do automático, mesmo espelhado' => [['google_resource_name' => 'people/c1'], false, false, 'Será enviado ao Google depois da primeira edição'],
            'editado e automático, espelho desatualizado' => [['edited_at' => '2026-12-10 10:00:00', 'google_resource_name' => 'people/c1', 'google_synced_at' => $velho, 'updated_at' => '2026-12-10 10:00:00'], true, false, 'Pendente'],
            'nunca editado e fora do automático, só ligar' => [['google_link_only' => true], false, true, 'Será enviado ao Google depois da primeira edição'],
            'editado e automático, só ligar' => [['edited_at' => '2026-12-10 10:00:00', 'google_link_only' => true], true, true, 'Pendente'],
            'automático espelhado sem data de sincronização' => [['google_resource_name' => 'people/c1'], true, false, 'Ligado ao Google, ainda não sincronizado'],
            'automático espelhado com data' => [['google_resource_name' => 'people/c1', 'google_synced_at' => '2026-12-10 15:30:00'], true, false, 'Sincronizado em {data}'],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('estados')]
    public function test_texto_de_cada_estado(array $attributes, bool $auto, bool $autoCreate, string $expected): void
    {
        GoogleSettings::setAutoCreate($autoCreate);
        $data = Carbon::parse('2026-12-10 15:30:00', 'UTC')->timezone(config('app.display_timezone'))->format('d/m/Y H:i');

        $this->assertSame(str_replace('{data}', $data, $expected), $this->text($attributes, $auto));
    }

    /** @return array<string, array{string, string}> */
    public static function erros(): array
    {
        return [
            'conhecido vira a frase' => ['rate_limited', 'Erro: limite de uso do Google; tentaremos de novo'],
            'desconhecido aparece como veio' => ['codigo_novo', 'Erro: codigo_novo'],
        ];
    }

    #[DataProvider('erros')]
    public function test_erro_do_google_na_ficha(string $code, string $expected): void
    {
        $this->assertSame($expected, $this->text(['google_error' => $code]));
    }

    public function test_automatico_pendente_com_a_chave_ligada(): void
    {
        GoogleSettings::setAutoCreate(true);

        $this->assertSame('Será enviado ao Google automaticamente', $this->text([]));
    }
}
