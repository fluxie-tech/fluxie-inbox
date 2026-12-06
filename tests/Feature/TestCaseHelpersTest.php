<?php

namespace Tests\Feature;

use App\Events\TagsChanged;
use App\Jobs\SendTicketMessageJob;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\TestCase;

class TestCaseHelpersTest extends TestCase
{
    public function test_helper_aceita_broadcast_e_recusa_outro_job(): void
    {
        Queue::fake();

        Queue::push(new BroadcastEvent(new TagsChanged));
        $this->assertNothingPushedExceptBroadcasts();

        Queue::push(new SendTicketMessageJob(1));

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage(SendTicketMessageJob::class);
        $this->assertNothingPushedExceptBroadcasts();
    }

    public function test_helper_passa_com_a_fila_vazia(): void
    {
        Queue::fake();

        $this->assertNothingPushedExceptBroadcasts();
    }
}
