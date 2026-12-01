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
use App\Models\MessageReaction;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ReactToMessage;
use App\Services\Inbox\SendFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Attributes\On;
use Livewire\Livewire;
use ReflectionAttribute;
use ReflectionMethod;
use Tests\TestCase;

class InboxTranscriptTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_bolha_da_equipe_usa_o_token_e_a_do_cliente_fica_vazada_no_escuro(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'do cliente');
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('[--bubble-bg:var(--color-bubble-out)]', $html);
        $this->assertStringContainsString('dark:[--bubble-bg:var(--color-canvas)]', $html);
        $this->assertStringContainsString('max-w-[min(75%,68ch)]', $html);
        $this->assertStringNotContainsString('max-w-[75%]', $html);
    }

    public function test_conversa_de_dois_dias_tem_um_separador_por_dia(): void
    {
        $this->travelTo('2026-11-30 18:00:00');
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['body' => 'de ontem', 'sent_at' => '2026-11-29 15:00:00']);
        Message::factory()->for($ticket)->create(['body' => 'de hoje', 'sent_at' => '2026-11-30 15:00:00']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(2, substr_count($html, 'data-testid="day-separator"'));
        $this->assertSame(2, substr_count($html, 'role="separator"'));
        $this->assertMatchesRegularExpression('/Ontem.*Hoje/s', $html);
    }

    public function test_primeira_bolha_do_grupo_tem_linha_de_autor_e_as_seguintes_nao(): void
    {
        [$me, $ticket] = $this->mine();
        $ticket->contact->update(['name' => 'Joaquim Silva']);
        Message::factory()->for($ticket)->create(['body' => 'primeira', 'sent_at' => now()->subMinutes(2)]);
        Message::factory()->for($ticket)->create(['body' => 'segunda', 'sent_at' => now()->subMinute()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(1, substr_count($html, 'data-testid="author-line"'));
        $this->assertSame(1, substr_count($html, 'data-continues="1"'));
        $this->assertStringContainsString('Joaquim Silva', $html);
    }

    public function test_espaco_entre_itens_vem_da_margem_de_cima_de_cada_um_e_nao_do_conteiner(): void
    {
        $this->travelTo('2026-11-30 18:00:00');
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['body' => 'de ontem', 'sent_at' => '2026-11-29 15:00:00']);
        Message::factory()->for($ticket)->create(['body' => 'primeira', 'sent_at' => '2026-11-30 15:00:00']);
        Message::factory()->for($ticket)->create(['body' => 'segunda', 'sent_at' => '2026-11-30 15:01:00']);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe', 'sent_at' => '2026-11-30 15:02:00']);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT, 'body' => 'da automacao', 'sent_at' => '2026-11-30 15:03:00']);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'body' => 'do celular', 'sent_at' => '2026-11-30 15:04:00']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('space-y-2', $html);
        $this->assertStringNotContainsString('-mb-1', $html);
        $this->assertStringNotContainsString('mt-0.5!', $html);

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $classes = fn (string $query): array => array_map(fn (\DOMElement $n) => preg_split('/\s+/', trim($n->getAttribute('class'))), iterator_to_array($xpath->query($query)));
        $row = fn (string $texto): string => '//div[starts-with(@id, "message-")][.//*[contains(text(), "'.$texto.'")]]';

        // O primeiro item (o separador de ontem) não tem margem de cima; o segundo separador tem 8 px.
        $separators = $classes('//*[@data-testid="day-separator"]');
        $this->assertNotContains('mt-2', $separators[0]);
        $this->assertContains('mt-2', $separators[1]);
        // Linha de autor: 8 px, e a bolha logo depois dela, 4 px (a do cliente e a da equipe).
        foreach ($classes('//*[@data-testid="author-line"]') as $author) {
            $this->assertContains('mt-2', $author);
        }
        $this->assertContains('mt-1', $classes($row('primeira'))[0]);
        $this->assertContains('mt-1', $classes($row('da equipe'))[0]);
        // Bolha que continua o grupo: 2 px.
        $this->assertContains('mt-0.5', $classes($row('segunda'))[0]);
        // Automação e celular não levam linha de autor: a bolha abre o grupo com 8 px.
        $this->assertContains('mt-2', $classes($row('da automacao'))[0]);
        $this->assertContains('mt-2', $classes($row('do celular'))[0]);
    }

    public function test_mensagem_do_proprio_usuario_mostra_voce(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'minha']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        preg_match('/data-testid="author-line"[^>]*><span[^>]*>([^<]*)<\/span><\/p>/', $html, $author);
        $this->assertSame('Você', $author[1] ?? null);
    }

    public function test_mostra_as_200_ultimas_mensagens_em_ordem(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 205) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSeeInOrder(['msg-6;', 'msg-100;', 'msg-205;'])
            ->assertDontSee('msg-5;');
    }

    public function test_usuario_sem_acesso_ao_ticket_nao_ve_mensagens(): void
    {
        $ticket = $this->ticket(Sector::factory()->create());
        $this->say($ticket, 'segredo;');

        Livewire::actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))
            ->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertDontSee('segredo;');
    }

    public function test_evento_de_outro_ticket_nao_atualiza(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket();
        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id]);

        $this->say($ticket, 'nova;');

        $screen->dispatch('echo-private:inbox,.message.created', ['ticket_id' => $other->id])->assertDontSee('nova;');
        $screen->dispatch('echo-private:inbox,.message.created', ['ticket_id' => $ticket->id])->assertSee('nova;');
    }

    public function test_ticket_updated_do_ticket_aberto_atualiza(): void
    {
        // Eco do celular casando com a linha pendente e fusão de contatos mexem em mensagens e disparam só `ticket.updated`.
        $ticket = $this->ticket();
        $other = $this->ticket();
        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id]);

        $this->say($ticket, 'nova;');

        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $other->id])->assertDontSee('nova;');
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $ticket->id])->assertSee('nova;');
    }

    public function test_bloco_citado_aparece_escapado_e_com_ancora_da_original(): void
    {
        $user = User::factory()->create(['role' => UserRole::ADMIN]);
        $ticket = $this->ticket();
        $original = Message::factory()->for($ticket)->create(['wa_message_id' => 'ORIG1', 'body' => 'preço?']);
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
        $this->assertStringContainsString('data-quote-target="'.$original->id.'"', $html);
        $this->assertStringContainsString('data-quote-target=""', $html, 'original fora da página: o bloco aparece mas não rola');
        $this->assertStringContainsString('id="message-'.$original->id.'"', $html);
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

        $this->assertSame(1, preg_match('/<img[^>]*size-14[^>]*>/', $html, $thumb));
        $this->assertStringContainsString(route('midia', $photo), $thumb[0]);
        $this->assertStringContainsString('x-on:error', $thumb[0], 'a miniatura some sozinha se a mídia expirou');
        $this->assertStringNotContainsString('onerror', $thumb[0], 'sem atributo inline: a CSP vai ficar em modo de bloqueio');
        $this->assertStringContainsString('Foto', $html);
    }

    public function test_bloco_citado_de_documento_mostra_o_nome_e_nenhuma_imagem(): void
    {
        $ticket = $this->ticket();

        $html = $this->quotedReply($ticket, ['author' => 'Maria', 'type' => 'media', 'excerpt' => 'COTAÇÃO FLUXIE.docx', 'media' => ['message_id' => 1, 'kind' => 'document', 'name' => 'COTAÇÃO FLUXIE.docx']]);

        $this->assertStringContainsString('COTAÇÃO FLUXIE.docx', $html);
        $this->assertStringNotContainsString('size-14', $html);
    }

    public function test_bloco_citado_antigo_sem_media_continua_so_com_texto(): void
    {
        $html = $this->quotedReply($this->ticket(), ['author' => 'Maria', 'type' => 'media', 'excerpt' => 'Foto']);

        $this->assertStringContainsString('Foto', $html);
        $this->assertStringNotContainsString('size-14', $html);
    }

    public function test_nome_do_arquivo_citado_sai_escapado(): void
    {
        $html = $this->quotedReply($this->ticket(), ['author' => 'Maria', 'type' => 'media', 'excerpt' => '<b>x</b>.docx', 'media' => ['message_id' => 1, 'kind' => 'document', 'name' => '<b>x</b>.docx']]);

        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;.docx', $html);
    }

    public function test_trecho_citado_encolhe_e_trunca(): void
    {
        $html = $this->quotedReply($this->ticket(), ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'Trecho longo da citação']);

        $this->assertSame(1, preg_match('/<span class="([^"]*)">Trecho longo da citação<\/span>/', $html, $trecho));
        $this->assertStringContainsString('min-w-0', $trecho[1], 'sem min-w-0 o item flex não encolhe e o trecho passa sob o botão do menu');
        $this->assertStringContainsString('truncate', $trecho[1]);
    }

    public function test_transcript_refresh_atualiza(): void
    {
        $ticket = $this->ticket();
        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id]);

        $this->say($ticket, 'nova;');

        $screen->dispatch('transcript-refresh')->assertSee('nova;');
    }

    public function test_digitar_barra_nao_consulta_o_transcript(): void
    {
        [$me, $ticket] = $this->mine();
        $screen = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $screen->set('draft', '/');

        $transcriptQueries = array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'limit 200'));
        $this->assertSame([], $transcriptQueries);
    }

    public function test_inbox_nao_escuta_message_status(): void
    {
        $events = array_map(
            fn (ReflectionAttribute $a): string => $a->getArguments()[0],
            (new ReflectionMethod(Inbox::class, 'refresh'))->getAttributes(On::class),
        );

        $this->assertNotContains('echo-private:inbox,.message.status', $events);
        $this->assertContains('echo-private:inbox,.ticket.updated', $events);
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

    public function test_menu_da_bolha_e_um_chevron_sem_linha_propria(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Bom dia')->update(['wa_message_id' => 'W1']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('data-testid="message-menu-button"', $html);
        $this->assertStringNotContainsString('mt-1 flex justify-end', $html, 'o menu não ocupa mais uma linha entre o texto e o horário');
    }

    public function test_bolha_tem_folga_igual_dos_dois_lados(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Ok')->update(['wa_message_id' => 'W1']);
        $apagada = $this->say($ticket, 'Oi');
        $apagada->update(['wa_message_id' => 'W2', 'revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertStringNotContainsString('ps-3 pe-9', $html);
        $this->assertSame(1, substr_count($html, '[@media(hover:none)]:pe-9'), 'só a bolha com menu reserva espaço, e só no toque');

        $this->actingAs($me);
        $readonly = view('livewire.inbox.transcript', ['messages' => $ticket->messages()->get(), 'readonly' => true])->render();
        $this->assertStringNotContainsString('message-menu-button', $readonly);
        $this->assertStringNotContainsString('[@media(hover:none)]:pe-9', $readonly);
    }

    public function test_fundo_da_bolha_e_do_botao_vem_da_mesma_variavel(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1', 'origin' => MessageOrigin::BOT]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('[--bubble-bg:color-mix(in_oklab,var(--color-bot)_15%,var(--color-canvas))]', $html);
        $this->assertStringContainsString('bg-(--bubble-bg)', $html);
        preg_match('/<button[^>]*data-testid="message-menu-button"[^>]*>/', $html, $m);
        $this->assertStringContainsString('var(--bubble-bg)', $m[0]);
        $this->assertStringNotContainsString('bg-surface/80', $m[0]);
    }

    public function test_chevron_aparece_no_hover_e_no_foco(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        preg_match('/<button[^>]*data-testid="message-menu-button"[^>]*>/', $html, $m);
        preg_match('/\sclass="([^"]*)"/', $m[0], $c);
        $classes = preg_split('/\s+/', trim($c[1]));

        foreach (['opacity-0', 'group-hover:opacity-100', 'focus-visible:opacity-100', '[@media(hover:none)]:opacity-100', 'translate-x-1', 'group-hover:translate-x-0', 'focus-visible:translate-x-0', 'motion-reduce:translate-x-0', 'transition-[opacity,translate]'] as $classe) {
            $this->assertContains($classe, $classes);
        }
    }

    public function test_chevron_oculto_nao_captura_clique(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        preg_match('/<button[^>]*data-testid="message-menu-button"[^>]*>/', $html, $m);
        preg_match('/\sclass="([^"]*)"/', $m[0], $c);
        $classes = preg_split('/\s+/', trim($c[1]));

        foreach (['pointer-events-none', 'group-hover:pointer-events-auto', 'focus-visible:pointer-events-auto', '[@media(hover:none)]:pointer-events-auto'] as $classe) {
            $this->assertContains($classe, $classes);
        }
    }

    public function test_setinha_sobre_midia_ou_citacao_flutua_sem_degrade(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Texto simples')->update(['wa_message_id' => 'W1']);
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'body' => 'com citação', 'quoted_wa_message_id' => 'W1', 'quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'antiga']]);
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W3', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        preg_match_all('/<button[^>]*data-testid="message-menu-button"[^>]*>/', $html, $m);

        $this->assertCount(3, $m[0]);
        $this->assertStringContainsString('linear-gradient', $m[0][0]);
        $this->assertStringNotContainsString('rounded-full', $m[0][0]);
        foreach ([$m[0][1], $m[0][2]] as $botao) {
            $this->assertStringContainsString('rounded-full', $botao);
            $this->assertStringContainsString('shadow-sm', $botao);
            $this->assertStringNotContainsString('linear-gradient', $botao);
        }
    }

    public function test_mensagem_apagada_nao_tem_menu(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1', 'revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('data-testid="message-menu-button"', $html);
    }

    public function test_modo_leitura_nao_tem_menu(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1']);
        $this->actingAs($me);

        $html = view('livewire.inbox.transcript', ['messages' => $ticket->messages()->get(), 'readonly' => true])->render();

        $this->assertStringNotContainsString('data-testid="message-menu-button"', $html);
    }

    private function menuHtml(User $me, Ticket $ticket): string
    {
        return Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
    }

    public function test_copiar_so_aparece_com_texto(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Texto para copiar')->update(['wa_message_id' => 'W1']);

        $this->assertStringContainsString('copy(', $this->menuHtml($me, $ticket));

        $ticket->messages()->delete();
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);

        $this->assertStringNotContainsString('copy(', $this->menuHtml($me, $ticket));
    }

    public function test_menu_tem_adicionar_texto_as_notas_so_com_texto_e_com_permissao(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Dado do cliente: CNPJ 123')->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);
        $this->assertStringContainsString('Adicionar texto às notas', $html);
        $this->assertStringContainsString('noteFrom(', $html);

        // Quem não pode responder o ticket não tem o campo de nota, então o item não aparece.
        $outro = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->assertStringNotContainsString('Adicionar texto às notas', $this->menuHtml($outro, $ticket));

        $ticket->messages()->delete();
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);
        $this->assertStringNotContainsString('Adicionar texto às notas', $this->menuHtml($me, $ticket));
    }

    public function test_dados_da_mensagem_lista_enviada_entregue_e_lida(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT, 'wa_message_id' => 'W1', 'body' => 'oi',
            'sent_at' => '2026-11-05 10:00:00', 'delivered_at' => '2026-11-05 10:01:00', 'read_at' => '2026-11-05 10:02:00',
        ]);

        $html = $this->menuHtml($me, $ticket);

        $this->assertStringContainsString('Dados da mensagem', $html);
        foreach (['Enviada', 'Entregue', 'Lida'] as $label) {
            $this->assertStringContainsString($label.'</dt>', $html);
        }
    }

    public function test_dados_da_mensagem_do_cliente_so_tem_recebida(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::IN, 'wa_message_id' => 'W1', 'body' => 'oi', 'delivered_at' => now(), 'read_at' => now()]);

        $html = $this->menuHtml($me, $ticket);

        $this->assertStringContainsString('Recebida</dt>', $html);
        $this->assertStringNotContainsString('Entregue</dt>', $html);
        $this->assertStringNotContainsString('Lida</dt>', $html);
    }

    public function test_dados_da_mensagem_omite_horario_nulo(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'wa_message_id' => 'W1', 'body' => 'oi', 'delivered_at' => null, 'read_at' => null]);

        $html = $this->menuHtml($me, $ticket);

        $this->assertStringContainsString('Enviada</dt>', $html);
        $this->assertStringNotContainsString('Entregue</dt>', $html);
        $this->assertStringNotContainsString('Lida</dt>', $html);
    }

    public function test_carinha_de_reacao_aparece_com_permissao_e_traz_os_emojis_da_barra(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'oi')->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);

        $this->assertStringContainsString('data-testid="quick-react"', $html);
        $this->assertSame(count(ReactToMessage::EMOJIS), substr_count($html, 'data-testid="quick-react-emoji"'));
    }

    public function test_carinha_de_reacao_nao_aparece_sem_id_do_whatsapp_apagada_ou_em_modo_leitura(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'sem id')->update(['wa_message_id' => null]);
        $this->say($ticket, 'apagada')->update(['wa_message_id' => 'W2', 'revoked_at' => now()]);

        $this->assertStringNotContainsString('data-testid="quick-react"', $this->menuHtml($me, $ticket));

        $this->say($ticket, 'ok')->update(['wa_message_id' => 'W3']);
        $this->actingAs($me);
        $html = view('livewire.inbox.transcript', ['messages' => $ticket->messages()->get(), 'readonly' => true])->render();

        $this->assertStringNotContainsString('data-testid="quick-react"', $html);
    }

    public function test_horario_aparece_uma_so_vez_em_texto_e_em_foto_com_legenda(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'só texto')->update(['wa_message_id' => 'W1']);
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'type' => 'media', 'body' => 'legenda', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);

        $this->assertSame(2, substr_count($this->menuHtml($me, $ticket), 'data-testid="message-time"'), 'uma vez por mensagem');
    }

    public function test_reacao_fica_presa_na_borda_da_bolha_sem_ocupar_linha(): void
    {
        [$me, $ticket] = $this->mine();
        $message = $this->say($ticket, 'Bom dia');
        MessageReaction::create(['message_id' => $message->id, 'by' => 'client', 'emoji' => '❤️', 'reacted_at' => now()]);

        $this->assertSame(1, preg_match('/<div[^>]*data-testid="reactions"[^>]*>/', $this->menuHtml($me, $ticket), $m));
        $this->assertStringContainsString('absolute', $m[0], 'a pastilha sai do fluxo e não abre uma linha dentro da bolha');
        $this->assertStringContainsString('-bottom-', $m[0]);
    }
}
