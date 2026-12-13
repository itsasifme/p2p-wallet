<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Money;
use App\Jobs\SendMail;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Requests\InitiateTransactionRequest;


class TransactionController extends Controller
{
    /**
     * Initiate a new send money transaction in storage.
     *
     * @param  \App\Http\Requests\InitiateTransactionRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function initiateSendMoney(InitiateTransactionRequest $request)
    {
        $receiver = User::where('email', $request->receiver_identity)
        ->orWhere('phone', $request->receiver_identity)
        ->first();

        if(!$receiver){
            return response()->instantResponse(false, 'Receiver\'s wallet not found!', null, null, 404);
        }

        if($receiver->id == auth()->user()->id){
            return response()->instantResponse(false, 'You can not send money to your own wallet!', null, null, 400);
        }

        $currencyFrom = auth()->user()->currency;
        $currencyTo = $receiver->currency;

        if($currencyFrom == $currencyTo){
            return response()->instantResponse(false, 'Receiver\'s wallet currency can not be the same as yours!', null, null, 400);
        }

        $amountMinor = Money::toMinor($request->amount);

        // Early check for a friendly error. The real check runs again, under a lock, on complete.
        if($amountMinor > Transaction::getWalletBalance(auth()->user())){
            return response()->instantResponse(false, 'Insufficient balance!', null, null, 400);
        }

        $convertRespose = Transaction::convertCurrency($currencyFrom, $currencyTo, $amountMinor);

        if(!$convertRespose['success']){
            if($convertRespose['status'] == 429){
                response()->setResponse(false, 'Currency converter\'s daily limit exceeded!', null, null, 500);
            } else{
                response()->setResponse(false, 'Currency converter\'s issue, please try again later!', null, null, 500);
            }
        } else{
            try {
                $transaction = Transaction::create([
                    'sender_id' => auth()->user()->id,
                    'receiver_id' => $receiver->id,
                    'sent_amount_minor' => $amountMinor,
                    'received_amount_minor' => $convertRespose['converted_amount_minor'],
                    'conversion_rate' => $convertRespose['rate']
                ]);

                $return_data = [
                    'transaction_id' => $transaction->id,
                    'receiver_name' => $receiver->name,
                    'receiver_identity' => $request->receiver_identity,
                    'sent_amount' => $transaction->sent_amount,
                    'sent_currency' =>  $currencyFrom ,
                    'converted_amount' => $transaction->received_amount,
                    'converted_currency' => $currencyTo,
                    'conversion_rate' => $convertRespose['rate']
                ];

                response()->setResponse(true, 'Transaction initiated successfully!', null, $return_data, 200);
            } catch (\Exception $e) {
                response()->setResponse(false, 'Unable to proceed right now, please try again!', null, null, 500);
            }
        }

        return response()->getResponse();
    }

    /**
     * Complete a initiated send money transaction's status in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function completeSendMoney(Request $request, Transaction $transaction)
    {
        $validator = Validator::make($request->all(), [
            "status" => "required|in:success,cancel"
        ]);

        if($validator->fails()){
            return response()->instantResponse(false, 'Validation failed!', $validator->errors(), null, 422);
        }

        try {
            [$outcome, $transaction] = DB::transaction(function () use ($request, $transaction) {
                // Lock the sender's row. Every completion for this sender now waits here,
                // one at a time, so two transfers can never both spend the same money.
                $sender = User::whereKey($transaction->sender_id)->lockForUpdate()->first();

                // Read the transaction again under a lock, so it can't be completed twice.
                $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->first();

                if($transaction->status !== Transaction::INITIATED){
                    return ['already_completed', $transaction];
                }

                if($request->status !== Transaction::SUCCESS){
                    $transaction->status = Transaction::CANCELED;
                    $transaction->save();

                    return ['cancelled', $transaction];
                }

                // The real balance check: inside the lock, against successful transfers only.
                if($transaction->sent_amount_minor > Transaction::getWalletBalance($sender)){
                    $transaction->status = Transaction::FAILED;
                    $transaction->save();

                    return ['insufficient_balance', $transaction];
                }

                $transaction->status = Transaction::SUCCESS;
                $transaction->save();

                return ['success', $transaction];
            });
        } catch (\Exception $e) {
            return response()->instantResponse(false, 'Unable to proceed right now, please try again!', null, null, 500);
        }

        if($outcome === 'success'){
            // Sent only after the commit, so the email never mentions money that was rolled back.
            SendMail::dispatch($transaction)->delay(now()->addSeconds(10));
        }

        return match ($outcome) {
            'success' => response()->instantResponse(true, 'Transaction successful!', null, null, 200),
            'cancelled' => response()->instantResponse(true, 'Transaction cancelled!', null, null, 200),
            'insufficient_balance' => response()->instantResponse(false, 'Insufficient balance!', null, null, 400),
            'already_completed' => response()->instantResponse(false, 'This transaction already completed!', null, null, 400),
        };
    }

    /**
     * Display a listing of successfull transactions.
     *
     * @return \Illuminate\Http\Response
     */
    public function transactions()
    {
        $user = auth()->user();

        $walletBalance = Money::format(Transaction::getWalletBalance($user));

        $totalSentMoney = Money::format(Transaction::getTotalSentMoney($user));

        $totalReceivedMoney = Money::format(Transaction::getTotalReceivedMoney($user));

        $transactions = Transaction::where('status', Transaction::SUCCESS)
            ->where(function ($query) {
                $query->where('sender_id', auth()->user()->id)
                    ->orWhere('receiver_id', auth()->user()->id);
            })
            ->orderBy('updated_at', 'DESC')
            ->with('sender', 'receiver')
            ->get();

        $returnData = [
            'walletBalance' => $walletBalance,
            'totalSentMoney' => $totalSentMoney,
            'totalReceivedMoney' => $totalReceivedMoney,
            'transactions' => $transactions
        ];

        return response()->instantResponse(true, null, null, $returnData, 200);
    }

