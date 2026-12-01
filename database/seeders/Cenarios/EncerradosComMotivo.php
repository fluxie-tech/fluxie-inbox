<?php

namespace Database\Seeders\Cenarios;

use App\Actions\Inbox\CloseTicket;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\MensagensDeOntemEHoje;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

/**
 * Dois encerrados de um mesmo cliente, para o histórico e o cartão do contato: um por "Resolvido" com resumo e outro por
 * "Duplicado", motivo extra que fica desativado (o filtro do histórico mostra " (desativado)"). O resolvido
 * tem conversa de ontem e hoje (cliente, equipe do admin e do atendente) para conferir a conversa no histórico.
 */
class EncerradosComMotivo extends Seeder
{
    use MensagensDeOntemEHoje;
    use SoRodaEmAmbienteDeTeste;

    public const NOME_DO_CONTATO = 'Cliente com Histórico';

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $contato = Contact::factory()->create(['name' => self::NOME_DO_CONTATO]);
        $admin = UsuariosDeTeste::admin();
        $encerrar = app(CloseTicket::class);
        $duplicado = CloseReason::query()->firstOrCreate(['name' => 'Duplicado'], ['requires_summary' => false, 'active' => false, 'position' => 99]);

        foreach ([
            [CloseReason::query()->where('name', 'Resolvido')->firstOrFail(), 'Orçamento aprovado e pedido enviado.'],
            [$duplicado, null],
        ] as [$motivo, $resumo]) {
            $ticket = Ticket::factory()->create(['contact_id' => $contato->id, 'channel_id' => CanalConectado::canal()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $admin->id]);
            if ($resumo !== null) {
                $this->conversa($ticket, $admin);
            }

            $encerrar($ticket, $admin, closeReason: $motivo, summary: $resumo);
        }
    }

    /** Cliente, equipe do admin e equipe do atendente, ontem e hoje (hoje relativo a agora, nunca no futuro). */
    private function conversa(Ticket $ticket, User $admin): void
    {
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $ontem = $this->ontem(14, 5);
        $equipe = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL];

        $this->mensagem($ticket, $ontem, 'Oi, preciso do orçamento das chapas.');
        $this->mensagem($ticket, $ontem->addMinutes(6), 'Claro, já separo as medidas para você.', [...$equipe, 'author_user_id' => $admin->id]);
        $this->mensagem($ticket, $this->hoje(600), 'Pode fechar o pedido?');
        $this->mensagem($ticket, $this->hoje(480), 'Fechado, envio a nota ainda hoje.', [...$equipe, 'author_user_id' => $atendente->id]);
    }
}
