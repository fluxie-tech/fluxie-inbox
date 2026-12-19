<?php

namespace Tests\Unit;

use App\Enums\MessageDirection;
use App\Events\AgentTyping;
use App\Events\AlertsRead;
use App\Events\ChannelStatusChanged;
use App\Events\ClientPresenceChanged;
use App\Events\ContactUpdated;
use App\Events\MessageCreated;
use App\Events\MessageStatusChanged;
use App\Events\QuickRepliesChanged;
use App\Events\TagsChanged;
use App\Events\TicketQueued;
use App\Events\TicketSeen;
use App\Events\TicketUpdated;
use App\Models\Message;
use App\Models\Ticket;
use Closure;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

use function array_keys;
use function array_map;
use function array_values;
use function basename;
use function glob;
use function is_subclass_of;
use function preg_quote;

/**
 * @phpstan-type Evento AgentTyping|AlertsRead|ChannelStatusChanged|ClientPresenceChanged|ContactUpdated|MessageCreated|MessageStatusChanged|QuickRepliesChanged|TagsChanged|TicketQueued|TicketSeen|TicketUpdated
 *
 * Contrato dos eventos de broadcast com quem os ouve (`resources/js` e os `#[On('echo-...')]` dos componentes Livewire):
 * nome, fila e, onde nenhum outro teste confere, canal e payload. Renomear um deles sem mexer no ouvinte deixa a tela muda, sem erro nenhum.
 * `null` em canal/payload: já conferidos no teste do próprio evento (BroadcastTest, ContactUpdatedTest, AgentTypingTest, ClientPresenceTest).
 * As linhas com canal e payload são a única conferência desses dois (o BroadcastTest não os repete).
 */
class BroadcastContractTest extends TestCase
{
    private function ticket(): Ticket
    {
        return (new Ticket)->forceFill(['id' => 5, 'contact_id' => 9, 'assigned_user_id' => 7]);
    }

    private function message(): Message
    {
        $message = (new Message)->forceFill(['id' => 11, 'ticket_id' => 5, 'direction' => MessageDirection::IN]);

        return $message->setRelation('ticket', $this->ticket());
    }

    /** @return array<string, array{Closure(self): Evento, list<string>|null, string, array<string, mixed>|null}> */
    public static function eventos(): array
    {
        return [
            'AgentTyping' => [fn () => new AgentTyping(5, 7, true, false), null, 'agent.typing', null],
            'AlertsRead' => [fn () => new AlertsRead(7), ['private-users.7'], 'alerts.read', []],
            'ChannelStatusChanged' => [fn () => new ChannelStatusChanged(3, 'connected'), ['private-inbox'], 'channel.status', ['channel_id' => 3, 'status' => 'connected']],
            'ClientPresenceChanged' => [fn () => new ClientPresenceChanged(5, 'digitando'), null, 'client.presence', null],
            'ContactUpdated' => [fn () => new ContactUpdated(9), null, 'contact.updated', null],
            'MessageCreated' => [fn (self $t) => new MessageCreated($t->message()), ['private-inbox', 'private-ticket.5', 'private-users.7'], 'message.created', ['ticket_id' => 5, 'message_id' => 11, 'type' => 'message.created', 'direction' => 'in']],
            'MessageStatusChanged' => [fn (self $t) => new MessageStatusChanged($t->message()), ['private-ticket.5'], 'message.status', ['ticket_id' => 5, 'message_id' => 11, 'type' => 'message.status']],
            'QuickRepliesChanged' => [fn () => new QuickRepliesChanged, null, 'quick-replies.changed', null],
            'TagsChanged' => [fn () => new TagsChanged, ['private-inbox'], 'tags.changed', []],
            'TicketQueued' => [fn () => new TicketQueued(5, [7, 8]), ['private-users.7', 'private-users.8'], 'alert.queue', ['kind' => 'queue', 'ticket_id' => 5]],
            'TicketSeen' => [fn () => new TicketSeen(5), null, 'ticket.seen', null],
            'TicketUpdated' => [fn (self $t) => new TicketUpdated($t->ticket()), ['private-inbox', 'private-ticket.5'], 'ticket.updated', ['ticket_id' => 5, 'message_id' => null, 'type' => 'ticket.updated', 'contact_id' => 9]],
        ];
    }

    /**
     * @param  Closure(self): Evento  $make
     * @param  list<string>|null  $channels
     * @param  array<string, mixed>|null  $payload
     */
    #[DataProvider('eventos')]
    public function test_evento_transmite_canal_nome_e_payload_que_a_tela_le(Closure $make, ?array $channels, string $name, ?array $payload): void
    {
        $event = $make($this);

        $this->assertSame($name, $event->broadcastAs());
        $this->assertSame('realtime', $event->broadcastQueue());

        if ($channels !== null) {
            $this->assertSame($channels, array_values(array_map(fn ($channel) => $channel->name, $event->broadcastOn())));
        }

        if ($payload !== null) {
            $this->assertSame($payload, $event->broadcastWith());
        }
    }

    /**
     * @param  Closure(self): Evento  $make
     * @param  list<string>|null  $channels
     * @param  array<string, mixed>|null  $payload
     */
    #[DataProvider('eventos')]
    public function test_nome_do_evento_tem_ouvinte_no_js_ou_no_livewire(Closure $make, ?array $channels, string $name, ?array $payload): void
    {
        $listeners = '';

        foreach ([resource_path('js'), app_path('Livewire')] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                $listeners .= $file->getContents();
            }
        }

        // `.listen('.nome'`, `.listen(".nome"` no JS e `echo-private:canal,.nome'` no Livewire.
        $this->assertMatchesRegularExpression('/[,\'"]'.preg_quote('.'.$name, '/').'[\'"]/', $listeners, "Nenhum ouvinte de .{$name} em resources/js ou app/Livewire.");
    }

    public function test_mensagem_de_ticket_sem_responsavel_nao_abre_canal_de_usuario(): void
    {
        $semDono = $this->message()->setRelation('ticket', $this->ticket()->forceFill(['assigned_user_id' => null]));
        $semTicket = $this->message()->setRelation('ticket', null);

        foreach ([$semDono, $semTicket] as $message) {
            $event = new MessageCreated($message);

            $this->assertSame(['private-inbox', 'private-ticket.5'], array_map(fn ($channel) => $channel->name, $event->broadcastOn()));
        }
    }

    public function test_todo_evento_de_broadcast_do_app_esta_no_dataset(): void
    {
        $declarados = [];

        foreach (glob(app_path('Events/*.php')) ?: [] as $path) {
            $class = 'App\\Events\\'.basename($path, '.php');

            if (is_subclass_of($class, ShouldBroadcast::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $declarados[] = basename($path, '.php');
            }
        }

        $this->assertEqualsCanonicalizing($declarados, array_keys(self::eventos()));
    }
}
