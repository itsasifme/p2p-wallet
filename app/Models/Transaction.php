<?php

namespace App\Models;

use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Transaction extends Model
{
    use HasFactory;

    const INITIATED = 'initiated';
    const SUCCESS = 'success';
    const FAILED = 'failed';
    const CANCELED = 'cancelled';

    /**
     * The attributes that are not mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = [
        'status'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'sent_amount_minor' => 'integer',
        'received_amount_minor' => 'integer',
    ];

    /**
     * Amounts are stored in cents. The API shows them as "10.50" strings.
     *
     * @var array<int, string>
     */
    protected $hidden = ['sent_amount_minor', 'received_amount_minor'];

    protected $appends = ['sent_amount', 'received_amount'];

    public function getSentAmountAttribute(): string
    {
        return Money::format($this->sent_amount_minor);
    }

    public function getReceivedAmountAttribute(): string
    {
        return Money::format($this->received_amount_minor);
    }

    /**
     * Get the user who owns the send money transaction.
     */
    public function sender(){
        return $this->belongsTo(User::class, 'sender_id', 'id');
    }

    /**
     * Get the user who owns the received money transaction.
     */
    public function receiver(){
        return $this->belongsTo(User::class, 'receiver_id', 'id');
    }

    /**
     * Wallet balance in cents: starting balance + money received - money sent.
     * Only successful transactions count.
     */
    public static function getWalletBalance(User $user): int
    {
        $received = Transaction::where('receiver_id', $user->id)
            ->where('status', Transaction::SUCCESS)
            ->sum('received_amount_minor');

        $sent = Transaction::where('sender_id', $user->id)
            ->where('status', Transaction::SUCCESS)
            ->sum('sent_amount_minor');

        return (int) $user->initial_balance_minor + (int) $received - (int) $sent;
    }

    public static function getTotalSentMoney(User $user): int
    {
        return (int) Transaction::where('sender_id', $user->id)
            ->where('status', Transaction::SUCCESS)
            ->sum('sent_amount_minor');
    }

    public static function getTotalReceivedMoney(User $user): int
    {
        return (int) Transaction::where('receiver_id', $user->id)
            ->where('status', Transaction::SUCCESS)
            ->sum('received_amount_minor');
    }

    public static function getTopSender(){
        $top_sender = Transaction::where('status', Transaction::SUCCESS)
            ->selectRaw('sum(sent_amount_minor) as total_sent_minor, sender_id')
            ->groupBy('sender_id')
            ->orderBy('total_sent_minor', 'DESC')
            ->with('sender')
            ->first();

        if (! $top_sender) {
            return 'N/A';
        }

        $top_sender->setAppends([])->makeHidden('total_sent_minor');
        $top_sender->total_sent_money = Money::format((int) $top_sender->total_sent_minor);

        return $top_sender;
    }

    public static function getThirdHighestTrxAmount(User $user){
        $third_highest_trx_ammount = Transaction::where('sender_id', $user->id)
            ->where('status', Transaction::SUCCESS)
            ->orderBy('sent_amount_minor', 'DESC')
            ->skip(2)
            ->take(1)
            ->first();

        return $third_highest_trx_ammount ? $third_highest_trx_ammount->sent_amount : 'N/A';
    }

    /**
     * Convert an amount in cents to another currency, using the live rate.
     * The rate is a decimal, so this is the one place we round, once, to whole cents.
     */
    public static function convertCurrency(string $from, string $to, int $amountMinor){
        $returnData = [
            'success' => false,
            'status' => null,
            'rate' => null,
            'converted_amount_minor' => 0
        ];

        try {
            $response = Http::acceptJson()->get('https://api.apilayer.com/currency_data/convert', [
                'to' => $to,
                'from' => $from,
                'amount' => Money::format($amountMinor),
                'apikey' => config('services.currency_api.key'),
            ]);

            $returnData['status'] = $response->status();

            if($response->successful()){
                $rate = $response->json('info.quote');

                $returnData['success'] = true;
                $returnData['rate'] = $rate;
                $returnData['converted_amount_minor'] = (int) round($amountMinor * $rate);
            }
        } catch (\Exception $e) {
            //
        }

        return $returnData;
    }

    /**
     * Prepare a date for array / JSON serialization.
     *
     * @param  \DateTimeInterface  $date
     * @return string
     */
    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->diffForHumans();
    }
}
