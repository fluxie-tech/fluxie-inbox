<?php

namespace Tests\Feature\Google;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Livewire\Settings\GoogleContacts;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\User;
use App\Settings\GoogleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GoogleAutoCreateSettingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    public function test_admin_liga_e_desliga_e_a_auditoria_registra(): void
    {
        $page = Livewire::actingAs($this->admin())->test(GoogleContacts::class)->assertSet('autoCreate', false);

        $page->set('autoCreate', true);
        $this->assertTrue(GoogleSettings::autoCreate());

        $page->set('autoCreate', false);
        $this->assertFalse(GoogleSettings::autoCreate());

        $logs = AuditLog::query()->where('action', AuditAction::GoogleAutoCreateChanged->value)->orderBy('id')->get();
        $this->assertSame(['ligado', 'desligado'], $logs->pluck('subject')->all());
    }

    public function test_nao_admin_nao_altera_a_chave(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(GoogleContacts::class)->assertForbidden();

        $this->assertFalse(GoogleSettings::autoCreate());
    }

    public function test_cada_atualizacao_da_chave_autoriza_de_novo(): void
    {
        $admin = $this->admin();
        $page = Livewire::actingAs($admin)->test(GoogleContacts::class);

        $admin->update(['role' => UserRole::SUPERVISOR]);

        $page->set('autoCreate', true)->assertForbidden();
        $this->assertFalse(GoogleSettings::autoCreate());
    }

    public function test_google_auto_at_nao_entra_por_atribuicao_em_massa(): void
    {
        $contact = Contact::factory()->create();
        $contact->fill(['google_auto_at' => now()])->save();

        $this->assertNull($contact->fresh()?->google_auto_at);
    }

    public function test_tela_mostra_rotulo_descricao_e_contagem(): void
    {
        Contact::factory()->create(['google_auto_at' => now(), 'google_resource_name' => 'people/c1']);
        Contact::factory()->create(['google_auto_at' => now(), 'google_resource_name' => null]);
        Contact::factory()->create(['google_resource_name' => 'people/c2']);
        Contact::factory()->create(['google_pulled_at' => now(), 'name_source' => 'google']);
        Contact::factory()->create(['google_pulled_at' => now(), 'name_source' => 'whatsapp']);
        Contact::factory()->create(['name_source' => 'google']);

        Livewire::actingAs($this->admin())->test(GoogleContacts::class)
            ->assertSee('Cadastrar e trazer do Google automaticamente')
            ->assertSee('Quem chegar pelo WhatsApp com nome e celular entra na agenda do Google, e o cadastro que já está lá (nome, e-mail, empresa e outros) vem para a ficha do cliente. O app nunca apaga nada no Google.')
            ->assertSee('1 cadastrado automaticamente')
            ->assertSee('1 trazido do Google');
    }
}
