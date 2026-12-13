<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Tests\TestCase;

class DoubleSpendTest extends TestCase
{
    private function initiate(User $sender, string $amount): int
    {
        return $this->actingAs($sender, 'sanctum')
            ->postJson('/api/v1/initiate-send-money', [
                'receiver_identity' => User::find(2)->phone,
                'amount' => $amount,
            ])
            ->assertOk()
            ->json('data.transaction_id');
    }

    private function complete(User $sender, int $transactionId)
    {
        return $this->actingAs($sender, 'sanctum')
            ->putJson('/api/v1/complete-send-money/'.$transactionId, ['status' => 'success']);
    }

    public function test_two_transfers_that_together_exceed_the_balance_cannot_both_succeed()
    {
        $sender = User::find(1); // starts with 1000.00 USD

        // Both pass the early balance check, because nothing has been spent yet.
        $first = $this->initiate($sender, '600');
        $second = $this->initiate($sender, '600');

        $this->complete($sender, $first)->assertOk();
        $this->complete($sender, $second)
            ->assertStatus(400)
            ->assertJson(['message' => 'Insufficient balance!']);

        $this->assertSame(Transaction::SUCCESS, Transaction::find($first)->status);
        $this->assertSame(Transaction::FAILED, Transaction::find($second)->status);
        $this->assertSame(40000, Transaction::getWalletBalance($sender)); // 400.00, never negative
    }
}
