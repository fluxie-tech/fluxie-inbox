<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\Contacts\Index as ContactsIndex;
use App\Livewire\History\Index as History;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Settings\AutoClose;
use App\Livewire\Settings\Backups;
use App\Livewire\Settings\ChannelCard;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

use function mb_substr;

/**
 * Sem os marcadores de morph, o Livewire pareia os irmãos por chave e, sem chave, pela posição: um bloco condicional antes de um
 * irmão com estado o desloca. Estes testes exigem `wire:key` nos blocos e nos irmãos com estado, sempre no mesmo pai.
 * (`@wire:key` dá erro de prefixo no DOMXPath: usa-se `name()`.)
 */
class MorphKeysTest extends TestCase
{
    use RefreshDatabase;

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    /** @param  list<string>  $keys */
    private function assertKeysSameParent(string $html, array $keys): void
    {
        $xpath = $this->xpath($html);
        $parent = null;

        foreach ($keys as $key) {
            $nodes = $xpath->query('//*[@*[name()="wire:key"]="'.$key.'"]');
            $this->assertSame(1, $nodes->length, "chave '{$key}' ausente ou repetida");

            $parent ??= $nodes->item(0)->parentNode;
            $this->assertTrue($parent->isSameNode($nodes->item(0)->parentNode), "'{$key}' fora do pai em comum");
        }
    }

    private function agent(): User
    {
        return User::factory()->admin()->create();
    }

