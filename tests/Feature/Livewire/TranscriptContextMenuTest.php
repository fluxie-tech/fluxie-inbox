<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ReactToMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O botão direito na conversa (resources/js/conversation-context-menu.js): o que a view precisa oferecer ao componente Alpine. */
class TranscriptContextMenuTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Ticket, 2: Message} */
    private function conversa(): array
    {
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $me->id,
        ]);
        $message = Message::factory()->for($ticket)->create(['body' => 'Bom dia', 'wa_message_id' => 'W1']);

        return [$me, $ticket, $message];
    }

    public function test_a_raiz_da_fila_tem_o_componente_e_o_menu_copiar(): void
    {
        [$me, $ticket] = $this->conversa();

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(1, substr_count($html, 'x-data="conversationContextMenu"'));
        $this->assertMatchesRegularExpression('/<div[^>]*role="menu"[^>]*data-selection-menu|<div[^>]*data-selection-menu[^>]*role="menu"/', $html);
        $this->assertStringContainsString('Copiar', $html);
    }

    public function test_bolha_com_menu_leva_o_id_e_aceita_foco(): void
    {
        [$me, $ticket, $message] = $this->conversa();

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertMatchesRegularExpression('/<div[^>]*data-message-menu="'.$message->id.'"[^>]*tabindex="-1"|<div[^>]*tabindex="-1"[^>]*data-message-menu="'.$message->id.'"/', $html);
    }

    public function test_chevron_ignora_o_morph_para_nao_perder_o_aria_expanded_com_mensagem_nova(): void
    {
        [$me, $ticket] = $this->conversa();

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertMatchesRegularExpression('/<button[^>]*data-menu-button[^>]*wire:ignore\.self|<button[^>]*wire:ignore\.self[^>]*data-menu-button/', $html);
        $this->assertStringContainsString('wire:key="mb-', $html);
    }

    public function test_historico_tem_o_copiar_e_nenhuma_bolha_com_menu(): void
    {
        [$me, $ticket] = $this->conversa();
        $this->actingAs($me);

        $html = view('livewire.inbox.transcript', ['messages' => $ticket->messages()->get(), 'readonly' => true, 'ticketId' => $ticket->id])->render();

        $this->assertSame(1, substr_count($html, 'x-data="conversationContextMenu"'));
        $this->assertStringContainsString('data-selection-menu', $html);
        $this->assertStringNotContainsString('data-message-menu=', $html);
    }

    public function test_bolha_apagada_nao_tem_menu_nem_marcador(): void
    {
        [$me, $ticket, $message] = $this->conversa();
        $message->update(['revoked_at' => now()]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('data-message-menu=', $html);
    }

    public function test_um_componente_fecha_todos_os_menus_no_esc_e_fora(): void
    {
        [$me, $ticket] = $this->conversa();

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringNotContainsString('conversation-menu-open', $html);
        $this->assertSame(0, substr_count($html, 'x-data="messageMenu"'));
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:click="onClick\(\$event\)"/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:keydown\.escape\.window\.capture="escape\(\$event\)"/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:contextmenu\.window="outside\(\$event\)"/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:scroll\.window\.capture\.passive="closeAll\(\)"/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:resize\.window="closeAll\(\)"/', $html);
    }

    /** Acrescenta `$n` mensagens do cliente, com o id do WhatsApp (a carinha aparece). */
    private function maisMensagens(Ticket $ticket, int $n): void
    {
        Message::factory()->for($ticket)->count($n)->sequence(fn ($s) => ['wa_message_id' => 'X'.$s->index])->create(['body' => 'Outra mensagem do cliente']);
    }

    private function html(User $me, Ticket $ticket): string
    {
        return Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
    }

    public function test_um_menu_e_uma_barra_para_a_conversa_inteira(): void
    {
        [$me, $ticket] = $this->conversa();
        $this->maisMensagens($ticket, 2);
        $html = $this->html($me, $ticket);

        $this->assertSame(1, substr_count($html, 'data-message-actions'));
        $this->assertSame(1, substr_count($html, 'data-testid="quick-react-bar"'));
        $this->assertSame(count(ReactToMessage::EMOJIS), substr_count($html, 'data-testid="quick-react-emoji"'));
        $this->assertSame(0, substr_count($html, 'x-data="messageMenu"'));
        $this->assertSame(0, substr_count($html, 'x-data="messageEdit"'));
        $this->assertSame(0, substr_count($html, 'data-testid="quick-react"'));
        $this->assertSame(3, substr_count($html, 'data-menu-button'));
        $this->assertSame(1, preg_match('/<span[^>]*data-float="menu"[^>]*>/', $html, $menu));
        $this->assertSame(1, preg_match('/<span[^>]*data-float="react"[^>]*>/', $html, $react));
        $this->assertStringContainsString('aria-hidden="true"', $menu[0]);
        $this->assertStringContainsString('aria-hidden="true"', $react[0]);
        $this->assertSame(1, substr_count($html, 'data-float="menu"'));
        $this->assertSame(1, substr_count($html, 'data-float="react"'));
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:mouseover="track\(\$event\)"/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:focusin="track\(\$event\)"/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*x-data="conversationContextMenu"[^>]*x-on:mouseleave="untrack\(\)"/', $html);
        $this->assertStringNotContainsString('conversation-menu-open', $html);
    }

    private function bubbleTag(string $html, int $id): string
    {
        $this->assertSame(1, preg_match('/<div[^>]*data-message-menu="'.$id.'"[^>]*>/', $html, $m));

        return $m[0];
    }

    public function test_bolha_leva_os_dados_do_menu(): void
    {
        [$me, $ticket, $message] = $this->conversa();
        $foto = Message::factory()->for($ticket)->create(['type' => 'image', 'body' => '', 'wa_message_id' => 'W2']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();
        $tag = $this->bubbleTag($html, $message->id);

        $this->assertStringContainsString(' data-react', $tag);
        $this->assertStringContainsString('data-body="Bom dia"', $tag);
        $this->assertMatchesRegularExpression('#data-sent="\d\d/\d\d \d\d:\d\d"#', $tag);
        foreach ([' data-edit', ' data-revoke', ' data-out', ' data-delivered', ' data-read'] as $ausente) {
            $this->assertStringNotContainsString($ausente, $tag);
        }
        $this->assertStringNotContainsString('data-body', $this->bubbleTag($html, $foto->id));
    }

    public function test_menu_e_barra_existem_mesmo_sem_bolha_com_menu(): void
    {
        [$me, $ticket] = $this->conversa();
        $ticket->update(['status' => TicketStatus::ENCERRADO]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertStringContainsString('Bom dia', $html);
        // O menu de ações, a barra e os flutuantes são do casco e sempre existem no Inbox; só a bolha não tem `data-message-menu`.
        $this->assertStringNotContainsString('data-message-menu=', $html);
        foreach (['data-message-actions', 'quick-react-bar', 'data-selection-menu'] as $presente) {
            $this->assertStringContainsString($presente, $html);
        }
    }

    public function test_historico_nao_tem_menu_nem_barra_da_mensagem(): void
    {
        [$me, $ticket] = $this->conversa();
        $this->actingAs($me);

        $html = view('livewire.inbox.transcript', ['messages' => $ticket->messages()->get(), 'readonly' => true, 'ticketId' => $ticket->id])->render();

        foreach (['data-message-actions', 'quick-react-bar', 'data-menu-button', 'editingId'] as $ausente) {
            $this->assertStringNotContainsString($ausente, $html);
        }
        $this->assertStringContainsString('data-selection-menu', $html);
        $this->assertStringContainsString('Bom dia', $html);
    }

    public function test_editor_so_na_bolha_editavel_e_ligado_pelo_navegador(): void
    {
        [$me, $ticket, $cliente] = $this->conversa();
        $own = Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'author_user_id' => $me->id,
            'wa_message_id' => 'W3',
            'body' => 'Minha',
            'sent_at' => now(),
        ]);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->html();

        $this->assertSame(1, substr_count($html, 'x-show="editingId === '.$own->id.'"'));
        $this->assertSame(1, substr_count($html, 'x-show="editingId !== '.$own->id.'"'));
        $this->assertStringNotContainsString('editingId === '.$cliente->id.'"', $html);
        $this->assertStringNotContainsString('editingId !== '.$cliente->id.'"', $html);
        $this->assertSame(1, substr_count($html, 'x-model="editText"'));
        $this->assertStringContainsString('saveEdit()', $html);
        $this->assertDoesNotMatchRegularExpression('/saveEdit\(\d/', $html);
        $this->assertStringContainsString('<button type="button" class="bubble-action" x-on:click="cancelEdit()">Cancelar</button>', $html);
        $this->assertStringContainsString('<button type="button" class="bubble-action bubble-action--primary" x-on:click="saveEdit()">Salvar</button>', $html);
        $this->assertStringNotContainsString('data-flux-button', $html);
    }

    public function test_chevron_aberto_fica_visivel_mesmo_sem_o_ponteiro_na_bolha(): void
    {
        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('css/app.css')));

        $this->assertSame(1, preg_match('/\.bubble-menu\[aria-expanded="true"\][^{]*\{([^}]*)\}/', $css, $m));
        $this->assertStringContainsString('opacity: 1', $m[1]);
    }

    public function test_toque_mostra_o_botao_minimo_e_esconde_os_flutuantes(): void
    {
        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('css/app.css')));

        $inicio = strpos($css, '@media (hover: none) {');
        $this->assertNotFalse($inicio, '@media (hover: none)');
        $bloco = substr($css, $inicio, 900);

        $this->assertMatchesRegularExpression('/\.bubble-menu \{[^}]*opacity: 1/', $bloco);
        $this->assertMatchesRegularExpression('/\[data-float\] \{[^}]*display: none !important/', $bloco);
    }

    /**
     * Medido em 04/12/2026: 5.240 bytes por mensagem do cliente (eram 13.088 com um menu por bolha). O teto tem
     * ~25% de folga sobre o medido.
     */
    public function test_cada_mensagem_custa_pouco_html(): void
    {
        [$me, $ticket] = $this->conversa();
        $um = strlen($this->html($me, $ticket));
        $this->maisMensagens($ticket, 20);
        $vinteEUm = strlen($this->html($me, $ticket));

        $this->assertLessThan(6600, ($vinteEUm - $um) / 20);
    }
}
