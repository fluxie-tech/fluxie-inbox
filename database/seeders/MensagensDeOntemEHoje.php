<?php

namespace Database\Seeders;

use App\Models\Message;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Datas relativas a agora e mensagens para os cenários de conversa de dois dias. Fica fora de `Cenarios/` (lá cada arquivo é um seeder). */
trait MensagensDeOntemEHoje
{
    /** Ontem em horário de parede no fuso de exibição. */
    private function ontem(int $hora, int $minuto): CarbonImmutable
    {
        return now(config()->string('app.display_timezone'))->toImmutable()->subDay()->setTime($hora, $minuto);
    }

    /** Hoje, `$segundosAtras` antes de agora (nunca no futuro), sem passar da meia-noite: logo depois dela as mensagens empatam no início do dia. */
    private function hoje(int $segundosAtras): CarbonImmutable
    {
        $agora = now(config()->string('app.display_timezone'))->toImmutable();

        return $agora->subSeconds($segundosAtras)->max($agora->startOfDay());
    }

    /** @param array<string, mixed> $extra */
    private function mensagem(Ticket $ticket, CarbonInterface $quando, string $texto, array $extra = []): Message
    {
        return Message::factory()->create([
            ...$extra,
            'ticket_id' => $ticket->id,
            'body' => $texto,
            'sent_at' => $quando->utc(),
            'created_at' => $quando->utc(),
        ]);
    }
}
