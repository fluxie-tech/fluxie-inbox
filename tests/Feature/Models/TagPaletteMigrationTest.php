<?php

namespace Tests\Feature\Models;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TagPaletteMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_11_13_000001_add_scope_and_palette_to_tags.php';

    /** @return array<string, array{string, string}> */
    public static function coresAntigas(): array
    {
        return [
            'laranja' => ['#DD6B20', 'rosa'],
            'violeta antigo' => ['#7c3aed', 'violeta'],
            'roxo claro' => ['#8b5cf6', 'violeta'],
            'preto' => ['#000000', 'pedra'],
            'verde' => ['#2F855A', 'turquesa'],
            'texto que não é cor' => ['azul', 'ardosia'],
        ];
    }

    /** O restore de um backup antigo roda esta migração de novo: o resultado não pode depender da paleta atual do enum. */
    #[DataProvider('coresAntigas')]
    public function test_a_cor_antiga_vira_o_tom_que_a_paleta_antiga_dava(string $hex, string $esperado): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        DB::table('tags')->insert(['name' => 'Antiga', 'color' => $hex, 'created_at' => now(), 'updated_at' => now()]);

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame($esperado, DB::table('tags')->where('name', 'Antiga')->value('color'));
    }
}
