<?php

namespace Tests\Feature\Livewire;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\NoteOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Cada tipo de bolha tem a sua cor, e o âmbar fica só para nota interna e aviso: nada de dois significados na mesma cor. */
class BubbleColorsTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create())
            ->for(Channel::factory()->create())
            ->create(['status' => TicketStatus::EM_ATENDIMENTO]);
    }

    private function html(Message $message): string
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $this->ticket->id])->html();
    }

    private function message(MessageDirection $direction, MessageOrigin $origin, string $body): Message
    {
        return Message::factory()->for($this->ticket)->create(['direction' => $direction, 'origin' => $origin, 'body' => $body, 'type' => 'text', 'sent_at' => now()]);
    }

    /** As classes do `div` da bolha que contém o texto. */
    private function bubble(string $html, string $body): string
    {
        $this->assertSame(1, preg_match('/<div data-bubble class="([^"]*)"[^>]*>(?:(?!<div data-bubble).)*?'.preg_quote($body, '/').'/s', $html, $m), "bolha de '{$body}' ausente");

        return $m[1];
    }

    public function test_bolha_do_cliente_e_cheia_sem_borda_nos_dois_temas(): void
    {
        $this->message(MessageDirection::IN, MessageOrigin::CONTATO, 'Oi do cliente');
        $this->message(MessageDirection::OUT, MessageOrigin::PAINEL, 'Resposta do atendente');
        $html = $this->html($this->ticket->messages()->firstOrFail());

        $client = $this->bubble($html, 'Oi do cliente');
        $this->assertContains('bubble', explode(' ', $client));
        $this->assertDoesNotMatchRegularExpression('/bubble--(out|bot|outside)/', $client);
        $this->assertStringNotContainsString('border-line', $client);
        $team = $this->bubble($html, 'Resposta do atendente');
        $this->assertStringContainsString('bubble--out', $team);
        $this->assertDoesNotMatchRegularExpression('/bubble--(bot|outside)/', $team);
    }

    public function test_bolha_do_bot_tem_o_tom_do_bot_e_o_rotulo_no_mesmo_tom(): void
    {
        $this->message(MessageDirection::OUT, MessageOrigin::BOT, 'Resposta automática do bot');
        $html = $this->html($this->ticket->messages()->firstOrFail());

        $bot = $this->bubble($html, 'Resposta automática do bot');
        $this->assertStringContainsString('bubble--out', $bot);
        $this->assertStringContainsString('bubble--bot', $bot);
        $this->assertStringNotContainsString('bubble--outside', $bot);
        $this->assertMatchesRegularExpression('/text-bot[^>]*>[^<]*Automação · resposta automática/', $html);
    }

    /** A cor é variável definida pelas classes: `.bubble--bot` e `.bubble--outside` vêm depois de `.bubble--out` e é a ordem que as faz vencer. */
    public function test_cores_da_bolha_vem_das_classes_no_css(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('.bubble--out { --bubble-bg: var(--color-bubble-out)', $css);
        $this->assertStringContainsString('--bubble-bg: color-mix(in oklab, var(--color-bot) 15%, var(--color-canvas))', $css);
        $this->assertMatchesRegularExpression('/\.bubble \{[^}]*--bubble-bg: var\(--color-surface\)/s', $css);
        $this->assertMatchesRegularExpression('/\.bubble \{[^}]*max-width: min\(75%, 68ch\)/s', $css);

        $out = strpos($css, '.bubble--out {');
        $this->assertNotFalse($out);
        $this->assertGreaterThan($out, strpos($css, '.bubble--bot {'));
        $this->assertGreaterThan($out, strpos($css, '.bubble--outside {'));
    }

    public function test_nota_interna_tem_o_fundo_amarelo_de_aviso_e_nao_o_ambar_translucido(): void
    {
        TicketNote::create(['ticket_id' => $this->ticket->id, 'user_id' => User::factory()->create()->id, 'origin' => NoteOrigin::EQUIPE, 'body' => 'Só a equipe vê']);
        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Transcript::class, ['ticketId' => $this->ticket->id])->html();

        $this->assertMatchesRegularExpression('/data-testid="note-card" class="[^"]*bg-warn-soft[^"]*border-warn-line|data-testid="note-card" class="[^"]*border-warn-line[^"]*bg-warn-soft/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-testid="note-card" class="[^"]*bg-warn\/10/', $html);
        $this->assertStringContainsString('Nota privada', $html);
    }

    /** O horário dentro de uma bolha tingida (nossa, bot) precisa de 4,5:1: `ink-3` não chega, `ink-2` sim (medido no navegador). */
    public function test_horario_da_bolha_usa_ink_2_e_nao_ink_3(): void
    {
        $this->message(MessageDirection::OUT, MessageOrigin::BOT, 'Mensagem com horário');
        $html = $this->html($this->ticket->messages()->firstOrFail());

        $this->assertMatchesRegularExpression('/data-testid="message-time"[^>]*class="[^"]*text-ink-2/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-testid="message-time"[^>]*class="[^"]*text-ink-3/', $html);
    }

    public function test_tique_de_lida_usa_o_token_read_e_nao_uma_cor_crua(): void
    {
        Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'body' => 'Lida pelo cliente', 'type' => 'text', 'sent_at' => now(), 'delivery_status' => DeliveryStatus::READ]);
        $html = $this->html($this->ticket->messages()->firstOrFail());

        $this->assertStringContainsString('text-read', $html);
        $this->assertStringNotContainsString('sky-600', $html);
    }

    public function test_enviada_pelo_celular_e_tracejada_e_neutra_sem_ambar(): void
    {
        $this->message(MessageDirection::OUT, MessageOrigin::FORA_DO_PAINEL, 'Mandei pelo celular');
        $html = $this->html($this->ticket->messages()->firstOrFail());

        $bubble = $this->bubble($html, 'Mandei pelo celular');
        $this->assertStringContainsString('bubble--out', $bubble);
        $this->assertStringContainsString('bubble--outside', $bubble);
        $this->assertStringNotContainsString('bubble--bot', $bubble);
        $this->assertStringNotContainsString('warn', $bubble);
        $this->assertStringContainsString('Pelo celular da empresa', $html);
    }
}
