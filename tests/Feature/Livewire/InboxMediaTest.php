<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InboxMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function screen(array $attributes): Testable
    {
        Message::factory()->for($this->ticket)->create(array_merge(['type' => 'media', 'body' => ''], $attributes));

        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    public function test_recebida_nao_tem_ticks(): void
    {
        $html = $this->screen(['type' => 'text', 'body' => 'Oi', 'direction' => MessageDirection::IN])->html();

        $this->assertDoesNotMatchRegularExpression('/aria-label="(Lida|Entregue|Enviada|Enviando)"/', $html);
    }

    public function test_imagem_aparece_como_img_com_a_rota_da_midia(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg']);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertSeeHtml(route('midia', $message));
    }

    public function test_audio_aparece_no_player_proprio_com_velocidade(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg']);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertSeeHtml(route('midia', $message))
            ->assertSeeHtml('aria-label="Velocidade de reprodução"')
            ->assertSeeHtml('role="slider"');
    }

    public function test_documento_vira_cartao_com_icone_nome_tipo_e_tamanho(): void
    {
        $this->screen(['media_ref' => 'c.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'media_name' => 'COTAÇÃO FLUXIE.docx', 'media_size' => 22528])
            ->assertSee('COTAÇÃO FLUXIE.docx')
            ->assertSee('DOCX · 22 KB');
    }

    public function test_pdf_abre_em_previa_por_cima_do_app_com_baixar(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'orcamento.pdf']);
        $url = route('midia', $message);
        $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->html();

        $this->assertStringContainsString('href="'.$url.'" download="orcamento.pdf"', $html);
        $this->assertStringNotContainsString('target="_blank"', $html);
        $this->assertMatchesRegularExpression('/role="dialog"[^>]*aria-modal="true"[^>]*aria-label="orcamento.pdf"/s', $html);
    }

    public function test_foto_ampliada_so_nasce_com_a_previa_aberta(): void
    {
        $this->screen(['media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg'])
            ->assertSeeHtml('role="dialog"')
            ->assertSeeHtml('aria-modal="true"')
            ->assertSeeHtml('aria-label="Imagem"')
            ->assertSeeHtml('aria-label="Fechar"');
    }

    public function test_alt_da_foto_e_da_figurinha_segue_a_direcao_da_mensagem(): void
    {
        $base = ['type' => 'media', 'body' => '', 'media_ref' => 'a.bin'];
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'out', 'media_mime' => 'image/jpeg']);
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'out', 'media_mime' => 'image/webp']);
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'in', 'media_mime' => 'image/jpeg']);
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'in', 'media_mime' => 'image/webp']);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertSeeHtml('alt="Imagem enviada"')
            ->assertSeeHtml('alt="Figurinha enviada"')
            ->assertSeeHtml('alt="Imagem recebida"')
            ->assertSeeHtml('alt="Figurinha recebida"');
    }

    public function test_pdf_expirado_nao_tem_botao_de_abrir(): void
    {
        $this->screen(['media_ref' => null, 'media_path' => null, 'media_purged_at' => now(), 'media_mime' => 'application/pdf', 'media_name' => 'orcamento.pdf'])
            ->assertDontSee('Abrir');
    }

    public function test_cartao_de_documento_que_o_navegador_nao_abre_tem_so_baixar_com_o_nome(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'c.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'media_name' => 'COTACAO.docx']);
        $url = route('midia', $message);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertSeeHtml('href="'.$url.'" download="')
            ->assertSee('Baixar')
            ->assertDontSee('Abrir')
            ->assertDontSee('Salvar como');
    }

    public function test_documento_sem_nome_sem_tamanho_e_sem_extensao_usa_padroes(): void
    {
        $this->screen(['media_ref' => 'x.bin', 'media_mime' => 'application/octet-stream', 'media_name' => null, 'media_size' => null])
            ->assertSee('Arquivo')
            ->assertDontSee('0 KB');
    }

    public function test_nome_do_documento_sai_escapado(): void
    {
        $this->screen(['media_ref' => 'x.pdf', 'media_mime' => 'application/pdf', 'media_name' => '<b>x</b>.pdf'])
            ->assertDontSeeHtml('<b>x</b>')
            ->assertSeeHtml('&lt;b&gt;x&lt;/b&gt;.pdf');
    }

    public function test_midia_antiga_sem_referencia_mostra_indisponivel(): void
    {
        $this->screen(['media_ref' => null, 'created_at' => now()->subMinutes(10)])->assertSee('Mídia indisponível');
    }

    public function test_midia_recente_sem_referencia_mostra_carregando(): void
    {
        $this->screen(['media_ref' => null])->assertSee('Carregando mídia')->assertDontSee('Mídia indisponível');
    }

    public function test_visualizacao_unica_mostra_o_aviso(): void
    {
        $this->screen(['type' => 'view_once'])->assertSee('Mensagem de visualização única')->assertSee('peça ao cliente que reenvie');
    }

    public function test_aviso_de_visualizacao_unica_nomeia_o_tipo_da_midia(): void
    {
        $this->screen(['type' => 'view_once', 'media_mime' => 'image/jpeg'])->assertSee('Foto de visualização única');
    }

    public function test_localizacao_e_um_cartao_de_mapa_que_abre_o_google_maps(): void
    {
        $this->screen(['type' => 'location', 'body' => '-21.17,-47.81', 'media_name' => 'Loja Centro'])
            ->assertSeeHtml('https://www.google.com/maps/search/?api=1&amp;query=-21.17%2C-47.81')
            ->assertSee('Loja Centro')
            ->assertSee('Abrir no Google Maps')
            ->assertDontSee('-21.17,-47.81');
    }

    public function test_localizacao_sem_nome_mostra_titulo_padrao(): void
    {
        $this->screen(['type' => 'location', 'body' => '-21.17,-47.81'])->assertSee('Localização');
    }

    public function test_contato_e_um_cartao_com_iniciais_telefone_e_botoes_para_conversar(): void
    {
        $this->screen(['type' => 'contact', 'body' => 'Contato: Maria Souza (+55 16 99999-0001)
Contato: Beto (+55 11 90000-0002, +55 11 3000-0000)'])
            ->assertSee('Maria Souza')
            ->assertSee('MS')
            ->assertSee('+55 16 99999-0001')
            ->assertSee('Beto')
            ->assertSee('+55 11 3000-0000')
            ->assertSee('Adicionar aos contatos')
            ->assertSee('Conversar')
            ->assertDontSee('Contato: Maria');
    }

    public function test_documento_mostra_o_nome_original(): void
    {
        $this->screen(['media_ref' => 'abc.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'Orçamento outubro.pdf'])->assertSee('Orçamento outubro.pdf');
    }

    public function test_legenda_continua_visivel_junto_da_midia(): void
    {
        $this->screen(['body' => 'segue a foto', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg'])->assertSee('segue a foto');
    }

    public function test_pdf_tem_abrir_e_baixar_lado_a_lado_e_outro_tipo_so_baixar(): void
    {
        // Primeiro o .docx: cada `screen()` soma uma bolha à mesma conversa, e o "Abrir" do PDF apareceria na página dele.
        $this->screen(['media_ref' => 'c.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'media_name' => 'c.docx'])
            ->assertSee('Baixar')
            ->assertDontSee('Abrir');
        $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])
            ->assertSee('Abrir')
            ->assertSee('Baixar');
    }
}
