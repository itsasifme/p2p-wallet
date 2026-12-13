<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class WalletBalanceTest extends TestCase
{
    private function sendMoney(User $sender, string $receiverPhone, string $amount)
    {
        $initiated = $this->actingAs($sender, 'sanctum')
            ->postJson('/api/v1/initiate-send-money', [
                'receiver_identity' => $receiverPhone,
                'amount' => $amount,
            ]);

        return $this->actingAs($sender, 'sanctum')
            ->putJson('/api/v1/complete-send-money/'.$initiated['data']['transaction_id'], [
                'status' => 'success',
            ]);
    }

    public function test_balances_are_exact_to_the_cent_after_sending_money()
    {
        $usdUser = User::find(1);
        $eurUser = User::find(2);

        // 0.10 + 0.20 is 0.30000000000000004 with floats.
        $this->sendMoney($usdUser, $eurUser->phone, '0.10')->assertOk();
        $this->sendMoney($usdUser, $eurUser->phone, '0.20')->assertOk();

        $this->actingAs($usdUser, 'sanctum')->getJson('/api/v1/statistics')
            ->assertJsonPath('data.walletBalance', '999.70')
            ->assertJsonPath('data.totalSentMoney', '0.30')
            ->assertJsonPath('data.topSender.total_sent_money', '0.30')
            ->assertJsonPath('data.topSender.sender.id', $usdUser->id);

        // 0.10 USD -> 0.09 EUR and 0.20 USD -> 0.18 EUR at a 0.9 rate.
        $this->actingAs($eurUser, 'sanctum')->getJson('/api/v1/statistics')
            ->assertJsonPath('data.walletBalance', '1000.27')
            ->assertJsonPath('data.totalReceivedMoney', '0.27');
    }

    public function test_transaction_list_shows_amounts_as_strings()
    {
        $usdUser = User::find(1);

        $this->sendMoney($usdUser, User::find(2)->phone, '12.5')->assertOk();

        $this->actingAs($usdUser, 'sanctum')->getJson('/api/v1/transactions')
            ->assertJsonPath('data.transactions.0.sent_amount', '12.50')
            ->assertJsonPath('data.transactions.0.received_amount', '11.25')
            ->assertJsonMissingPath('data.transactions.0.sent_amount_minor');
    }
}
