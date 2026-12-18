<?php

namespace Tests\Feature\Components;

use InvalidArgumentException;
use Tests\TestCase;
use Throwable;

class StatTest extends TestCase
{
    public function test_stat_mostra_rotulo_valor_e_nota(): void
    {
        $this->blade('<x-stat label="SLA cumprido" value="96,4%" note="no período" />')
            ->assertSeeTextInOrder(['SLA cumprido', '96,4%', 'no período']);

        $this->blade('<x-stat label="Tickets abertos" :value="12" />')
            ->assertSeeTextInOrder(['Tickets abertos', '12'])
            ->assertDontSeeText('no período');
    }

    public function test_tom_desconhecido_falha(): void
    {
        try {
            $this->blade('<x-stat label="Vencidos" :value="3" tone="warn" />')->__toString();
        } catch (Throwable $e) {
            // O Blade embrulha a exceção do componente em `ViewException`: a original está no fim da cadeia.
            while ($e->getPrevious() !== null) {
                $e = $e->getPrevious();
            }
            $this->assertInstanceOf(InvalidArgumentException::class, $e);
            $this->assertStringContainsString('warn', $e->getMessage());

            return;
        }

        $this->fail('x-stat deveria recusar o tom "warn"');
    }
}
