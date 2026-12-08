<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketUpdated;
use App\Livewire\Alerts\Bell;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Notifications\NoteMention;
use App\Services\Inbox\NoteMentions;
use App\Services\Inbox\TicketNoteTrash;
use App\Services\Inbox\TranscriptQuery;
use App\Support\NoteBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class NoteMentionTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(User $owner, TicketStatus $status = TicketStatus::EM_ATENDIMENTO, ?Sector $sector = null): Ticket
    {
        return Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => $status, 'assigned_user_id' => $owner->id, 'sector_id' => $sector?->id]);
    }

    private function attendant(Sector $sector): User
    {
        $user = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $user->sectors()->attach($sector);

        return $user;
    }

    private function writer(): User
    {
        return User::factory()->create(['role' => UserRole::SUPERVISOR]);
    }

    /** @param  list<int>  $ids */
    private function save(User $me, Ticket $ticket, string $draft, array $ids): void
    {
        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->set('draft', $draft)->call('saveNote', $ids)->assertHasNoErrors();
    }

    public function test_menciona_colega_que_ve_o_ticket_e_o_payload_tem_so_as_quatro_chaves(): void
    {
        Notification::fake();
        $me = $this->writer();
        $maria = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Maria']);
        $ticket = $this->ticket($me);

        $this->save($me, $ticket, 'Oi @Maria, vê isso', [$maria->id]);

        $note = TicketNote::query()->firstOrFail();
        $this->assertSame([$maria->id], $note->mentions);
        Notification::assertSentTo($maria, NoteMention::class, function (NoteMention $n) use ($maria, $ticket, $note): bool {
            $this->assertSame(['kind' => 'mention', 'level' => 'comum', 'ticket_id' => $ticket->id, 'note_id' => $note->id], $n->toArray($maria));

            return true;
        });
    }

    public function test_ids_invalidos_nao_notificam_e_a_nota_guarda_so_os_validos(): void
    {
        Notification::fake();
        $sector = Sector::factory()->create();
        $other = Sector::factory()->create();
        $me = $this->writer();
        $ticket = $this->ticket($me, TicketStatus::EM_ATENDIMENTO, $sector);
        $valid = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $valid->sectors()->attach($sector);
        $blind = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $blind->sectors()->attach($other);
        $inactive = User::factory()->create(['role' => UserRole::SUPERVISOR, 'active' => false]);

        $this->save($me, $ticket, 'nota', [$me->id, $blind->id, $inactive->id, 999999, $valid->id, $valid->id]);

        $this->assertSame([$valid->id], TicketNote::query()->firstOrFail()->mentions);
        Notification::assertSentTo($valid, NoteMention::class);
        Notification::assertNotSentTo([$me, $blind, $inactive], NoteMention::class);
        Notification::assertCount(1);
    }

    public function test_a_nota_guarda_as_mencoes_em_ordem_de_nome(): void
    {
        Notification::fake();
        $me = $this->writer();
        $zeca = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Zeca']);
        $ana = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Ana']);

        $this->save($me, $this->ticket($me), 'nota', [$zeca->id, $ana->id]);

        $this->assertSame([$ana->id, $zeca->id], TicketNote::query()->firstOrFail()->mentions);
    }

    public function test_desfazer_sem_token_salvo_nao_le_o_ticket(): void
    {
        $me = $this->writer();
        $ticket = $this->ticket($me);
        $tickets = 0;
        \DB::listen(function ($q) use (&$tickets): void {
            $tickets += str_contains($q->sql, 'from "tickets"') ? 1 : 0;
        });

        $this->assertFalse(app(TicketNoteTrash::class)->restore($me, $ticket->id, 'token-que-nao-existe'));
        $this->assertSame(0, $tickets);
    }

    public function test_desfazer_le_o_ticket_uma_vez(): void
    {
        $me = $this->writer();
        $ticket = $this->ticket($me);
        $note = TicketNote::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $me->id]);
        $service = app(TicketNoteTrash::class);
        $token = $service->delete($note, $me);
        $tickets = 0;
        // Conta só a carga do ticket: o `exists` da policy `note` é a checagem de acesso, não a leitura.
        \DB::listen(function ($q) use (&$tickets): void {
            $tickets += str_starts_with($q->sql, 'select * from "tickets"') ? 1 : 0;
        });

        $this->assertTrue($service->restore($me, $ticket->id, $token));
        $this->assertSame(1, $tickets);
    }

    public function test_nota_sem_mencao_nao_guarda_nem_notifica(): void
    {
        Notification::fake();
        $me = $this->writer();

        $this->save($me, $this->ticket($me), 'só uma nota', []);

        $this->assertNull(TicketNote::query()->firstOrFail()->mentions);
        Notification::assertNothingSent();
    }

    public function test_mentionable_bate_com_can_view_em_todos_os_cenarios_e_nao_traz_o_proprio_usuario(): void
    {
        $a = Sector::factory()->create();
        $b = Sector::factory()->create();
        $me = $this->writer();
        $users = [
            'admin' => User::factory()->create(['role' => UserRole::ADMIN]),
            'supervisor' => User::factory()->create(['role' => UserRole::SUPERVISOR]),
            'inativo' => User::factory()->create(['role' => UserRole::SUPERVISOR, 'active' => false]),
            'do setor' => $this->attendant($a),
            'de outro setor' => $this->attendant($b),
            'sem setor' => User::factory()->create(['role' => UserRole::ATENDENTE]),
        ];
        $users['responsavel'] = User::factory()->create(['role' => UserRole::ATENDENTE]);

        $channel = Channel::factory()->create();

        foreach (TicketStatus::cases() as $status) {
            foreach ([$a, null] as $sector) {
                $ticket = Ticket::factory()->create(['channel_id' => $channel->id, 'status' => $status, 'sector_id' => $sector?->id, 'assigned_user_id' => $status === TicketStatus::PENDENTE ? null : $users['responsavel']->id]);
                $expected = User::query()->whereKeyNot($me->id)->get()->filter(fn (User $u): bool => $u->can('view', $ticket))->pluck('id')->sort()->values()->all();
                $actual = app(NoteMentions::class)->candidates($ticket, $me)->pluck('id')->sort()->values()->all();

                $this->assertSame($expected, $actual, "status {$status->value}, setor ".($sector?->id ?? 'nenhum'));
                $this->assertNotContains($me->id, $actual);
            }
        }
    }

    public function test_mentionable_do_inbox_devolve_id_e_nome_sem_consulta_por_pessoa(): void
    {
        $me = $this->writer();
        $ticket = $this->ticket($me);
        User::factory()->count(6)->create(['role' => UserRole::SUPERVISOR]);

        $component = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id);
        $this->assertArrayNotHasKey('html', $component->call('mentionable')->effects, 'o primeiro @ não redesenha o Inbox');
        $count = function () use ($component): int {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $component->instance()->mentionable();

            return count(\DB::getQueryLog());
        };

        $with6 = $count();
        User::factory()->count(6)->create(['role' => UserRole::SUPERVISOR]);
        $with12 = $count();
        $list = $component->instance()->mentionable();

        $this->assertSame($with6, $with12, 'o número de consultas não cresce com as pessoas');
        $this->assertNotEmpty($list);
        $this->assertSame(['id', 'name'], array_keys($list[0]));
    }

    public function test_a_nota_destaca_o_nome_mencionado_e_escapa_o_resto(): void
    {
        $maria = User::factory()->create(['name' => 'Maria <b>&Co']);
        $note = TicketNote::factory()->create(['body' => '<script>x</script> @Maria <b>&Co oi @Outro', 'mentions' => [$maria->id]]);

        $html = (string) NoteBody::html($note);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<span data-mention class="', $html);
        $this->assertStringContainsString('>@Maria &lt;b&gt;&amp;Co</span>', $html);
        $this->assertStringContainsString('@Outro', $html);
        $this->assertStringNotContainsString('data-mention class="'.'">@Outro', $html);
    }

    public function test_arroba_no_meio_de_palavra_nao_ganha_destaque(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $note = TicketNote::factory()->create(['body' => 'fulano@Ana.com e (@Ana)', 'mentions' => [$ana->id]]);

        $html = (string) NoteBody::html($note);

        $this->assertSame(1, substr_count($html, 'data-mention'));
        $this->assertStringContainsString('fulano@Ana.com', $html);
    }

    public function test_desfazer_apagar_mantem_as_mencoes(): void
    {
        Notification::fake();
        $me = $this->writer();
        $maria = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Maria']);
        $ticket = $this->ticket($me);
        $note = TicketNote::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $me->id, 'mentions' => [$maria->id]]);
        $service = app(TicketNoteTrash::class);

        $token = $service->delete($note, $me);
        $service->restore($me, $ticket->id, $token);

        $this->assertSame([$maria->id], TicketNote::query()->where('ticket_id', $ticket->id)->firstOrFail()->mentions);
        Notification::assertNothingSent();
    }

    public function test_destaque_distingue_ana_de_ana_paula_e_aceita_aspas_no_nome(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $paula = User::factory()->create(['name' => 'Ana Paula']);
        $quote = User::factory()->create(['name' => 'Zé "Zeca"']);
        $note = TicketNote::factory()->create(['body' => '@Ana Paula, @Ana e @Zé "Zeca"', 'mentions' => [$ana->id, $paula->id, $quote->id]]);

        $html = (string) NoteBody::html($note);

        $this->assertSame(3, substr_count($html, 'data-mention'));
        $this->assertStringContainsString('>@Ana Paula</span>', $html);
        $this->assertStringContainsString('>@Ana</span>', $html);
        $this->assertStringContainsString('>@Zé &quot;Zeca&quot;</span>', $html);
    }

    public function test_as_notas_da_pagina_resolvem_os_nomes_com_uma_consulta(): void
    {
        $me = $this->writer();
        $ticket = $this->ticket($me);
        $maria = User::factory()->create(['name' => 'Maria']);
        $joao = User::factory()->create(['name' => 'João']);
        foreach (range(1, 5) as $i) {
            TicketNote::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $me->id, 'body' => "@Maria @João {$i}", 'mentions' => [$maria->id, $joao->id]]);
        }
        // Mensagens com atendente na conversa: o carregamento do remetente também consulta `users`.
        foreach (range(1, 3) as $i) {
            Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'author_user_id' => $me->id, 'sent_at' => now()->subMinutes(10 - $i)]);
        }

        \DB::enableQueryLog();
        $range = app(TranscriptQuery::class)->range($me, $ticket->id, null, null);
        $notes = $range['notes'];
        // Lê o autor como a timeline faz: sem `author` no eager load, cada leitura vira uma consulta.
        $range['messages']->each(fn (Message $m): ?string => $m->author?->name);
        $notes->each(fn (TicketNote $n): ?string => $n->author?->name);
        $html = $notes->map(fn (TicketNote $n): string => (string) NoteBody::html($n))->implode('');
        // Só a consulta de nomes do NoteMentions (`pluck` de name e id); o remetente das mensagens também lê `users`.
        $log = collect(\DB::getQueryLog());
        $names = $log->filter(fn (array $q): bool => str_starts_with($q['query'], 'select "name", "id" from "users"'))->count();
        // Trava contra N+1: nomes das menções, autor das notas e autor das mensagens, uma consulta cada por render.
        $users = $log->filter(fn (array $q): bool => str_contains($q['query'], 'from "users"'))->count();

        $this->assertSame(10, substr_count($html, 'data-mention'));
        $this->assertSame(1, $names);
        $this->assertLessThanOrEqual(3, $users);
    }

    public function test_nota_aparece_a_todos_mesmo_se_o_aviso_falhar(): void
    {
        Event::fake([TicketUpdated::class]);
        Notification::shouldReceive('send')->andThrow(new RuntimeException('falhou'));
        $me = $this->writer();
        $maria = User::factory()->create(['role' => UserRole::SUPERVISOR, 'name' => 'Maria']);
        $ticket = $this->ticket($me);

        $component = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->set('draft', 'Oi @Maria')->call('saveNote', [$maria->id]);

        $component->assertHasNoErrors()->assertSet('draft', '');
        $this->assertSame(1, TicketNote::query()->where('ticket_id', $ticket->id)->count());
        Event::assertDispatched(TicketUpdated::class);
    }

    public function test_desfazer_nao_recria_nota_em_ticket_encerrado(): void
    {
        $me = $this->writer();
        $ticket = $this->ticket($me);
        $note = TicketNote::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $me->id]);
        $service = app(TicketNoteTrash::class);

        $token = $service->delete($note, $me);
        $ticket->update(['status' => TicketStatus::ENCERRADO]);

        $this->assertFalse($service->restore($me, $ticket->id, $token));
        $this->assertSame(0, TicketNote::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_mentionable_e_negado_em_conversa_encerrada(): void
    {
        $me = $this->writer();
        $ticket = $this->ticket($me, TicketStatus::ENCERRADO);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->call('mentionable')->assertForbidden();
    }

    public function test_sino_mostra_a_mencao_com_texto_e_link_para_a_conversa(): void
    {
        $me = $this->writer();
        $maria = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $ticket = $this->ticket($me);
        $note = TicketNote::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $me->id]);
        $maria->notify(new NoteMention($note));

        $component = Livewire::actingAs($maria)->test(Bell::class)->assertSee('Mencionou você numa nota');
        $id = $maria->notifications()->firstOrFail()->id;
        $component->call('open', $id)->assertRedirect(route('inbox', ['ticket' => $ticket->id]));
    }
}
