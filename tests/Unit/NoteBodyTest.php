<?php

namespace Tests\Unit;

use App\Models\TicketNote;
use App\Support\NoteBody;
use PHPUnit\Framework\TestCase;

class NoteBodyTest extends TestCase
{
    private const SPAN = '<span data-mention class="rounded bg-accent-soft px-0.5 font-medium text-accent-content">';

    /** @param  list<string>  $nomes */
    private function html(string $corpo, array $nomes): string
    {
        $nota = new TicketNote(['body' => $corpo]);
        $nota->setRelation('mentionedNames', $nomes);

        return (string) NoteBody::html($nota);
    }

    public function test_o_nome_mencionado_ganha_destaque(): void
    {
        $this->assertSame('Oi '.self::SPAN.'@Maria</span>, vê isso', $this->html('Oi @Maria, vê isso', ['Maria']));
    }

    public function test_nota_sem_mencoes_e_sem_nomes_carregados_nao_consulta_o_banco(): void
    {
        $this->assertSame('Oi @Maria', (string) NoteBody::html(new TicketNote(['body' => 'Oi @Maria'])));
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

    public function test_o_que_nao_e_texto_na_lista_de_nomes_e_ignorado(): void
    {
        $nota = new TicketNote(['body' => 'Oi @5 e @Maria']);
        $nota->setRelation('mentionedNames', [5, 'Maria']);

        $this->assertSame('Oi @5 e '.self::SPAN.'@Maria</span>', (string) NoteBody::html($nota));
    }

    public function test_o_nome_e_escapado_como_o_texto(): void
    {
        $this->assertSame(self::SPAN.'@Zé &amp; Cia</span>', $this->html('@Zé & Cia', ['Zé & Cia']));
    }
}
