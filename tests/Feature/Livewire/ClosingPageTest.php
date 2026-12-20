<?php

namespace Tests\Feature\Livewire;

use App\Actions\CloseReasons\CloseReasonRejected;
use App\Actions\CloseReasons\SaveCloseReason;
use App\Livewire\Settings\AutoClose;
use App\Livewire\Settings\Closing;
use App\Models\CloseReason;
use App\Models\Ticket;
use App\Models\User;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

use function str_contains;
use function str_repeat;

class ClosingPageTest extends TestCase
{
    use RefreshDatabase;

    private function reason(string $name): CloseReason
    {
        return CloseReason::query()->where('name', $name)->firstOrFail();
    }

    public function test_so_admin_abre_e_mexe(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)->get('/configuracoes/motivos-de-encerramento')->assertForbidden();
        Livewire::actingAs($supervisor)->test(Closing::class)->assertForbidden();
        $this->assertSame(3, CloseReason::query()->count());
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/motivos-de-encerramento')->assertOk()->assertDontSeeLivewire(AutoClose::class);
    }

    public function test_endereco_antigo_do_encerramento_leva_aos_motivos(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/configuracoes/encerramento')->assertRedirect('/configuracoes/motivos-de-encerramento')->assertStatus(301);
    }

    public function test_supervisor_nao_muda_nada_nem_forjando_a_chamada(): void
    {
        $id = $this->reason('Resolvido')->id;
        $this->actingAs(User::factory()->supervisor()->create());
        $save = new SaveCloseReason;

        foreach ([
            fn (Closing $c) => $c->create('Novo', $save),
            fn (Closing $c) => $c->rename($id, 'Outro', $save),
            fn (Closing $c) => $c->toggleSummary($id, true),
            fn (Closing $c) => $c->setActive($id, false, $save),
            fn (Closing $c) => $c->move($id, 'down'),
            fn (Closing $c) => $c->remove($id, $save),
        ] as $call) {
            try {
                $call(new Closing);
                $this->fail('A chamada forjada passou.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $reason = $this->reason('Resolvido');
        $this->assertSame([3, 1, false, true], [CloseReason::query()->count(), $reason->position, $reason->requires_summary, $reason->active]);
    }

    public function test_cria_no_fim_da_lista(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class)->call('create', ' Orçamento enviado ')->assertHasNoErrors();

        $new = $this->reason('Orçamento enviado');
        $this->assertSame(4, $new->position);
        $this->assertTrue($new->active);
        $this->assertFalse($new->requires_summary);
    }

    public function test_a_primeira_posicao_e_um_quando_nao_ha_motivo(): void
    {
        CloseReason::query()->delete();

        $this->assertSame(1, (new SaveCloseReason)->create('Primeiro')->position);
    }

    public function test_nome_repetido_com_letra_acentuada_maiuscula_e_recusado(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class)
            ->call('create', 'Orçamento')->assertHasNoErrors()
            ->call('create', 'ORÇAMENTO')->assertHasErrors(['newName' => 'Já existe um motivo com esse nome.']);
    }

    public function test_nome_repetido_sem_diferenciar_maiusculas_e_recusado(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class)
            ->call('create', 'resolvido')
            ->assertHasErrors(['newName' => 'Já existe um motivo com esse nome.']);

        $this->assertSame(3, CloseReason::query()->count());
    }

    public function test_nome_vazio_longo_ou_com_caractere_de_controle_e_recusado(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);

        $page->call('create', '  ')->assertHasErrors(['newName' => 'Informe o nome do motivo.']);
        $page->call('create', str_repeat('a', 61))->assertHasErrors(['newName' => 'O nome passa de 60 caracteres.']);
        $page->call('create', "Mau\x07nome")->assertHasErrors('newName');
        $this->assertSame('O campo nome tem caracteres que não podem ser usados.', $page->errors()->first('newName'));
        $this->assertSame(3, CloseReason::query()->count());
    }

    public function test_renomear_muda_o_nome(): void
    {
        $id = $this->reason('Sem resposta')->id;
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);

        $page->call('rename', $id, 'Sumiu')->assertReturned(fn ($v) => $v === true)->assertHasNoErrors();
        $this->assertSame('Sumiu', CloseReason::query()->findOrFail($id)->name);

        $page->call('rename', $id, 'RESOLVIDO')->assertReturned(fn ($v) => $v === false)->assertHasErrors(['rename.'.$id => 'Já existe um motivo com esse nome.']);
        $page->call('rename', $id, 'sumiu')->assertHasNoErrors();
    }

    public function test_desativar_o_ultimo_ativo_e_recusado(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);
        $page->call('setActive', $this->reason('Resolvido')->id, false)->call('setActive', $this->reason('Sem resposta')->id, false);

        $last = $this->reason('Cliente pediu');
        $page->call('setActive', $last->id, false)->assertHasErrors(['active.'.$last->id => 'Mantenha pelo menos um motivo ativo.']);

        $this->assertTrue($last->fresh()?->active);
        $this->assertSame([false, false], [$this->reason('Resolvido')->active, $this->reason('Sem resposta')->active]);
    }

    public function test_apagar_o_ultimo_ativo_e_recusado_mesmo_sem_uso(): void
    {
        $save = new SaveCloseReason;
        $save->setActive($this->reason('Resolvido'), false);
        $save->setActive($this->reason('Sem resposta'), false);
        $last = $this->reason('Cliente pediu');

        try {
            $save->delete($last);
            $this->fail('Era esperado CloseReasonRejected.');
        } catch (CloseReasonRejected $e) {
            $this->assertSame('Mantenha pelo menos um motivo ativo.', $e->getMessage());
        }

        $this->assertNotNull($last->fresh());
    }

    public function test_erro_de_banco_que_nao_e_chave_estrangeira_sobe_como_esta(): void
    {
        $reason = $this->reason('Cliente pediu');
        CloseReason::deleting(fn () => throw new QueryException('pgsql', 'delete', [], new Exception('queda de conexão')));

        $this->expectException(QueryException::class);

        (new SaveCloseReason)->delete($reason);
    }

    public function test_motivo_usado_nem_chega_a_tentar_o_delete(): void
    {
        $used = $this->reason('Resolvido');
        Ticket::factory()->create()->forceFill(['close_reason_id' => $used->id])->save();
        $deletes = 0;
        CloseReason::deleting(function () use (&$deletes): void {
            $deletes++;
        });

        try {
            (new SaveCloseReason)->delete($used);
        } catch (CloseReasonRejected) {
        }

        $this->assertSame(0, $deletes);
    }

    public function test_reativar_volta_ao_encerrar(): void
    {
        $reason = $this->reason('Sem resposta');
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);

        $page->call('setActive', $reason->id, false);
        $this->assertNotContains($reason->id, CloseReason::query()->active()->pluck('id')->all());

        $page->call('setActive', $reason->id, true);
        $this->assertContains($reason->id, CloseReason::query()->active()->pluck('id')->all());
    }

    public function test_mover_troca_a_ordem_e_no_limite_nao_faz_nada(): void
    {
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);
        $names = fn (): array => CloseReason::query()->ordered()->pluck('name')->all();

        $page->call('move', $this->reason('Resolvido')->id, 'up');
        $this->assertSame(['Resolvido', 'Sem resposta', 'Cliente pediu'], $names());

        $page->call('move', $this->reason('Resolvido')->id, 'down');
        $this->assertSame(['Sem resposta', 'Resolvido', 'Cliente pediu'], $names());

        $page->call('move', $this->reason('Cliente pediu')->id, 'down');
        $this->assertSame(['Sem resposta', 'Resolvido', 'Cliente pediu'], $names());

        $page->call('move', 999999, 'up');
        $this->assertSame(['Sem resposta', 'Resolvido', 'Cliente pediu'], $names(), 'id que não está na lista não muda nada');

        $page->call('move', 999999, 'down');
        $this->assertSame(['Sem resposta', 'Resolvido', 'Cliente pediu'], $names(), 'id fora da lista também não desce');
    }

    public function test_nome_gravado_por_outro_admin_depois_da_conferencia_vira_nome_repetido(): void
    {
        $raced = false;
        DB::listen(function (QueryExecuted $query) use (&$raced): void {
            if (! $raced && str_contains($query->sql, 'lower(name)')) {
                $raced = true;
                DB::table('close_reasons')->insert(['name' => 'Orçamento', 'position' => 99, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        try {
            (new SaveCloseReason)->create('Orçamento');
            $this->fail('o índice único devia barrar o segundo "Orçamento"');
        } catch (CloseReasonRejected $e) {
            $this->assertSame('Já existe um motivo com esse nome.', $e->getMessage());
        }

        $this->assertTrue($raced);
        $this->assertSame(1, CloseReason::query()->whereRaw('lower(name) = ?', ['orçamento'])->count());
    }

    public function test_apagar_motivo_usado_e_recusado_e_o_sem_uso_some(): void
    {
        $used = $this->reason('Resolvido');
        $ticket = Ticket::factory()->create();
        $ticket->forceFill(['close_reason_id' => $used->id])->save();
        $free = $this->reason('Cliente pediu');
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);
        $page->call('remove', $used->id)->assertHasErrors('remove.'.$used->id);
        // assertHasErrors corta a mensagem no ":" (a lê como regra:parâmetro); por isso a comparação é direta.
        $this->assertSame('Não dá para apagar: o motivo já foi usado em chamados. Desative-o para tirá-lo do Encerrar.', $page->errors()->first('remove.'.$used->id));
        $this->assertNotNull($used->fresh());

        $page->call('remove', $free->id)->assertHasNoErrors();
        $this->assertNull($free->fresh());
    }

    public function test_motivo_usado_por_outro_chamado_entre_a_conferencia_e_o_delete_e_recusado(): void
    {
        $reason = $this->reason('Cliente pediu');
        $ticket = Ticket::factory()->create();
        $armed = true;

        // Logo depois da conferência (isUsed deu falso), outro processo encerra um chamado com este motivo.
        DB::listen(function ($query) use (&$armed, $reason, $ticket): void {
            if ($armed && str_contains($query->sql, 'from "tickets"') && str_contains($query->sql, 'close_reason_id')) {
                $armed = false;
                DB::table('tickets')->where('id', $ticket->id)->update(['close_reason_id' => $reason->id]);
            }
        });

        try {
            (new SaveCloseReason)->delete($reason);
            $this->fail('Era esperado CloseReasonRejected.');
        } catch (CloseReasonRejected $e) {
            $this->assertStringContainsString('já foi usado em chamados', $e->getMessage());
        }

        $this->assertNotNull($reason->fresh());
    }

    public function test_pede_resumo_vem_do_interruptor_e_nao_inverte_no_servidor(): void
    {
        $reason = $this->reason('Sem resposta');
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);

        $page->call('toggleSummary', $reason->id, true)->call('toggleSummary', $reason->id, true);
        $this->assertTrue($reason->fresh()?->requires_summary);

        $page->call('toggleSummary', $reason->id, false);
        $this->assertFalse($reason->fresh()?->requires_summary);
    }

    public function test_cada_recusa_sobe_o_contador_e_a_acao_seguinte_limpa_o_erro_anterior(): void
    {
        $used = $this->reason('Resolvido');
        $ticket = Ticket::factory()->create();
        $ticket->forceFill(['close_reason_id' => $used->id])->save();
        $free = $this->reason('Cliente pediu');
        $other = $this->reason('Sem resposta');
        $page = Livewire::actingAs(User::factory()->admin()->create())->test(Closing::class);

        $page->call('create', 'resolvido')->assertHasErrors('newName')->assertSet('refusals', 1)->assertSet('refocus', 'newName');
        $page->call('create', 'Novo')->assertHasNoErrors()->assertSet('refusals', 1);

        $page->call('rename', $other->id, 'RESOLVIDO')->assertHasErrors('rename.'.$other->id)->assertSet('refusals', 2)->assertSet('refocus', 'rename.'.$other->id);
        $page->call('rename', $other->id, 'Sumiu')->assertHasNoErrors()->assertSet('refusals', 2);

        $page->call('remove', $used->id)->assertHasErrors('remove.'.$used->id)->assertSet('refusals', 3);
        $page->call('remove', $free->id)->assertHasNoErrors()->assertSet('refusals', 3);

        $page->call('setActive', $other->id, false)->call('setActive', $used->id, false);
        $last = $this->reason('Novo');
        $page->call('setActive', $last->id, false)->assertHasErrors('active.'.$last->id)->assertSet('refusals', 4);
        $page->call('setActive', $last->id, true)->assertHasNoErrors()->assertSet('refusals', 4);
    }

    /** Só os erros de propriedade sobrevivem entre requisições; chamadas juntas na mesma requisição dependem do reset. */
    public function test_acao_que_da_certo_limpa_o_erro_da_recusa_anterior_na_mesma_requisicao(): void
    {
        $used = $this->reason('Resolvido');
        $ticket = Ticket::factory()->create();
        $ticket->forceFill(['close_reason_id' => $used->id])->save();
        $free = $this->reason('Cliente pediu');
        $other = $this->reason('Sem resposta');
        $this->actingAs(User::factory()->admin()->create());
        $save = new SaveCloseReason;
        $page = new Closing;

        $this->assertFalse($page->rename($other->id, 'RESOLVIDO', $save));
        $this->assertTrue($page->rename($other->id, 'Sumiu', $save));
        $this->assertTrue($page->getErrorBag()->isEmpty());

        $page->remove($used->id, $save);
        $this->assertTrue($page->getErrorBag()->has('remove.'.$used->id));
        $page->remove($free->id, $save);
        $this->assertTrue($page->getErrorBag()->isEmpty());

        $page->setActive($other->id, false, $save);
        $page->setActive($used->id, false, $save);
        $this->assertTrue($page->getErrorBag()->has('active.'.$used->id));
        $page->setActive($other->id, true, $save);
        $this->assertTrue($page->getErrorBag()->isEmpty());
    }
}
