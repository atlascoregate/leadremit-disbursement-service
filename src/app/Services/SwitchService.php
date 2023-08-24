<?php

namespace App\Services;

use App\Enum\Channel;
use App\Enum\Services;
use App\Models\ChannelSwitch;
use App\Exceptions\ApiException;
use App\Services\VFD\VFDAccount;
use App\Services\VFD\VFDTransfer;
use App\Services\Fincra\FincraAccount;
use App\Services\Fincra\FincraWebhook;
use App\Services\Fincra\FincraTransfer;
use App\Services\VFD\VFDTransferProcessor;
use App\Services\Fincra\FincraTransferProcessor;
use App\Services\PayoutService\PayoutAccount;
use App\Services\PayoutService\PayoutTransfer;
use App\Services\PayoutService\PayoutTransferProcessor;
use App\Services\PayoutService\PayoutWebhook;

class SwitchService
{

    private function getService($service)
    {
        $service = ChannelSwitch::where('service', $service)->first();
        return $service ? $service->chanel : Channel::PAYOUT_SERVICE;
    }

    public  static function handleWebhook($service, $data)
    {
        switch ($service) {
            case (Channel::FINCRA);
                return (new FincraWebhook($data))->run();
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutWebhook($data))->run();
            default;
                throw new ApiException('Invalid Channel or channel not structured to handle this request');
        }
    }

    public  static function processQueueDisbursement($transaction)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Channel::VFD);
                return (new VFDTransferProcessor($transaction))->processQueue();
            case (Channel::FINCRA);
                return (new FincraTransferProcessor($transaction))->processQueue();
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutTransferProcessor($transaction))->processQueue();
            default;
                return (new PayoutTransferProcessor($transaction))->processQueue();
        }
    }

    public  static function requery($transaction)
    {
        switch ($transaction->chanel) {
            case (Channel::VFD);
                return (new VFDTransferProcessor($transaction))->requery();
            case (Channel::FINCRA);
                return (new FincraTransferProcessor($transaction))->requery();
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutTransferProcessor($transaction))->requery();
            default;
                return (new PayoutTransferProcessor($transaction))->requery();
        }
    }

    public  static function queueDisbursement($user, $data, $reference, $charge)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Channel::VFD);
                return (new VFDTransfer($user, $data, $reference, $charge))->queue();
            case (Channel::FINCRA);
                return (new FincraTransfer($user, $data, $reference, $charge))->queue();
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutTransfer($user, $data, $reference, $charge))->queue();
            default;
                return (new PayoutTransfer($user, $data, $reference, $charge))->queue();
        }
    }

    public  static function disburse($user, $data, $reference, $charge)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Channel::VFD);
                return (new VFDTransfer($user, $data, $reference, $charge))->run();
            case (Channel::FINCRA);
                return (new FincraTransfer($user, $data, $reference, $charge))->run();
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutTransfer($user, $data, $reference, $charge))->run();
            default;
                return (new PayoutTransfer($user, $data, $reference, $charge))->run();
        }
    }

    public  static function lookup($data)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Channel::VFD);
                return (new VFDAccount($data))->lookup();
            case (Channel::FINCRA);
                return (new FincraAccount($data))->lookup();
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutAccount($data))->lookup();
            default;
                return (new PayoutAccount($data))->lookup();
        }
    }

    public static function getBankList()
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Channel::PAYOUT_SERVICE);
                return (new PayoutAccount())->getBankList();
            default;
                return (new PayoutAccount())->getBankList();
        }
    }
}
