<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\QuickRepliesChanged;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Settings\QuickReplies;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\QuickReply;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuickRepliesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // O envio ao WAHA (job) não é o objeto destes testes: com a fila `sync` do phpunit.xml ele rodaria na hora, sem WAHA falso;
        // no CI (fila Redis) ele só fica na fila. Faz o teste valer igual nos dois.
        Queue::fake();
    }

    private function page(UserRole $role = UserRole::SUPERVISOR): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => $role]))->test(QuickReplies::class);
    }

    public function test_so_supervisor_e_admin_configuram(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->get('/configuracoes/respostas-rapidas')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->get('/configuracoes/respostas-rapidas')->assertOk();
    }

    public function test_cria_edita_e_apaga(): void
    {
        $sector = Sector::factory()->create();

        $this->page()->call('newReply')->set('shortcut', '/Preco')->set('body', 'Tabela de precos')->set('sectorId', $sector->id)->call('save')->assertHasNoErrors();

        $reply = QuickReply::query()->sole();
        $this->assertSame('preco', $reply->shortcut, 'a barra inicial e as maiúsculas saem');
        $this->assertSame($sector->id, $reply->sector_id);

        $this->page()->call('edit', $reply->id)->set('body', 'Nova tabela')->set('sectorId', null)->call('save')->assertHasNoErrors();
        $this->assertSame('Nova tabela', $reply->fresh()?->body);
        $this->assertNull($reply->fresh()?->sector_id);

        $this->page()->call('delete', $reply->id);
        $this->assertSame(0, QuickReply::query()->count());
    }

    public function test_cancelar_fecha_o_formulario_e_limpa_o_que_foi_digitado_e_os_erros(): void
    {
        $reply = QuickReply::query()->create(['shortcut' => 'ola', 'body' => 'Olá!']);

        $this->page()
            ->call('edit', $reply->id)
            ->set('body', '')
            ->call('save')
            ->assertHasErrors('body')
            ->call('cancel')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('editingId', null)
            ->assertSet('body', '');
        $this->assertSame('Olá!', $reply->fresh()?->body);
    }

    public function test_salvar_e_apagar_avisam_as_telas(): void
    {
        Event::fake([QuickRepliesChanged::class]);
        $page = $this->page();

        $page->call('newReply')->set('shortcut', 'preco')->set('body', 'Tabela')->call('save')->assertHasNoErrors();
        $reply = QuickReply::query()->sole();
        $page->call('edit', $reply->id)->set('body', 'Nova tabela')->call('save')->assertHasNoErrors();
        $page->call('delete', $reply->id);
        Event::assertDispatchedTimes(QuickRepliesChanged::class, 3);

        $page->call('delete', 999999);
        Event::assertDispatchedTimes(QuickRepliesChanged::class, 3);
    }

    /** @return array<string, array{string, string}> */
    public static function entradasInvalidas(): array
    {
        return [
            'atalho vazio' => ['shortcut', ''],
            'atalho com espaco' => ['shortcut', 'meu atalho'],
            'atalho com acento' => ['shortcut', 'preço'],
            'atalho longo' => ['shortcut', str_repeat('a', 31)],
            'texto vazio' => ['body', ''],
            'texto longo' => ['body', str_repeat('a', 1001)],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function test_validacao(string $field, string $value): void
    {
        $this->page()->call('newReply')->set('shortcut', 'ok')->set('body', 'texto')->set($field, $value)->call('save')->assertHasErrors([$field]);
    }

    public function test_atalho_repetido_e_recusado(): void
    {
        QuickReply::query()->create(['shortcut' => 'preco', 'body' => 'x']);

        $this->page()->call('newReply')->set('shortcut', 'PRECO')->set('body', 'y')->call('save')->assertHasErrors(['shortcut']);
    }

    private function sendBox(User $user): Testable
    {
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $user->id,
        ]);

        return Livewire::actingAs($user)->test(Inbox::class)->call('select', $ticket->id);
    }

    public function test_a_lista_do_composer_mostra_so_as_do_setor_do_usuario_e_as_de_todos(): void
    {
        $mine = Sector::factory()->create();
        $other = Sector::factory()->create();
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $user->sectors()->attach($mine);
        QuickReply::query()->create(['shortcut' => 'preco', 'body' => 'Tabela do meu setor', 'sector_id' => $mine->id]);
        QuickReply::query()->create(['shortcut' => 'prazo', 'body' => 'Prazo de todos']);
        QuickReply::query()->create(['shortcut' => 'prem', 'body' => 'Segredo do outro setor', 'sector_id' => $other->id]);
        QuickReply::query()->create(['shortcut' => 'horario', 'body' => 'Nao comeca com pr']);

        $this->sendBox($user)->call('quickReplyList')
            ->assertReturned(fn (array $list): bool => array_column($list, 'shortcut') === ['horario', 'prazo', 'preco']);
    }

    public function test_supervisor_ve_as_respostas_de_todos_os_setores(): void
    {
        QuickReply::query()->create(['shortcut' => 'prem', 'body' => 'Do outro setor', 'sector_id' => Sector::factory()->create()->id]);
        QuickReply::query()->create(['shortcut' => 'prazo', 'body' => 'De todos']);

        $this->sendBox(User::factory()->create(['role' => UserRole::SUPERVISOR]))->call('quickReplyList')
            ->assertReturned(fn (array $list): bool => array_column($list, 'shortcut') === ['prazo', 'prem']);
    }

    public function test_enter_com_o_atalho_completo_troca_pelo_texto_sem_enviar(): void
    {
        QuickReply::query()->create(['shortcut' => 'ok', 'body' => 'Combinado, obrigado!']);
        $screen = $this->sendBox(User::factory()->create(['role' => UserRole::ATENDENTE]));

        $screen->set('draft', '/OK')->call('send')->assertSet('draft', 'Combinado, obrigado!');
        $this->assertSame(0, Message::query()->count(), 'o primeiro Enter só expande; quem confirma é o segundo');

        $screen->call('send')->assertSet('draft', '');
        $this->assertStringContainsString('Combinado, obrigado!', Message::query()->sole()->body);
    }

    public function test_enter_nao_expande_atalho_de_outro_setor(): void
    {
        QuickReply::query()->create(['shortcut' => 'prem', 'body' => 'Segredo', 'sector_id' => Sector::factory()->create()->id]);

        $this->sendBox(User::factory()->create(['role' => UserRole::ATENDENTE]))->set('draft', '/prem')->call('send');

        $this->assertNotSame('Segredo', Message::query()->sole()->body, 'atalho que o usuário não enxerga não é expandido');
    }
}
