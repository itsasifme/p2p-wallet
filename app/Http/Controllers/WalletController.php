<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Support\Money;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    /**
     * Display user statistics of the TRI P2P Wallet.
     *
     * @return \Illuminate\Http\Response
     */
    public function statistics()
    {
        $user = auth()->user();

        $walletBalance = Money::format(Transaction::getWalletBalance($user));

        $totalSentMoney = Money::format(Transaction::getTotalSentMoney($user));

        $totalReceivedMoney = Money::format(Transaction::getTotalReceivedMoney($user));

        $topSender = Transaction::getTopSender();

        $thirdHighestTrxAmount = Transaction::getThirdHighestTrxAmount($user);

        $returnData = [
            'walletBalance' => $walletBalance,
            'totalSentMoney' => $totalSentMoney,
            'totalReceivedMoney' => $totalReceivedMoney,
            'topSender' => $topSender,
            'thirdHighestTrxAmount' => $thirdHighestTrxAmount
        ];

        return response()->instantResponse(true, null, null, $returnData, 200);
    }
}
