<?php

namespace Tests\Feature\Livewire;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageReaction;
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

    /** O HTML do transcript, sem o compositor: as listas flutuantes dele usam `max-h-72`. */
    private function transcriptHtml(Testable $screen): string
    {
        $html = $screen->html();
        $start = strpos($html, 'data-bubble');
        $end = strpos($html, 'id="quick-reply-list"');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $this->assertLessThan($end, $start);

        return substr($html, $start, $end - $start);
    }

    /** @return list<string> Os modos de posição da hora, um por bolha. */
    private function timeModes(array $attributes): array
    {
        preg_match_all('/data-testid="message-time"[^>]*data-time-mode="([a-z]+)"/', $this->screen($attributes)->html(), $m);

        return $m[1];
    }

    /** @return list<string> As classes do trecho da hora, uma por bolha. */
    private function timeClasses(array $attributes): array
    {
        preg_match_all('/<span data-testid="message-time"[^>]*class="([^"]*)"/', $this->screen($attributes)->html(), $m);

        return $m[1];
    }

    /**
     * No modo `inline` a hora vive dentro de um `<p class="whitespace-pre-wrap">`: sem `whitespace-nowrap` ela herda o `pre-wrap` e as
     * quebras de linha e os recuos do Blade viram espaço de verdade (a hora sobe, os tiques ficam no meio e aparece um vão entre os dois).
     */
    public function test_a_hora_nao_herda_o_pre_wrap_do_texto_em_nenhum_modo(): void
    {
        foreach ([
            ['type' => 'text', 'body' => 'Olá', 'direction' => MessageDirection::OUT],
            ['media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg'],
            ['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg'],
            ['body' => 'Ouça', 'media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg'],
            ['media_ref' => 'a.mp4', 'media_mime' => 'video/mp4'],
            ['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'],
        ] as $attributes) {
            $classes = $this->timeClasses($attributes);

            $this->assertNotSame([], $classes, json_encode($attributes));
            $this->assertStringContainsString('whitespace-nowrap', $classes[array_key_last($classes)]);
        }
    }

    public function test_texto_tem_hora_inline(): void
    {
        $this->assertSame(['inline'], $this->timeModes(['type' => 'text', 'body' => 'Olá']));
    }

    public function test_foto_com_legenda_tem_hora_inline_no_fim_da_legenda(): void
    {
        $this->assertSame(['inline'], $this->timeModes(['body' => 'Segue a foto', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg']));
    }

    public function test_foto_sem_legenda_tem_hora_sobre_a_imagem(): void
    {
        $this->assertSame(['overlay'], $this->timeModes(['media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg']));
    }

    public function test_video_sem_legenda_tem_hora_sobre_o_video(): void
    {
        $this->assertSame(['overlay'], $this->timeModes(['media_ref' => 'a.mp4', 'media_mime' => 'video/mp4']));
    }

    public function test_audio_tem_a_hora_na_linha_da_duracao_e_documento_dentro_do_cartao(): void
    {
        $this->assertSame(['audio'], $this->timeModes(['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg']));
        // A segunda chamada soma uma bolha à mesma conversa: áudio e documento (hora dentro do cartão).
        $this->assertSame(['audio', 'card'], $this->timeModes(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf']));
    }

    public function test_a_hora_do_audio_existe_uma_vez_e_dentro_da_bolha_do_audio(): void
    {
        $html = $this->screen(['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg', 'direction' => MessageDirection::OUT])->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//*[@data-testid="message-time"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-testid="audio-bubble"]//*[@data-testid="message-time"]')->length);
    }

    public function test_visualizacao_unica_com_mime_de_imagem_ainda_mostra_a_hora(): void
    {
        $this->assertSame(['below'], $this->timeModes(['type' => 'view_once', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg']));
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
            ->assertSeeHtml('<img')
            ->assertSeeHtml(route('midia', $message));
    }

    public function test_foto_abre_em_previa_na_frente_do_app_sem_nova_aba(): void
    {
        $this->screen(['media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg'])
            ->assertSeeHtml('data-photo-preview')
            ->assertDontSeeHtml('data-photo-box href="')
            ->assertSeeHtml('x-teleport="body"');
    }

    public function test_audio_aparece_no_player_proprio_com_velocidade(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg']);

        Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)
            ->assertSeeHtml('data-audio-player')
            ->assertSeeHtml(route('midia', $message))
            ->assertSeeHtml('aria-label="Velocidade de reprodução"')
            ->assertSeeHtml('role="slider"')
            ->assertDontSeeHtml('<audio controls');
    }

    public function test_player_recebe_a_onda_e_a_duracao_do_servidor(): void
    {
        $this->screen(['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg', 'media_waveform' => range(0, 63), 'media_seconds' => 36])
            ->assertSeeHtml('data-wave="[0,1,2,')
            ->assertSeeHtml('data-seconds="36"');
    }

    public function test_player_sem_onda_nao_tem_data_wave(): void
    {
        $this->screen(['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg'])
            ->assertDontSeeHtml('data-wave')
            ->assertDontSeeHtml('data-seconds');
    }

    public function test_play_sem_circulo_e_velocidade_reservada_escondida(): void
    {
        $this->screen(['media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg'])
            ->assertDontSee('rounded-full bg-muted')
            ->assertSee('{ invisible: ! playing }', false)
            ->assertSee('w-[2px]', false);
    }

    public function test_video_aparece_com_controles(): void
    {
        $this->screen(['media_ref' => 'a.mp4', 'media_mime' => 'video/mp4'])->assertSeeHtml('<video controls');
    }

    public function test_documento_vira_link_de_download(): void
    {
        $this->screen(['media_ref' => 'a.zip', 'media_mime' => 'application/zip', 'media_name' => 'orcamento.zip'])
            ->assertSeeHtml('download')
            ->assertSee('orcamento.zip');
    }

    public function test_documento_vira_cartao_com_icone_nome_tipo_e_tamanho(): void
    {
        $this->screen(['media_ref' => 'c.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'media_name' => 'COTAÇÃO FLUXIE.docx', 'media_size' => 22528])
            ->assertSeeHtml('data-document-card')
            ->assertSee('COTAÇÃO FLUXIE.docx')
            ->assertSee('DOCX · 22 KB')
            ->assertSeeHtml('bg-blue-600');
    }

    public function test_pdf_abre_em_previa_por_cima_do_app_com_baixar(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'orcamento.pdf']);
        $url = route('midia', $message);

        $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->html();

        $this->assertStringContainsString('x-data="pdfPreview"', $html);
        $this->assertStringContainsString('data-pdf-open', $html);
        $this->assertStringContainsString('data-pdf-preview', $html);
        $this->assertStringContainsString('x-teleport="body"', $html);
        $this->assertStringContainsString('href="'.$url.'" download="orcamento.pdf"', $html);
        $this->assertStringNotContainsString('target="_blank"', $html);
        // O quadro só existe com a prévia aberta: dentro de um `template x-if`, senão todo PDF baixaria ao carregar a conversa.
        $this->assertMatchesRegularExpression('/<template x-if="open">\s*<iframe[^>]*src="'.preg_quote($url, '/').'"/', $html);
        $this->assertSame(1, substr_count($html, '<iframe'));
        $this->assertMatchesRegularExpression('/<div data-pdf-preview[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-label="orcamento.pdf"/s', $html);
        $this->assertStringContainsString('x-on:click="show"', $html);
    }

    public function test_foto_ampliada_so_nasce_com_a_previa_aberta(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg']);
        $url = preg_quote(route('midia', $message), '/');

        $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->html();

        // A grande só existe dentro do `template x-if` do véu, senão toda foto baixaria ao abrir a conversa.
        $this->assertMatchesRegularExpression('/<div data-photo-preview[^>]*x-show="open".*?<template x-if="open">\s*<img[^>]*src="'.$url.'"[^>]*object-contain/s', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*data-photo-box[^>]*x-ref="opener"[^>]*x-on:click="show\(\)"[^>]*><img src="'.$url.'"[^>]*loading="lazy"/', $html);
        // A prévia é uma janela como a do PDF: o `data-photo-preview` logo após `<div` e o X leva o foco ao abrir.
        $this->assertMatchesRegularExpression('/<div data-photo-preview[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-label="Imagem"[^>]*x-on:click="close\(\)"/s', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*x-ref="closer"[^>]*aria-label="Fechar"/', $html);
        $this->assertStringContainsString('x-data="photoPreview" x-on:keydown.escape.window.capture="escape"', $html);
        $this->assertStringContainsString('x-teleport="body"', $html);
    }

    public function test_alt_da_foto_e_da_figurinha_segue_a_direcao_da_mensagem(): void
    {
        $base = ['type' => 'media', 'body' => '', 'media_ref' => 'a.bin'];
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'out', 'media_mime' => 'image/jpeg']);
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'out', 'media_mime' => 'image/webp']);
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'in', 'media_mime' => 'image/jpeg']);
        Message::factory()->for($this->ticket)->create($base + ['direction' => 'in', 'media_mime' => 'image/webp']);

        $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->html();

        // A foto aparece na bolha e na prévia: 2 por mensagem.
        $this->assertSame(2, substr_count($html, 'alt="Imagem enviada"'));
        $this->assertSame(1, substr_count($html, 'alt="Figurinha enviada"'));
        $this->assertSame(2, substr_count($html, 'alt="Imagem recebida"'));
        $this->assertSame(1, substr_count($html, 'alt="Figurinha recebida"'));
    }

    public function test_pdf_expirado_nao_tem_botao_de_abrir(): void
    {
        $this->screen(['media_ref' => null, 'media_path' => null, 'media_purged_at' => now(), 'media_mime' => 'application/pdf', 'media_name' => 'orcamento.pdf'])
            ->assertDontSeeHtml('data-pdf-open')
            ->assertDontSeeHtml('<iframe');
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
            ->assertSeeHtml('data-document-card')
            ->assertDontSeeHtml('data-document-meta')
            ->assertDontSee('0 KB');
    }

    public function test_nome_do_documento_sai_escapado(): void
    {
        $this->screen(['media_ref' => 'x.pdf', 'media_mime' => 'application/pdf', 'media_name' => '<b>x</b>.pdf'])
            ->assertDontSeeHtml('<b>x</b>')
            ->assertSeeHtml('&lt;b&gt;x&lt;/b&gt;.pdf');
    }

    public function test_pdf_e_planilha_usam_a_etiqueta_certa(): void
    {
        $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->assertSeeHtml('bg-red-600');
        $this->screen(['media_ref' => 'a.xlsx', 'media_mime' => 'application/octet-stream', 'media_name' => 'dados.xlsx'])->assertSeeHtml('bg-green-600');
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

    public function test_foto_tem_largura_fixa_e_altura_maxima_com_corte(): void
    {
        $html = $this->transcriptHtml($this->screen(['media_ref' => 'f.jpg', 'media_mime' => 'image/jpeg']));
        $this->assertStringContainsString('data-photo-box', $html);
        $this->assertStringContainsString('w-72 h-80 max-w-full', $html);
        $this->assertStringContainsString('size-full object-cover', $html);
        $this->assertStringNotContainsString('max-h-72', $html);
    }

    public function test_foto_com_medida_reserva_a_proporcao(): void
    {
        $this->screen(['media_ref' => 'f.jpg', 'media_mime' => 'image/jpeg', 'media_width' => 600, 'media_height' => 800])
            ->assertSeeHtml('aspect-ratio: 600 / 800')->assertSeeHtml('max-h-80')->assertDontSeeHtml(' h-80 ');
    }

    public function test_foto_panoramica_tem_altura_minima(): void
    {
        $this->screen(['media_ref' => 'f.jpg', 'media_mime' => 'image/jpeg', 'media_width' => 2000, 'media_height' => 10])->assertSeeHtml('min-h-20');
    }

    public function test_foto_sem_medida_reserva_a_caixa_fixa(): void
    {
        $this->screen(['media_ref' => 'f.jpg', 'media_mime' => 'image/jpeg'])->assertSeeHtml('w-72 h-80')->assertDontSeeHtml('aspect-ratio');
    }

    public function test_video_em_pe_reserva_caixa_9_por_16(): void
    {
        $this->screen(['media_ref' => 'v.mp4', 'media_mime' => 'video/mp4', 'media_width' => 720, 'media_height' => 1280])
            ->assertSeeHtml('aspect-[9/16]')->assertDontSeeHtml('aspect-video');
    }

    public function test_video_deitado_ou_sem_medida_reserva_caixa_16_por_9(): void
    {
        $this->screen(['media_ref' => 'v.mp4', 'media_mime' => 'video/mp4', 'media_width' => 1280, 'media_height' => 720])
            ->assertSeeHtml('aspect-video')->assertDontSeeHtml('aspect-[9/16]');
    }

    public function test_video_sem_medida_reserva_caixa_16_por_9(): void
    {
        $this->screen(['media_ref' => 'v.mp4', 'media_mime' => 'video/mp4'])->assertSeeHtml('aspect-video')->assertSeeHtml('object-contain');
    }

    /** O `w-fit` encolhe o contêiner até o conteúdo; sem `max-w-full` a foto (w-72) passa da bolha no celular. */
    public function test_conteiner_da_foto_nao_passa_da_bolha(): void
    {
        $html = $this->screen(['media_ref' => 'f.jpg', 'media_mime' => 'image/jpeg'])->html();

        $this->assertSame(1, preg_match('/<div[^>]*class="([^"]*)"[^>]*>\s*<button[^>]*cursor-zoom-in/', $html, $m));
        $this->assertContains('w-fit', explode(' ', $m[1]));
        $this->assertContains('max-w-full', explode(' ', $m[1]));
    }

    public function test_conteiner_do_video_nao_passa_da_bolha(): void
    {
        $html = $this->screen(['media_ref' => 'v.mp4', 'media_mime' => 'video/mp4'])->html();

        $this->assertSame(1, preg_match('/<div[^>]*class="([^"]*)"[^>]*>\s*<video/', $html, $m));
        $this->assertContains('w-fit', explode(' ', $m[1]));
        $this->assertContains('max-w-full', explode(' ', $m[1]));
    }

    public function test_figurinha_nao_ganha_a_caixa_da_foto(): void
    {
        $this->screen(['media_ref' => 's.webp', 'media_mime' => 'image/webp'])->assertDontSeeHtml('data-photo-box')->assertSeeHtml('size-40')->assertSeeHtml('object-contain');
    }

    public function test_figurinha_aparece_menor_que_uma_foto(): void
    {
        $html = $this->transcriptHtml($this->screen(['media_ref' => 's.webp', 'media_mime' => 'image/webp']));
        $this->assertStringContainsString('size-40', $html);
        $this->assertStringNotContainsString('max-h-72', $html);
    }

    public function test_localizacao_e_um_cartao_de_mapa_que_abre_o_google_maps(): void
    {
        $this->screen(['type' => 'location', 'body' => '-21.17,-47.81', 'media_name' => 'Loja Centro'])
            ->assertSeeHtml('data-location-card')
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
            ->assertSeeHtml('data-contact-card')
            ->assertSee('Maria Souza')
            ->assertSee('MS')
            ->assertSee('+55 16 99999-0001')
            ->assertSee('Beto')
            ->assertSee('+55 11 3000-0000')
            ->assertSee('Adicionar aos contatos')
            ->assertSee('Conversar')
            ->assertDontSeeHtml('wa.me')
            ->assertDontSee('Contato: Maria');
    }

    public function test_contato_sem_telefone_nao_tem_link_para_conversar(): void
    {
        $this->screen(['type' => 'contact', 'body' => 'Contato: Sem Fone'])
            ->assertSee('Sem Fone')
            ->assertDontSeeHtml('wa.me');
    }

    public function test_documento_mostra_o_nome_original(): void
    {
        $this->screen(['media_ref' => 'abc.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'Orçamento outubro.pdf'])->assertSee('Orçamento outubro.pdf');
    }

    public function test_legenda_continua_visivel_junto_da_midia(): void
    {
        $this->screen(['body' => 'segue a foto', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg'])->assertSee('segue a foto');
    }

    /** @param array<string, mixed> $attributes */
    private function standaloneSticker(array $attributes = []): string
    {
        return $this->screen(array_merge(['media_ref' => 's.webp', 'media_mime' => 'image/webp'], $attributes))->html();
    }

    public function test_foto_e_video_ficam_na_moldura_com_cantos_de_6_px_e_a_caixa_reservada_igual(): void
    {
        $this->screen(['media_ref' => 'f.jpg', 'media_mime' => 'image/jpeg', 'media_width' => 600, 'media_height' => 800])
            ->assertSeeHtml('w-72')
            ->assertSeeHtml('aspect-ratio: 600 / 800')
            ->assertSeeHtml('cursor-zoom-in overflow-hidden rounded-md');
        $this->screen(['media_ref' => 'v.mp4', 'media_mime' => 'video/mp4', 'media_width' => 720, 'media_height' => 1280])
            ->assertSeeHtml('aspect-[9/16] w-44')
            ->assertSeeHtml('max-w-full rounded-md bg-black');
    }

    public function test_figurinha_do_cliente_fica_sem_bolha_com_a_hora_em_pilula_12_px_abaixo(): void
    {
        $html = $this->standaloneSticker();

        $this->assertDoesNotMatchRegularExpression('/<div data-bubble[^>]*p-\[3px\]/', $html);
        $this->assertMatchesRegularExpression('/<div data-bubble class="[^"]*bubble--sticker[^"]*"[^>]*data-testid="sticker-standalone"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<div data-bubble class="[^"]*bubble--out/', $html);
        $this->assertMatchesRegularExpression('/data-testid="message-time"[^>]*data-time-mode="pill"[^>]*class="[^"]*px-2 py-0\.5[^"]*bg-\(--bubble-bg\)/', $html);
    }

    public function test_figurinha_da_equipe_sem_nome_fica_a_direita_com_tiques(): void
    {
        Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id, 'body' => 'antes', 'sent_at' => now()->subMinute()]);

        $html = $this->standaloneSticker(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id]);

        $this->assertMatchesRegularExpression('/<div data-bubble class="[^"]*bubble--sticker[^"]*bubble--out[^"]*"[^>]*data-testid="sticker-standalone"/', $html);
        $this->assertMatchesRegularExpression('/data-time-mode="pill".*?aria-label="[A-Za-zê ]+"/s', $html);
    }

    public function test_figurinha_citando_apagada_ou_do_celular_fica_na_bolha(): void
    {
        foreach ([
            ['quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'oi']],
            ['revoked_at' => now()],
            ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL],
        ] as $attributes) {
            $html = $this->standaloneSticker($attributes);

            $this->assertStringNotContainsString('sticker-standalone', $html, json_encode($attributes));
            $this->assertStringContainsString('class="bubble', $html);
            $this->assertStringNotContainsString('bubble--sticker', $html);
        }
    }

    public function test_figurinha_da_equipe_que_falhou_ou_esta_na_fila_fica_na_bolha(): void
    {
        Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id, 'body' => 'antes', 'sent_at' => now()->subMinute()]);

        foreach ([DeliveryStatus::FAILED, DeliveryStatus::QUEUED] as $status) {
            $html = $this->standaloneSticker(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id, 'delivery_status' => $status]);

            $this->assertStringNotContainsString('sticker-standalone', $html, $status->value);
        }
    }

    public function test_hora_do_cartao_alinha_com_o_px_3_do_conteudo(): void
    {
        $html = $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->html();

        $this->assertMatchesRegularExpression('/data-time-mode="card"[^>]*class="[^"]*px-3/', $html);
    }

    public function test_figurinha_da_equipe_no_inicio_do_grupo_fica_sem_bolha_com_o_nome_em_cima_e_a_pilula(): void
    {
        $html = $this->standaloneSticker(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id]);

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//*[@data-testid="sticker-standalone"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-testid="sticker-standalone"]/*[contains(@class, "gap-1")][*[@data-testid="author-line"]]//img')->length, 'nome e imagem juntos, a 4 px');
        $this->assertStringContainsString('bubble--sticker', $xpath->query('//*[@data-testid="sticker-standalone"]')->item(0)->getAttribute('class'), '12 px só entre a imagem e a pílula');
        $this->assertSame(1, $xpath->query('//*[@data-testid="sticker-standalone"]//*[@data-testid="message-time"][@data-time-mode="pill"]')->length);
        $this->assertDoesNotMatchRegularExpression('/<div data-bubble[^>]*p-\[3px\]/', $html);
    }

    public function test_figurinha_sem_bolha_com_reacao_presa_na_imagem_do_lado_da_hora(): void
    {
        Message::factory()->for($this->ticket)->create(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id, 'body' => 'antes', 'sent_at' => now()->subMinute()]);

        foreach ([[[], 'start-2', 'end-2'], [['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id], 'end-2', 'start-2']] as [$attributes, $side, $other]) {
            $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 's.webp', 'media_mime' => 'image/webp', ...$attributes]);
            MessageReaction::create(['message_id' => $message->id, 'by' => 'client', 'emoji' => '❤️', 'reacted_at' => now()]);

            $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->html();
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $nodes = (new \DOMXPath($dom))->query('//*[@data-testid="sticker-standalone"]//*[@data-testid="reactions"]');

            $this->assertSame(1, $nodes->length);
            $classes = explode(' ', $nodes->item(0)->getAttribute('class'));
            $this->assertContains('-bottom-3', $classes);
            $this->assertSame(1, (new \DOMXPath($dom))->query('//*[@data-testid="sticker-standalone"]//img/ancestor::*[contains(@class, "relative")][1]//*[@data-testid="reactions"]')->length, 'a reação mora no invólucro da imagem');
            $this->assertContains($side, $classes);
            $this->assertNotContains($other, $classes);

            $message->reactions()->delete();
            $message->delete();
        }
    }

    public function test_figurinha_da_equipe_com_nome_e_reacao_prende_a_reacao_na_imagem_sem_folga_extra_na_linha(): void
    {
        $message = Message::factory()->for($this->ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 's.webp', 'media_mime' => 'image/webp', 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id]);
        MessageReaction::create(['message_id' => $message->id, 'by' => 'client', 'emoji' => '❤️', 'reacted_at' => now()]);

        $html = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id)->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//*[@data-testid="sticker-standalone"]//*[@data-testid="author-line"]')->length);
        $nodes = $xpath->query('//*[@data-testid="sticker-standalone"]//img/parent::*/parent::*[contains(@class, "relative")]/*[@data-testid="reactions"]');
        $this->assertSame(1, $nodes->length);
        $classes = explode(' ', $nodes->item(0)->getAttribute('class'));
        $this->assertContains('-bottom-3', $classes);
        $this->assertContains('end-2', $classes);

        $row = $xpath->query('//*[@id="message-'.$message->id.'"]')->item(0);
        $this->assertNotContains('msg-row--react', explode(' ', $row->getAttribute('class')), 'a reação não pende abaixo do bloco');
    }

    public function test_nome_do_documento_respeita_as_2_linhas(): void
    {
        $html = $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->html();

        $this->assertSame(1, preg_match('/<span class="([^"]*)">a\.pdf<\/span>/', $html, $m));
        $this->assertStringContainsString('line-clamp-2', $m[1]);
        $this->assertNotContains('block', explode(' ', $m[1]));
    }

    public function test_botoes_do_pdf_tambem_mantem_o_menu_nativo_do_navegador(): void
    {
        $html = $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//button[@data-pdf-open]/ancestor::*[@data-document-card]')->length);
        $this->assertSame(1, $xpath->query('//a[@download][text()="Baixar"]/ancestor::*[@data-document-card]')->length);
    }

    public function test_botoes_do_documento_sao_de_texto_sem_fundo_em_repouso(): void
    {
        $html = $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $row = $xpath->query('//*[@data-document-card][.//button[@data-pdf-open]]')->item(0);
        $this->assertSame(['text-sm', 'font-medium', 'text-accent-content', 'grid-cols-2'], array_values(array_intersect(['text-sm', 'font-medium', 'text-accent-content', 'grid-cols-2'], explode(' ', $row->getAttribute('class')))));

        foreach ([$xpath->query('//button[@data-pdf-open]')->item(0), $xpath->query('//*[@data-document-card]/a[@download][text()="Baixar"]')->item(0)] as $button) {
            $classes = explode(' ', $button->getAttribute('class'));
            $this->assertNotContains('bg-black/6', $classes, 'sem fundo em repouso');
            $this->assertNotContains('dark:bg-black/22', $classes, 'sem fundo em repouso');
            $this->assertContains('hover:bg-black/6', $classes);
        }
    }

    public function test_cartao_de_arquivo_sem_borda_com_hora_dentro(): void
    {
        $html = $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->html();

        $this->assertSame(1, preg_match('/<div[^>]*data-document-card[^>]*class="([^"]*)"/', $html, $m));
        $this->assertStringNotContainsString('border-line', $m[1]);
        $this->assertStringContainsString('bg-black/6', $m[1]);
        $this->assertStringContainsString('size-[34px]', $html);
        $this->assertStringContainsString('line-clamp-2', $html);

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertSame(1, (new \DOMXPath($dom))->query('//*[@data-document-card]//*[@data-testid="message-time"][@data-time-mode="card"]')->length);
    }

    public function test_pdf_tem_abrir_e_baixar_lado_a_lado_e_outro_tipo_so_baixar(): void
    {
        // Primeiro o .docx: cada `screen()` soma uma bolha à mesma conversa, e o "Abrir" do PDF apareceria na página dele.
        $docx = $this->screen(['media_ref' => 'c.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'media_name' => 'c.docx'])->html();

        $this->assertStringContainsString('>Baixar</a>', $docx);
        $this->assertStringNotContainsString('data-pdf-open', $docx);

        $pdf = $this->screen(['media_ref' => 'a.pdf', 'media_mime' => 'application/pdf', 'media_name' => 'a.pdf'])->html();

        $this->assertMatchesRegularExpression('/grid grid-cols-2[^>]*>(?:<!--.*?-->|\s)*<button[^>]*data-pdf-open[^>]*>Abrir<\/button>.*?<\/template>(?:<!--.*?-->|\s)*<a [^>]*download[^>]*>Baixar<\/a>(?:<!--.*?-->|\s)*<\/div>/s', $pdf);
    }
}
