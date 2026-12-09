<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sessão ativa sem prazo nasceu antes de a sessão ganhar prazo inicial e parou antes de esperar o cliente: sem isto a
     * expiração nunca a pega e o ticket fica pendente para sempre. Ganha 10 min, como as novas.
     */
    public function up(): void
    {
        DB::table('bot_sessions')->where('state', 'ativa')->whereNull('expires_at')->update(['expires_at' => now()->addMinutes(10)]);
    }

    public function down(): void
    {
        // Dado, não esquema: nada a desfazer.
    }
};
