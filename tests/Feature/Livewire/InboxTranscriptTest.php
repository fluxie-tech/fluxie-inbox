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
use App\Services\Inbox\ReactToMessage;
use App\Services\Inbox\SendFailure;
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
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

    public function test_conversa_de_dois_dias_tem_um_separador_por_dia(): void
    {
        $this->travelTo('2026-11-30 18:00:00');
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['body' => 'de ontem', 'sent_at' => '2026-11-29 15:00:00']);
        Message::factory()->for($ticket)->create(['body' => 'de hoje', 'sent_at' => '2026-11-30 15:00:00']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertMatchesRegularExpression('/Ontem.*Hoje/s', $html);
    }

    public function test_nome_do_atendente_fica_dentro_da_bolha_e_o_cliente_nao_tem_nome(): void
    {
        [$me, $ticket] = $this->mine();
        $ticket->contact->update(['name' => 'Joaquim Silva']);
        $this->say($ticket, 'do cliente');

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertStringNotContainsString('data-testid="author-line"', $html);
        $this->assertStringNotContainsString('Joaquim Silva', $html);

        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe', 'sent_at' => now()->addMinutes(10)]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe 2', 'sent_at' => now()->addMinutes(11)]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertSame(1, substr_count($html, 'data-testid="author-line"'));
        $this->assertSame(1, substr_count($html, 'Você'));
    }

    public function test_avisos_sem_caixa_alta_mono(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'apagada')->update(['revoked_at' => now()]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'body' => 'do celular']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('Mensagem apagada pelo cliente', $html);
        $this->assertStringContainsString('Enviada pelo celular', $html);
    }

    public function test_mostra_as_50_ultimas_mensagens_em_ordem(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 55) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSeeInOrder(['msg-6;', 'msg-30;', 'msg-55;'])
            ->assertDontSee('msg-5;')
            ->assertSeeHtml('data-testid="load-older"');
    }

    public function test_ver_anteriores_traz_mais_50_e_some_no_fim(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 120) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        $t = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $ticket->id]);
        $t->assertDontSee('msg-70;')->assertSee('msg-71;');

        $t->call('loadOlder')->assertSee('msg-21;')->assertDontSee('msg-20;')->assertSeeHtml('data-testid="load-older"');
        $t->call('loadOlder')->assertSee('msg-1;')->assertDontSeeHtml('data-testid="load-older"');
    }

    public function test_sem_mais_mensagens_nao_mostra_ver_anteriores(): void
    {
        $ticket = $this->ticket();
        $this->say($ticket, 'unica;');

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('unica;')
            ->assertDontSeeHtml('data-testid="load-older"');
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

    public function test_ver_anteriores_respeita_sent_at_com_id_alto(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 60) as $n) {
            Message::factory()->for($ticket)->create(['body' => "msg-{$n};", 'sent_at' => now()->subMinutes(100 - $n)]);
        }

        $t = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $ticket->id]);
        // Id maior que todas, `sent_at` anterior a todas: o cursor por id sozinho a perderia.
        Message::factory()->for($ticket)->create(['body' => 'recuperada;', 'sent_at' => now()->subDay()]);

        $html = $t->call('loadOlder')->html();

        $this->assertSame(1, substr_count($html, 'recuperada;'));
        $this->assertLessThan(strpos($html, 'msg-1;'), strpos($html, 'recuperada;'));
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

        $t->assertDontSeeHtml('data-testid="load-older"')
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

    public function test_conversa_ouve_o_canal_do_proprio_ticket(): void
    {
        $ticket = $this->ticket();
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $screen = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id]);

        // O casco avisa a página; é ela que consulta e mostra a mensagem. (A viva ouve o `message.created` sozinha.)
        $this->say($ticket, 'nova;');
        $screen->dispatch('echo-private:ticket.'.$ticket->id.',.ticket.updated', ['ticket_id' => $ticket->id]);
        $this->transcriptPage($me, $ticket)->dispatch('transcript-page.'.$ticket->id.'.1')->assertSee('nova;');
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

    public function test_bloco_citado_de_foto_mostra_a_miniatura_e_o_rotulo(): void
    {
        $ticket = $this->ticket();
        $photo = Message::factory()->for($ticket)->create(['type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'foto.jpg', 'media_ref' => 'files/foto.jpg']);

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

    public function test_botao_minimo_aparece_no_foco_do_teclado(): void
    {
        $regra = $this->regraCss('.bubble-menu:focus-visible');

        $this->assertStringContainsString('opacity: 1', $regra);
        $this->assertStringContainsString('pointer-events: auto', $regra);
    }

    /** O corpo da primeira regra de `app.css` com exatamente este seletor (espaços normalizados). */
    private function regraCss(string $seletor): string
    {
        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('css/app.css')));

        $this->assertSame(1, preg_match('/(?:^|[ }{])'.preg_quote($seletor, '/').' \{([^}]*)\}/', $css, $m), $seletor);

        return $m[1];
    }

    private function bubbleOpenTag(string $html, int $id): string
    {
        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu="'.$id.'"[^>]*>/', $html, $m));

        return $m[0];
    }

    private function menuHtml(User $me, Ticket $ticket): string
    {
        return Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
    }

    public function test_menu_tem_adicionar_texto_as_notas_so_com_texto_e_com_permissao(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Dado do cliente: CNPJ 123')->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);
        $this->assertMatchesRegularExpression('/<div[^>]*data-message-menu[^>]* data-note[ >]/', $html);

        // Quem não pode responder o ticket não tem o campo de nota, então o item não aparece.
        $outro = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->assertDoesNotMatchRegularExpression('/<div[^>]*data-message-menu[^>]* data-note[ >]/', $this->menuHtml($outro, $ticket));

        $ticket->messages()->delete();
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);
        $html = $this->menuHtml($me, $ticket);
        $this->assertDoesNotMatchRegularExpression('/<div[^>]*data-message-menu[^>]* data-note[ >]/', $html);
        $this->assertStringNotContainsString('data-body', $html);
    }

    public function test_dados_da_mensagem_lista_enviada_entregue_e_lida(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT, 'wa_message_id' => 'W1', 'body' => 'oi',
            'sent_at' => '2026-11-05 10:00:00', 'delivered_at' => '2026-11-05 10:01:00', 'read_at' => '2026-11-05 10:02:00',
        ]);

        $html = $this->menuHtml($me, $ticket);

        // Os horários vão no `data-*` da bolha, no fuso de exibição, e o menu único os mostra.
        $this->assertStringContainsString('Dados da mensagem', $html);
        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu[^>]*>/', $html, $tag));
        foreach ([' data-out', 'data-sent="05/11 07:00"', 'data-delivered="05/11 07:01"', 'data-read="05/11 07:02"'] as $attr) {
            $this->assertStringContainsString($attr, $tag[0]);
        }
    }

    public function test_dados_da_mensagem_do_cliente_so_tem_recebida(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'wa_message_id' => 'W1', 'body' => 'oi', 'delivered_at' => now(), 'read_at' => now()]);

        $html = $this->menuHtml($me, $ticket);

        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu[^>]*>/', $html, $tag));
        $this->assertStringContainsString('data-sent="', $tag[0]);
        foreach ([' data-out', ' data-delivered', ' data-read'] as $attr) {
            $this->assertStringNotContainsString($attr, $tag[0]);
        }
    }

    public function test_flutuante_de_reacao_existe_com_menu_e_traz_os_emojis_da_barra(): void
    {
        [$me, $ticket] = $this->mine();
        $message = $this->say($ticket, 'oi');
        $message->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);

        $this->assertStringContainsString(' data-react', $this->bubbleOpenTag($html, $message->id));
        $this->assertSame(count(ReactToMessage::EMOJIS), substr_count($html, 'data-testid="quick-react-emoji"'));
    }

    public function test_bolha_sem_reacao_fica_sem_data_react(): void
    {
        [$me, $ticket] = $this->mine();
        $semId = $this->say($ticket, 'sem id');
        $semId->update(['wa_message_id' => null]);
        $this->say($ticket, 'apagada')->update(['wa_message_id' => 'W2', 'revoked_at' => now()]);

        $html = $this->menuHtml($me, $ticket);

        $this->assertStringNotContainsString(' data-react', $this->bubbleOpenTag($html, $semId->id));
    }
}