    /**
     * Display a listing of successfull sent money transactions.
     *
     * @return \Illuminate\Http\Response
     */
    public function sentMoneyTransactions()
    {
        $user = auth()->user();

        $walletBalance = Money::format(Transaction::getWalletBalance($user));

        $totalSentMoney = Money::format(Transaction::getTotalSentMoney($user));

        $totalReceivedMoney = Money::format(Transaction::getTotalReceivedMoney($user));

        $transactions = Transaction::where('status', Transaction::SUCCESS)
            ->where('sender_id', auth()->user()->id)
            ->orderBy('updated_at', 'DESC')
            ->with('sender', 'receiver')
            ->get();

        $returnData = [
            'walletBalance' => $walletBalance,
            'totalSentMoney' => $totalSentMoney,
            'totalReceivedMoney' => $totalReceivedMoney,
            'transactions' => $transactions
        ];

        return response()->instantResponse(true, null, null, $returnData, 200);
    }

    /**
     * Display a listing of successfull received money transactions.
     *
     * @return \Illuminate\Http\Response
     */
    public function receivedMoneyTransactions()
    {
        $user = auth()->user();

        $walletBalance = Money::format(Transaction::getWalletBalance($user));

        $totalSentMoney = Money::format(Transaction::getTotalSentMoney($user));

        $totalReceivedMoney = Money::format(Transaction::getTotalReceivedMoney($user));

        $transactions = Transaction::where('status', Transaction::SUCCESS)
            ->where('receiver_id', auth()->user()->id)
            ->orderBy('updated_at', 'DESC')
            ->with('sender', 'receiver')
            ->get();

        $returnData = [
            'walletBalance' => $walletBalance,
            'totalSentMoney' => $totalSentMoney,
            'totalReceivedMoney' => $totalReceivedMoney,
            'transactions' => $transactions
        ];

        return response()->instantResponse(true, null, null, $returnData, 200);
    }
}
