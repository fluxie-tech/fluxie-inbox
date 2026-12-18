<?php

namespace Tests\Feature\Components;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use Tests\TestCase;
use Throwable;

use function trim;

class StatusBadgeTest extends TestCase
{
    /** O Blade embrulha a exceção do componente em `ViewException`: a original está no fim da cadeia de `getPrevious()`. */
    private function assertFalha(string $mensagem, string $blade): void
    {
        try {
            $this->blade($blade)->__toString();
        } catch (Throwable $e) {
            $original = $e;
            while ($original->getPrevious() !== null) {
                $original = $original->getPrevious();
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $original);
            $this->assertStringContainsString($mensagem, $original->getMessage());

            return;
        }

        $this->fail('o componente deveria falhar: '.$mensagem);
    }

    public function test_renderiza_o_texto_do_enum(): void
    {
        $this->blade('<x-status-badge :status="$status" />', ['status' => TicketStatus::AGUARDANDO])->assertSeeText('Aguardando');
    }

    public function test_slot_vence_o_rotulo_do_enum_e_vale_sem_enum(): void
    {
        $this->blade('<x-status-badge :status="$status">Sessão removida</x-status-badge>', ['status' => ChannelStatus::WORKING])
            ->assertSeeText('Sessão removida')
            ->assertDontSeeText('Conectado');

        $this->blade('<x-status-badge tone="danger">SLA estourado</x-status-badge>')->assertSeeText('SLA estourado');
    }

    public function test_tom_desconhecido_falha_alto(): void
    {
        $this->assertFalha('x-status-badge: tom desconhecido "rosa"', '<x-status-badge tone="rosa">Texto</x-status-badge>');
    }

    public function test_sem_estado_nem_tom_falha_alto(): void
    {
        $this->assertFalha('x-status-badge: informe `status` ou `tone`', '<x-status-badge>Texto</x-status-badge>');
    }

    public function test_ponto_e_decorativo_e_o_texto_sempre_existe(): void
    {
        $html = (string) $this->blade('<x-status-badge :status="$status" />', ['status' => TicketStatus::ENCERRADO]);
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//*[@aria-hidden="true"]')->length);
        $this->assertNotSame('', trim($dom->textContent));
    }
}
