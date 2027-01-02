<?php

namespace App\Livewire\Inbox\Concerns;

use App\Actions\Inbox\MuteSlaAlarm;
use App\Actions\Inbox\PauseAutoClose;
use App\Models\Ticket;

/**
 * As opções do ticket aberto que só quem pode encerrar muda ("Não fecha sozinho" e o alarme do SLA). O componente que usa precisa de
 * `selected()`, `user()`, `closedNotice()` e `notice`.
 */
trait TogglesTicketOptions
{
    /**
     * Leva o "Não fecha sozinho" do ticket aberto ao estado que a tela mostrava ao clicar (`$paused`); só quem pode encerrar. Pedir o
     * estado, e não inverter o do banco, impede uma tela velha de desmarcar o que outra pessoa acabou de marcar.
     */
    public function toggleAutoClosePause(bool $paused): void
    {
        $ticket = $this->optionTicket();

        if ($ticket !== null) {
            $this->notice = (new PauseAutoClose)($ticket, $this->user(), $paused) ? null : 'Outra pessoa já tinha mudado esta opção.';
        }
    }

    /** Silencia (ou religa) o alarme repetido do SLA estourado até a próxima resposta; mesma regra e mesmo cuidado do "Não fecha sozinho". */
    public function toggleSlaAlarm(bool $muted): void
    {
        $ticket = $this->optionTicket();

        if ($ticket !== null) {
            $this->notice = (new MuteSlaAlarm)($ticket, $this->user(), $muted) ? null : 'O alarme desta conversa já mudou: alguém respondeu ou mexeu nela agora.';
        }
    }

    /** Só quem pode encerrar muda a opção: devolve o ticket, ou nulo (com o aviso) se já foi encerrado. */
    private function optionTicket(): ?Ticket
    {
        $ticket = $this->selected();

        if ($this->closedNotice($ticket)) {
            return null;
        }

        $this->authorize('close', $ticket);

        return $ticket;
    }
}
