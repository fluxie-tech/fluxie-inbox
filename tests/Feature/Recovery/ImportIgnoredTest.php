<?php

namespace Tests\Feature\Recovery;

use App\Livewire\Alerts\Bell;
use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessagesRecovered;
use App\Services\Inbox\ImportHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ImportIgnoredTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $this->travelTo(now()->startOfSecond());
        Queue::fake();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main', 'backfill_days' => 1]);
    }

    /** @return array<string, mixed> */
    private function msg(string $from, string $id, string $body = 'oi'): array
    {
        return ['id' => 'false_'.$from.'_'.$id, 'from' => $from, 'fromMe' => false, 'body' => $body, 'timestamp' => now()->subHours(2)->getTimestamp(), 'hasMedia' => false];
    }

    public function test_conta_o_que_ignora_por_motivo(): void
    {
        $sentToGroup = ['id' => 'true_g_S1', 'from' => '5516999990001@c.us', 'to' => '120363@g.us', 'fromMe' => true] + $this->msg('', 'S1');
        // A cópia em HD de um vídeo já lido é duplicata: não entra nem conta como ignorada.
        $hd = ['hasMedia' => true, '_data' => ['Message' => [
            'associatedChildMessage' => ['message' => ['videoMessage' => []]],
            'messageContextInfo' => ['messageAssociation' => ['associationType' => 5]],
        ]]] + $this->msg('5516997524950@c.us', 'HD', '');
        Http::fake(['*/api/main/chats/all/messages*' => Http::response([
            $this->msg('120363@g.us', 'G1'), $sentToGroup, $hd,
            $this->msg('status@broadcast', 'B1'),
            $this->msg('5516997524950@c.us', 'V1', ''),
            $this->msg('5516997524950@c.us', 'N1'),
        ], 200)]);

        $result = app(ImportHistory::class)($this->channel);

        $this->assertSame(['grupo' => 2, 'transmissão' => 1, 'sem conteúdo' => 1], $result->ignored);
        $this->assertSame(1, Message::query()->count());
    }

    public function test_sino_mostra_os_ignorados(): void
    {
        $user = User::factory()->create();
        $user->notify(new MessagesRecovered($this->channel, 5, 2, 'imported', 0, null, ['grupo' => 3, 'sem conteúdo' => 1]));

        Livewire::actingAs($user)->test(Bell::class)->assertSee('ignoradas: 3 de grupo, 1 sem conteúdo');
    }
}
