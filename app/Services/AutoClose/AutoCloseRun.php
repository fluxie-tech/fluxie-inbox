<?php

namespace App\Services\AutoClose;

use App\Models\Ticket;
use App\Services\Inbox\BusinessHours;
use App\Settings\AutoCloseSettings;
use App\Settings\AutoCloseSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Throwable;

/**
 * Uma rodada do encerramento automático: avisa e encerra os chamados parados, até o limite de avisos e de despedidas por rodada.
 * O relógio (`AutoCloseClock`) decide; `AutoCloseDecision` grava a marca do aviso ou encerra;
 * aqui estão o travamento e a contagem.
 */
class AutoCloseRun
{
    public const MAX_WARNINGS = 5;

    public const MAX_FAREWELLS = 5;

    public function __construct(
        private readonly AutoCloseCandidates $candidates,
        private readonly LastCountingMessage $last,
        private readonly AutoCloseDecision $decision,
    ) {}

    /** @return array{warned: int, closed: int} */
    public function __invoke(): array
    {
        $count = ['warned' => 0, 'closed' => 0];
        // Os ajustes, as faixas e os feriados são lidos uma vez para a rodada inteira, não a cada chamado.
        $config = AutoCloseSettings::snapshot();

        if (! $config->enabled) {
            return $count;
        }

        $now = now()->toImmutable();
        $clock = new AutoCloseClock((new BusinessHours)->snapshot(), $this->last, $config);
        $farewells = 0;

        $tickets = Ticket::query()->with('channel')->whereKey($this->candidates->ids($now, $config))->orderBy('id')->get();

        foreach ($tickets as $ticket) {
            try {
                $done = $this->decide($ticket, $clock, $config, $now, $count['warned'] < self::MAX_WARNINGS, $farewells < self::MAX_FAREWELLS);
            } catch (Throwable $e) {
                // Um chamado com problema não pode travar os seguintes a cada minuto: registra e segue.
                Context::scope(fn () => report($e), ['auto_close_ticket_id' => $ticket->id]);

                continue;
            }

            if ($done !== null) {
                $warning = $done[0] === AutoCloseStep::WARN;
                $count[$warning ? 'warned' : 'closed']++;
                $farewells += ! $warning && $done[2] ? 1 : 0;
            }
        }

        return $count;
    }

    /** @return array{AutoCloseStep, Ticket, bool}|null */
    private function decide(Ticket $ticket, AutoCloseClock $clock, AutoCloseSnapshot $config, CarbonImmutable $now, bool $canWarn, bool $canFarewell): ?array
    {
        // Só quem tem passo a dar paga o travamento e a transação; lá dentro tudo é conferido de novo.
        if (! $this->decision->hasStep($ticket, $clock, $now)) {
            return null;
        }

        // Não corre contra uma resposta que o job do bot está processando agora.
        $lock = Cache::lock('bot-ticket-'.$ticket->id, 120);

        if (! $lock->get()) {
            return null;
        }

        try {
            return ($this->decision)($ticket->id, $clock, $config, $now, $canWarn, $canFarewell);
        } finally {
            $lock->release();
        }
    }
}
