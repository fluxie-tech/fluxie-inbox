<?php

namespace Tests\Feature\Google;

use App\Enums\GoogleConnectionStatus;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Services\Google\ContactSyncStatus;
use App\Settings\GoogleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactSyncStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        GoogleConnection::query()->create([
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ]);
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

    public function test_automatico_ja_espelhado_segue_o_caminho_normal(): void
    {
        $text = $this->text(['google_resource_name' => 'people/c1', 'google_synced_at' => now(), 'updated_at' => now()]);

        $this->assertStringStartsWith('Sincronizado em', $text);
    }

    public function test_automatico_pendente_com_a_chave_ligada(): void
    {
        GoogleSettings::setAutoCreate(true);

        $this->assertSame('Será enviado ao Google automaticamente', $this->text([]));
    }

    public function test_automatico_sem_nome_pendente_sera_procurado(): void
    {
        GoogleSettings::setAutoCreate(true);

        $this->assertSame('Será procurado no Google', $this->text(['name' => null, 'google_link_only' => true]));
    }

    public function test_automatico_pendente_com_a_chave_desligada(): void
    {
        $this->assertSame('Cadastro automático desligado: vai ao Google depois da primeira edição', $this->text([]));
    }

    public function test_nao_automatico_e_nunca_editado_mantem_o_texto_de_hoje(): void
    {
        $this->assertSame('Será enviado ao Google depois da primeira edição', $this->text([], false));
    }
}
