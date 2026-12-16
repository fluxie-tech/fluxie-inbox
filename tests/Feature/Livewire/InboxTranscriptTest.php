<?php

namespace Tests\Feature\Livewire;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\SendFailure;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MountsTranscriptPage;
use Tests\TestCase;

class InboxTranscriptTest extends TestCase
{
    use MountsTranscriptPage;
    use RefreshDatabase;

    /**
     * Os corpos das mensagens que as páginas do casco cobrem, na ordem: soma o intervalo de cada item de `pages` (o casco não renderiza
     * as bolhas; cada página é um filho).
     *
     * @return list<string>
     */
    private function shown(Testable $casco, Ticket $ticket, User $me): array
    {
        $query = app(TranscriptQuery::class);

        return collect($casco->get('pages'))
            ->flatMap(fn (array $page) => $query->range($me, $ticket->id, $page['from'], $page['to'])['messages']->pluck('body'))->values()->all();
    }

    private function ticket(?Sector $sector = null): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'sector_id' => $sector?->id,
        ]);
    }

    private function say(Ticket $ticket, string $body): Message
    {
        return Message::factory()->for($ticket)->create(['body' => $body]);
    }

    /** @return array{0: User, 1: Ticket} um admin e um ticket em atendimento com ele */
    private function mine(): array
    {
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $ticket = $this->ticket();
        $ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        return [$me, $ticket];
    }

    /** @return array<string, array{0: MessageOrigin, 1: string|null}> */
    public static function rotulosDeOrigem(): array
    {
        return [
            'automação' => [MessageOrigin::BOT, 'Automação'],
            'celular da empresa' => [MessageOrigin::FORA_DO_PAINEL, 'Pelo celular da empresa'],
            'painel' => [MessageOrigin::PAINEL, null],
        ];
    }

    #[DataProvider('rotulosDeOrigem')]
    public function test_rotulo_de_origem_da_bolha(MessageOrigin $origin, ?string $label): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => $origin, 'body' => 'resposta de saída']);

        $screen = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->assertSee('resposta de saída');

        foreach (['Automação', 'Pelo celular da empresa'] as $candidate) {
            $candidate === $label ? $screen->assertSee($candidate) : $screen->assertDontSee($candidate);
        }
    }

    public function test_ver_anteriores_traz_mais_50_e_some_no_fim(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 120) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        $t = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $ticket->id]);
        $t->assertDontSee('msg-70;')->assertSee('msg-71;');

        $t->call('loadOlder')->assertSee('msg-21;')->assertDontSee('msg-20;');
        $t->call('loadOlder')->assertSee('msg-1;');
    }

    public function test_evento_mantem_as_mensagens_ja_carregadas(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 60) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $t = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id]);
        $t->call('loadOlder');
        $this->say($ticket, 'nova;');

        $t->dispatch('echo-private:ticket.'.$ticket->id.',.ticket.updated', ['ticket_id' => $ticket->id]);

        $shown = $this->shown($t, $ticket, $me);
        $this->assertContains('msg-1;', $shown);
        $this->assertContains('nova;', $shown);
    }

    public function test_mensagem_nova_nao_tira_a_mais_antiga_da_tela(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 50) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $t = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id]);
        $abertura = $t->get('pages')[0]['from'];

        foreach (range(1, 3) as $n) {
            $this->say($ticket, "nova-{$n};");
        }

        $t->dispatch('echo-private:ticket.'.$ticket->id.',.message.created', ['ticket_id' => $ticket->id]);

        $query = app(TranscriptQuery::class);
        [$selada, $viva] = array_map(fn (array $page): array => $query->range($me, $ticket->id, $page['from'], $page['to'])['messages']->pluck('body')->all(), $t->get('pages'));
        $this->assertContains('msg-1;', $selada);
        $this->assertContains('nova-3;', $viva);
        $this->assertCount(53, $this->shown($t, $ticket, $me));
        $this->assertSame($abertura, $t->get('pages')[0]['from']);
    }

    public function test_ver_anteriores_para_no_teto(): void
    {
        $ticket = $this->ticket();
        $total = TranscriptQuery::MAX + 10;
        $rows = [];

        foreach (range(1, $total) as $n) {
            $rows[] = [
                'ticket_id' => $ticket->id, 'channel_id' => $ticket->channel_id, 'contact_id' => $ticket->contact_id,
                'wa_message_id' => "lote-{$n}", 'direction' => 'in', 'type' => 'text', 'body' => "m{$n};", 'origin' => 'contato',
                'sent_at' => now()->subSeconds($total - $n)->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        Message::query()->insert($rows);

        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $t = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id]);

        foreach (range(1, 25) as $unused) {
            $t->call('loadOlder');
        }

        $t->assertDontSee('Ver mensagens anteriores')
            ->assertSee('Para ver mensagens mais antigas, abra a conversa no Histórico depois de encerrar.');
        $shown = $this->shown($t, $ticket, $me);
        $this->assertContains("m{$total};", $shown);
        $this->assertNotContains('m10;', $shown);
        $this->assertCount(TranscriptQuery::MAX, $shown);
    }

    public function test_pages_e_travado(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $this->ticket()->id])
            ->set('pages', [['id' => 1, 'from' => ['sent_at' => '2000-01-01 00:00:00', 'id' => 1], 'to' => null, 'notes' => '0:0']]);
    }

    public function test_usuario_sem_acesso_ao_ticket_nao_ve_mensagens(): void
    {
        $ticket = $this->ticket(Sector::factory()->create());
        $this->say($ticket, 'segredo;');

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))
            ->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertDontSee('segredo;');
    }

    public function test_ticket_updated_do_ticket_aberto_atualiza(): void
    {
        // Eco do celular casando com a linha pendente e fusão de contatos mexem em mensagens e disparam só `ticket.updated`.
        $ticket = $this->ticket();
        $other = $this->ticket();
        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id]);

        $this->say($ticket, 'nova;');

        $screen->dispatch('echo-private:ticket.'.$ticket->id.',.ticket.updated', ['ticket_id' => $other->id])->assertNotDispatched('transcript-page.'.$ticket->id.'.1');
        $screen->dispatch('echo-private:ticket.'.$ticket->id.',.ticket.updated', ['ticket_id' => $ticket->id])->assertDispatched('transcript-page.'.$ticket->id.'.1');
    }

    public function test_bloco_citado_aparece_escapado(): void
    {
        $user = User::factory()->create(['role' => UserRole::ADMIN]);
        $ticket = $this->ticket();
        Message::factory()->for($ticket)->create(['wa_message_id' => 'ORIG1', 'body' => 'preço?']);
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'author_user_id' => $user->id,
            'body' => 'Segue',
            'quoted_wa_message_id' => 'ORIG1',
            'quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => '<script>x</script> *a'],
        ]);
        Message::factory()->for($ticket)->create(['body' => 'outra', 'quoted_wa_message_id' => 'FORA', 'quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'antiga']]);

        $html = Livewire::actingAs($user)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt; *a', $html);
    }

    /** @param array<string, mixed> $snapshot */
    private function quotedReply(Ticket $ticket, array $snapshot): string
    {
        $user = User::factory()->create(['role' => UserRole::ADMIN]);
        Message::factory()->for($ticket)->create(['wa_message_id' => 'ORIGM', 'body' => 'resposta', 'quoted_wa_message_id' => 'ORIGM', 'quoted_snapshot' => $snapshot]);

        return Livewire::actingAs($user)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
    }

    public function test_falha_com_texto_cru_do_waha_aparece_em_portugues(): void
    {
        $ticket = $this->ticket();
        $user = User::factory()->create(['role' => UserRole::ADMIN]);
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $user->id, 'wa_message_id' => null,
            'delivery_status' => DeliveryStatus::FAILED, 'failure_code' => SendFailure::REFUSED,
            'failure_reason' => 'WAHA respondeu 500: 2 UNKNOWN: recipient is not on WhatsApp: no LID found for 5534998688259@s.whatsapp.net from server',
        ]);

        $html = Livewire::actingAs($user)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('Este número não tem WhatsApp ou mudou.', $html);
        $this->assertStringNotContainsString('no LID found', $html);
    }

    public function test_bloco_citado_de_foto_mostra_a_miniatura_e_o_rotulo(): void
    {
        $ticket = $this->ticket();
        // A foto fica noutro ticket: a rota dela só pode vir da miniatura da citação, não da bolha da própria foto.
        $photo = Message::factory()->for($this->ticket())->create(['type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'foto.jpg', 'media_ref' => 'files/foto.jpg']);

        $html = $this->quotedReply($ticket, ['author' => 'Maria', 'type' => 'media', 'excerpt' => 'Foto', 'media' => ['message_id' => $photo->id, 'kind' => 'image', 'name' => 'foto.jpg']]);

        $this->assertStringContainsString(route('midia', $photo), $html);
        $this->assertStringNotContainsString('onerror', $html, 'sem atributo inline: a CSP vai ficar em modo de bloqueio');
        $this->assertStringContainsString('Foto', $html);
    }

    public function test_bloco_citado_de_documento_mostra_o_nome_e_nenhuma_imagem(): void
    {
        $ticket = $this->ticket();

        $html = $this->quotedReply($ticket, ['author' => 'Maria', 'type' => 'media', 'excerpt' => 'COTAÇÃO FLUXIE.docx', 'media' => ['message_id' => 1, 'kind' => 'document', 'name' => 'COTAÇÃO FLUXIE.docx']]);

        $this->assertStringContainsString('COTAÇÃO FLUXIE.docx', $html);
    }

    public function test_bloco_citado_antigo_sem_media_continua_so_com_texto(): void
    {
        $html = $this->quotedReply($this->ticket(), ['author' => 'Maria', 'type' => 'media', 'excerpt' => 'Foto']);

        $this->assertStringContainsString('Foto', $html);
    }

    public function test_nome_do_arquivo_citado_sai_escapado(): void
    {
        $html = $this->quotedReply($this->ticket(), ['author' => 'Maria', 'type' => 'media', 'excerpt' => '<b>x</b>.docx', 'media' => ['message_id' => 1, 'kind' => 'document', 'name' => '<b>x</b>.docx']]);

        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;.docx', $html);
    }

    public function test_envio_pelo_composer_avisa_o_transcript(): void
    {
        Queue::fake();
        [$me, $ticket] = $this->mine();

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->set('draft', 'oi do atendente')->call('send')
            ->assertDispatched('transcript-refresh');
    }

    public function test_reenviar_avisa_o_transcript(): void
    {
        Queue::fake();
        [$me, $ticket] = $this->mine();
        $failed = Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id,
            'delivery_status' => DeliveryStatus::FAILED, 'failure_code' => SendFailure::EXPIRED, 'wa_message_id' => null,
        ]);

        Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)
            ->call('resend', $failed->id, true)
            ->assertDispatched('transcript-refresh');
    }
}
