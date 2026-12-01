<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('first_wait_started_at')->nullable()->after('first_human_reply_at');
        });

        // Com Automação, a espera começou quando o ticket saiu da triagem (primeira transferência); sem ela, na primeira mensagem do cliente antes da resposta (conversa iniciada pela equipe fica nula).
        // Resultado depois da primeira resposta (dado fora de ordem) fica nulo, como o histórico importado.
        DB::statement(<<<'SQL'
            update tickets set first_wait_started_at = start_at
            from (
                select t.id, case
                    when exists (select 1 from bot_sessions b where b.ticket_id = t.id)
                        then (select min(e.created_at) from ticket_events e where e.ticket_id = t.id and e.type = 'transferred')
                    else (select min(m.sent_at) from messages m where m.ticket_id = t.id and m.direction = 'in' and m.sent_at <= t.first_human_reply_at)
                end as start_at
                from tickets t
                where t.first_human_reply_at is not null and t.closed_reason is distinct from 'importado'
            ) s
            where tickets.id = s.id and s.start_at <= tickets.first_human_reply_at
            SQL);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('first_wait_started_at');
        });
    }
};
