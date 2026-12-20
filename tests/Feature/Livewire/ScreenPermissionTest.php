<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Audit\Index as AuditIndex;
use App\Livewire\Audit\SystemLog;
use App\Livewire\Automation\Editor;
use App\Livewire\Automation\Index as AutomationIndex;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Settings\AutoClose;
use App\Livewire\Settings\Backups;
use App\Livewire\Settings\ChannelCard;
use App\Livewire\Settings\Company;
use App\Livewire\Settings\GoogleContacts;
use App\Livewire\Settings\QuickReplies;
use App\Livewire\Settings\Retention;
use App\Livewire\Settings\Sectors;
use App\Livewire\Settings\System;
use App\Livewire\Settings\Tags;
use App\Livewire\Settings\Users;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

use function preg_match;

/**
 * Cada tela confere a permissão em cada ação, além do `can:` da rota: quem perdeu o papel com a tela aberta, ou forja a chamada, leva
 * 403 e nada é gravado.
 */
class ScreenPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('backups');
        Storage::fake('local');
    }

    /** @return array<string, array{class-string<Component>}> */
    public static function telas(): array
    {
        return [
            'auditoria' => [AuditIndex::class],
            'log do sistema' => [SystemLog::class],
            'encerramento automático' => [AutoClose::class],
            'automação' => [AutomationIndex::class],
            'respostas rápidas' => [QuickReplies::class],
            'usuários' => [Users::class],
        ];
    }

    public function test_so_admin_abre_o_cartao_do_canal(): void
    {
        Livewire::actingAs(User::factory()->supervisor()->create())->test(ChannelCard::class, ['channel' => Channel::factory()->create()])->assertForbidden();
    }

    #[TestWith(['deleteChannel'])]
    #[TestWith(['deactivate'])]
    #[TestWith(['recover'])]
    public function test_quem_deixou_de_ser_admin_nao_age_no_cartao_ja_aberto(string $action): void
    {
        $admin = User::factory()->admin()->create();
        $channel = Channel::factory()->connected()->create();
        $card = Livewire::actingAs($admin)->test(ChannelCard::class, ['channel' => $channel]);

        $admin->update(['role' => UserRole::SUPERVISOR]);

        $card->call($action)->assertForbidden();
        $this->assertTrue($channel->fresh()?->active);
        Queue::assertNothingPushed();
    }

    /** @param  class-string<Component>  $screen */
    #[DataProvider('telas')]
    public function test_atendente_nao_abre_a_tela(string $screen): void
    {
        Livewire::actingAs(User::factory()->create())->test($screen)->assertForbidden();
    }

    /** @return array<string, array{class-string<Component>, string, list<mixed>}> */
    public static function acoes(): array
    {
        return [
            'backup: rodar agora' => [Backups::class, 'runNow', []],
            'backup: escolher' => [Backups::class, 'chooseBackup', ['x.dump']],
            'backup: escolher enviado' => [Backups::class, 'chooseStored', ['x.dump']],
            'backup: cancelar a restauração' => [Backups::class, 'cancelRestore', []],
            'backup: restaurar' => [Backups::class, 'restore', []],
            'backup: voltar ao banco anterior' => [Backups::class, 'switchBack', []],
            'respostas rápidas: nova' => [QuickReplies::class, 'newReply', []],
            'respostas rápidas: editar' => [QuickReplies::class, 'edit', [1]],
            'respostas rápidas: salvar' => [QuickReplies::class, 'save', []],
            'respostas rápidas: apagar' => [QuickReplies::class, 'delete', [1]],
            'automação: criar' => [AutomationIndex::class, 'create', []],
            'automação: duplicar' => [AutomationIndex::class, 'duplicate', [1]],
            'automação: apagar' => [AutomationIndex::class, 'delete', [1]],
            'automação: ligar' => [AutomationIndex::class, 'activate', [1, 1]],
            'automação: desligar' => [AutomationIndex::class, 'deactivate', [1]],
            'automação: restaurar versão' => [AutomationIndex::class, 'restore', [1, 1]],
            'etiquetas: nova' => [Tags::class, 'newTag', []],
            'etiquetas: editar' => [Tags::class, 'edit', [1]],
            'etiquetas: salvar' => [Tags::class, 'save', []],
            'etiquetas: apagar' => [Tags::class, 'delete', [1]],
            'retenção: expurgar' => [Retention::class, 'purgeNow', []],
            'usuários: novo' => [Users::class, 'newUser', []],
            'usuários: tirar a foto' => [Users::class, 'removeAvatar', []],
            'setores: criar' => [Sectors::class, 'create', ['Vendas']],
            'setores: renomear' => [Sectors::class, 'rename', [1, 'Vendas']],
            'setores: apagar' => [Sectors::class, 'remove', [1]],
            'setores: mudar o estado' => [Sectors::class, 'setStatus', [1, 'inativo']],
            'setores: mover' => [Sectors::class, 'move', [1, 'up']],
            'Google: desconectar' => [GoogleContacts::class, 'disconnect', []],
            'sistema: salvar a conexão' => [System::class, 'saveConnection', []],
            'sistema: apagar o token' => [System::class, 'removeToken', []],
            'sistema: ligar a checagem' => [System::class, 'toggleCheck', []],
            'sistema: checar agora' => [System::class, 'checkNow', []],
            'sistema: testar a conexão' => [System::class, 'testConnection', []],
            'sistema: pedir a atualização' => [System::class, 'askUpdate', []],
            'sistema: cancelar a atualização' => [System::class, 'cancelUpdate', []],
            'sistema: atualizar' => [System::class, 'update', []],
            'sistema: pedir para zerar' => [System::class, 'askReset', []],
            'sistema: zerar' => [System::class, 'resetSystem', []],
            'empresa: salvar a logo' => [Company::class, 'saveLogo', []],
            'empresa: tirar a logo' => [Company::class, 'removeLogo', []],
            'empresa: salvar' => [Company::class, 'save', []],
        ];
    }

    /**
     * @param  class-string<Component>  $screen
     * @param  list<mixed>  $arguments
     */
    #[DataProvider('acoes')]
    public function test_papel_retirado_com_a_tela_aberta_barra_a_acao(string $screen, string $action, array $arguments): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test($screen)->assertOk();
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();
        $writes = $this->recordWrites();

        $page->call($action, ...$arguments)->assertForbidden();

        $this->assertSame([], $writes->all());
        Queue::assertNothingPushed();
    }

    /** @return array<string, array{string, list<mixed>}> */
    public static function acoesDoEditor(): array
    {
        return [
            'começar a simulação' => ['simStart', [[], '']],
            'responder na simulação' => ['simReply', [[], 'oi']],
            'silêncio na simulação' => ['simSilence', [[]]],
            'salvar o rascunho' => ['saveDraft', [[]]],
            'validar o rascunho' => ['validateDraft', [[]]],
            'conferir o rascunho' => ['checkDraft', [[]]],
            'publicar' => ['publish', [[]]],
            'restaurar versão' => ['restore', [1]],
        ];
    }

    /** @param  list<mixed>  $arguments */
    #[DataProvider('acoesDoEditor')]
    public function test_papel_retirado_com_o_editor_aberto_barra_a_acao(string $action, array $arguments): void
    {
        $user = User::factory()->supervisor()->create();
        $workflow = app(WorkflowPublisher::class)->create('Fluxo A', $user, template: WorkflowTemplates::STANDARD);
        $page = Livewire::actingAs($user)->test(Editor::class, ['workflow' => $workflow])->assertOk();
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();
        $writes = $this->recordWrites();

        $page->call($action, ...$arguments)->assertForbidden();

        $this->assertSame([], $writes->all());
    }

    public function test_papel_retirado_barra_o_envio_de_um_backup_antes_de_conferir_o_arquivo(): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test(Backups::class);
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();

        $page->set('upload', UploadedFile::fake()->create('x.txt', 1))->assertForbidden();
    }

    public function test_papel_retirado_barra_o_salvar_antes_de_conferir_os_campos(): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test(Users::class)->call('newUser')->set('role', 'papel-que-nao-existe');
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();

        $page->call('save')->assertForbidden()->assertHasNoErrors();
    }

    public function test_supervisor_nao_salva_quem_virou_admin_com_o_formulario_aberto(): void
    {
        $target = User::factory()->create(['name' => 'Ana']);
        $page = Livewire::actingAs(User::factory()->supervisor()->create())->test(Users::class)
            ->call('edit', $target->id)
            ->set('name', 'Outro nome');
        $target->forceFill(['role' => UserRole::ADMIN])->save();

        $page->call('save')->assertForbidden();

        $this->assertSame(['Ana', UserRole::ADMIN], [$target->refresh()->name, $target->role]);
    }

    public function test_supervisor_nao_reativa_um_admin(): void
    {
        $target = User::factory()->admin()->create(['active' => false]);

        Livewire::actingAs(User::factory()->supervisor()->create())->test(Users::class)
            ->call('toggleActive', $target->id)
            ->assertForbidden();

        $this->assertFalse($target->refresh()->active);
    }

    public function test_atendente_nao_encerra_ticket_da_fila_que_ninguem_assumiu(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null]);
        $agent = User::factory()->create();
        $agent->sectors()->attach($ticket->sector_id);

        Livewire::actingAs($agent)->test(Inbox::class)
            ->call('select', $ticket->id)
            ->set('closeReasonId', CloseReason::factory()->create()->id)
            ->call('close')
            ->assertForbidden();

        $this->assertSame(TicketStatus::AGUARDANDO, $ticket->refresh()->status);
    }

    /** @return Collection<int, string> o que for gravado no banco daqui em diante */
    private function recordWrites(): Collection
    {
        $writes = collect();
        DB::listen(function (QueryExecuted $query) use ($writes): void {
            if (preg_match('/^\s*(insert|update|delete)/i', $query->sql) === 1) {
                $writes->push($query->sql);
            }
        });

        return $writes;
    }
}
