<?php

namespace Tests\Feature\Inbox;

use App\Models\QuickReply;
use App\Models\User;
use App\Services\Inbox\QuickReplyLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuickReplyLookupTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, ?string}> rascunho, texto expandido */
    public static function rascunhos(): array
    {
        return [
            'atalho exato' => ['/bomdia', 'Bom dia!'],
            'maiúsculas casam com o atalho' => ['/BomDia', 'Bom dia!'],
            'atalho que não existe' => ['/naoexiste', null],
            'texto antes da barra não é atalho' => ['oi /bomdia', null],
            'texto depois do atalho não é atalho' => ['/bomdia tudo bem', null],
            'sem barra' => ['bomdia', null],
            'só a barra' => ['/', null],
        ];
    }

    #[DataProvider('rascunhos')]
    public function test_so_o_rascunho_inteiro_no_formato_de_atalho_expande(string $rascunho, ?string $esperado): void
    {
        QuickReply::create(['shortcut' => 'bomdia', 'body' => 'Bom dia!']);

        $this->assertSame($esperado, app(QuickReplyLookup::class)->expandShortcut(User::factory()->create(), $rascunho));
    }
}
