<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** A barra de mensagem do Inbox: abas em linha própria e, embaixo, uma linha só de ferramentas, campo e mic/Enviar. */
class InboxComposerLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    /** @param  list<string>  $needles */
    private function assertInOrder(string $html, array $needles): void
    {
        $last = -1;

        foreach ($needles as $needle) {
            $at = strpos($html, $needle);
            $this->assertNotFalse($at, "falta {$needle}");
            $this->assertGreaterThan($last, $at, "{$needle} fora de ordem");
            $last = $at;
        }
    }

    public function test_a_linha_de_ferramentas_tem_emoji_anexo_respostas_campo_e_mic_nessa_ordem(): void
    {
        $html = $this->inbox()->html();

        $this->assertInOrder($html, ['data-testid="composer-tools"', 'aria-label="Emoji"', 'aria-label="Anexar arquivo"', 'aria-label="Respostas rápidas"', 'aria-label="Mensagem"', 'aria-label="Gravar áudio"', 'aria-label="Enviar"']);
    }

    public function test_com_arquivo_na_bandeja_so_o_enviar_aparece_e_nao_o_mic(): void
    {
        $component = $this->inbox()
            ->set('upload', UploadedFile::fake()->createWithContent('foto.jpg', self::JPEG))
            ->call('commitUpload', $this->ticket->id);

        $html = $component->html();

        $this->assertStringContainsString('aria-label="Enviar"', $html);
        $this->assertStringNotContainsString('aria-label="Gravar áudio"', $html);
    }
}
