<?php

namespace Tests\Feature\Inbox;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\TicketQueueQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "A Fila mostra este contato?": ticket visível, aba Encerrados ou o ticket aberto na tela. */
class TicketQueueQueryShowsContactTest extends TestCase
{
    use RefreshDatabase;

    private ?Channel $channel = null;

    private ?Sector $sector = null;

    private ?User $atendente = null;

    private function sector(): Sector
    {
        return $this->sector ??= Sector::factory()->create();
    }

    /** Atendente do setor: o admin vê tudo em `visibleTo` e não distingue as três origens. */
    private function atendente(): User
    {
        if ($this->atendente === null) {
            $this->atendente = User::factory()->create(['role' => UserRole::ATENDENTE]);
            $this->atendente->sectors()->attach($this->sector());
        }

        return $this->atendente;
    }

    private function ticket(Contact $contact, TicketStatus $status, array $extra = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => ($this->channel ??= Channel::factory()->create())->id,
            'contact_id' => $contact->id,
            'sector_id' => $this->sector()->id,
            'status' => $status,
            ...$extra,
        ]);
    }

    private function shows(Contact $contact, ?int $open = null, ?User $user = null): bool
    {
        return app(TicketQueueQuery::class)->showsContact($user ?? $this->atendente(), $contact->id, $open);
    }

    public function test_contato_sem_ticket_nao_aparece(): void
    {
        $this->assertFalse($this->shows(Contact::factory()->create()));
    }

    public function test_ticket_aberto_visivel_aparece(): void
    {
        $contact = Contact::factory()->create();
        $this->ticket($contact, TicketStatus::AGUARDANDO);

        $this->assertTrue($this->shows($contact));
    }

    public function test_encerrado_recente_da_aba_aparece(): void
    {
        $contact = Contact::factory()->create();
        $this->ticket($contact, TicketStatus::ENCERRADO, ['closed_at' => now()->subDay()]);

        $this->assertTrue($this->shows($contact));
    }

    public function test_encerrado_antigo_ou_importado_fora_da_aba_nao_aparece(): void
    {
        $velho = Contact::factory()->create();
        $this->ticket($velho, TicketStatus::ENCERRADO, ['closed_at' => now()->subDays(30)]);
        $importado = Contact::factory()->create();
        $this->ticket($importado, TicketStatus::ENCERRADO, ['closed_at' => now()->subDay(), 'closed_reason' => ClosedReason::IMPORTADO->value]);

        $this->assertFalse($this->shows($velho));
        $this->assertFalse($this->shows($importado));
    }

    public function test_ticket_encerrado_antigo_aberto_na_tela_aparece(): void
    {
        $contact = Contact::factory()->create();
        $ticket = $this->ticket($contact, TicketStatus::ENCERRADO, ['closed_at' => now()->subDays(30)]);

        $this->assertTrue($this->shows($contact, $ticket->id));
        $this->assertFalse($this->shows(Contact::factory()->create(), $ticket->id));
    }
}
