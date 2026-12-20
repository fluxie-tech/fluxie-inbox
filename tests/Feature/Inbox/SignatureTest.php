<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\Signature;
use App\Settings\CompanySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

use function array_replace;
use function str_repeat;

class SignatureTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
        RateLimiter::clear('send-message:1');
        CompanySettings::save(['name' => 'Fluxie Distribuidora', 'signatureEnabled' => true, 'signatureTemplate' => CompanySettings::DEFAULT_TEMPLATE, 'signaturePosition' => 'inicio', 'slaMinutes' => 10]);

        $this->me = User::factory()->create(['name' => 'Jessé']);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'sector_id' => Sector::factory()->create(['name' => 'Comercial'])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    private function save(array $override): void
    {
        CompanySettings::save(array_replace(['name' => 'Fluxie Distribuidora', 'signatureEnabled' => true, 'signatureTemplate' => CompanySettings::DEFAULT_TEMPLATE, 'signaturePosition' => 'inicio', 'slaMinutes' => 10], $override));
    }

    public function test_modelo_sem_espacos_nas_pontas_e_vazio_quando_nada_sobra(): void
    {
        $this->assertSame('*Jessé:*', Signature::render(" \n*{{atendente}}:* \n ", 'Jessé', 'Comercial', 'Empresa'));
        $this->assertSame('', Signature::render(" {{setor}} \n", 'Jessé', '', 'Empresa'));
    }

    public function test_assinatura_no_inicio_como_no_chatwoot(): void
    {
        $this->assertSame("*Jessé @ Fluxie Distribuidora:*\nBom dia! Tudo bem?", Signature::apply('Bom dia! Tudo bem?', $this->me, null));
    }

    public function test_assinatura_no_fim_com_setor(): void
    {
        $this->save(['signatureTemplate' => '_{{atendente}}_ - {{setor}}', 'signaturePosition' => 'fim']);

        $this->assertSame("Bom dia!\n_Jessé_ - Comercial", Signature::apply('Bom dia!', $this->me, Sector::query()->firstOrFail()));
    }

    public function test_a_assinatura_vale_mesmo_com_sign_messages_falso_no_banco(): void
    {
        $this->me->forceFill(['sign_messages' => false])->save();

        $this->assertSame('*Jessé @ Fluxie Distribuidora:*
Oi', Signature::apply('Oi', $this->me->fresh() ?? $this->me, null));
    }

    public function test_desligada_na_empresa_ou_sem_texto(): void
    {
        $this->save(['signatureEnabled' => false]);
        $this->assertSame('Oi', Signature::apply('Oi', $this->me, null));

        $this->save(['signatureEnabled' => true]);
        $this->assertSame('', Signature::apply('', $this->me, null));
    }

    public function test_modelo_que_vira_vazio_nao_deixa_linhas_sobrando(): void
    {
        $this->save(['signatureTemplate' => '{{setor}}']);

        $this->assertSame('Oi', Signature::apply('Oi', $this->me, null));
    }

    public function test_envio_pelo_painel_grava_o_texto_ja_assinado(): void
    {
        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->set('draft', 'Bom dia!')->call('send');

        $this->assertSame("*Jessé @ Fluxie Distribuidora:*\nBom dia!", Message::query()->firstOrFail()->body);
    }

    public function test_nao_ha_controle_de_assinatura_na_tela_e_o_envio_sai_assinado(): void
    {
        $this->me->forceFill(['sign_messages' => false])->save();

        $component = Livewire::actingAs($this->me->fresh() ?? $this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertDontSee('Assinatura ligada')
            ->assertDontSee('Assinatura desligada');

        $component->set('draft', 'Bom dia!')->call('send');

        $this->assertSame('*Jessé @ Fluxie Distribuidora:*
Bom dia!', Message::query()->firstOrFail()->body);
    }

    public function test_legenda_de_arquivo_nao_leva_assinatura(): void
    {
        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->set('upload', UploadedFile::fake()->createWithContent('foto.jpg', self::JPEG))
            ->call('commitUpload', $this->ticket->id)
            ->set('draft', 'Segue a foto')
            ->call('send');

        $this->assertSame('Segue a foto', Message::query()->where('type', 'media')->firstOrFail()->body);
    }

    public function test_marcadores_no_nome_do_atendente_nao_desfazem_a_formatacao(): void
    {
        $this->me->name = 'Jé*s_s~é';

        $this->assertSame("*Jéssé @ Fluxie Distribuidora:*\nOi", Signature::apply('Oi', $this->me, null));
    }

    public function test_rascunho_mais_assinatura_acima_de_4096_e_recusado_sem_enviar(): void
    {
        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->set('draft', str_repeat('a', 4090))->call('send')->assertHasErrors(['draft']);

        $this->assertSame(0, Message::query()->count());
    }
}