    private function ticket(TicketStatus $status, array $override = []): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => $status,
        ] + $override);
    }

    /** @return list<string> Os filhos da coluna da conversa que ficaram sem chave. */
    private function unkeyedChildren(string $html): array
    {
        $out = [];
        foreach ($this->xpath($html)->query('//section[@data-testid="conversation-column"]/*[not(@*[name()="wire:key"]) and not(@*[name()="wire:id"])]') as $node) {
            $out[] = $node->nodeName.' '.mb_substr($node->getAttribute('class'), 0, 40);
        }

        return $out;
    }

    private function keysOfColumn(string $html): array
    {
        $keys = [];
        foreach ($this->xpath($html)->query('//section[@data-testid="conversation-column"]/*') as $node) {
            $keys[] = $node->getAttribute('wire:key');
        }

        return $keys;
    }

    public function test_filhos_da_conversa_tem_chave(): void
    {
        $me = $this->agent();

        $pending = $this->ticket(TicketStatus::PENDENTE);
        $html = Livewire::actingAs($me)->test(Inbox::class)->call('select', $pending->id)->call('openPanel', 'transfer')->html();
        $this->assertSame([], $this->unkeyedChildren($html));
        $this->assertContains('conversation-header', $this->keysOfColumn($html));
        $this->assertContains('conversation-pending', $this->keysOfColumn($html));
        $this->assertContains('conversation-talk', $this->keysOfColumn($html));
        $this->assertKeysSameParent($html, ['conversation-header', 'conversation-pending', 'conversation-talk', 'panel-transfer']);

        $open = $this->ticket(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $me->id]);
        $closed = $this->ticket(TicketStatus::ENCERRADO, ['closed_at' => now()]);
        $html = Livewire::actingAs($me)->test(Inbox::class)->call('select', $open->id)->call('select', $closed->id)->set('notice', 'Aviso')->html();
        $this->assertSame([], $this->unkeyedChildren($html));
        $this->assertKeysSameParent($html, ['conversation-header', 'conversation-previous', 'conversation-notice', 'conversation-talk']);

        $html = Livewire::actingAs($me)->test(Inbox::class)->html();
        $this->assertSame([], $this->unkeyedChildren($html));
        // `conversation-wait`: o esqueleto e a região de status da espera, sempre presentes.
        $this->assertSame(['conversation-summary', 'conversation-wait'], $this->keysOfColumn($html));
    }

    public function test_midia_da_bolha_tem_chave(): void
    {
        $me = $this->agent();
        $ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO, ['assigned_user_id' => $me->id]);
        $message = Message::factory()->for($ticket)->create([
            'type' => 'media', 'body' => '', 'wa_message_id' => 'wamid.FOTO', 'media_ref' => 'a.jpg', 'media_mime' => 'image/jpeg',
        ]);

        $html = Livewire::actingAs($me)->test(Inbox::class)->call('select', $ticket->id)->html();
        $xpath = $this->xpath($html);

        $first = $xpath->query('//div[@data-bubble]/*[1]');
        $this->assertSame(1, $first->length);
        $this->assertSame('mb-'.$message->id, $first->item(0)->getAttribute('wire:key'));
        $this->assertSame(1, $xpath->query('//div[@data-bubble]/*[@*[name()="wire:key"]="media-'.$message->id.'"]')->length);
    }

    public function test_ramos_da_ficha_tem_chave(): void
    {
        $contact = Contact::factory()->create();
        $card = fn (array $props) => Livewire::actingAs($this->agent())->test(ContactCard::class, ['contactId' => $contact->id] + $props);

        $this->assertStringContainsString('wire:key="contact-card-compact"', $card(['compact' => true])->html());
        $this->assertStringContainsString('wire:key="contact-card-full"', $card([])->html());
        $this->assertStringContainsString('wire:key="contact-card-form"', $card([])->call('toggleEdit')->html());
    }

    public function test_history_tem_chave_nos_irmaos_com_estado(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO, ['closed_at' => now()]);

        $html = Livewire::actingAs($this->agent())->withQueryParams(['contactId' => $ticket->contact_id])->test(History::class)->html();

        $this->assertKeysSameParent($html, ['history-contact-filter', 'history-search']);
    }

    public function test_auto_close_tem_chave_nos_irmaos_com_estado(): void
    {
        $html = Livewire::actingAs($this->agent())->test(AutoClose::class)
            ->set('warnEnabled', true)->set('warnMessage', '')->call('save')->html();

        // O erro do aviso agora é o do Flux, dentro do campo: não há mais irmão condicional antes do bloco seguinte.
        $this->assertKeysSameParent($html, ['auto-close-after-warn']);
        $this->assertStringNotContainsString('auto-close-warn-error', $html);
    }

    public function test_channel_card_tem_chave_nos_irmaos_com_estado(): void
    {
        $channel = Channel::factory()->connected()->create([
            'waha_session' => 'main', 'previous_phone' => '5516900000000', 'phone_changed_at' => now(),
        ]);
        $html = Livewire::actingAs($this->agent())->test(ChannelCard::class, ['channel' => $channel])->html();
        $this->assertKeysSameParent($html, ['channel-card-phone-changed', 'channel-card-qr', 'channel-card-backfill', 'channel-card-import', 'channel-card-actions', 'channel-card-more']);

        $scan = Channel::factory()->create(['waha_session' => 'scan', 'status' => ChannelStatus::SCAN_QR_CODE]);
        $html = Livewire::actingAs($this->agent())->test(ChannelCard::class, ['channel' => $scan])->html();
        $this->assertKeysSameParent($html, ['channel-card-qr', 'channel-card-qr-note', 'channel-card-backfill', 'channel-card-actions', 'channel-card-more']);
    }

    public function test_channel_card_mais_opcoes_tem_chave_nos_irmaos_com_estado(): void
    {
        $scan = Channel::factory()->create(['waha_session' => 'scan', 'status' => ChannelStatus::SCAN_QR_CODE]);
        $html = Livewire::actingAs($this->agent())->test(ChannelCard::class, ['channel' => $scan])->set('authMethod', 'code')->call('requestPairingCode')->html();
        $this->assertKeysSameParent($html, ['channel-card-rename', 'channel-card-pairing']);
        $this->assertStringContainsString('wire:key="channel-card-pairing-send"', $html);

        $working = Channel::factory()->connected()->create(['waha_session' => 'main']);
        $html = Livewire::actingAs($this->agent())->test(ChannelCard::class, ['channel' => $working])->set('testPhone', '')->call('sendTest')->html();
        $this->assertKeysSameParent($html, ['channel-card-rename', 'channel-card-test']);
        $this->assertStringContainsString('wire:key="channel-card-test-send"', $html);
    }

    public function test_contatos_tem_chave_nos_irmaos_com_estado(): void
    {
        $html = Livewire::actingAs($this->agent())->test(ContactsIndex::class)->set('showNew', true)->set('notice', 'Aviso')->html();

        $this->assertKeysSameParent($html, ['contacts-new', 'contacts-notice', 'contacts-search']);
    }

    public function test_backups_tem_chave_nos_irmaos_com_estado(): void
    {
        Storage::fake('backups');
        Storage::disk('backups')->put('dimetal-2026-11-12-0215-diario.dump', 'x');

        $html = Livewire::actingAs($this->agent())->test(Backups::class)->html();

        $this->assertKeysSameParent($html, ['backups-run-now', 'backups-files']);
    }
}
