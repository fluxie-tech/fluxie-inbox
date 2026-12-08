<?php

namespace Database\Seeders\Cenarios;

use App\Enums\ChannelStatus;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use Database\Seeders\SoRodaEmAmbienteDeTeste;
use Illuminate\Database\Seeder;

/**
 * Um cartão aguardando com o canal, 7 etiquetas (o "+1" além do limite de 6) e o sino do SLA mudo.
 *
 * Efeito global: o segundo canal ativo liga a linha do canal em TODOS os cartões da Fila, no cabeçalho e no Histórico.
 */
class CartoesComDetalhes extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $canal = Channel::query()->updateOrCreate(['waha_session' => 'comercial'], ['name' => 'Comercial', 'phone' => '5511999990001', 'status' => ChannelStatus::WORKING, 'active' => true]);
        $contato = Contact::query()->firstOrCreate(['wa_id' => '5511999990002@c.us'], ['name' => 'Cliente com Detalhes']);

        // O contato próprio do cenário identifica o ticket: rodar de novo não cria outro.
        $ticket = Ticket::query()->where('contact_id', $contato->id)->first() ?? Ticket::factory()->create([
            'contact_id' => $contato->id,
            'channel_id' => $canal->id,
            'status' => TicketStatus::AGUARDANDO,
            'waiting_since' => now()->subHour(),
            'sla_warn_at' => now()->subMinutes(45),
            'sla_due_at' => now()->subMinutes(30),
            'sla_alarm_muted_at' => now(),
        ]);

        $contato->tags()->syncWithoutDetaching($this->etiquetas(TagScope::CONTATO, 4));
        $ticket->tags()->syncWithoutDetaching($this->etiquetas(TagScope::CONVERSA, 3));
    }

    /** @return array<mixed> */
    private function etiquetas(TagScope $escopo, int $quantas): array
    {
        return Tag::query()->where('scope', $escopo)->orderBy('id')->limit($quantas)->pluck('id')->all();
    }
}
