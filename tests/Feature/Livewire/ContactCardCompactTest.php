<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Contacts\ContactCard;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactCardCompactTest extends TestCase
{
    use RefreshDatabase;

    private Contact $contact;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contact = Contact::factory()->create(['name' => 'Joaquim Silva', 'company' => 'Metalúrgica Norte', 'notes' => 'Prefere falar de manhã']);
        $this->user = User::factory()->create(['role' => UserRole::ADMIN]);
    }

    /** @param  array<string, mixed>  $props */
    private function card(array $props = []): Testable
    {
        return Livewire::actingAs($this->user)->test(ContactCard::class, ['contactId' => $this->contact->id, ...$props]);
    }

    /** @return list<Ticket> Do mais antigo ao mais novo, encerrados. */
    private function past(int $count): array
    {
        $channel = Channel::query()->first() ?? Channel::factory()->create();

        return array_map(fn (int $i) => Ticket::factory()->create([
            'channel_id' => $channel->id,
            'contact_id' => $this->contact->id,
            'status' => TicketStatus::ENCERRADO,
            'opened_at' => now()->subDays(30 - $i),
            'closed_at' => now()->subDays(30 - $i),
        ]), range(1, $count));
    }

    public function test_mostra_so_os_5_ultimos_e_o_link_ao_historico(): void
    {
        $tickets = $this->past(7);

        $card = $this->card(['compact' => true])
            ->assertSee('Atendimentos anteriores (7)')
            ->assertSee('Ver todos no Histórico')
            ->assertSeeHtml('contactId='.$this->contact->id);

        foreach (array_slice($tickets, 2) as $shown) {
            $card->assertSee($shown->protocol);
        }
        $card->assertDontSee($tickets[0]->protocol)->assertDontSee($tickets[1]->protocol);
    }

    public function test_sem_link_com_5_ou_menos(): void
    {
        $this->past(5);

        $this->card(['compact' => true])->assertSee('Atendimentos anteriores (5)')->assertDontSee('Ver todos no Histórico');
    }

    public static function clienteDesde(): array
    {
        return [
            'contato antigo' => ['2024-03-15 12:00:00', 'Cliente desde mar/2024'],
            'virada de mês no fuso de exibição' => ['2024-04-01 01:00:00', 'Cliente desde mar/2024'],
            'criado em dezembro' => ['2026-12-10 12:00:00', 'Cliente desde dez/2026'],
        ];
    }

    #[DataProvider('clienteDesde')]
    public function test_cliente_desde_mostra_mes_e_ano_da_criacao_no_fuso_de_exibicao(string $createdAt, string $expected): void
    {
        $this->contact->forceFill(['created_at' => $createdAt])->save();

        $this->card(['compact' => true])->assertSee($expected);
    }

    public static function quantidades(): array
    {
        return ['nenhum atendimento' => [0], 'até 5' => [3], 'mais de 5' => [7]];
    }

    #[DataProvider('quantidades')]
    public function test_bloco_contato_sempre_leva_ao_historico_do_contato(int $past): void
    {
        $this->past($past);

        $this->card(['compact' => true])->assertSee('Histórico')->assertSeeHtml('contactId='.$this->contact->id);
    }

    public function test_atendimento_anterior_mostra_quem_atendeu_para_quem_le_o_ticket(): void
    {
        $owner = User::factory()->create(['name' => 'Paula Souza Lima']);
        $past = $this->past(1)[0];
        $past->forceFill(['assigned_user_id' => $owner->id])->save();

        $this->card(['compact' => true])->assertSee('Paula Souza Lima');
    }

    public function test_inbox_mostra_o_resumo_e_esconde_o_formulario(): void
    {
        $this->card(['compact' => true])
            ->assertSee('Joaquim Silva')
            ->assertSee('Metalúrgica Norte')
            ->assertSee('Prefere falar de manhã')
            ->assertSee('Editar contato')
            ->assertDontSee('Salvar contato');
    }

    public function test_editar_abre_o_formulario_e_cancelar_volta_ao_resumo(): void
    {
        $this->card(['compact' => true])
            ->call('toggleEdit')
            ->assertSee('Salvar contato')
            ->assertSee('Cancelar')
            ->call('toggleEdit')
            ->assertDontSee('Salvar contato');
    }

    public function test_salvar_grava_e_volta_ao_resumo(): void
    {
        $this->card(['compact' => true])
            ->call('toggleEdit')
            ->set('form.name', 'Joaquim S. Filho')
            ->call('save')
            ->assertSet('editing', false)
            ->assertSee('Joaquim S. Filho')
            ->assertDontSee('Salvar contato');

        $this->assertSame('Joaquim S. Filho', $this->contact->fresh()?->name);
    }

    public function test_aviso_do_google_so_aparece_com_erro(): void
    {
        $this->card(['compact' => true])->assertDontSee('Reenviar');

        $this->contact->forceFill(['google_error' => 'Quota excedida'])->save();

        $this->card(['compact' => true])->assertSee('Reenviar');
    }

    public function test_somente_leitura_nao_edita_nem_salva(): void
    {
        $this->card(['compact' => true, 'readonly' => true])
            ->assertSee('Joaquim Silva')
            ->assertDontSee('Editar contato')
            ->call('toggleEdit')->assertForbidden();

        $this->card(['compact' => true, 'readonly' => true])->call('save')->assertForbidden();
        $this->card(['compact' => true, 'readonly' => true])->call('resync')->assertForbidden();
    }

    public function test_lista_de_anteriores_nao_repete_o_ticket_atual_e_mostra_o_que_o_usuario_nao_ve_pelo_protocolo(): void
    {
        $channel = Channel::factory()->create();
        $mine = Sector::factory()->create();
        $other = Sector::factory()->create();
        $make = fn (Sector $sector, TicketStatus $status): Ticket => Ticket::factory()->create([
            'channel_id' => $channel->id, 'contact_id' => $this->contact->id, 'sector_id' => $sector->id,
            'status' => $status, 'closed_at' => $status === TicketStatus::ENCERRADO ? now()->subDay() : null,
        ]);
        $visible = $make($mine, TicketStatus::ENCERRADO);
        $hidden = $make($other, TicketStatus::ENCERRADO);
        $current = $make($mine, TicketStatus::EM_ATENDIMENTO);
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $agent->sectors()->attach($mine);

        $html = Livewire::actingAs($agent)->test(ContactCard::class, ['contactId' => $this->contact->id, 'compact' => true, 'currentTicketId' => $current->id])->html();

        $this->assertStringNotContainsString((string) $current->protocol, $html);
        $this->assertStringContainsString((string) $visible->protocol, $html);
        $this->assertStringContainsString((string) $hidden->protocol, $html);
    }

    private function channelWith(string $session, string $phone): Channel
    {
        return Channel::factory()->connected()->create(['waha_session' => $session, 'phone' => $phone]);
    }

    private function ticketOn(Channel $channel, TicketStatus $status, ?Sector $sector = null, ?User $assignee = null): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $channel->id, 'contact_id' => $this->contact->id, 'sector_id' => $sector?->id,
            'assigned_user_id' => $assignee?->id, 'status' => $status,
            'closed_at' => $status === TicketStatus::ENCERRADO ? now()->subDay() : null,
        ]);
    }

    public function test_ticket_de_outro_numero_mostra_o_numero_e_o_do_mesmo_numero_nao_repete(): void
    {
        $a = $this->channelWith('a', '5516999990001');
        $b = $this->channelWith('b', '5516988887777');
        $current = $this->ticketOn($a, TicketStatus::EM_ATENDIMENTO);
        $this->ticketOn($b, TicketStatus::ENCERRADO);
        $this->ticketOn($a, TicketStatus::ENCERRADO);

        $html = $this->card(['compact' => true, 'currentTicketId' => $current->id])->assertSee('número (16) 98888-7777')->html();

        $this->assertStringNotContainsString('(16) 99999-0001', $html);
    }

    public function test_ticket_aberto_em_outro_numero_ganha_destaque_e_link_para_o_inbox(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::AGUARDANDO);

        $this->card(['compact' => true, 'currentTicketId' => $current->id])
            ->assertSee('também tem ticket aberto no número (16) 98888-7777');
    }

    public function test_ticket_aberto_no_mesmo_numero_nao_ganha_destaque(): void
    {
        $channel = $this->channelWith('a', '5516999990001');
        $current = $this->ticketOn($channel, TicketStatus::ENCERRADO);
        $this->ticketOn($channel, TicketStatus::AGUARDANDO);

        $this->card(['compact' => true, 'currentTicketId' => $current->id])->assertDontSee('também tem ticket aberto');
    }

    public function test_sem_acesso_nao_mostra_setor_nem_quem_atendeu(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::AGUARDANDO);
        $hidden = $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::EM_ATENDIMENTO, Sector::factory()->create(['name' => 'Setor Reservado']), User::factory()->create(['name' => 'Beatriz Reservada']));

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))
            ->test(ContactCard::class, ['contactId' => $this->contact->id, 'compact' => true, 'currentTicketId' => $current->id])
            ->assertSee((string) $hidden->protocol)
            ->assertDontSee('Setor Reservado')
            ->assertDontSee('Beatriz Reservada');
    }

    public function test_refresh_traz_ticket_novo_e_nao_mexe_na_edicao(): void
    {
        $channel = $this->channelWith('a', '5516999990001');
        $current = $this->ticketOn($channel, TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);

        $new = $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::AGUARDANDO);
        $screen->call('refresh')->assertSee((string) $new->protocol);

        $this->card(['compact' => true, 'currentTicketId' => $current->id])
            ->call('toggleEdit')->set('form.name', 'Digitado')->call('refresh')
            ->assertSet('editing', true)->assertSet('form.name', 'Digitado');
    }

    public function test_ticket_updated_so_redesenha_pelo_ticket_do_proprio_contato(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);
        $foreign = Ticket::factory()->create(['channel_id' => $current->channel_id, 'contact_id' => Contact::factory()->create()->id]);

        $other = $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $foreign->id]);
        $this->assertArrayNotHasKey('html', $other->effects, 'ticket de outro contato não redesenha a ficha');

        $new = $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::AGUARDANDO);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $new->id])->assertSee((string) $new->protocol);
    }

    public function test_contact_updated_do_contato_apagado_pela_fusao_nao_quebra_a_ficha_aberta(): void
    {
        $screen = $this->card();
        $this->contact->delete();

        $screen->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $this->contact->id])->assertOk();
    }

    public function test_ticket_updated_e_reconexao_com_o_contato_apagado_nao_quebram_a_ficha_aberta(): void
    {
        $ticket = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card();
        $this->contact->tickets()->update(['contact_id' => Contact::factory()->create()->id]);
        $this->contact->delete();

        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])->assertOk();
        $this->assertArrayNotHasKey('html', $screen->effects);
        // A reconexão sempre redesenha (sem consulta no `refresh`); o `render()` devolve a ficha vazia.
        $screen->dispatch('realtime-reconnected')->assertOk()->assertDontSee($this->contact->label());
        $this->assertArrayHasKey('html', $screen->effects);
        // Etiqueta renomeada em Configurações chega à ficha do contato apagado: a ficha some, sem 404.
        $screen->dispatch('echo-private:inbox,.tags.changed')->assertOk()->assertDontSee($this->contact->label());
    }

    public function test_reconexao_sem_payload_relê_a_lista_de_atendimentos(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);

        $new = $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::AGUARDANDO);
        $screen->dispatch('realtime-reconnected')->assertSee((string) $new->protocol);
    }

    public function test_ticket_updated_sem_ticket_id_relê_sem_erro(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);

        $new = $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::AGUARDANDO);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['outra' => 1])->assertSee((string) $new->protocol);
    }

    public function test_ticket_id_em_string_do_proprio_contato_redesenha(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);

        $new = $this->ticketOn($this->channelWith('b', '5516988887777'), TicketStatus::AGUARDANDO);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => (string) $new->id])->assertSee((string) $new->protocol);
    }

    public function test_ticket_id_nao_numerico_nao_da_erro_e_nao_redesenha(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);

        $result = $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 'abc']);

        $result->assertHasNoErrors();
        $this->assertArrayNotHasKey('html', $result->effects);
    }

    public function test_ticket_id_numerico_que_nao_e_inteiro_nao_da_erro_e_nao_redesenha(): void
    {
        $current = $this->ticketOn($this->channelWith('a', '5516999990001'), TicketStatus::EM_ATENDIMENTO);
        $screen = $this->card(['compact' => true, 'currentTicketId' => $current->id]);

        foreach (['1.5', '1e3', '99999999999999999999'] as $id) {
            $result = $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $id]);

            $result->assertHasNoErrors();
            $this->assertArrayNotHasKey('html', $result->effects, $id);
        }
    }

    private function dom(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    /** "Conversar" abre Nova conversa com o contato: em ticket ativo a conversa já está aberta (inútil); em encerrado serve para recomeçar. */
    public function test_conversar_so_aparece_em_ticket_encerrado_ou_sem_ticket(): void
    {
        $this->contact->update(['wa_id' => '5511999990000@c.us']);
        $channel = Channel::factory()->create();
        $active = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $this->contact->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $closed = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $this->contact->id, 'status' => TicketStatus::ENCERRADO, 'closed_at' => now()]);

        $this->assertStringNotContainsString('Conversar', $this->card(['compact' => true, 'currentTicketId' => $active->id])->html());
        $this->assertStringContainsString('Editar contato', $this->card(['compact' => true, 'currentTicketId' => $active->id])->html());
        $this->assertStringContainsString('Conversar', $this->card(['compact' => true, 'currentTicketId' => $closed->id])->html());
        $this->assertStringContainsString('Conversar', $this->card(['compact' => true])->html());
    }

    public function test_somente_leitura_com_ticket_ativo_nao_tem_rodape(): void
    {
        $active = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'contact_id' => $this->contact->id, 'status' => TicketStatus::EM_ATENDIMENTO]);

        $this->assertSame(0, $this->dom($this->card(['compact' => true, 'readonly' => true, 'currentTicketId' => $active->id])->html())->query('//*[@data-testid="contact-actions"]')->length);
    }
}
