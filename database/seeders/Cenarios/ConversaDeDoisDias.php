<?php

namespace Database\Seeders\Cenarios;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

/** Conversa de ontem e hoje para conferir separador de dia, agrupamento por autor e a linha "Você". */
class ConversaDeDoisDias extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $admin = UsuariosDeTeste::admin();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $ticket = Ticket::factory()->create([
            'contact_id' => Contact::factory()->create(['name' => 'Maria Souza'])->id,
            'channel_id' => CanalConectado::canal()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $admin->id,
        ]);

        $cliente = fn (CarbonInterface $quando, string $texto) => $this->mensagem($ticket, $quando, $texto);
        $equipe = fn (CarbonInterface $quando, string $texto, User $autor) => $this->mensagem($ticket, $quando, $texto, [
            'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $autor->id,
        ]);

        $ontem = $this->hora(-1, 9, 12);
        $cliente($ontem, 'Bom dia, o pedido 4521 ainda não chegou.');
        $cliente($ontem->addSeconds(40), 'Foi feito na segunda.');
        $equipe($this->hora(-1, 9, 20), 'Bom dia, Maria. Vou verificar com a transportadora.', $admin);

        $cliente($this->hora(0, 8, 3), 'Conseguiram ver alguma coisa?');
        $equipe($this->hora(0, 8, 5), 'Ele saiu para entrega hoje cedo.', $admin);
        TicketNote::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $admin->id, 'body' => 'Rastreio confirmado, entrega prevista até as 14h.', 'created_at' => $this->hora(0, 8, 5)->addSeconds(20)->utc()]);
        $equipe($this->hora(0, 8, 5)->addSeconds(40), 'Qualquer novidade avisamos por aqui.', $atendente);
        $this->mensagem($ticket, $this->hora(0, 8, 6), 'Você também pode acompanhar pelo código de rastreio.', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT]);
    }

    /** Horário de parede no fuso de exibição, `$dias` a partir de hoje. */
    private function hora(int $dias, int $hora, int $minuto): CarbonInterface
    {
        return now(config('app.display_timezone'))->addDays($dias)->setTime($hora, $minuto);
    }

    /** @param array<string, mixed> $extra */
    private function mensagem(Ticket $ticket, CarbonInterface $quando, string $texto, array $extra = []): Message
    {
        return Message::factory()->create([...$extra, 'ticket_id' => $ticket->id, 'body' => $texto, 'sent_at' => $quando->utc(), 'created_at' => $quando->utc()]);
    }
}
