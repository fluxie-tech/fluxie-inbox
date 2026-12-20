<?php

namespace App\Services\AutoClose;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Ticket;
use App\Settings\AutoCloseSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

use function array_slice;
use function count;
use function end;

/**
 * Os chamados que a rotina do encerramento automático olha numa rodada. É um pré-filtro em SQL que nunca deixa de fora um
 * chamado vencido; quem decide de verdade é o `AutoCloseClock`.
 *
 * Com mais de `LIMIT` candidatos o lote anda por cursor (último id devolvido, no cache, sem expirar): a rodada seguinte
 * começa depois dele e, ao esgotar a lista, volta ao início. Assim um chamado recusado de forma persistente (por exemplo
 * pelo horário de atendimento) não prende os de id maior. O custo: quem ficou sem vaga de aviso ou despedida, ou com o lock
 * do bot ocupado, espera o cursor dar a volta. A volta tem uma rodada curta (ou vazia) no fim da lista, e o cursor anda antes
 * de o lote ser examinado: se o processo morrer no meio, o resto do lote espera a volta. Perder a chave só recomeça do id 0. Com
 * até `LIMIT` candidatos toda rodada começa do zero e nada muda.
 */
class AutoCloseCandidates
{
    public const LIMIT = 500;

    private const CURSOR_KEY = 'auto-close:cursor';

    /** Sem cursor guardado a lista começa antes do primeiro id (ids começam em 1). */
    private const START = 0;

    /** Um além do lote: o excedente só avisa que ainda há candidatos. */
    private const FETCH = self::LIMIT + 1;

    /**
     * Avança o cursor ao ser chamado: só a rodada do encerramento automático deve chamar.
     *
     * @return array<int, int>
     */
    public function ids(CarbonImmutable $now, AutoCloseSnapshot $config): array
    {
        $lastCounting = Message::query()
            ->select(['sent_at', 'direction'])
            ->whereColumn('messages.ticket_id', 'tickets.id')
            ->where('auto_reply', false)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit(1);

        // A base do prazo é a última mensagem que conta ou a reabertura, a que for mais recente.
        $base = 'greatest(lm.sent_at, coalesce(tickets.reopened_at, lm.sent_at))';

        // Só entra quem tem a última mensagem que conta nossa. Com marca de aviso válida (posterior a ela) só importa o prazo Y
        // desde o aviso; sem marca, o prazo X desde a mensagem. Os minutos corridos nunca passam dos de expediente, então este
        // corte nunca exclui quem o relógio daria como vencido (o horário de atendimento só adia o vencimento).
        $cursor = Cache::integer(self::CURSOR_KEY, self::START);

        $ids = Ticket::query()
            ->joinLateral($lastCounting, 'lm')
            ->whereIn('tickets.status', [TicketStatus::PENDENTE->value, TicketStatus::EM_ATENDIMENTO->value])
            ->whereNull('tickets.auto_close_paused_at')
            ->where('lm.direction', MessageDirection::OUT->value)
            ->whereRaw(
                "case when tickets.auto_close_warned_at is not null and tickets.auto_close_warned_at > {$base} then tickets.auto_close_warned_at < ? else {$base} < ? end",
                [$now->subMinutes($config->closeAfterWarnMinutes), $now->subMinutes($config->idleMinutes)],
            )
            // Pendente com a sessão do bot esperando resposta não entra (o relógio também recusa); sem isto ocuparia vagas à toa.
            ->where(fn ($query) => $query
                ->where('tickets.status', TicketStatus::EM_ATENDIMENTO->value)
                ->orWhereDoesntHave('botSession', fn ($session) => $session->active()->whereNotNull('expires_at')))
            ->where('tickets.id', '>', $cursor)
            ->orderBy('tickets.id')
            ->limit(self::FETCH)
            ->get(['tickets.id'])
            ->map(fn (Ticket $ticket): int => $ticket->id)
            ->all();

        // Veio o LIMIT+1-ésimo: ainda há candidatos depois, o cursor guarda onde parou. Senão a próxima rodada recomeça do início.
        $batch = array_slice($ids, 0, self::LIMIT);

        if (count($ids) <= self::LIMIT) {
            Cache::forget(self::CURSOR_KEY);

            return $batch;
        }

        Cache::forever(self::CURSOR_KEY, end($batch));

        return $batch;
    }
}
