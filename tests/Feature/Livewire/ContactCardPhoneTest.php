<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\Contacts\ContactPhone;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactCardPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Channel::factory()->connected()->create(['waha_session' => 'main']);
        $this->contact = Contact::factory()->create(['wa_id' => '5516911111111@c.us']);
    }

    private function card(UserRole $role, bool $readonly = false): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => $role]))
            ->test(ContactPhone::class, ['contactId' => $this->contact->id, 'readonly' => $readonly]);
    }

    /** @param  array<string, mixed>  $body */
    private function fakeCheck(array $body): void
    {
        Http::swap(new HttpFactory);
        Http::fake(['*/api/contacts/check-exists*' => Http::response($body)]);
    }

    /** @return array<string, list<mixed>> */
    public static function quemCorrige(): array
    {
        return ['administrador, ficha cheia' => [UserRole::ADMIN, false], 'supervisor, ficha cheia' => [UserRole::SUPERVISOR, false], 'supervisor, ficha compacta' => [UserRole::SUPERVISOR, true]];
    }

    /** @return array<string, list<UserRole>> */
    public static function quemCorrigeONumero(): array
    {
        return ['administrador' => [UserRole::ADMIN], 'supervisor' => [UserRole::SUPERVISOR]];
    }

    #[DataProvider('quemCorrigeONumero')]
    public function test_admin_e_supervisor_veem_e_corrigem(UserRole $role): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516922222222@c.us']);

        $this->card($role)
            ->assertSee('Número do WhatsApp')
            ->assertSee('Corrigir')
            ->call('startPhone')
            ->assertSet('changingPhone', true)
            ->assertSet('phone', '(16) 91111-1111')
            ->set('phone', '16 92222-2222')
            ->call('changePhone')
            ->assertHasNoErrors()
            ->assertSet('changingPhone', false)
            ->assertSee('(16) 92222-2222');

        $this->assertSame('5516922222222@c.us', $this->contact->fresh()?->wa_id);
    }

    #[DataProvider('quemCorrige')]
    public function test_as_duas_fichas_montam_o_componente_do_numero(UserRole $role, bool $compact): void
    {
        Livewire::actingAs(User::factory()->create(['role' => $role]))
            ->test(ContactCard::class, ['contactId' => $this->contact->id, 'compact' => $compact])
            ->assertSeeLivewire(ContactPhone::class);
    }

    public function test_atendente_nao_ve_e_leva_403_chamando_direto(): void
    {
        $this->card(UserRole::ATENDENTE)->assertDontSee('Número do WhatsApp')->assertDontSee('Corrigir');
        $this->card(UserRole::ATENDENTE)->call('startPhone')->assertForbidden();
        $this->card(UserRole::ATENDENTE)->set('phone', '16 92222-2222')->call('changePhone')->assertForbidden();

        $this->assertSame('5516911111111@c.us', $this->contact->fresh()?->wa_id);
    }

    public function test_recusa_aparece_no_campo_com_o_texto_exato(): void
    {
        $this->fakeCheck(['numberExists' => false]);

        $this->card(UserRole::ADMIN)->call('startPhone')->set('phone', '16 92222-2222')->call('changePhone')
            ->assertHasErrors(['phone'])
            ->assertSee('Este número não tem WhatsApp.')
            ->assertSet('changingPhone', true);

        $this->assertSame('5516911111111@c.us', $this->contact->fresh()?->wa_id);
    }

    public function test_campo_tem_rotulo_do_flux_e_foco_ao_abrir(): void
    {
        $this->fakeCheck(['numberExists' => false]);

        $this->card(UserRole::ADMIN)->call('startPhone')
            ->assertSeeHtml('autofocus')
            ->assertSee('Número do WhatsApp')
            ->set('phone', '16 92222-2222')->call('changePhone')
            ->assertSeeHtml('data-flux-error');
    }

    public function test_cancelar_fecha_o_campo_e_abrir_de_novo_limpa_o_erro_anterior(): void
    {
        $this->fakeCheck(['numberExists' => false]);
        $card = $this->card(UserRole::ADMIN)->call('startPhone')->set('phone', '16 92222-2222')->call('changePhone')->assertHasErrors('phone');

        $card->call('startPhone')->assertHasNoErrors('phone');
        $card->call('changePhone')->assertHasErrors('phone');
        $card->call('cancelPhone')->assertSet('changingPhone', false)->assertHasNoErrors('phone');
    }

    public function test_sem_informar_somente_leitura_a_ficha_corrige(): void
    {
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516922222222@c.us']);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(ContactPhone::class, ['contactId' => $this->contact->id])
            ->call('startPhone')->assertSet('changingPhone', true)
            ->set('phone', '16 92222-2222')->call('changePhone')
            ->assertDispatched('contact-saved', contactId: $this->contact->id)
            ->assertDispatched('contact-phone-saved');
    }

    public function test_contato_apagado_com_a_ficha_aberta_deixa_o_numero_vazio(): void
    {
        $card = $this->card(UserRole::ADMIN)->assertSee('Número do WhatsApp');
        $this->contact->delete();

        $card->call('$refresh')->assertDontSee('Número do WhatsApp');
    }

    public function test_ficha_somente_leitura_nao_mostra_nem_aceita_a_acao(): void
    {
        $this->card(UserRole::ADMIN, readonly: true)->assertDontSee('Corrigir')->call('startPhone')->assertForbidden();

        // Quem pode corrigir (supervisor) também não corrige pela ficha somente leitura, nem chamando a ação direto.
        $this->fakeCheck(['numberExists' => true, 'chatId' => '5516922222222@c.us']);
        $this->card(UserRole::SUPERVISOR, readonly: true)->call('startPhone')->assertForbidden();
        $this->card(UserRole::SUPERVISOR, readonly: true)->set('phone', '16 92222-2222')->call('changePhone')->assertForbidden();
        $this->assertSame('5516911111111@c.us', $this->contact->fresh()?->wa_id);
    }

    public function test_numero_se_rele_quando_o_proprio_contato_muda_por_fora_e_nao_com_o_campo_aberto_ou_outro_contato(): void
    {
        $card = $this->card(UserRole::SUPERVISOR)->assertSee('(16) 91111-1111');
        $this->contact->update(['wa_id' => '5516933333333@c.us']);

        $card->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $this->contact->id + 1])
            ->assertSee('(16) 91111-1111')
            ->assertDontSee('(16) 93333-3333');

        $card->call('startPhone')->set('phone', '16 94444-4444')
            ->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $this->contact->id])
            ->assertSet('changingPhone', true)
            ->assertSet('phone', '16 94444-4444');

        $card->call('cancelPhone');
        $this->contact->update(['wa_id' => '5516955555555@c.us']);
        $card->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $this->contact->id])->assertSee('(16) 95555-5555');
    }
}
