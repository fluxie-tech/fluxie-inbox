<?php

namespace Tests\Unit;

use App\Models\TicketNote;
use App\Support\NoteBody;
use PHPUnit\Framework\TestCase;

use function preg_replace;

class NoteBodyTest extends TestCase
{
    private const SPAN = '<span data-mention>';

    /** @param  list<string>  $nomes  o HTML sai sem as classes de estilo */
    private function html(string $corpo, array $nomes): string
    {
        $nota = new TicketNote(['body' => $corpo]);
        $nota->setRelation('mentionedNames', $nomes);

        return (string) preg_replace('/(<span data-mention) class="[^"]*"/', '$1', (string) NoteBody::html($nota));
    }

    public function test_sem_mencionados_o_texto_so_e_formatado(): void
    {
        $this->assertSame('a @ b @Maria <strong>x</strong>', $this->html('a @ b @Maria *x*', []));
    }

    public function test_o_nome_mais_longo_vence_o_mais_curto(): void
    {
        $this->assertSame(self::SPAN.'@Ana Maria</span> e '.self::SPAN.'@Ana</span>', $this->html('@Ana Maria e @Ana', ['Ana', 'Ana Maria']));
    }

    public function test_nome_com_caracteres_de_regex_vale_so_literal(): void
    {
        $this->assertSame(self::SPAN.'@J.R. (Dev)</span> e @JxRx (Dev)', $this->html('@J.R. (Dev) e @JxRx (Dev)', ['J.R. (Dev)']));
        $this->assertSame('@a/b', $this->html('@a/b', ['a|b']));
    }

    public function test_so_destaca_nome_inteiro_e_fora_de_palavra(): void
    {
        $this->assertSame('a@Maria @Mariana @Maria1 '.self::SPAN.'@Maria</span>', $this->html('a@Maria @Mariana @Maria1 @Maria', ['Maria']));
    }

    public function test_o_nome_e_escapado_como_o_texto(): void
    {
        $this->assertSame(self::SPAN.'@Zé &amp; Cia</span>', $this->html('@Zé & Cia', ['Zé & Cia']));
    }
}
