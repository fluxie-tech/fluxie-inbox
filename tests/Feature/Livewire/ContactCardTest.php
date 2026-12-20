<?php

namespace Tests\Feature\Livewire;

use App\Enums\GoogleConnectionStatus;
use App\Enums\TicketStatus;
use App\Jobs\SyncContactToGoogleJob;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Models\Ticket;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_fill;
use function json_encode;
use function range;
use function sprintf;
use function str_contains;
use function str_repeat;

class ContactCardTest extends TestCase
{
    use RefreshDatabase;

    private Contact $contact;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us', 'name' => 'Push Name']);
        $this->user = User::factory()->create();
    }

    private function card(): Testable
    {
        return Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $this->contact->id]);
    }

    public function test_edita_e_salva_o_perfil_marcando_a_edicao(): void
    {
        $this->card()
            ->set('form.name', 'Maria Silva')
            ->set('form.company', 'Metalúrgica Silva')
            ->set('form.email', 'maria@silva.com.br')
            ->set('form.birthday', '1990-02-28')
            ->set('form.urls', ['https://silva.com.br'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('contact-saved');

        $fresh = $this->contact->fresh();
        $this->assertSame('Maria Silva', $fresh?->name);
        $this->assertSame('Metalúrgica Silva', $fresh?->company);
        $this->assertSame('maria@silva.com.br', $fresh?->email);
        $this->assertSame('1990-02-28', $fresh?->birthday?->toDateString());
        $this->assertSame(['https://silva.com.br'], $fresh?->urls);
        $this->assertNotNull($fresh?->edited_at);
    }

    public function test_mostra_os_dados_atuais_na_abertura(): void
    {
        $this->contact->update(['company' => 'Acme']);

        $this->card()->assertSet('form.name', 'Push Name')->assertSet('form.company', 'Acme');
    }

    public function test_a_ficha_traz_todos_os_campos_e_salva_todos(): void
    {
        $this->contact->update([
            'nickname' => 'Mari', 'phone2' => '16 3333-4444', 'email' => 'm@x.com', 'company' => 'Acme', 'job_title' => 'Diretora',
            'address' => 'Rua A, 1', 'notes' => 'Cliente antiga', 'birthday' => '1990-02-28', 'urls' => ['https://acme.com'],
        ]);
        $card = $this->card()
            ->assertSet('form.nickname', 'Mari')->assertSet('form.phone2', '16 3333-4444')->assertSet('form.email', 'm@x.com')
            ->assertSet('form.company', 'Acme')->assertSet('form.jobTitle', 'Diretora')->assertSet('form.address', 'Rua A, 1')
            ->assertSet('form.notes', 'Cliente antiga')->assertSet('form.birthday', '1990-02-28')->assertSet('form.urls', ['https://acme.com']);

        $card->set('form.nickname', 'Mari 2')->set('form.phone2', '16 3333-5555')->set('form.jobTitle', 'Sócia')
            ->set('form.address', 'Rua B, 2')->set('form.notes', 'Nova nota')->call('save')->assertHasNoErrors();

        $fresh = $this->contact->fresh();
        $this->assertSame(['Mari 2', '16 3333-5555', 'Sócia', 'Rua B, 2', 'Nova nota'], [$fresh?->nickname, $fresh?->phone2, $fresh?->job_title, $fresh?->address, $fresh?->notes]);
    }

    public function test_contato_sem_aniversario_nem_sites_abre_o_formulario_vazio(): void
    {
        $this->card()->assertSet('form.birthday', '')->assertSet('form.urls', []);
    }

    public function test_cancelar_a_edicao_volta_ao_que_esta_gravado_e_limpa_os_erros(): void
    {
        $this->card()->set('form.name', '')->call('save')->assertHasErrors('form.name')
            ->call('toggleEdit')->assertHasNoErrors()->assertSet('form.name', 'Push Name');
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function camposInvalidos(): array
    {
        return [
            'sem nome' => ['form.name', '', 'Informe o nome.'],
            'nome com 121 caracteres' => ['form.name', str_repeat('a', 121), 'O nome pode ter até 120 caracteres.'],
            'e-mail inválido' => ['form.email', 'nao-e-email', 'E-mail inválido.'],
            'aniversário inválido' => ['form.birthday', '28/02/1990', 'Data de aniversário inválida.'],
            'sites demais' => ['form.urls', array_fill(0, 6, 'https://a.com'), 'No máximo 5 endereços de site.'],
            'observações demais' => ['form.notes', str_repeat('a', 4001), 'As observações podem ter até 4000 caracteres.'],
            'endereço demais' => ['form.address', str_repeat('a', 501), 'O endereço pode ter até 500 caracteres.'],
        ];
    }

    #[DataProvider('camposInvalidos')]
    public function test_campo_invalido_mostra_o_texto_do_erro_e_nao_grava(string $campo, mixed $valor, string $texto): void
    {
        $card = $this->card()->set($campo, $valor)->call('save')->assertHasErrors($campo);

        $this->assertSame($texto, $card->errors()->first($campo));
        $this->assertNull($this->contact->fresh()?->edited_at);
    }

    public function test_mostra_erro_de_validacao_e_nao_grava(): void
    {
        $this->card()->set('form.email', 'nao-e-email')->call('save')->assertHasErrors(['form.email']);

        $this->assertNull($this->contact->fresh()?->edited_at);
    }

    public function test_telefone_aparece_formatado_e_nao_e_editavel(): void
    {
        $this->card()->assertSee('(16) 99752-4950')->assertDontSee('5516997524950@c.us');
    }

    public function test_contactid_nao_pode_ser_trocado_pelo_navegador(): void
    {
        $other = Contact::factory()->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->card()->set('contactId', $other->id);
    }

    public function test_adiciona_e_remove_endereco_de_site_ate_o_limite(): void
    {
        $card = $this->card();

        for ($i = 0; $i < 7; $i++) {
            $card->call('addUrl');
        }

        $card->assertCount('form.urls', 5)->call('removeUrl', 0)->assertCount('form.urls', 4);
    }

    public function test_remover_um_endereco_de_site_renumera_a_lista(): void
    {
        $card = $this->card()->set('form.urls', ['https://a.com', 'https://b.com', 'https://c.com'])->call('removeUrl', 0);

        $this->assertSame(['https://b.com', 'https://c.com'], $card->get('form.urls'));
    }

    public function test_o_inbox_mostra_a_ficha_do_contato_do_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = Ticket::factory()->for($this->contact)->for(Channel::factory()->connected()->create())->create();

        Livewire::actingAs($admin)->test(Inbox::class)->call('select', $ticket->id)->assertSeeLivewire('contacts.contact-card');
    }

    private function connectGoogle(): void
    {
        GoogleConnection::query()->create([
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ]);
    }

    public function test_ficha_diz_que_o_google_nao_esta_conectado(): void
    {
        $this->contact->update(['edited_at' => now()]);

        $this->card()->assertSee('Google não conectado');
    }

    public function test_contato_nunca_editado_so_vai_depois_da_primeira_edicao(): void
    {
        $this->connectGoogle();

        $this->card()->assertSee('depois da primeira edição');
    }

    public function test_ficha_mostra_pendente_sincronizado_e_erro(): void
    {
        $this->connectGoogle();
        $this->contact->update(['edited_at' => now()]);
        $this->card()->assertSee('Pendente');

        $this->contact->update(['google_synced_at' => now(), 'updated_at' => now(), 'google_resource_name' => 'people/c1']);
        $this->card()->assertSee('Sincronizado em')->assertDontSee('Pendente');

        $this->contact->update(['google_error' => 'rate_limited']);
        $this->card()->assertSee('Erro:')->assertSee('Reenviar');
    }

    public function test_ficha_explica_quando_nao_ha_telefone_nem_email_para_o_google(): void
    {
        $this->connectGoogle();
        $lidOnly = Contact::factory()->edited()->create(['wa_id' => null, 'lid' => '1@lid']);

        Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $lidOnly->id])
            ->assertSee('Sem telefone nem e-mail para enviar ao Google');
    }

    public function test_reenviar_limpa_o_erro_e_enfileira(): void
    {
        Queue::fake();
        $this->connectGoogle();
        $this->contact->update(['edited_at' => now(), 'google_error' => 'rate_limited', 'google_attempted_at' => now()]);

        $this->card()->call('resync');

        $this->assertNull($this->contact->fresh()?->google_error);
        Queue::assertPushedOn('google', SyncContactToGoogleJob::class, fn (SyncContactToGoogleJob $job): bool => $job->contactId === $this->contact->id);
    }

    public function test_reenviar_sem_conexao_nao_mexe_no_contato(): void
    {
        Queue::fake();
        $this->contact->update(['edited_at' => now(), 'google_error' => 'rate_limited']);

        $this->card()->call('resync');

        $this->assertSame('rate_limited', $this->contact->fresh()?->google_error);
        $this->assertNothingPushedExceptBroadcasts();
    }

    public function test_a_ficha_lista_os_5_atendimentos_mais_recentes_com_motivo_e_resumo(): void
    {
        $channel = Channel::factory()->connected()->create();
        foreach (range(1, 11) as $n) {
            Ticket::factory()->for($this->contact)->for($channel)->create([
                'status' => TicketStatus::ENCERRADO,
                'opened_at' => now()->subDays(20 - $n),
                'protocol' => sprintf('2026-%06d', $n),
                'close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id'),
                'close_summary' => 'Resumo do ticket '.$n,
            ]);
        }

        $this->card()
            ->assertSee('Atendimentos')
            ->assertSee('2026-000011')->assertSee('Resumo do ticket 11')->assertSee('Resolvido')
            ->assertSee('2026-000007')
            ->assertDontSee('2026-000006');
    }

    public function test_chamado_anterior_mostra_o_selo_cinza_com_o_nome_do_motivo(): void
    {
        Ticket::factory()->for($this->contact)->for(Channel::factory()->connected()->create())->create([
            'status' => TicketStatus::ENCERRADO,
            'close_reason_id' => CloseReason::query()->where('name', 'Cliente pediu')->value('id'),
        ]);

        $this->card()->assertSee('Cliente pediu');
    }

    public function test_ticket_aberto_aparece_sem_resumo_e_contato_sem_ticket_avisa(): void
    {
        $this->card()->assertSee('Nenhum atendimento ainda');

        Ticket::factory()->for($this->contact)->for(Channel::factory()->connected()->create())->create(['status' => TicketStatus::EM_ATENDIMENTO, 'protocol' => '2026-000500']);

        $this->card()->assertSee('2026-000500')->assertSee('Em atendimento')->assertDontSee('Nenhum atendimento ainda');
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    public function test_gaveta_abre_na_ficha_de_leitura(): void
    {
        $this->contact->update([
            'email' => 'maria@silva.com.br', 'company' => 'Metalúrgica Silva', 'job_title' => 'Compradora', 'phone2' => '(16) 3333-4444',
            'birthday' => '1990-02-28', 'address' => 'Rua A, 10', 'urls' => ['https://silva.com.br'],
        ]);

        $card = $this->card()->assertSet('editing', false);
        foreach (['Push Name', '(16) 99752-4950', 'E-mail', 'maria@silva.com.br', 'Empresa', 'Metalúrgica Silva', 'Cargo', 'Compradora',
            'Outro telefone', '(16) 3333-4444', 'Aniversário', '28/02/1990', 'Endereço', 'Rua A, 10', 'Sites', 'Nenhuma observação.'] as $expected) {
            $card->assertSee($expected);
        }
        $this->assertSame(1, $this->xpath($card->html())->query('//a[@href="https://silva.com.br"][@target="_blank"][@rel="noopener"]')->length);
    }

    public function test_ficha_mostra_o_apelido_quando_existe(): void
    {
        $this->contact->update(['nickname' => 'Mari']);

        $text = $this->xpath($this->card()->html())->query('//*[@data-testid="contact-sheet"]')->item(0)?->textContent ?? '';

        $this->assertStringContainsString('Apelido', $text);
        $this->assertStringContainsString('Mari', $text);
    }

    public function test_editar_contato_abre_o_formulario_e_salvar_volta_a_ficha(): void
    {
        $card = $this->card()->assertSee('Editar contato')->call('toggleEdit')
            ->assertSet('editing', true)
            ->assertSee('Cancelar');

        $card->set('form.name', 'Maria Silva')->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', false)
            ->assertSee('Maria Silva');
    }

    public function test_erro_de_validacao_mantem_o_formulario(): void
    {
        $this->card()->call('toggleEdit')->set('form.urls', ['nao e site'])->call('save')
            ->assertHasErrors()
            ->assertSet('editing', true);
    }

    public function test_ficha_sem_dados_opcionais_nao_mostra_rotulos_vazios(): void
    {
        $html = $this->card()->html();
        $text = $this->xpath($html)->query('//*[@data-testid="contact-sheet"]')->item(0)?->textContent ?? '';

        $this->assertStringContainsString('Push Name', $text);
        foreach (['E-mail', 'Empresa', 'Cargo', 'Sites'] as $label) {
            $this->assertStringNotContainsString($label, $text);
        }
    }

    public function test_salvar_na_ficha_enfileira_o_envio_ao_google(): void
    {
        Queue::fake();
        $this->connectGoogle();

        $this->card()->set('form.name', 'Maria')->call('save');

        Queue::assertPushed(SyncContactToGoogleJob::class);
    }

    private function linkGoogle(): void
    {
        GoogleConnection::query()->create([
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ]);
        $this->contact->forceFill(['google_resource_name' => 'people/c1'])->save();
    }

    /** @return array<string, mixed> */
    private function googlePerson(string $name): array
    {
        return [
            'resourceName' => 'people/c1', 'etag' => 'e',
            'metadata' => ['sources' => [['type' => 'CONTACT', 'id' => 'c', 'etag' => 'e']]],
            'names' => [['displayName' => $name, 'metadata' => ['source' => ['type' => 'CONTACT']]]],
        ];
    }

    public function test_atualizar_do_google_mostra_o_que_muda_e_so_aplica_ao_confirmar(): void
    {
        $this->linkGoogle();
        Http::fake(['people.googleapis.com/*' => Http::response($this->googlePerson('Nome Google'))]);

        $card = $this->card()->assertSee('Atualizar do Google')
            ->call('previewGoogle')
            ->assertSee('Nome Google')
            ->assertDispatched('modal-show');
        $this->assertSame('Push Name', $this->contact->fresh()?->name);

        $card->set('editing', true)->set('form.name', 'Digitado')->call('confirmGoogle')
            ->assertSet('form.name', 'Nome Google')
            ->assertDispatched('contact-saved');
        $this->assertSame('Nome Google', $this->contact->fresh()?->name);
    }

    /** O modal de confirmação é o do próprio contato (um por ficha na tela) e mostra, por campo, o texto antes e depois. */
    public function test_atualizar_do_google_descreve_cada_mudanca_e_usa_o_modal_do_contato(): void
    {
        $this->linkGoogle();
        $this->contact->forceFill(['urls' => ['https://a.com', 7, 'https://b.com']])->save();
        $meta = ['metadata' => ['source' => ['type' => 'CONTACT']]];
        $person = $this->googlePerson('Nome Google') + [
            'birthdays' => [['date' => ['year' => 1991, 'month' => 3, 'day' => 1]] + $meta],
            'urls' => [['value' => 'https://c.com'] + $meta, ['value' => 'https://d.com'] + $meta],
        ];
        Http::fake(['people.googleapis.com/*' => Http::response($person)]);

        $card = $this->card()->call('previewGoogle')->assertDispatched('modal-show', name: 'google-pull-'.$this->contact->id);

        $this->assertSame([
            ['label' => 'Nome', 'before' => 'Push Name', 'after' => 'Nome Google'],
            ['label' => 'Aniversário', 'before' => '(vazio)', 'after' => '01/03/1991'],
            ['label' => 'Sites', 'before' => 'https://a.com, https://b.com', 'after' => 'https://c.com, https://d.com'],
        ], $card->get('googleChanges'));

        $card->call('confirmGoogle')->assertDispatched('modal-close', name: 'google-pull-'.$this->contact->id)->assertSet('googleChanges', []);

        $this->contact->forceFill(['urls' => []])->save();
        $this->assertSame([['label' => 'Sites', 'before' => '(vazio)', 'after' => 'https://c.com, https://d.com']], $this->card()->call('previewGoogle')->get('googleChanges'));
    }

    public function test_atualizar_do_google_avisa_quando_ja_esta_igual_e_nao_abre_o_modal(): void
    {
        $this->linkGoogle();
        Http::fake(['people.googleapis.com/*' => Http::response($this->googlePerson('Push Name'))]);

        $this->card()->call('previewGoogle')
            ->assertDispatched('toast-show', fn (string $name, array $params) => ($params['slots']['text'] ?? null) === 'Já está igual ao Google.' && ($params['duration'] ?? null) === 6000)
            ->assertNotDispatched('modal-show');
    }

    public function test_atualizar_do_google_avisa_quando_o_contato_nao_existe_mais(): void
    {
        $this->linkGoogle();
        Http::fake(['people.googleapis.com/*' => Http::response(['error' => ['status' => 'NOT_FOUND']], 404)]);

        $this->card()->call('previewGoogle')
            ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'Este contato não está mais no Google.'));
    }

    public function test_confirmar_do_google_com_o_contato_apagado_avisa_fecha_o_modal_e_nao_altera_nada(): void
    {
        $this->linkGoogle();
        Http::fake(['people.googleapis.com/*' => Http::response(['error' => ['status' => 'NOT_FOUND']], 404)]);

        $this->card()->set('editing', true)->set('form.name', 'Digitado')->call('confirmGoogle')
            ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'Este contato não está mais no Google.'))
            ->assertDispatched('modal-close')
            ->assertNotDispatched('contact-saved')
            ->assertSet('form.name', 'Digitado');
        $this->assertSame('Push Name', $this->contact->fresh()?->name);
    }

    public function test_botao_atualizar_do_google_so_aparece_com_conta_e_ligacao_e_fora_do_historico(): void
    {
        $this->card()->assertDontSee('Atualizar do Google');
        $this->linkGoogle();
        $this->card()->assertSee('Atualizar do Google');
        $this->card()->set('compact', true)->assertSee('Atualizar do Google');
        $readonly = fn () => Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $this->contact->id, 'readonly' => true]);
        $readonly()->assertDontSee('Atualizar do Google')->call('previewGoogle')->assertForbidden();
        $readonly()->call('confirmGoogle')->assertForbidden();
    }

    public function test_atualizar_do_google_mostra_o_aniversario_em_dia_mes_ano(): void
    {
        $this->linkGoogle();
        $this->contact->forceFill(['birthday' => '1990-02-28'])->save();
        $person = $this->googlePerson('Push Name') + ['birthdays' => [['date' => ['year' => 1991, 'month' => 3, 'day' => 1], 'metadata' => ['source' => ['type' => 'CONTACT']]]]];
        Http::fake(['people.googleapis.com/*' => Http::response($person)]);

        $this->card()->call('previewGoogle')->assertSee('28/02/1990')->assertSee('01/03/1991');
    }

    public function test_atualizar_do_google_avisa_erro_de_rede_e_nao_abre_o_modal(): void
    {
        $this->linkGoogle();
        Http::fake(['people.googleapis.com/*' => Http::response([], 500)]);

        $this->card()->call('previewGoogle')
            ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'Nada foi alterado.'))
            ->assertNotDispatched('modal-show');
    }

    public function test_botao_atualizar_do_google_aparece_na_gaveta_e_no_formulario(): void
    {
        $this->linkGoogle();

        $this->card()->assertSet('editing', false)->assertSee('Atualizar do Google');
        $this->card()->set('editing', true)->assertSee('Atualizar do Google');
    }

    public function test_ticket_updated_de_outro_contato_nao_consulta_nem_redesenha(): void
    {
        $channel = Channel::factory()->create();
        $outroContato = Contact::factory()->create();
        $outro = Ticket::factory()->for($channel)->create(['contact_id' => $outroContato->id]);
        $meu = Ticket::factory()->for($channel)->create(['contact_id' => $this->contact->id]);
        $card = $this->card();

        DB::enableQueryLog();
        $card->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $outro->id, 'contact_id' => $outroContato->id]);
        $tabelas = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $q): bool => str_contains($q, '"contacts"') || str_contains($q, '"tickets"'));
        DB::disableQueryLog();

        $this->assertCount(0, $tabelas);
        $this->assertArrayNotHasKey('html', $card->effects);

        $card->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $meu->id, 'contact_id' => $this->contact->id]);
        $this->assertArrayHasKey('html', $card->effects);
    }
}
