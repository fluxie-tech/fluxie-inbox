<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Livewire\History\Index;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\TicketTags;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\TicketTimeline;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_filter;
use function array_keys;
use function json_encode;
use function str_contains;

class TicketTagsTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
        ]);
    }

    /** @param  array<string, mixed>  $props */
    private function block(array $props = [], ?User $as = null): Testable
    {
        return Livewire::actingAs($as ?? $this->user)->test(TicketTags::class, ['ticketId' => $this->ticket->id, ...$props]);
    }

    /** @return array<string, array{Closure(int): array{string, list<mixed>}}> */
    public static function eventosQueReleemAsEtiquetas(): array
    {
        $canal = fn (int $id): string => 'echo-private:ticket.'.$id.',.ticket.updated';

        return [
            'ticket.updated com etiqueta nova' => [fn (int $id) => [$canal($id), [['ticket_id' => $id]]]],
            'reconexão sem payload' => [fn (int $id) => ['realtime-reconnected', []]],
            'payload sem ticket_id' => [fn (int $id) => [$canal($id), [['outra' => 1]]]],
            'ticket_id em string do próprio ticket' => [fn (int $id) => [$canal($id), [['ticket_id' => (string) $id]]]],
        ];
    }

    /** @param  Closure(int): array{string, list<mixed>}  $evento */
    #[DataProvider('eventosQueReleemAsEtiquetas')]
    public function test_evento_que_pode_ter_mudado_as_etiquetas_redesenha(Closure $evento): void
    {
        $screen = $this->block();
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Chegou agora']));

        [$nome, $params] = $evento($this->ticket->id);
        $screen->dispatch($nome, ...$params);

        $screen->assertSee('Chegou agora');
    }

    public function test_ticket_updated_que_nao_mudou_as_etiquetas_nao_redesenha(): void
    {
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Sempre igual']));
        $screen = $this->block();

        $result = $screen->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id]);

        $this->assertArrayNotHasKey('html', $result->effects);
        $result->assertSee('Sempre igual');
    }

    public function test_etiqueta_renomeada_por_fora_aparece_com_o_evento(): void
    {
        $tag = Tag::factory()->create(['name' => 'Antiga']);
        $this->ticket->tags()->attach($tag);
        $screen = $this->block()->assertSee('Antiga');
        $tag->update(['name' => 'Renomeada']);

        $screen->dispatch('echo-private:inbox,.tags.changed')->assertSee('Renomeada')->assertDontSee('Antiga');
    }

    public function test_etiqueta_apagada_no_meio_de_aplicar_nao_derruba_a_tela(): void
    {
        $tag = Tag::factory()->create();
        $screen = $this->block();
        $done = false;
        Tag::retrieved(function (Tag $found) use (&$done): void {
            if (! $done) {
                $done = true;
                Tag::query()->whereKey($found->id)->delete();
            }
        });

        $screen->call('addTag', $tag->id)->assertOk();

        $this->assertSame(0, $this->ticket->tags()->count());
        $this->assertSame(0, TicketEvent::query()->count());
    }

    public function test_etiqueta_que_mudou_de_escopo_no_meio_de_aplicar_nao_e_aplicada(): void
    {
        $tag = Tag::factory()->create();
        $screen = $this->block();
        $done = false;
        Tag::retrieved(function (Tag $found) use (&$done): void {
            if (! $done) {
                $done = true;
                Tag::query()->whereKey($found->id)->update(['scope' => 'contato']);
            }
        });

        $screen->call('addTag', $tag->id)->assertOk();

        $this->assertSame(0, $this->ticket->tags()->count());
    }

    public function test_etiqueta_apagada_por_fora_some_com_o_evento(): void
    {
        $tag = Tag::factory()->create(['name' => 'Some']);
        $this->ticket->tags()->attach($tag);
        $screen = $this->block()->assertSee('Some');
        $tag->delete();

        $screen->dispatch('echo-private:inbox,.tags.changed')->assertDontSee('Some');
    }

    public function test_ticket_encerrado_por_fora_tira_a_edicao(): void
    {
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Aplicada']));
        Tag::factory()->create(['name' => 'Livre']);
        $screen = $this->block()->assertSee('Livre');
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        $screen->dispatch('echo-private:ticket.'.$this->ticket->id.',.ticket.updated', ['ticket_id' => $this->ticket->id])->assertDontSee('Livre');
    }

    public function test_aplica_a_etiqueta_da_conversa_com_evento_e_aviso_a_fila(): void
    {
        Event::fake([TicketUpdated::class]);
        $tag = Tag::factory()->create(['name' => 'Orçamento']);

        $this->block()->call('addTag', $tag->id)->assertSee('Orçamento')->assertDispatched('tags-changed');

        $this->assertSame([$tag->id], $this->ticket->tags()->pluck('tags.id')->all());
        $event = TicketEvent::query()->where('ticket_id', $this->ticket->id)->where('type', 'tag_added')->firstOrFail();
        $this->assertSame($this->user->id, $event->actor_user_id);
        $this->assertSame(['tag_id' => $tag->id, 'tag' => 'Orçamento'], $event->payload);
        Event::assertDispatched(TicketUpdated::class);
    }

    public function test_remover_etiqueta_pede_o_foco_de_volta_ao_seletor(): void
    {
        $tag = Tag::factory()->create();

        $this->block()->call('addTag', $tag->id)->call('removeTag', $tag->id)->assertDispatched('tag-removed');
    }

    public function test_remover_etiqueta_que_nao_estava_nao_pede_foco(): void
    {
        $this->block()->call('removeTag', Tag::factory()->create()->id)->assertNotDispatched('tag-removed');
    }

    public function test_remove_inclusive_a_que_o_bot_colocou(): void
    {
        $tag = Tag::factory()->create(['name' => 'Boleto']);
        $this->ticket->tags()->attach($tag);

        $this->block()->call('removeTag', $tag->id);

        $this->assertSame(0, $this->ticket->tags()->count());
        $event = TicketEvent::query()->where('type', 'tag_removed')->firstOrFail();
        $this->assertSame(['tag_id' => $tag->id, 'tag' => 'Boleto'], $event->payload);
    }

    public function test_etiqueta_do_contato_nao_entra_na_conversa(): void
    {
        $tag = Tag::factory()->contato()->create();

        $this->block()->call('addTag', $tag->id);

        $this->assertSame(0, $this->ticket->tags()->count());
        $this->assertSame(0, TicketEvent::query()->where('type', 'tag_added')->count());
    }

    public function test_repetir_ou_remover_o_que_nao_esta_nao_grava_evento(): void
    {
        $tag = Tag::factory()->create();

        $this->block()->call('addTag', $tag->id)->call('addTag', $tag->id)->call('removeTag', Tag::factory()->create()->id);

        $this->assertSame(1, TicketEvent::query()->where('type', 'tag_added')->count());
        $this->assertSame(0, TicketEvent::query()->where('type', 'tag_removed')->count());
    }

    public function test_quem_nao_ve_o_ticket_nao_le_nem_altera(): void
    {
        $other = User::factory()->create();
        $other->sectors()->attach(Sector::factory()->create());

        $this->block(as: $other)->assertNotFound();
        $this->assertSame(0, $this->ticket->tags()->count());
    }

    public function test_ticket_encerrado_e_somente_leitura_recebe_403(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket->tags()->attach($tag);

        $this->block(['readonly' => true])->call('addTag', Tag::factory()->create()->id)->assertForbidden();
        $this->block(['readonly' => true])->call('removeTag', $tag->id)->assertForbidden();

        $this->ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();
        $this->block()->call('removeTag', $tag->id)->assertForbidden();
        $this->assertSame(1, $this->ticket->tags()->count());
    }

    public function test_somente_leitura_mostra_os_chips_sem_remover_nem_seletor(): void
    {
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Entrega']));
        Tag::factory()->create(['name' => 'Sobrou']);

        $this->block(['readonly' => true])->assertSee('Entrega')->assertDontSee('Remover etiqueta')->assertDontSee('Adicionar etiqueta');
    }

    public function test_seletor_so_oferece_etiquetas_da_conversa_que_faltam(): void
    {
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Aplicada']));
        Tag::factory()->create(['name' => 'Livre']);
        Tag::factory()->contato()->create(['name' => 'DoContato']);

        $offered = $this->block()->viewData('available')->pluck('name')->all();

        $this->assertSame(['Livre'], $offered);
    }

    /** Duas pessoas (ou dois cliques) no mesmo instante: a pivô tem chave única, então a segunda não pode estourar nem duplicar a auditoria. */
    public function test_aplicar_o_que_outra_pessoa_acabou_de_aplicar_nao_estoura_nem_duplica_evento(): void
    {
        $tag = Tag::factory()->create();
        $screen = $this->block();
        $this->ticket->tags()->attach($tag);

        $screen->call('addTag', $tag->id)->assertHasNoErrors();

        $this->assertSame(1, $this->ticket->tags()->count());
        $this->assertSame(0, TicketEvent::query()->where('type', 'tag_added')->count());
    }

    public function test_remover_o_que_outra_pessoa_acabou_de_remover_nao_grava_segundo_evento(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket->tags()->attach($tag);
        $screen = $this->block();
        $this->block()->call('removeTag', $tag->id);

        $screen->call('removeTag', $tag->id);

        $this->assertSame(1, TicketEvent::query()->where('type', 'tag_removed')->count());
    }

    public function test_remover_tambem_avisa_a_fila(): void
    {
        Event::fake([TicketUpdated::class]);
        $tag = Tag::factory()->create();
        $this->ticket->tags()->attach($tag);

        $this->block()->call('removeTag', $tag->id);

        Event::assertDispatched(TicketUpdated::class);
    }

    /** Decisão do dono: quem vê o ticket aberto etiqueta, não só o responsável. */
    public function test_atendente_que_ve_o_ticket_de_outro_responsavel_tambem_etiqueta(): void
    {
        $sector = Sector::factory()->create();
        $mate = User::factory()->create();
        $mate->sectors()->attach($sector);
        $this->ticket->forceFill(['sector_id' => $sector->id, 'assigned_user_id' => $this->user->id])->save();
        $tag = Tag::factory()->create();

        $this->block(as: $mate)->call('addTag', $tag->id);

        $this->assertSame(1, $this->ticket->tags()->count());
    }

    public function test_o_painel_do_inbox_e_o_do_historico_montam_o_bloco_com_o_modo_certo(): void
    {
        $tag = Tag::factory()->create(['name' => 'Aplicada']);
        $this->ticket->tags()->attach($tag);
        Tag::factory()->create(['name' => 'Livre']);

        $open = Livewire::actingAs($this->user)->test(Inbox::class)->call('select', $this->ticket->id)->html();
        $this->assertStringContainsString('Adicionar etiqueta à conversa', $open);

        $this->ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();
        $history = Livewire::actingAs($this->user)->test(Index::class)->call('select', $this->ticket->id)->html();
        $this->assertStringContainsString('Aplicada', $history);
        $this->assertStringNotContainsString('Adicionar etiqueta à conversa', $history);
    }

    public function test_a_linha_do_tempo_diz_quem_e_qual_etiqueta(): void
    {
        $tag = Tag::factory()->create(['name' => 'Urgente']);
        $this->block()->call('addTag', $tag->id)->call('removeTag', $tag->id);

        $events = TicketEvent::query()->with('actor')->where('ticket_id', $this->ticket->id)->orderBy('id')->get();
        $timeline = new TicketTimeline($events);
        $sentences = $events->map(fn (TicketEvent $e): string => $timeline->sentence($e))->values()->all();

        $this->assertStringContainsString('adicionou a etiqueta Urgente', $sentences[0]);
        $this->assertStringContainsString('removeu a etiqueta Urgente', $sentences[1]);
    }

    public function test_remover_oferece_desfazer_so_quando_removeu(): void
    {
        $tag = Tag::factory()->create(['name' => 'Urgente']);
        $this->ticket->tags()->attach($tag);

        $this->block()->call('removeTag', Tag::factory()->create()->id)->assertNotDispatched('toast-show');
        $this->block()->call('removeTag', $tag->id)
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'Etiqueta «Urgente» removida.')
                && $params['action'] === ['label' => 'Desfazer', 'event' => 'undo-ticket-tag', 'params' => ['ownerId' => $this->ticket->id, 'tagId' => $tag->id]]);
    }

    public function test_desfazer_recoloca_a_etiqueta_e_grava_o_evento(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket->tags()->attach($tag);

        $this->block()->call('removeTag', $tag->id)->call('undoRemove', $this->ticket->id, $tag->id);

        $this->assertSame([$tag->id], $this->ticket->tags()->pluck('tags.id')->all());
        $this->assertSame(1, TicketEvent::query()->where('ticket_id', $this->ticket->id)->where('type', 'tag_added')->count());
    }

    public function test_desfazer_de_outro_ticket_nao_faz_nada(): void
    {
        $tag = Tag::factory()->create();

        $this->block()->call('undoRemove', $this->ticket->id + 1000, $tag->id);

        $this->assertSame(0, $this->ticket->tags()->count());
    }

    public function test_desfazer_em_ticket_encerrado_avisa_em_vez_de_dar_403_e_nao_recoloca(): void
    {
        $tag = Tag::factory()->create();
        $this->ticket->forceFill(['status' => TicketStatus::ENCERRADO, 'closed_at' => now()])->save();

        $this->block()->call('undoRemove', $this->ticket->id, $tag->id)
            ->assertOk()
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'A conversa foi encerrada'));
        $this->assertSame(0, $this->ticket->tags()->count());
    }

    public function test_remover_etiqueta_que_nao_e_da_conversa_nao_oferece_desfazer(): void
    {
        $contactTag = Tag::factory()->contato()->create(['name' => 'Revenda']);
        $this->ticket->tags()->attach($contactTag);

        $this->block()->call('removeTag', $contactTag->id)
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_contains(json_encode($params, JSON_UNESCAPED_UNICODE), 'Etiqueta «Revenda» removida.')
                && ! str_contains(json_encode($params), 'undo-ticket-tag'));
    }

    public function test_desfazer_com_a_etiqueta_apagada_no_meio_nao_quebra(): void
    {
        $tag = Tag::factory()->create();
        $tag->delete();

        $this->block()->call('undoRemove', $this->ticket->id, $tag->id)->assertOk();
        $this->assertSame(0, $this->ticket->tags()->count());
    }

    /** @return array<string, array{string, bool}> */
    public static function acoesDasEtiquetas(): array
    {
        return [
            'remover' => ['remover', true],
            'desfazer a remoção' => ['desfazer', true],
            'adicionar' => ['adicionar', false],
            'renomear (tags.changed)' => ['renomear', false],
            'reler' => ['reler', false],
        ];
    }

    #[DataProvider('acoesDasEtiquetas')]
    public function test_so_remover_e_desfazer_animam_os_chips(string $acao, bool $anima): void
    {
        $tag = Tag::factory()->create(['name' => 'Antes']);
        $outra = Tag::factory()->create();
        $this->ticket->tags()->attach($tag);
        $tela = $this->block();

        $depois = match ($acao) {
            'remover' => $tela->call('removeTag', $tag->id),
            'desfazer' => $tela->call('undoRemove', $this->ticket->id, $outra->id),
            'adicionar' => $tela->call('addTag', $outra->id),
            'renomear' => tap($tela, fn () => $tag->update(['name' => 'Depois']))->dispatch('echo-private:inbox,.tags.changed'),
            'reler' => $tela->call('$refresh'),
        };

        $this->assertSame($anima, ($depois->effects['transition']['skip'] ?? false) !== true);
    }

    public function test_evento_de_outro_ticket_nao_relê_nem_com_etiqueta_nova_e_o_proprio_em_texto_relê(): void
    {
        $tela = $this->block();
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Chegou']));
        $canal = 'echo-private:ticket.'.$this->ticket->id.',.ticket.updated';

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $tela->dispatch($canal, ['ticket_id' => $this->ticket->id + 1])->assertRenderSkipped();
        $this->assertSame([], $queries, 'evento de outro ticket nem chega ao banco');
        $tela->dispatch($canal, ['ticket_id' => (string) $this->ticket->id])->assertSee('Chegou');
    }

    public function test_so_aplicar_trava_o_ticket_e_ler_nunca_trava(): void
    {
        $tag = Tag::factory()->create();
        $locks = [];
        DB::listen(function (QueryExecuted $query) use (&$locks): void {
            if (str_contains($query->sql, '"tickets"') && str_contains($query->sql, 'for update')) {
                $locks[] = $query->sql;
            }
        });

        $tela = $this->block()->dispatch('realtime-reconnected');
        $this->assertSame([], $locks);

        $tela->call('addTag', $tag->id);
        $this->assertCount(1, $locks);
    }

    public function test_evento_que_redesenha_le_o_ticket_e_as_etiquetas_uma_vez_so(): void
    {
        $tela = $this->block();
        $this->ticket->tags()->attach(Tag::factory()->create());
        $count = [];
        DB::listen(function (QueryExecuted $query) use (&$count): void {
            $key = $query->sql.json_encode($query->bindings);
            $count[$key] = ($count[$key] ?? 0) + 1;
        });

        $tela->dispatch('realtime-reconnected');

        $this->assertSame([], array_keys(array_filter($count, fn (int $n): bool => $n > 1)));
    }
}
