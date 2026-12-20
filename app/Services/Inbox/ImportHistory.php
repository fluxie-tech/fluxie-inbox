<?php

namespace App\Services\Inbox;

use App\Models\Channel;
use App\Models\WahaEvent;
use App\Services\Waha\WahaChat;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaMessages;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

use function count;
use function is_string;
use function max;
use function min;
use function str_ends_with;
use function usort;

/**
 * Importação inicial: traz os últimos `backfill_days` dias (no máximo 30) como histórico. Cada chat vira um ticket
 * encerrado de importação, sem fila, SLA ou tempo real. O chat em que o cliente falou por último, sem resposta, nas
 * últimas 48 h entra pelo caminho normal (ticket aberto em `aguardando`), para ninguém que esperava sumir no histórico.
 */
class ImportHistory
{
    private const MAX_DAYS = 30;

    private const OPEN_WINDOW_HOURS = 48;

    /**
     * A janela inteira fica na memória do worker para agrupar por chat (~9,5 KB por mensagem medidos, contra os 256 MB do
     * worker): passar disso para a leitura, com aviso. A leitura vai da mensagem mais nova para a mais antiga.
     */
    public const MAX_MESSAGES = 15000;

    /** Quantas conversas entraram abertas na última rodada (legível depois da chamada). */
    public int $open = 0;

    /** `false` quando a rodada parou no prazo: chamar de novo continua de onde parou (o que já entrou é pulado). */
    public bool $complete = false;

    /** `true` quando a leitura parou no teto de mensagens (legível depois da chamada). */
    public bool $truncated = false;

    /** @var array<string, int> Mensagens lidas e ignoradas na rodada, por motivo. */
    private array $ignored = [];

    public function __construct(private readonly RecoverMessages $recover, private readonly ResolveLidPhone $resolveLid) {}

    public function __invoke(Channel $channel, ?CarbonImmutable $deadline = null): RecoveryResult
    {
        $to = CarbonImmutable::now();
        $from = $to->subDays(min(max($channel->backfill_days, 0), self::MAX_DAYS));

        $messages = 0;
        $tickets = [];
        $openTickets = [];
        $this->open = 0;
        $this->complete = false;
        $this->truncated = false;
        $this->ignored = [];

        foreach ($this->chats($channel, $from, $to) as $peer => $items) {
            if ($deadline !== null && CarbonImmutable::now()->gte($deadline)) {
                return $this->result($messages, $tickets, $openTickets);
            }

            $last = $items[count($items) - 1][1];
            $open = ! $last->fromMe && $last->sentAt->gte($to->subHours(self::OPEN_WINDOW_HOURS));
            $mode = $open ? IngestMode::RECOVERED : IngestMode::IMPORTED;

            foreach ($items as [$data]) {
                $message = $this->recover->ingest($channel, $data, $mode);

                if ($message?->wasRecentlyCreated === true) {
                    $messages++;
                    $tickets[$message->ticket_id] = $message->ticket_id;
                    if ($open) {
                        $openTickets[$message->ticket_id] = $message->ticket_id;
                    }
                }
            }

            if (str_ends_with($peer, '@lid')) {
                ($this->resolveLid)($channel, $peer);
            }
        }

        $this->complete = true;

        return $this->result($messages, $tickets, $openTickets);
    }

    /**
     * @param  array<int, int>  $tickets
     * @param  array<int, int>  $openTickets
     */
    private function result(int $messages, array $tickets, array $openTickets): RecoveryResult
    {
        $this->open = count($openTickets);

        return new RecoveryResult($messages, count($tickets), $this->ignored);
    }

    /**
     * As mensagens da janela agrupadas por chat e em ordem de horário.
     *
     * @return array<string, list<array{0: array<string, mixed>, 1: IncomingMessage}>>
     */
    private function chats(Channel $channel, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $chats = [];
        $read = 0;

        foreach ((new WahaMessages(new WahaClient($channel)))->between($from, $to) as $data) {
            if (++$read > static::MAX_MESSAGES) {
                $this->truncated = true;
                Log::warning('Importação limitada ao teto de mensagens', ['canal' => $channel->id, 'teto' => static::MAX_MESSAGES]);

                break;
            }

            $incoming = IncomingMessage::fromEvent(new WahaEvent(['waha_event_id' => 'import-scan', 'payload' => ['payload' => $data], 'received_at' => $to]));

            if ($incoming !== null) {
                $chats[$incoming->peer][] = [$data, $incoming];

                continue;
            }

            if (! ProtoMedia::isHdChild($data)) {
                $this->countIgnored($data);
            }
        }

        foreach ($chats as &$items) {
            usort($items, fn (array $a, array $b): int => $a[1]->sentAt <=> $b[1]->sentAt);
        }
        unset($items);

        return $chats;
    }

    /** @param  array<string, mixed>  $data */
    private function countIgnored(array $data): void
    {
        $chat = ($data['fromMe'] ?? false) ? WahaChat::sentTo($data) : ($data['from'] ?? null);
        $reason = (is_string($chat) ? WahaChat::ignoredKind($chat) : null) ?? 'sem conteúdo';
        $this->ignored[$reason] = ($this->ignored[$reason] ?? 0) + 1;
    }
}
