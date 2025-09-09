<?php

namespace App\Services;

use App\Enum\Channel;
use App\Models\ChannelSwitch;
use App\Exceptions\ApiException;
use App\Models\Transaction;
use App\Services\Fincra\FincraWebhook;
use App\Services\PayoutService\PayoutAccount;
use App\Services\PayoutService\PayoutTransfer;
use App\Services\PayoutService\PayoutTransferProcessor;
use App\Services\PayoutService\PayoutWebhook;

class SwitchService
{
    /**
     * @param $service
     * @return string
     */
    private function getService($service): string
    {
        $service = ChannelSwitch::where('service', $service)->first();
        return $service ? $service->chanel : Channel::PAYOUT_SERVICE;
    }

    /**
     * @throws ApiException
     */
    public  static function handleWebhook( $data)
    {
        return (new PayoutWebhook($data))->run();
    }

    /**
     * @param $transaction
     * @return false|mixed
     */
    public  static function processQueueDisbursement($transaction): mixed
    {
        return (new PayoutTransferProcessor($transaction))->processQueue();
    }

    /**
     * @param Transaction $transaction
     * @return mixed
     */
    public  static function requery(Transaction $transaction): mixed
    {
        return (new PayoutTransferProcessor($transaction))->requery();
    }

    /**
     * @param $user
     * @param $data
     * @param $reference
     * @param $charge
     * @param null $parent_transaction
     * @return Transaction
     */
    public  static function queueDisbursement($user, $data, $reference, $charge, $parent_transaction = null): Transaction
    {
        return (new PayoutTransfer($user, $data, $reference, $charge, $parent_transaction))->queue();
    }

    /**
     * @param $user
     * @param $data
     * @param $reference
     * @param $charge
     * @return mixed
     */
    public  static function disburse($user, $data, $reference, $charge): mixed
    {
        return (new PayoutTransfer($user, $data, $reference, $charge))->run();
    }

    /**
     * @param $data
     * @return object
     * @throws ApiException
     */
    public  static function lookup($data): object
    {
        return (new PayoutAccount($data))->lookup();
    }

    /**
     * @return null
     */
    public static function getBankList()
    {
        return (new PayoutAccount())->getBankList();
    }

    /**
     * @param $user
     * @param $data
     * @param $reference
     * @param $charge
     * @param null $parent_transaction
     * @return Transaction
     */
    public  static function queueTransactionMonitoring($data, $reference, $parent_transaction = null)
    {
        return (new SigmaService())->monitorTransaction($data, $reference, $parent_transaction);
    }
}
