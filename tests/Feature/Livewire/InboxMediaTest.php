<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function array_merge;

class InboxMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function message(array $attributes): Message
    {
        return Message::factory()->for($this->ticket)->create(array_merge(['type' => 'media', 'body' => ''], $attributes));
    }

    /** Só a conversa: a Fila repete parte destes textos na prévia do card. */
    private function transcript(): Testable
    {
        return Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
    }

    /** @param array<string, mixed> $attributes */
    private function screen(array $attributes): Testable
    {
        $this->message($attributes);

        return $this->transcript();
    }

    public function test_imagem_aparece_como_img_com_a_rota_da_midia(): void
    {
        $photo = $this->message(['body' => 'segue a foto', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg', 'direction' => MessageDirection::IN]);
        $audio = $this->message(['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg', 'direction' => MessageDirection::IN]);

        $screen = $this->transcript()
            ->assertSeeHtml(route('midia', $photo))
            ->assertSeeHtml(route('midia', $audio))
            ->assertSeeHtml('>segue a foto')
            ->assertSeeHtml('role="dialog"')
            ->assertSeeHtml('aria-label="Imagem"')
            ->assertSeeHtml('aria-label="Fechar"');

        $this->assertDoesNotMatchRegularExpression('/aria-label="(Lida|Entregue|Enviada|Enviando)"/', $screen->html(), 'recebida não tem tiques');
    }

    public function test_pdf_abre_em_previa_por_cima_do_app_com_baixar(): void
    {
        $message = $this->message(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'orcamento.pdf']);
        $html = $this->transcript()->assertSee('Abrir')->assertSee('Baixar')->html();

        $this->assertStringContainsString('href="'.route('midia', $message).'" download="orcamento.pdf"', $html);
        $this->assertStringNotContainsString('target="_blank"', $html);
        $this->assertMatchesRegularExpression('/role="dialog"[^>]*aria-modal="true"[^>]*aria-label="orcamento.pdf"/s', $html);
    }

    public function test_alt_da_foto_e_da_figurinha_segue_a_direcao_da_mensagem(): void
    {
        foreach (['out', 'in'] as $direction) {
            foreach (['image/jpeg', 'image/webp'] as $mime) {
                $this->message(['media_ref' => 'a.bin', 'direction' => $direction, 'media_mime' => $mime]);
            }
        }

        $this->transcript()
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
        $message = $this->message(['media_ref' => 'c.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'media_name' => 'COTAÇÃO <b>x</b>.docx', 'media_size' => 22528]);

        $this->transcript()
            ->assertSee('COTAÇÃO <b>x</b>.docx')
            ->assertDontSeeHtml('<b>x</b>')
            ->assertSee('DOCX · 22 KB')
            ->assertSeeHtml('href="'.route('midia', $message).'" download="')
            ->assertSee('Baixar')
            ->assertDontSee('Abrir');
    }

    public function test_documento_sem_nome_sem_tamanho_e_sem_extensao_usa_padroes(): void
    {
        $this->screen(['media_ref' => 'x.bin', 'media_mime' => 'application/octet-stream', 'media_name' => null, 'media_size' => null])
            ->assertSee('Arquivo')
            ->assertDontSee('0 KB');
    }

    public function test_midia_recente_sem_referencia_mostra_carregando(): void
    {
        $this->screen(['media_ref' => null])->assertSee('Carregando mídia')->assertDontSee('Mídia indisponível');
        $this->screen(['media_ref' => null, 'created_at' => now()->subMinutes(10)])->assertSee('Mídia indisponível');
    }

    public function test_visualizacao_unica_mostra_o_aviso(): void
    {
        $this->message(['type' => 'view_once', 'media_mime' => 'image/jpeg']);

        $this->screen(['type' => 'view_once'])
            ->assertSee('Mensagem de visualização única')
            ->assertSee('Foto de visualização única')
            ->assertSee('peça ao cliente que reenvie');
    }

    public function test_localizacao_e_um_cartao_de_mapa_que_abre_o_google_maps(): void
    {
        $this->message(['type' => 'location', 'body' => '-22.90,-43.20']);

        $this->screen(['type' => 'location', 'body' => '-21.17,-47.81', 'media_name' => 'Loja Centro'])
            ->assertSeeHtml('https://www.google.com/maps/search/?api=1&amp;query=-21.17%2C-47.81')
            ->assertSee('Loja Centro')
            ->assertSee('Localização')
            ->assertSee('Abrir no Google Maps')
            ->assertDontSee('-21.17,-47.81');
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
}
