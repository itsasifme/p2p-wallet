<?php

namespace Tests\Feature;

use App\Jobs\SendMail;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class ReceivedMoneyEmailTest extends TestCase
{
    private function completeTransfer(string $status): void
    {
        $sender = User::find(1);

        $id = $this->actingAs($sender, 'sanctum')
            ->postJson('/api/v1/initiate-send-money', [
                'receiver_identity' => User::find(2)->phone,
                'amount' => '5',
            ])
            ->json('data.transaction_id');

        $this->actingAs($sender, 'sanctum')
            ->putJson('/api/v1/complete-send-money/'.$id, ['status' => $status])
            ->assertOk();
    }

    public function test_a_successful_transfer_sends_the_received_money_email()
    {
        Bus::fake();

        $this->completeTransfer('success');

        Bus::assertDispatched(SendMail::class);
    }

    public function test_a_cancelled_transfer_does_not_send_the_received_money_email()
    {
        Bus::fake();

        $this->completeTransfer('cancel');

        Bus::assertNotDispatched(SendMail::class);
    }
}
