<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Vazio: gravado, mas ainda fora da fila. O padrão conta como enfileirados os eventos antigos e os que a versão anterior gravar durante o deploy. */
    public function up(): void
    {
        Schema::table('waha_events', function (Blueprint $table) {
            $table->timestamp('queued_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::table('waha_events', function (Blueprint $table) {
            $table->dropColumn('queued_at');
        });
    }
};
