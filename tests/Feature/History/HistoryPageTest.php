<?php

namespace Tests\Feature\History;

use App\Enums\ClosedReason;
use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\History\Index;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\SendFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class HistoryPageTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $mine;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->create();
        $this->mine = Sector::factory()->create();
        $this->agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->agent->sectors()->attach($this->mine);
    }

    private function reasonId(string $name): int
    {
        return (int) CloseReason::query()->where('name', $name)->value('id');
    }

    private function closed(string $name, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now()->subHour(),
            'sector_id' => $this->mine->id,
        ], $override));
    }

    public function test_a_fila_do_historico_mostra_o_motivo_manual_e_por_inatividade_num_selo(): void
    {
        $this->closed('Maria', ['closed_reason' => ClosedReason::MANUAL]);
        $this->closed('Joana', ['closed_reason' => ClosedReason::INATIVIDADE]);

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$this->page()->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        foreach (['Encerrado por atendente', 'Encerrado por inatividade'] as $motivo) {
            $this->assertSame(1, $xpath->query('//*[@data-status-tone="neutral"][contains(normalize-space(.), "'.$motivo.'")]')->length, $motivo);
        }
    }

    public function test_a_segunda_linha_do_item_quebra_em_vez_de_cortar_o_setor_e_o_selo(): void
    {
        $this->closed('Maria', ['closed_reason' => ClosedReason::MANUAL]);
        $html = $this->page()->html();

        $this->assertMatchesRegularExpression('/<span class="[^"]*flex-wrap[^"]*"[^>]*>\s*<span[^>]*>[^<]*·[^<]*<\/span>\s*(?:<!--.*?-->\s*)*<span[^>]*data-status-tone/s', $html);
    }

    public function test_sem_ticket_aberto_a_coluna_de_detalhes_nao_ocupa_espaco(): void
    {
        $ticket = $this->closed('Maria');

        $this->assertStringNotContainsString('var(--details-w', $this->page()->html(), 'sem ticket escolhido não sobra uma coluna vazia à direita');
        $this->assertStringContainsString('var(--details-w', $this->page()->set('ticketId', $ticket->id)->html());
    }

    public function test_a_fila_do_historico_acompanha_a_largura_e_o_painel_tem_320px(): void
    {
        $ticket = $this->closed('Maria');

        $grid = fn (string $html): string => preg_match('/class="([^"]*lg:grid-cols-[^"]*)"/', $html, $m) ? $m[1] : '';

        $this->assertStringContainsString('lg:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)]', $grid($this->page()->html()));
        $aberto = $grid($this->page()->set('ticketId', $ticket->id)->html());
        $this->assertStringContainsString('2xl:grid-cols-[clamp(320px,22vw,420px)_minmax(0,1fr)_var(--details-w,320px)]', $aberto);
        $this->assertDoesNotMatchRegularExpression('/(340|380|360)px/', $aberto);
    }

    /** O elemento com esse `data-testid` na página renderizada, ou null. */
    private function node(string $html, string $testid): ?\DOMElement
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $node = (new \DOMXPath($dom))->query("//*[@data-testid=\"{$testid}\"]")->item(0);

        return $node instanceof \DOMElement ? $node : null;
    }

    private function headerHtml(Ticket $ticket, ?User $user = null): string
    {
        return $this->page($user)->set('ticketId', $ticket->id)->html();
    }

    public function test_o_cabecalho_do_historico_tem_nome_base_setor_responsavel_e_a_linha_do_inbox(): void
    {
        $ticket = $this->closed('Maria', ['assigned_user_id' => $this->agent->id]);
        $html = $this->headerHtml($ticket);

        $this->assertStringContainsString($this->mine->name, $this->node($html, 'header-sector')?->textContent ?? '');
        $this->assertStringContainsString($this->agent->name, $this->node($html, 'header-assignee')?->textContent ?? '');
        $this->assertStringContainsString((string) $ticket->protocol, $this->node($html, 'header-line')?->textContent ?? '');
        $this->assertStringContainsString('text-base', $this->node($html, 'header-title')?->getAttribute('class') ?? '');
    }

    public function test_o_cabecalho_do_historico_sem_setor_e_sem_responsavel_mostra_fila_geral_e_nao_atribuido(): void
    {
        $ticket = $this->closed('Joana', ['sector_id' => null, 'assigned_user_id' => null]);
        $html = $this->headerHtml($ticket, User::factory()->create(['role' => UserRole::ADMIN]));

        $this->assertStringContainsString('Fila geral', $this->node($html, 'header-sector')?->textContent ?? '');
        $this->assertStringContainsString('Não atribuído', $this->node($html, 'header-assignee')?->textContent ?? '');
    }

    public function test_a_linha_do_cabecalho_do_historico_mostra_o_canal_com_dois_canais_ativos_e_cede_a_coluna_estreita(): void
    {
        $ticket = $this->closed('Maria');
        $semNumero = $this->node($this->headerHtml($ticket), 'header-line')->getAttribute('data-line');
        Channel::factory()->create(['active' => true, 'waha_session' => 'segundo']);
        Once::flush(); // outra requisição: o número de canais ativos é lembrado por requisição
        $comNumero = $this->node($this->headerHtml($ticket), 'header-line')->getAttribute('data-line');

        $this->assertStringNotContainsString('sem número', $semNumero);
        $this->assertStringContainsString('sem número', $comNumero);
        $html = $this->headerHtml($ticket);
        $this->assertStringContainsString('@max-xl:sr-only', $this->node($html, 'header-line-channel')?->getAttribute('class') ?? '');
        $this->assertStringContainsString('tabular-nums', $this->node($html, 'header-line')?->getAttribute('class') ?? '');
    }

    public function test_a_transcricao_do_historico_ocupa_a_largura_da_area(): void
    {
        $ticket = $this->closed('Maria');

        $html = $this->page()->set('ticketId', $ticket->id)->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $column = (new \DOMXPath($dom))->query('//*[@data-testid="reading-column"]')->item(0);

        $this->assertNotNull($column);
        $this->assertStringContainsString('w-full', $column->getAttribute('class'));
        $this->assertStringNotContainsString('max-w-', $column->getAttribute('class'));
        $this->assertStringNotContainsString('mx-auto', $column->getAttribute('class'));
    }

    public function test_o_texto_da_busca_cabe_na_coluna_da_lista(): void
    {
        $html = $this->page()->html();

        $this->assertStringContainsString('placeholder="Contato, protocolo ou texto"', $html);
    }

    public function test_a_transcricao_do_historico_nao_manda_o_aviso_de_aba_visivel_do_inbox(): void
    {
        // O aviso grava `$wire.visible`, que só existe no componente Transcript do Inbox; no Histórico o parcial roda dentro de
        // History\Index e a atualização pendente de `visible` derrubava o clique seguinte com 500 (PublicPropertyNotFoundException).
        $ticket = $this->closed('Maria');
        Message::factory()->for($ticket)->create(['body' => 'Oi']);

        $this->page()->call('select', $ticket->id)->assertSee('Oi')->assertDontSeeHtml('transcriptVisibility');
    }

    public function test_a_transcricao_do_historico_nao_leva_nome_de_transicao_nas_bolhas(): void
    {
        // O Histórico não pula a View Transition ao trocar de ticket: com nome nas bolhas elas passariam por cima do cabeçalho.
        $ticket = $this->closed('Maria');
        Message::factory()->for($ticket)->create(['body' => 'Oi']);

        $this->page()->call('select', $ticket->id)->assertSee('Oi')->assertDontSeeHtml('wire:transition="message-');
    }

    public function test_o_historico_pula_a_transicao_ao_abrir_outro_ticket(): void
    {
        $ticket = $this->closed('Maria');

        $t = $this->page()->call('select', $ticket->id);

        $this->assertTrue(($t->effects['transition']['skip'] ?? false) === true);
    }

    public function test_a_coluna_de_leitura_do_historico_tem_a_altura_da_area_para_centralizar_o_vazio(): void
    {
        $ticket = $this->closed('Maria');

        $html = $this->page()->call('select', $ticket->id)->html();

        // Só com o estado vazio dentro (`has-[...]`): com mensagens a conversa segue ancorada no fim, como antes.
        $this->assertMatchesRegularExpression('/data-testid="reading-column" class="[^"]*has-\[\[data-empty-state\]\]:min-h-full[^"]*has-\[\[data-empty-state\]\]:flex-col/', $html);
    }

    public function test_painel_de_detalhes_tem_conversar_e_a_janela_sem_o_editar_contato(): void
    {
        $ticket = $this->closed('Maria');

        $page = $this->page()->assertSeeLivewire('inbox.new-conversation');
        $child = $page->snapshot['memo']['children']['new-conversation'][1];

        $page->call('select', $ticket->id)
            ->assertSeeHtml("\$dispatch('start-conversation', { contactId: {$ticket->contact_id} })")
            ->assertDontSee('Editar contato');

        $this->assertSame($child, $page->snapshot['memo']['children']['new-conversation'][1]);
    }

    public function test_painel_de_contato_so_com_lid_mostra_o_conversar_desabilitado(): void
    {
        $lid = Contact::factory()->create(['wa_id' => null, 'lid' => '12345@lid']);
        $ticket = $this->closed('Sem telefone', ['contact_id' => $lid->id]);

        $this->page()->call('select', $ticket->id)
            ->assertSeeHtml('data-testid="chat-disabled"')
            ->assertDontSeeHtml("\$dispatch('start-conversation', { contactId: {$lid->id} })");
    }

    private function page(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->agent)->test(Index::class);
    }

    public function test_exige_login_e_todos_os_papeis_entram(): void
    {
        $this->get('/historico')->assertRedirect('/login');

        foreach (UserRole::cases() as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/historico')->assertOk();
        }
    }

    public function test_lista_so_o_que_o_usuario_pode_ver_e_ordena_pelo_encerramento(): void
    {
        $this->closed('Mais Antigo', ['closed_at' => now()->subDays(3)]);
        $this->closed('Mais Novo', ['closed_at' => now()->subDay()]);
        $this->closed('Outro Setor', ['sector_id' => Sector::factory()->create()->id]);
        Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $this->mine->id]);

        $this->page()->assertSeeInOrder(['Mais Novo', 'Mais Antigo'])->assertDontSee('Outro Setor');
    }

    public function test_busca_filtra_por_contato_protocolo_e_texto(): void
    {
        $joaquim = $this->closed('Joaquim Pereira');
        $maria = $this->closed('Maria Souza');
        Message::factory()->for($maria)->create(['body' => 'preciso de cotacao de inox']);

        $this->page()->set('q', 'joaquim')->assertSee('Joaquim Pereira')->assertDontSee('Maria Souza');
        $this->page()->set('q', (string) $maria->protocol)->assertSee('Maria Souza')->assertDontSee('Joaquim Pereira');
        $this->page()->set('q', 'cotacao')->assertSee('Maria Souza')->assertDontSee('Joaquim Pereira');
        $this->assertNotNull($joaquim->id);
    }

    public function test_filtros_de_periodo_setor_e_motivo(): void
    {
        $other = Sector::factory()->create();
        $this->agent->sectors()->attach($other);
        $this->closed('Resolvido Antigo', ['closed_at' => now()->subDays(40), 'close_reason_id' => $this->reasonId('Resolvido')]);
        $this->closed('Resolvido Recente', ['close_reason_id' => $this->reasonId('Resolvido')]);
        $this->closed('Sem Resposta', ['sector_id' => $other->id, 'close_reason_id' => $this->reasonId('Sem resposta')]);

        $this->page()->assertSee('Resolvido Recente')->assertSee('Sem Resposta')->assertDontSee('Resolvido Antigo');
        $this->page()->set('from', '')->assertSee('Resolvido Antigo');
        $this->page()->set('outcome', (string) $this->reasonId('Sem resposta'))->assertSee('Sem Resposta')->assertDontSee('Resolvido Recente');
        $this->page()->set('sectorId', $this->mine->id)->assertDontSee('Sem Resposta')->assertSee('Resolvido Recente');
    }

    public function test_url_antiga_com_slug_no_motivo_abre_sem_filtro(): void
    {
        $this->closed('Sem Resposta', ['close_reason_id' => $this->reasonId('Sem resposta')]);

        $this->actingAs($this->agent)->get(route('historico', ['outcome' => 'resolvido']))->assertOk()->assertSee('Sem Resposta');
    }

    public function test_filtrar_pelo_motivo_desativado_ainda_funciona(): void
    {
        $motivo = CloseReason::factory()->create(['name' => 'Antigo', 'active' => false]);
        $this->closed('Com Antigo', ['close_reason_id' => $motivo->id]);
        $this->closed('Resolvido Recente', ['close_reason_id' => $this->reasonId('Resolvido')]);

        $this->page()->assertSee('Antigo (desativado)')
            ->set('outcome', (string) $motivo->id)->assertSee('Com Antigo')->assertDontSee('Resolvido Recente');
    }

    public function test_filtro_de_atendente_so_aparece_para_supervisor_e_admin(): void
    {
        $this->page()->assertDontSee('Atendente');
        $this->page(User::factory()->create(['role' => UserRole::SUPERVISOR]))->assertSee('Atendente');
    }

    public function test_selecionar_mostra_transcricao_eventos_e_resumo_sem_reenviar_nem_compositor(): void
    {
        $closer = User::factory()->create(['role' => UserRole::ATENDENTE, 'name' => 'Marina Alves']);
        $ticket = $this->closed('Joaquim', ['assigned_user_id' => $closer->id, 'close_reason_id' => $this->reasonId('Resolvido'), 'close_summary' => 'Cotacao aprovada pelo socio']);
        Message::factory()->for($ticket)->create(['body' => 'Pode fechar o pedido']);
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $closer->id,
            'wa_message_id' => null, 'body' => 'Falhou aqui', 'delivery_status' => DeliveryStatus::FAILED, 'failure_code' => SendFailure::EXPIRED,
        ]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'claimed', 'actor_user_id' => $closer->id]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'closed', 'actor_user_id' => $closer->id, 'payload' => ['close_reason_id' => $this->reasonId('Resolvido'), 'summary' => 'Cotacao aprovada pelo socio']]);

        $this->page($closer)->call('select', $ticket->id)
            ->assertSee('Pode fechar o pedido')
            ->assertSee('assumiu')
            ->assertSee('Cotacao aprovada pelo socio')
            ->assertSee('Marina Alves')
            ->assertSee((string) $ticket->protocol)
            ->assertDontSee('Reenviar')
            ->assertDontSeeHtml('wire:submit="send"');
    }

    public function test_colega_ve_o_nome_do_atendente_e_nao_voce_na_linha_de_autor(): void
    {
        $author = User::factory()->create(['role' => UserRole::ATENDENTE, 'name' => 'Marina Alves']);
        $ticket = $this->closed('Joaquim', ['assigned_user_id' => $author->id]);
        Message::factory()->for($ticket)->create([
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $author->id, 'body' => 'Atendido',
        ]);

        $html = $this->page(User::factory()->create(['role' => UserRole::SUPERVISOR]))->call('select', $ticket->id)->html();

        preg_match('/data-testid="author-line"[^>]*>([^<]*)<\/p>/', $html, $author);
        $this->assertSame('Marina Alves', $author[1] ?? null);
        $this->assertStringNotContainsString('Você', $html);
    }

    public function test_a_area_rolavel_da_conversa_tem_o_fundo_talk(): void
    {
        $html = $this->page()->set('ticketId', $this->closed('Maria')->id)->html();

        $this->assertMatchesRegularExpression('/class="(?=[^"]*\boverflow-y-auto\b)(?=[^"]*\bflex-col-reverse\b)[^"]*\bbg-talk\b/', $html);
    }

    public function test_ticket_de_outro_setor_responde_403_ao_selecionar_e_na_midia(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('outbound/x.jpg', 'x');
        $foreign = $this->closed('Outro Setor', ['sector_id' => Sector::factory()->create()->id]);
        $media = Message::factory()->for($foreign)->create(['type' => 'media', 'media_mime' => 'image/jpeg', 'media_path' => 'outbound/x.jpg']);

        $this->page()->call('select', $foreign->id)->assertForbidden();
        $this->actingAs($this->agent)->get(route('midia', $media))->assertForbidden();
    }

    public function test_ticket_aberto_nao_abre_pelo_historico(): void
    {
        $open = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $this->mine->id]);

        $this->page()->call('select', $open->id)->assertNotFound();
    }

    public function test_avisa_quando_a_conversa_tem_mais_de_200_mensagens(): void
    {
        $ticket = $this->closed('Conversa Longa');
        Message::factory()->count(201)->for($ticket)->create();

        $this->page()->call('select', $ticket->id)->assertSee('últimas 200 mensagens');
    }

    public function test_anexo_expirado_aparece_como_expirado(): void
    {
        $ticket = $this->closed('Com Anexo');
        Message::factory()->for($ticket)->create(['type' => 'media', 'body' => '', 'media_mime' => 'image/jpeg', 'media_ref' => null, 'media_path' => null, 'media_purged_at' => now()]);

        $this->page()->call('select', $ticket->id)->assertSee('Arquivo expirado');
    }

    public function test_a_lista_nao_faz_consulta_por_linha(): void
    {
        $countQueries = function (int $rows): int {
            Ticket::query()->delete();
            Once::flush();
            foreach (range(1, $rows) as $i) {
                $this->closed('Cliente '.$i, ['assigned_user_id' => $this->agent->id]);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page(User::factory()->create(['role' => UserRole::SUPERVISOR]));
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };

        $this->assertSame($countQueries(3), $countQueries(20));
    }
}
