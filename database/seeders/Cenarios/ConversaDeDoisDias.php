<?php

namespace Database\Seeders\Cenarios;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\MensagensDeOntemEHoje;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

/** Conversa de ontem e hoje para conferir separador de dia, agrupamento por autor e a linha "Você". */
class ConversaDeDoisDias extends Seeder
{
    use MensagensDeOntemEHoje;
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

        $equipe = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL];
        $ontem = $this->ontem(9, 12);
        $hoje = $this->hoje(...);

        $this->mensagem($ticket, $ontem, 'Bom dia, o pedido 4521 ainda não chegou.');
        $this->mensagem($ticket, $ontem->addSeconds(40), 'Foi feito na segunda.');
        $this->mensagem($ticket, $this->ontem(9, 20), 'Bom dia, Maria. Vou verificar com a transportadora.', [...$equipe, 'author_user_id' => $admin->id]);

        $this->mensagem($ticket, $hoje(360), 'Conseguiram ver alguma coisa?');
        $this->mensagem($ticket, $hoje(300), 'Ele saiu para entrega hoje cedo.', [...$equipe, 'author_user_id' => $admin->id]);
        TicketNote::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $admin->id,
            'body' => 'Rastreio confirmado, entrega prevista até as 14h.',
            'created_at' => $hoje(280)->utc(),
        ]);
        $this->mensagem($ticket, $hoje(260), 'Qualquer novidade avisamos por aqui.', [...$equipe, 'author_user_id' => $atendente->id]);
        $this->mensagem($ticket, $hoje(240), 'Você também pode acompanhar pelo código de rastreio.', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT]);
    }
}
