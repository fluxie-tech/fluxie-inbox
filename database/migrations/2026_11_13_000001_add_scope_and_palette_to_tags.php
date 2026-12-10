<?php

use App\Enums\TagColor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A paleta de antes da tarefa 1 do redesenho, congelada: o restore de um backup antigo roda esta migração de novo e o resultado não pode mudar com o enum. */
    private const SWATCHES = [
        'azul' => '#2563eb', 'ceu' => '#0284c7', 'anil' => '#4f46e5', 'violeta' => '#7c3aed', 'lilas' => '#9333ea', 'fucsia' => '#c026d3',
        'rosa' => '#db2777', 'turquesa' => '#0d9488', 'ciano' => '#0891b2', 'ardosia' => '#64748b', 'pedra' => '#71717a',
    ];

    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->string('scope', 10)->default('conversa')->after('name');
            $table->string('color', 20)->default(TagColor::default()->value)->change();
        });

        // A cor livre (#RRGGBB) acaba: cada etiqueta existente vira o tom mais próximo da paleta.
        foreach (DB::table('tags')->get(['id', 'color']) as $tag) {
            DB::table('tags')->where('id', $tag->id)->update(['color' => $this->nearest(is_string($tag->color) ? $tag->color : '')]);
        }
    }

    /** O tom mais próximo (distância no RGB) de uma cor `#RRGGBB` antiga; texto que não é hex cai no padrão. */
    private function nearest(string $hex): string
    {
        $default = TagColor::default()->value;

        if (preg_match('/^#[0-9a-f]{6}$/i', $hex) !== 1) {
            return $default;
        }

        $rgb = fn (string $c): array => [(int) hexdec(substr($c, 1, 2)), (int) hexdec(substr($c, 3, 2)), (int) hexdec(substr($c, 5, 2))];
        $target = $rgb($hex);
        $best = $default;
        $bestDistance = PHP_INT_MAX;

        foreach (self::SWATCHES as $tone => $swatch) {
            $distance = array_sum(array_map(fn (int $a, int $b): int => ($a - $b) ** 2, $target, $rgb($swatch)));

            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$tone, $distance];
            }
        }

        return $best;
    }

    public function down(): void
    {
        foreach (DB::table('tags')->get(['id', 'color']) as $tag) {
            DB::table('tags')->where('id', $tag->id)->update(['color' => self::SWATCHES[is_string($tag->color) ? $tag->color : ''] ?? self::SWATCHES[TagColor::default()->value]]);
        }

        Schema::table('tags', function (Blueprint $table) {
            $table->string('color', 7)->default('#64748B')->change();
            $table->dropColumn('scope');
        });
    }
};
