<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Slug antigo de `close_outcome` => nome do motivo (o mesmo mapa de 2026_11_26_000001_create_close_reasons). */
    private const REASONS = [
        'resolvido' => 'Resolvido',
        'sem_resposta' => 'Sem resposta',
        'cliente_pediu' => 'Cliente pediu',
    ];

    public function up(): void
    {
        // Refaz a cópia da migração antiga: o motivo é achado pelo nome de hoje; renomeado ou apagado, o ticket fica sem motivo.
        $ids = [];
        foreach (self::REASONS as $slug => $name) {
            $id = DB::table('close_reasons')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id');
            if ($id !== null) {
                $ids[$slug] = $id;
                DB::table('tickets')->where('close_outcome', $slug)->whereNull('close_reason_id')->update(['close_reason_id' => $id]);
            }
        }

        // `payload` é json (não jsonb): reescreve em PHP, mantendo `outcome`.
        DB::table('ticket_events')->where('type', 'closed')->chunkById(200, function ($events) use ($ids) {
            foreach ($events as $event) {
                $payload = is_string($event->payload) ? json_decode($event->payload, true) : null;
                $outcome = is_array($payload) ? ($payload['outcome'] ?? null) : null;
                if (is_string($outcome) && isset($ids[$outcome]) && ! isset($payload['close_reason_id'])) {
                    DB::table('ticket_events')->where('id', $event->id)
                        ->update(['payload' => json_encode($payload + ['close_reason_id' => $ids[$outcome]])]);
                }
            }
        });

        Schema::table('tickets', function (Blueprint $table) {
            // contract: coluna morta desde a v0.2.0, substituída por close_reason_id
            $table->dropColumn('close_outcome');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('close_outcome', 20)->nullable();
        });
    }
};
