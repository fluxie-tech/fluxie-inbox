<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LazyLoadingWarningTest extends TestCase
{
    use RefreshDatabase;

    public function test_carga_preguicosa_grava_aviso_e_nao_quebra(): void
    {
        Log::spy();
        $channel = Channel::factory()->create();
        Ticket::factory()->count(2)->create(['channel_id' => $channel->id]);

        $contact = Ticket::query()->get()->first()->contact;

        $this->assertNotNull($contact);
        Log::shouldHaveReceived('warning')->with('Carga preguiçosa (N+1)', ['model' => Ticket::class, 'relation' => 'contact'])->once();
    }
}
