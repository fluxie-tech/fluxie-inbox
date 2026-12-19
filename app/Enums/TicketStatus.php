<?php

namespace App\Enums;

enum TicketStatus: string
{
    case PENDENTE = 'pendente';
    case AGUARDANDO = 'aguardando';
    case EM_ATENDIMENTO = 'em_atendimento';
    case ENCERRADO = 'encerrado';

    // Mapa e não `match`: o ramo "nenhum caso" do `match` exaustivo é inalcançável, e o PHPStan acusa chave faltando igual.
    private const LABELS = [
        'pendente' => 'Na automação',
        'aguardando' => 'Aguardando',
        'em_atendimento' => 'Em atendimento',
        'encerrado' => 'Encerrado',
    ];

    private const TONES = [
        'pendente' => 'bot',
        'aguardando' => 'warn',
        'em_atendimento' => 'ok',
        'encerrado' => 'neutral',
    ];

    private const ICONS = [
        'pendente' => 'cpu-chip',
        'aguardando' => 'clock',
        'em_atendimento' => 'chat-bubble-left-right',
        'encerrado' => 'check',
    ];

    public function label(): string
    {
        return self::LABELS[$this->value];
    }

    /** Tom do selo (`x-status-badge`): neutral, bot, ok, warn, danger ou accent. Sem `default`: caso novo precisa de tom. */
    public function tone(): string
    {
        return self::TONES[$this->value];
    }

    /** Ícone micro (heroicon) do estado: o selo estreito o usa no lugar do ponto, para o estado não ficar só na cor. */
    public function icon(): string
    {
        return self::ICONS[$this->value];
    }

    /** Pendente é a triagem automática (bot ou, depois, LLM); só `aguardando` é a fila de um setor com humanos. */
    public function inHumanQueue(): bool
    {
        return $this === self::AGUARDANDO;
    }
}
