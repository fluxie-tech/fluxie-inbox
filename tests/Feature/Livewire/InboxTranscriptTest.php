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
use App\Services\Inbox\TranscriptQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Livewire\Attributes\On;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use ReflectionAttribute;
use ReflectionMethod;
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

    public function test_bolha_da_equipe_usa_o_token_e_a_do_cliente_e_cheia_nos_dois_temas(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'do cliente');
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('bubble--out', $html);
        $this->assertMatchesRegularExpression('/<div data-bubble class="bubble(?: |")/', $html);
        $this->assertStringNotContainsString('dark:[--bubble-bg:var(--color-canvas)]', $html);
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

    public function test_primeira_bolha_do_grupo_tem_cauda_e_canto_reto_do_lado_do_autor(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'primeira');
        $this->say($ticket, 'segunda')->update(['sent_at' => now()->addMinute()]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe', 'sent_at' => now()->addMinutes(2)]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $bubble = fn (string $text): string => $this->bubbleOf($html, $text);

        $this->assertStringContainsString('data-tail', $bubble('primeira'));
        $this->assertStringContainsString('bubble--tail', $bubble('primeira'));
        $this->assertStringNotContainsString('bubble--out', $bubble('primeira'));
        $this->assertStringContainsString('data-continues="1"', $bubble('segunda'));
        $this->assertStringNotContainsString('data-tail', $bubble('segunda'));
        $this->assertStringNotContainsString('bubble--tail', $bubble('segunda'));
        $this->assertStringContainsString('bubble--tail bubble--out', $bubble('da equipe'));
        $this->assertStringNotContainsString('data-testid="bubble-tail"', $html);
    }

    public function test_bolha_do_bot_que_abre_o_grupo_tem_cauda_do_lado_da_equipe(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT, 'body' => 'do bot']);

        $bubble = $this->bubbleOf(Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html(), 'do bot');

        $this->assertStringContainsString('data-tail', $bubble);
        $this->assertStringContainsString('bubble--tail', $bubble);
        $this->assertStringContainsString('bubble--out', $bubble);
        $this->assertStringContainsString('bubble--bot', $bubble);
    }

    public function test_bolha_enviada_pelo_celular_nao_tem_cauda(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'body' => 'do celular']);

        $bubble = $this->bubbleOf(Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html(), 'do celular');

        $this->assertStringNotContainsString('data-tail', $bubble);
        $this->assertStringNotContainsString('bubble--tail', $bubble);
        $this->assertStringContainsString('bubble--outside', $bubble);
        $this->assertStringContainsString('bubble--out', $bubble);
        $this->assertStringNotContainsString('bubble--bot', $bubble);
    }

    public function test_bolha_do_digitando_segue_as_bolhas_novas(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'oi');

        $html = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertSame(1, preg_match('/<div class="([^"]*)" x-text="\$store\.clientPresence/', $html, $m));
        $this->assertStringContainsString('rounded-lg', $m[1]);
        $this->assertStringContainsString('shadow-[0_1px_0.5px_rgb(0_0_0/0.13)]', $m[1]);
        $this->assertStringContainsString('px-2.5 py-1.5', $m[1]);
        $this->assertStringNotContainsString('rounded-xl', $m[1]);
    }

    public function test_nome_do_atendente_fica_dentro_da_bolha_e_o_cliente_nao_tem_nome(): void
    {
        [$me, $ticket] = $this->mine();
        $ticket->contact->update(['name' => 'Joaquim Silva']);
        $this->say($ticket, 'do cliente');

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertStringNotContainsString('data-testid="author-line"', $html);
        $this->assertStringNotContainsString('Joaquim Silva', $this->bubbleOf($html, 'do cliente'));

        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe', 'sent_at' => now()->addMinutes(10)]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'da equipe 2', 'sent_at' => now()->addMinutes(11)]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertSame(1, substr_count($html, 'data-testid="author-line"'));
        $this->assertMatchesRegularExpression('/id="message-\d+".*?<div data-bubble.*?data-testid="author-line"[^>]*text-xs font-semibold text-ink[^>]*>Você<\/p>.*?da equipe/s', $html);
        $this->assertStringContainsString('data-testid="author-line"', $this->bubbleOf($html, 'da equipe'));
        $this->assertStringNotContainsString('data-testid="author-line"', $this->bubbleOf($html, 'da equipe 2'));
    }

    /** O trecho da bolha que contém o texto: de um `data-bubble` até o próximo. */
    private function bubbleOf(string $html, string $text): string
    {
        foreach (array_slice(explode('<div data-bubble', $html), 1) as $chunk) {
            if (preg_match('/>\s*'.preg_quote($text, '/').'\s*(?:<|$)/', $chunk) === 1) {
                return $chunk;
            }
        }

        $this->fail("bolha de '{$text}' ausente");
    }

    public function test_separador_de_dia_e_texto_entre_linhas(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'oi');

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(1, preg_match('/data-testid="day-separator".*?<\/div>/s', $html, $m));
        $this->assertSame(2, substr_count($m[0], 'h-px flex-1 bg-ink-3/40'));
        $this->assertStringNotContainsString('rounded-full', $m[0]);
    }

    public function test_reacao_e_pilula_sem_borda_com_contorno_do_fundo(): void
    {
        [$me, $ticket] = $this->mine();
        $message = $this->say($ticket, 'Bom dia');
        MessageReaction::create(['message_id' => $message->id, 'by' => 'client', 'emoji' => '❤️', 'reacted_at' => now()]);

        $this->assertSame(1, preg_match('/data-testid="reactions".*?<\/div>/s', $this->menuHtml($me, $ticket), $m));
        $this->assertStringContainsString('border-2 border-talk bg-surface', $m[0]);
        $this->assertStringNotContainsString('border-line', $m[0]);
    }

    public function test_avisos_sem_caixa_alta_mono(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'apagada')->update(['revoked_at' => now()]);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'body' => 'do celular']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(1, preg_match('/<p data-testid="revoked-notice"[^>]*>.*?<\/p>/s', $html, $revoked));
        $this->assertStringContainsString('italic', $revoked[0]);
        $this->assertStringContainsString('text-ink-2', $revoked[0]);
        $this->assertStringContainsString('<svg', $revoked[0]);
        $this->assertStringContainsString('Mensagem apagada pelo cliente', $revoked[0]);
        $this->assertStringNotContainsString('font-mono', $revoked[0]);
        $this->assertSame(1, preg_match('/<p[^>]*>(?:(?!<\/p>).)*Enviada pelo celular.*?<\/p>/s', $html, $phone));
        $this->assertStringNotContainsString('font-mono', $phone[0]);
        $this->assertStringNotContainsString('uppercase', $phone[0]);
    }

    public function test_conversa_tem_o_fundo_talk(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'oi');

        $html = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->html();

        $this->assertMatchesRegularExpression('/class="(?=[^"]*\bvt-talk-list\b)[^"]*\bbg-talk\b/', $html);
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
        // Primeira bolha do grupo (nome, quando há, vai dentro dela): 8 px.
        foreach (['primeira', 'da equipe', 'da automacao', 'do celular'] as $abre) {
            $this->assertContains('msg-row', $classes($row($abre))[0]);
            $this->assertNotContains('msg-row--cont', $classes($row($abre))[0]);
            $this->assertNotContains('msg-row--first', $classes($row($abre))[0]);
        }
        // Bolha que continua o grupo: 2 px. Automação e celular abrem o grupo como as demais: 8 px (os quatro acima).
        $this->assertContains('msg-row--cont', $classes($row('segunda'))[0]);
    }

    public function test_linha_e_bolha_sem_utilitarios_de_layout(): void
    {
        [$me, $ticket] = $this->mine();
        $message = $this->say($ticket, 'oi');

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(1, preg_match('/<div wire:key="message-'.$message->id.'"[^>]*>/', $html, $row));
        $this->assertStringContainsString('msg-row', $row[0]);
        foreach (['group/row', 'items-center', 'justify-'] as $utility) {
            $this->assertStringNotContainsString($utility, $row[0]);
        }

        $this->assertSame(1, preg_match('/<div data-bubble[^>]*>/', $html, $bubble));
        foreach (['max-w-[', 'shadow-[', 'p-[3px]', 'bg-(--bubble-bg)'] as $utility) {
            $this->assertStringNotContainsString($utility, $bubble[0]);
        }
    }

    public function test_mensagem_do_proprio_usuario_mostra_voce(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'minha']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        preg_match('/data-testid="author-line"[^>]*>([^<]*)<\/p>/', $html, $author);
        $this->assertSame('Você', $author[1] ?? null);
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

    public function test_ver_anteriores_passa_pelo_componente_que_segura_a_ancoragem_de_rolagem(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 60) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertMatchesRegularExpression('/x-data="loadOlder".*?<button[^>]*x-on:click="run\(\)"[^>]*data-testid="load-older"/s', $html);
        $this->assertStringNotContainsString('wire:click="loadOlder"', $html);
    }

    public function test_o_bloco_do_ver_anteriores_fica_fora_da_ancoragem_de_rolagem(): void
    {
        $ticket = $this->ticket();

        foreach (range(1, 60) as $n) {
            $this->say($ticket, "msg-{$n};");
        }

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertMatchesRegularExpression('/<div[^>]*class="[^"]*\[overflow-anchor:none\][^"]*"[^>]*x-data="loadOlder"/', $html);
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
        $listeners = $screen->effects['listeners'] ?? [];

        foreach (['.message.created', '.message.status', '.ticket.updated'] as $event) {
            $this->assertContains('echo-private:ticket.'.$ticket->id.','.$event, $listeners);
            $this->assertNotContains('echo-private:inbox,'.$event, $listeners);
        }

        // O casco avisa a página; é ela que consulta e mostra a mensagem. (A viva ouve o `message.created` sozinha.)
        $this->say($ticket, 'nova;');
        $screen->dispatch('echo-private:ticket.'.$ticket->id.',.ticket.updated', ['ticket_id' => $ticket->id])->assertDispatched('transcript-page.'.$ticket->id.'.1');
        $this->transcriptPage($me, $ticket)->dispatch('transcript-page.'.$ticket->id.'.1')->assertSee('nova;');
    }

    public function test_evento_de_outro_ticket_nao_atualiza(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket();
        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->test(Transcript::class, ['ticketId' => $ticket->id]);

        $this->say($ticket, 'nova;');

        $screen->dispatch('echo-private:ticket.'.$ticket->id.',.message.created', ['ticket_id' => $other->id])->assertNotDispatched('transcript-page.'.$ticket->id.'.1');
        $screen->dispatch('echo-private:ticket.'.$ticket->id.',.ticket.updated', ['ticket_id' => $ticket->id])->assertDispatched('transcript-page.'.$ticket->id.'.1');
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
        $this->assertStringContainsString('line-clamp-2', $trecho[1]);
    }

    public function test_hora_do_texto_fica_na_linha_de_base(): void
    {
        $this->say($this->ticket(), 'oi');
        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => Ticket::query()->firstOrFail()->id])->html();

        $this->assertSame(1, preg_match('/data-time-mode="inline" class="([^"]*)"/', $html, $c));
        foreach (['float-end', 'ms-2.5', 'mt-[3px]', 'leading-4'] as $classe) {
            $this->assertStringContainsString($classe, $c[1]);
        }
        $this->assertDoesNotMatchRegularExpression('/(^|\s)mt-2(\s|$)/', $c[1]);
        $this->assertStringContainsString('<div class="flow-root px-1.5 py-[3px]"><p ', preg_replace('/>\s+</', '><', $html), 'sem flow-root a hora que quebra de linha sai por baixo da bolha');
    }

    public function test_citacao_na_bolha_tem_barra_e_nome_na_cor_da_citacao_e_ate_duas_linhas(): void
    {
        $html = $this->quotedReply($this->ticket(), ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'Trecho']);

        $this->assertSame(1, preg_match('/<button[^>]*data-quote-target[^>]*class="([^"]*)"/', $html, $botao));
        foreach (['border-s-[3px]', 'border-quote', 'bg-black/6'] as $classe) {
            $this->assertStringContainsString($classe, $botao[1]);
        }
        $this->assertMatchesRegularExpression('/<span class="[^"]*text-quote[^"]*">Maria<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<span class="[^"]*line-clamp-2[^"]*">Trecho<\/span>/', $html);
    }

    public function test_barra_respondendo_a_do_campo_continua_igual(): void
    {
        $user = User::factory()->create(['role' => UserRole::ADMIN]);
        $ticket = $this->ticket();
        $original = Message::factory()->for($ticket)->create(['wa_message_id' => 'ORIG1', 'body' => 'Trecho do campo']);

        $html = Livewire::actingAs($user)->test(Inbox::class)->call('select', $ticket->id)->call('reply', $original->id)->html();

        $this->assertMatchesRegularExpression('/<span class="[^"]*truncate[^"]*">Trecho do campo<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<span class="[^"]*text-accent-content[^"]*">Respondendo a /', $html);
    }

    public function test_transcript_refresh_atualiza(): void
    {
        $ticket = $this->ticket();
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $screen = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id]);

        $this->say($ticket, 'nova;');

        $screen->dispatch('transcript-refresh')->assertDispatched('transcript-page.'.$ticket->id.'.'.$screen->get('pages')[0]['id']);
        $this->transcriptPage($me, $ticket)->dispatch('transcript-page.'.$ticket->id.'.1')->assertSee('nova;');
    }

    public function test_digitar_barra_nao_consulta_o_transcript(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'oi');
        $screen = Livewire::actingAs($me)->test(Inbox::class);

        // A abertura e o intervalo de cada página: mensagens por `sent_at` e as notas.
        $transcriptQueries = fn (): array => array_filter(DB::getQueryLog(), fn (array $q): bool => (str_contains($q['query'], 'from "messages"') && str_contains($q['query'], '"sent_at"') && str_contains($q['query'], 'order by'))
            || str_contains($q['query'], 'from "ticket_notes"'));

        // Controle positivo: abrir a conversa passa por esse filtro.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $screen->call('select', $ticket->id);
        $this->assertNotSame([], $transcriptQueries());

        DB::flushQueryLog();
        $screen->set('draft', '/');
        $this->assertSame([], $transcriptQueries());
    }

    public function test_inbox_nao_escuta_message_status(): void
    {
        $events = array_map(
            fn (ReflectionAttribute $a): string => $a->getArguments()[0],
            [...(new ReflectionMethod(Inbox::class, 'refresh'))->getAttributes(On::class), ...(new ReflectionMethod(Inbox::class, 'ticketUpdated'))->getAttributes(On::class)],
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

    public function test_cada_bolha_com_menu_tem_um_so_botao_nativo(): void
    {
        [$me, $ticket] = $this->mine();
        $simples = $this->say($ticket, 'Bom dia');
        $simples->update(['wa_message_id' => 'W1']);
        $citacao = Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'body' => 'com citação', 'quoted_wa_message_id' => 'W1', 'quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'antiga']]);
        $foto = Message::factory()->for($ticket)->create(['wa_message_id' => 'W3', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(3, substr_count($html, 'data-menu-button'));
        foreach ([$simples, $citacao, $foto] as $message) {
            $this->assertSame(1, preg_match('/<div[^>]*data-message-menu="'.$message->id.'"[^>]*>(.*?)(?:<div wire:key="message-|\z)/s', $html, $m), 'bolha '.$message->id);
            $this->assertSame(1, substr_count($m[1], 'data-menu-button'), 'um botão de menu por bolha');
        }

        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu="'.$simples->id.'"[^>]*>\s*(?:<!--.*?-->\s*)*(<button[^>]*>)/s', $html, $primeiro), 'o botão mínimo é o primeiro filho da bolha (só marcadores do Livewire antes)');
        foreach (['data-menu-button', 'wire:key="mb-'.$simples->id.'"', 'wire:ignore.self', 'aria-haspopup="menu"', 'aria-label="Ações da mensagem"', 'class="bubble-menu"'] as $parte) {
            $this->assertStringContainsString($parte, $primeiro[1]);
        }
        $this->assertStringNotContainsString('data-testid', $primeiro[1]);
        $this->assertStringNotContainsString('aria-expanded', $primeiro[1]);

        $this->assertSame(1, preg_match('/<div wire:key="message-'.$simples->id.'".*?(?=<div wire:key="message-|\z)/s', $html, $linha));
        $this->assertSame(1, substr_count($linha[0], '<button'), 'a bolha de texto simples tem um só botão');
        $this->assertStringNotContainsString('data-react-button', $html);
        $this->assertStringNotContainsString('data-testid="quick-react"', $html);
    }

    public function test_bolha_tem_folga_igual_dos_dois_lados(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Ok')->update(['wa_message_id' => 'W1']);
        $apagada = $this->say($ticket, 'Oi');
        $apagada->update(['wa_message_id' => 'W2', 'revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertStringNotContainsString('ps-3 pe-9', $html);
        $this->assertSame(1, substr_count($html, 'bubble--menu'), 'só a bolha com menu reserva espaço, e só no toque');

        $this->actingAs($me);
        $readonly = $this->renderTranscript($ticket->messages()->with(['reactions', 'edits', 'ticket.channel', 'author'])->get(), $ticket->id);
        $this->assertStringNotContainsString('data-menu-button', $readonly);
        $this->assertStringNotContainsString('bubble--menu', $readonly);
    }

    public function test_botao_minimo_fica_oculto_e_sem_clique_em_repouso(): void
    {
        $regra = $this->regraCss('.bubble-menu');

        $this->assertStringContainsString('opacity: 0', $regra);
        $this->assertStringContainsString('pointer-events: none', $regra);
    }

    public function test_botao_minimo_aparece_no_foco_do_teclado(): void
    {
        $regra = $this->regraCss('.bubble-menu:focus-visible');

        $this->assertStringContainsString('opacity: 1', $regra);
        $this->assertStringContainsString('pointer-events: auto', $regra);
    }

    public function test_degrade_do_botao_vem_da_cor_da_bolha(): void
    {
        $this->assertStringContainsString('var(--bubble-bg)', $this->regraCss('.bubble-menu'));
    }

    /** O corpo da primeira regra de `app.css` com exatamente este seletor (espaços normalizados). */
    private function regraCss(string $seletor): string
    {
        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('css/app.css')));

        $this->assertSame(1, preg_match('/(?:^|[ }{])'.preg_quote($seletor, '/').' \{([^}]*)\}/', $css, $m), $seletor);

        return $m[1];
    }

    public function test_bolha_sobre_midia_ou_citacao_marca_data_over_media(): void
    {
        [$me, $ticket] = $this->mine();
        $simples = $this->say($ticket, 'Texto simples');
        $simples->update(['wa_message_id' => 'W1']);
        $citacao = Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'body' => 'com citação', 'quoted_wa_message_id' => 'W1', 'quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'antiga']]);
        $foto = Message::factory()->for($ticket)->create(['wa_message_id' => 'W3', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('data-over-media', $this->bubbleOpenTag($html, $simples->id));
        $this->assertStringContainsString('data-over-media', $this->bubbleOpenTag($html, $citacao->id));
        $this->assertStringContainsString('data-over-media', $this->bubbleOpenTag($html, $foto->id));
    }

    private function bubbleOpenTag(string $html, int $id): string
    {
        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu="'.$id.'"[^>]*>/', $html, $m));

        return $m[0];
    }

    public function test_bolha_sem_menu_nao_tem_botao_e_os_flutuantes_ficam_so_no_casco_com_resposta(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1', 'revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        // Os flutuantes moram no casco (um par para a conversa inteira); a bolha apagada não tem botão de menu.
        $this->assertStringNotContainsString('data-menu-button', $html);
        $this->assertStringContainsString('data-float="menu"', $html);
        $this->assertStringContainsString('data-float="react"', $html);

        $this->say($ticket, 'Ok')->update(['wa_message_id' => 'W2']);
        $this->actingAs($me);
        $readonly = $this->renderTranscript($ticket->messages()->with(['reactions', 'edits', 'ticket.channel', 'author'])->get(), $ticket->id);
        $this->assertStringNotContainsString('data-menu-button', $readonly);
        $this->assertStringNotContainsString('data-float', $readonly);

        $ticket->update(['status' => TicketStatus::ENCERRADO]);
        $semResposta = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $this->assertStringNotContainsString('data-menu-button', $semResposta);
        $this->assertStringContainsString('data-float="menu"', $semResposta);
    }

    public function test_mensagem_apagada_nao_tem_menu(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1', 'revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('data-menu-button', $html);
    }

    public function test_modo_leitura_nao_tem_menu(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1']);
        $this->actingAs($me);

        $html = $this->renderTranscript($ticket->messages()->with(['reactions', 'edits', 'ticket.channel', 'author'])->get(), $ticket->id);

        $this->assertStringNotContainsString('data-menu-button', $html);
    }

    public function test_permissoes_da_conversa_nao_crescem_com_o_numero_de_mensagens(): void
    {
        [$me, $ticket] = $this->mine();
        $calls = [];
        Gate::after(function ($user, $ability) use (&$calls) {
            $calls[] = $ability;
        });
        $this->say($ticket, 'Oi')->update(['wa_message_id' => 'W1']);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $one = $calls;

        $calls = [];
        $this->say($ticket, 'do cliente 2');
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'body' => 'minha', 'wa_message_id' => 'W2']);
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'type' => 'media', 'media_mime' => 'image/jpeg', 'media_ref' => 'r', 'body' => '', 'wa_message_id' => 'W3']);
        $this->say($ticket, 'apagada')->update(['wa_message_id' => 'W4', 'revoked_at' => now()]);
        $this->say($ticket, 'outra');
        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        // Uma checagem no casco (`canReply`) e uma na página; nenhuma cresce com as mensagens.
        $this->assertSame(['reply', 'reply'], $calls);
        $this->assertSame(count($one), count($calls));
    }

    private function menuHtml(User $me, Ticket $ticket): string
    {
        return Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
    }

    public function test_menu_usa_os_icones_do_flux(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Texto do menu')->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);

        // Os itens com ícone: Copiar (seleção), Copiar, Responder, Notas, Dados, Editar e Apagar. Os botões de reação não têm svg.
        preg_match_all('/<button[^>]*role="menuitem"[^>]*>(.*?)<\/button>/s', $html, $items);
        $comIcone = array_values(array_filter($items[1], fn (string $conteudo): bool => str_contains($conteudo, '<svg')));

        $this->assertCount(7, $comIcone);
        foreach ($comIcone as $item) {
            $this->assertStringContainsString('data-flux-icon', $item);
            $this->assertDoesNotMatchRegularExpression('/<svg(?![^>]*data-flux-icon)/', $item);
        }
    }

    public function test_copiar_so_aparece_com_texto(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Texto para copiar')->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);
        $this->assertStringContainsString('copy()', $html);
        $this->assertStringContainsString('data-body="Texto para copiar"', $html);

        $ticket->messages()->delete();
        Message::factory()->for($ticket)->create(['wa_message_id' => 'W2', 'type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_name' => 'f.jpg', 'media_ref' => 'files/f.jpg']);

        $this->assertStringNotContainsString('data-body', $this->menuHtml($me, $ticket));
    }

    public function test_menu_tem_adicionar_texto_as_notas_so_com_texto_e_com_permissao(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'Dado do cliente: CNPJ 123')->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);
        $this->assertStringContainsString('Adicionar texto às notas', $html);
        $this->assertStringContainsString('noteFrom()', $html);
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

    public function test_dados_da_mensagem_omite_horario_nulo(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['direction' => MessageDirection::OUT, 'wa_message_id' => 'W1', 'body' => 'oi', 'delivered_at' => null, 'read_at' => null]);

        $html = $this->menuHtml($me, $ticket);

        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu[^>]*>/', $html, $tag));
        $this->assertStringContainsString(' data-out', $tag[0]);
        $this->assertStringContainsString('data-sent="', $tag[0]);
        $this->assertStringNotContainsString(' data-delivered', $tag[0]);
        $this->assertStringNotContainsString(' data-read', $tag[0]);
    }

    public function test_flutuante_de_reacao_existe_com_menu_e_traz_os_emojis_da_barra(): void
    {
        [$me, $ticket] = $this->mine();
        $message = $this->say($ticket, 'oi');
        $message->update(['wa_message_id' => 'W1']);

        $html = $this->menuHtml($me, $ticket);

        $this->assertSame(1, substr_count($html, 'data-float="react"'));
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

        $this->assertSame(1, substr_count($html, 'data-menu-button'), 'a apagada não tem menu');
        $this->assertStringNotContainsString(' data-react', $this->bubbleOpenTag($html, $semId->id));

        $this->say($ticket, 'ok')->update(['wa_message_id' => 'W3']);
        $this->actingAs($me);
        $readonly = $this->renderTranscript($ticket->messages()->with(['reactions', 'edits', 'ticket.channel', 'author'])->get(), $ticket->id);

        $this->assertStringNotContainsString('data-float', $readonly);
    }

    /**
     * Medido em 06/12/2026: 136.805 bytes para 50 bolhas de texto (25 do cliente e 25 da equipe), 2.736 B por bolha; eram
     * 267.552 B (5.351 B por bolha) com o chevron e a carinha em cada uma. O teto de 170 KB tem ~24% de folga.
     */
    public function test_cinquenta_bolhas_de_texto_cabem_no_teto(): void
    {
        [$me, $ticket] = $this->mine();

        foreach (range(1, 50) as $n) {
            $doCliente = $n <= 25;
            Message::factory()->for($ticket)->create(array_merge([
                'wa_message_id' => 'M'.$n,
                'body' => 'Mensagem de teste '.$n,
                'sent_at' => now()->subHour()->addSeconds($n),
            ], $doCliente ? [] : ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id]));
        }

        $bytes = strlen(Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html());

        $this->assertLessThan(170_000, $bytes);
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

    public function test_rolagem_fecha_menus_com_ouvinte_passivo(): void
    {
        [$me, $ticket] = $this->mine();
        $this->say($ticket, 'oi');

        $this->assertStringContainsString('x-on:scroll.window.capture.passive="closeAll()"', $this->menuHtml($me, $ticket));
    }
}
