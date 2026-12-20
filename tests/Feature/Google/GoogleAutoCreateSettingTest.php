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

    public function test_admin_liga_e_desliga_e_a_auditoria_registra(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class)->assertSet('autoCreate', false);

        $page->set('autoCreate', true);
        $this->assertTrue(GoogleSettings::autoCreate());

        $page->set('autoCreate', false);
        $this->assertFalse(GoogleSettings::autoCreate());

        $logs = AuditLog::query()->where('action', AuditAction::GoogleAutoCreateChanged->value)->orderBy('id')->get();
        $this->assertSame(['ligado', 'desligado'], $logs->pluck('subject')->all());
    }

    public function test_nao_admin_nao_altera_a_chave(): void
    {
        Livewire::actingAs(User::factory()->supervisor()->create())->test(GoogleContacts::class)->assertForbidden();

        $this->assertFalse(GoogleSettings::autoCreate());
    }

    public function test_cada_atualizacao_da_chave_autoriza_de_novo(): void
    {
        $admin = User::factory()->admin()->create();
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

    public function test_contagem_de_cadastrados_automaticamente_e_trazidos_do_google(): void
    {
        Contact::factory()->create(['google_auto_at' => now(), 'google_resource_name' => 'people/c1']);
        Contact::factory()->create(['google_auto_at' => now(), 'google_resource_name' => null]);
        Contact::factory()->create(['google_resource_name' => 'people/c2']);
        Contact::factory()->create(['google_pulled_at' => now(), 'name_source' => 'google']);
        Contact::factory()->create(['google_pulled_at' => now(), 'name_source' => 'whatsapp']);
        Contact::factory()->create(['name_source' => 'google']);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class);

        $this->assertSame(1, $page->viewData('autoCreated'));
        $this->assertSame(1, $page->viewData('pulled'));
    }

    public function test_contagens_de_cada_situacao_dos_contatos(): void
    {
        Contact::factory()->create(['google_auto_at' => now(), 'google_resource_name' => 'people/c1']);
        Contact::factory()->count(2)->create(['google_synced_at' => now()]);
        Contact::factory()->count(3)->create(['edited_at' => now(), 'google_synced_at' => null]);
        Contact::factory()->count(4)->create(['google_pulled_at' => now(), 'name_source' => 'google']);
        Contact::factory()->count(5)->create(['google_error' => 'falhou']);

        $page = Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class);

        $this->assertSame(
            ['autoCreated' => 1, 'synced' => 2, 'pending' => 3, 'pulled' => 4, 'failed' => 5],
            [
                'autoCreated' => $page->viewData('autoCreated'),
                'synced' => $page->viewData('synced'),
                'pending' => $page->viewData('pending'),
                'pulled' => $page->viewData('pulled'),
                'failed' => $page->viewData('failed'),
            ],
        );
    }

    public function test_sem_contatos_todas_as_contagens_sao_zero(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class);

        foreach (['synced', 'pending', 'autoCreated', 'pulled', 'failed'] as $key) {
            $this->assertSame(0, $page->viewData($key), $key);
        }
    }

    public function test_desconectar_sem_conta_conectada_nao_falha_e_audita_sem_email(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(GoogleContacts::class)->call('disconnect');

        $log = AuditLog::query()->where('action', AuditAction::GoogleDisconnected->value)->sole();
        $this->assertNull($log->subject);
    }
}
