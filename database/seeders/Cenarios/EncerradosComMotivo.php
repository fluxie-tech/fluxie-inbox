<?php

namespace Database\Seeders\Cenarios;

use App\Actions\Inbox\CloseTicket;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

/**
 * Dois encerrados de um mesmo cliente, para o histórico e o cartão do contato: um por "Resolvido" com resumo e outro por
 * "Duplicado", motivo extra que fica desativado (o filtro do histórico mostra " (desativado)"). O resolvido
 * tem conversa de ontem e hoje (cliente, equipe do admin e do atendente) para conferir a conversa no histórico.
 */
class EncerradosComMotivo extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    public const NOME_DO_CONTATO = 'Cliente com Histórico';

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $contato = Contact::factory()->create(['name' => self::NOME_DO_CONTATO]);
        $atendente = UsuariosDeTeste::admin();
        $encerrar = app(CloseTicket::class);
        $duplicado = CloseReason::query()->firstOrCreate(['name' => 'Duplicado'], ['requires_summary' => false, 'active' => false, 'position' => 99]);

        foreach ([
            [CloseReason::query()->where('name', 'Resolvido')->firstOrFail(), 'Orçamento aprovado e pedido enviado.'],
            [$duplicado, null],
        ] as [$motivo, $resumo]) {
            $ticket = Ticket::factory()->create(['contact_id' => $contato->id, 'channel_id' => CanalConectado::canal()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $atendente->id]);
            if ($resumo !== null) {
                $this->conversa($ticket, $atendente);
            }

            $encerrar($ticket, $atendente, closeReason: $motivo, summary: $resumo);
        }
    }

    /** Horas de ontem fixas e as de hoje relativas a agora (nunca no futuro, nunca antes da meia-noite), no fuso de exibição. */
    private function conversa(Ticket $ticket, User $admin): void
    {
        $outro = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $agora = now(config()->string('app.display_timezone'))->toImmutable();
        $ontem = $agora->subDay()->setTime(14, 5);
        $hoje = fn (int $segundosAtras): CarbonImmutable => $agora->subSeconds($segundosAtras)->max($agora->startOfDay());
        $equipe = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL];

        foreach ([
            [$ontem, 'Oi, preciso do orçamento das chapas.', []],
            [$ontem->addMinutes(6), 'Claro, já separo as medidas para você.', [...$equipe, 'author_user_id' => $admin->id]],
            [$hoje(600), 'Pode fechar o pedido?', []],
            [$hoje(480), 'Fechado, envio a nota ainda hoje.', [...$equipe, 'author_user_id' => $outro->id]],
        ] as [$quando, $texto, $extra]) {
            Message::factory()->create([...$extra, 'ticket_id' => $ticket->id, 'body' => $texto, 'sent_at' => $quando->utc(), 'created_at' => $quando->utc()]);
        }
    }
}
