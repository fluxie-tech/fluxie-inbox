<?php

namespace App\Enums;

enum ClosedReason: string
{
    case MANUAL = 'manual';
    case INATIVIDADE = 'inatividade';
    case MESCLADO = 'mesclado';
    case BOT = 'bot';
    /** Conversa trazida da importação inicial do histórico: nunca foi atendimento deste sistema. */
    case IMPORTADO = 'importado';

    public function label(): string
    {
        return match ($this) {
            self::MANUAL => 'Encerrado por atendente',
            self::INATIVIDADE => 'Encerrado por inatividade',
            self::MESCLADO => 'Mesclado em outro ticket do mesmo cliente',
            self::BOT => 'Encerrado pela Automação',
            self::IMPORTADO => 'Histórico importado',
        };
    }

    /** O motivo nas telas do atendente, que dizem "conversa"; Relatórios e Auditoria ficam com o `label()`. */
    public function screenLabel(): string
    {
        return match ($this) {
            self::MANUAL => 'Encerrada por atendente',
            self::INATIVIDADE => 'Encerrada por inatividade',
            self::MESCLADO => 'Mesclada em outra conversa do mesmo cliente',
            self::BOT => 'Encerrada pela Automação',
            self::IMPORTADO => $this->label(),
        };
    }

    /** O texto já diz "Encerrada": ao lado do estado, a palavra repetiria. */
    public function saysClosed(): bool
    {
        return in_array($this, [self::MANUAL, self::INATIVIDADE, self::BOT], true);
    }
}
