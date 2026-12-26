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
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_quem_deixou_de_ser_admin_nao_age_no_cartao_ja_aberto(): void
    {
        $admin = User::factory()->admin()->create();
        $channel = Channel::factory()->connected()->create();
        $card = Livewire::actingAs($admin)->test(ChannelCard::class, ['channel' => $channel]);

        $admin->update(['role' => UserRole::SUPERVISOR]);

        $this->assertEveryActionIsForbidden($card, [['deleteChannel', []], ['deactivate', []], ['recover', []]]);
        $this->assertTrue($channel->fresh()?->active);
        Queue::assertNothingPushed();
    }

    /** @param  class-string<Component>  $screen */
    #[DataProvider('telas')]
    public function test_atendente_nao_abre_a_tela(string $screen): void
    {
        Livewire::actingAs(User::factory()->create())->test($screen)->assertForbidden();
    }

    /** @return array<string, array{class-string<Component>, list<array{string, list<mixed>}>}> */
    public static function acoes(): array
    {
        return [
            'backup' => [Backups::class, [['runNow', []], ['chooseBackup', ['x.dump']], ['chooseStored', ['x.dump']], ['cancelRestore', []], ['restore', []], ['switchBack', []]]],
            'respostas rápidas' => [QuickReplies::class, [['newReply', []], ['edit', [1]], ['save', []], ['delete', [1]]]],
            'automação' => [AutomationIndex::class, [['create', []], ['duplicate', [1]], ['delete', [1]], ['activate', [1, 1]], ['deactivate', [1]], ['restore', [1, 1]]]],
            'etiquetas' => [Tags::class, [['newTag', []], ['edit', [1]], ['save', []], ['delete', [1]]]],
            'retenção' => [Retention::class, [['purgeNow', []]]],
            'usuários' => [Users::class, [['newUser', []], ['save', []], ['removeAvatar', []]]],
            'setores' => [Sectors::class, [['create', ['Vendas']], ['rename', [1, 'Vendas']], ['remove', [1]], ['setStatus', [1, 'inativo']], ['move', [1, 'up']]]],
            'Google' => [GoogleContacts::class, [['disconnect', []]]],
            'sistema' => [System::class, [['saveConnection', []], ['removeToken', []], ['toggleCheck', []], ['checkNow', []], ['testConnection', []], ['askUpdate', []], ['cancelUpdate', []], ['update', []], ['askReset', []], ['resetSystem', []]]],
            'empresa' => [Company::class, [['saveLogo', []], ['removeLogo', []], ['save', []]]],
        ];
    }

    /**
     * @param  class-string<Component>  $screen
     * @param  list<array{string, list<mixed>}>  $actions
     */
    #[DataProvider('acoes')]
    public function test_papel_retirado_com_a_tela_aberta_barra_a_acao(string $screen, array $actions): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test($screen)->assertOk();
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();

        $this->assertEveryActionIsForbidden($page, $actions);
        Queue::assertNothingPushed();
    }

    public function test_papel_retirado_com_o_editor_aberto_barra_a_acao(): void
    {
        $user = User::factory()->supervisor()->create();
        $workflow = app(WorkflowPublisher::class)->create('Fluxo A', $user, template: WorkflowTemplates::STANDARD);
        $page = Livewire::actingAs($user)->test(Editor::class, ['workflow' => $workflow])->assertOk();
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();

        $this->assertEveryActionIsForbidden($page, [
            ['simStart', [[], '']], ['simReply', [[], 'oi']], ['simSilence', [[]]], ['saveDraft', [[]]], ['checkDraft', [[]]], ['publish', [[]]], ['restore', [1]],
        ]);
    }

    /** @param  list<array{string, list<mixed>}>  $actions */
    private function assertEveryActionIsForbidden(Testable $page, array $actions): void
    {
        $writes = $this->recordWrites();

        foreach ($actions as [$action, $arguments]) {
            // O 403 deixa o componente de teste sem estado: cada ação parte de uma cópia da tela aberta.
            $copy = (clone $page)->call($action, ...$arguments);
            $this->assertSame([], $copy->snapshot, $action.' não foi barrada');
            $copy->assertForbidden();
        }

        $this->assertSame([], $writes->all());
    }

    public function test_papel_retirado_barra_o_envio_de_um_backup_antes_de_conferir_o_arquivo(): void
    {
        $user = User::factory()->admin()->create();
        $page = Livewire::actingAs($user)->test(Backups::class);
        $user->forceFill(['role' => UserRole::ATENDENTE])->save();

        $page->set('upload', UploadedFile::fake()->create('x.txt', 1))->assertForbidden();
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
