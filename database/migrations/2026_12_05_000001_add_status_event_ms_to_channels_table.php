<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            // `timestamp` (ms, relógio do WAHA) do último `session.status` aplicado: o webhook repetido chega fora de ordem.
            $table->unsignedBigInteger('status_event_ms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn('status_event_ms');
        });
    }
};
