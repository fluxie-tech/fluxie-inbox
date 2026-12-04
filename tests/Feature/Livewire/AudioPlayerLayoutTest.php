<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O play fica na mesma linha da onda (não no meio da onda mais o tempo) e a velocidade é um controle discreto na linha do tempo. */
class AudioPlayerLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function html(MessageDirection $direction = MessageDirection::IN): string
    {
        $ticket = Ticket::factory()->for(Contact::factory()->create())->for(Channel::factory()->create())->create(['status' => TicketStatus::EM_ATENDIMENTO]);
        Message::factory()->for($ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg', 'direction' => $direction]);

        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $ticket->id)->html();
    }

    /** As classes do primeiro elemento que traz o atributo (ou o texto) dado dentro do player. */
    private function classesOf(string $html, string $marker): string
    {
        $marker = preg_quote($marker, '/');
        $this->assertSame(1, preg_match('/<[a-z]+[^>]*'.$marker.'[^>]*class="([^"]*)"|<[a-z]+[^>]*class="([^"]*)"[^>]*'.$marker.'/s', $html, $m), "{$marker} ausente");

        return $m[1] !== '' ? $m[1] : $m[2];
    }

    public function test_play_e_onda_dividem_a_mesma_linha_da_grade(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('grid-cols-[auto_minmax(0,1fr)_auto]', $this->classesOf($html, 'data-audio-player'));
        $this->assertStringContainsString('row-start-1', $this->classesOf($html, 'aria-label="Reproduzir áudio"'));
        $this->assertStringContainsString('row-start-1', $this->classesOf($html, 'role="slider"'));
    }

    public function test_velocidade_ja_nasce_invisivel_no_html_do_servidor(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('invisible', $this->classesOf($html, 'aria-label="Velocidade de reprodução"'));
        $this->assertStringContainsString('x-bind:class="{ invisible: ! playing }"', $html);
    }

    public function test_play_sem_circulo_com_icone_de_22px(): void
    {
        $html = $this->html();
        $classes = $this->classesOf($html, 'aria-label="Reproduzir áudio"');

        $this->assertStringContainsString('size-9', $classes);

        foreach (['rounded-full', 'bg-muted', 'ring-1', 'bg-accent'] as $class) {
            $this->assertStringNotContainsString($class, $classes, 'play sem círculo');
        }

        $this->assertStringContainsString('size-[22px]', $html);
        $this->assertMatchesRegularExpression('/aria-label="Reproduzir áudio".*?<svg[^>]*fill="currentColor"/s', $html, 'ícone de play cheio, não de contorno');
    }

    public function test_barras_fixas_de_2px_sem_flex_1_e_com_vao_de_1_4px(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('gap-[1.4px]', $this->classesOf($html, 'role="slider"'));
        $this->assertStringContainsString('w-[2px]', $this->classesOf($html, 'x-bind:style="barStyle(index)"'));
        $this->assertStringNotContainsString('flex-1', $this->classesOf($html, 'x-bind:style="barStyle(index)"'));
    }

    public function test_audio_do_cliente_traz_id_e_inbound_e_o_microfone(): void
    {
        $html = $this->html(MessageDirection::IN);

        $this->assertMatchesRegularExpression('/data-audio-player[^>]*data-message-id="\d+"[^>]*data-inbound="1"|data-audio-player[^>]*data-inbound="1"[^>]*data-message-id="\d+"/', $html);
        $this->assertStringContainsString('data-testid="audio-heard"', $html);
    }

    /** A cor do microfone vem só do bind: classe estática junto com a do bind deixaria a ordem do CSS decidir. */
    public function test_microfone_nao_tem_cor_estatica(): void
    {
        $classes = $this->classesOf($this->html(), 'data-testid="audio-heard"');

        $this->assertStringNotContainsString('text-ink-3', $classes);
        $this->assertStringNotContainsString('text-read', $classes);
    }

    public function test_audio_da_equipe_nao_tem_inbound_nem_microfone(): void
    {
        $html = $this->html(MessageDirection::OUT);

        $this->assertStringContainsString('data-message-id=', $html);
        $this->assertStringNotContainsString('data-inbound', $html);
        $this->assertStringNotContainsString('data-testid="audio-heard"', $html);
    }

    public function test_a_duracao_fica_na_linha_de_baixo_sob_a_onda(): void
    {
        $html = $this->html();

        $meta = $this->classesOf($html, 'data-testid="audio-meta"');
        $this->assertStringContainsString('col-start-2', $meta);
        $this->assertStringNotContainsString('justify-between', $meta, 'só a duração: a velocidade subiu para a linha da onda');
    }

    /** Como no WhatsApp: o controle de velocidade vem depois da onda, na mesma linha do play. */
    public function test_a_velocidade_fica_na_linha_da_onda_depois_dela(): void
    {
        $html = $this->html();

        $speed = $this->classesOf($html, 'aria-label="Velocidade de reprodução"');
        foreach (['row-start-1', 'col-start-3', 'ring-1', 'min-h-6'] as $class) {
            $this->assertStringContainsString($class, $speed, 'min-h-6 é o alvo de toque de 24 px (WCAG 2.5.8)');
        }

        $this->assertLessThan(strpos($html, 'aria-label="Velocidade de reprodução"'), strpos($html, 'role="slider"'), 'a velocidade vem depois da onda');

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertSame(0, (new \DOMXPath($dom))->query('//*[@data-testid="audio-meta"]//*[@aria-label="Velocidade de reprodução"]')->length);
    }

    /** Antes de o player preparar, o bind ainda não rodou: o valor estático evita um slider com texto vazio. */
    public function test_slider_tem_aria_valuetext_estatico(): void
    {
        $this->assertMatchesRegularExpression('/role="slider"[^>]*\saria-valuetext="0:00"/s', $this->html());
    }
}
