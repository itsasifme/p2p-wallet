<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    private function initiate(string $amount, ?string $key)
    {
        $headers = $key === null ? [] : ['Idempotency-Key' => $key];

        return $this->actingAs(User::find(1), 'sanctum')
            ->postJson('/api/v1/initiate-send-money', [
                'receiver_identity' => User::find(2)->phone,
                'amount' => $amount,
            ], $headers);
    }

    public function test_a_retry_with_the_same_key_returns_the_first_transfer()
    {
        $first = $this->initiate('25', 'key-1')->assertOk();
        $retry = $this->initiate('25', 'key-1')->assertOk();

        $this->assertSame($first->json('data'), $retry->json('data'));
        $this->assertSame(1, Transaction::count());
    }

    public function test_the_same_key_for_a_different_amount_is_refused()
    {
        $this->initiate('25', 'key-1')->assertOk();

        $this->initiate('30', 'key-1')
            ->assertStatus(409)
            ->assertJson(['message' => 'This Idempotency-Key was already used for a different transfer!']);

        $this->assertSame(1, Transaction::count());
    }

    public function test_requests_without_a_key_still_create_separate_transfers()
    {
        $this->initiate('25', null)->assertOk();
        $this->initiate('25', null)->assertOk();

        $this->assertSame(2, Transaction::count());
    }

    public function test_two_requests_with_the_same_key_at_the_same_time_create_one_transfer()
    {
        // Pretend the other request saves its row after our lookup found nothing,
        // just before our insert. The unique index must stop our duplicate.
        Transaction::creating(function () {
            Transaction::flushEventListeners();

            DB::table('transactions')->insert([
                'sender_id' => 1,
                'receiver_id' => 2,
                'sent_amount_minor' => 2500,
                'received_amount_minor' => 2250,
                'conversion_rate' => 0.9,
                'idempotency_key' => 'key-1',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $response = $this->initiate('25', 'key-1')->assertOk();

        $this->assertSame(1, Transaction::count());
        $this->assertSame(Transaction::first()->id, $response->json('data.transaction_id'));
    }
}
