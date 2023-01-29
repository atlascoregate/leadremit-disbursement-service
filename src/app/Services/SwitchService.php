<?php

namespace App\Services;

use App\Enum\Chanel;
use App\Enum\Services;
use App\Models\ChanelSwitch;
use App\Exceptions\ApiException;
use App\Services\VFD\VFDAccount;
use App\Services\VFD\VFDTransfer;
use App\Services\Fincra\FincraAccount;
use App\Services\Fincra\FincraWebhook;
use App\Services\Fincra\FincraTransfer;
use App\Services\VFD\VFDTransferProcessor;
use App\Services\Fincra\FincraTransferProcessor;

class SwitchService
{

    private function getService($service)
    {
        $service = ChanelSwitch::where('service', Services::ACCOUNT)->first();
        return $service->chanel;
    }

    public  static function handleWebhook($service, $data)
    {
        switch ($service) {
            case (Chanel::FINCRA);
                return (new FincraWebhook($data))->run();
            default;
                throw new ApiException('Invalid Channel or channel not structured to handle this request');
        }
    }

    public  static function processQueueDisbursement($transaction)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Chanel::VFD);
                return (new VFDTransferProcessor($transaction))->processQueue();
            case (Chanel::FINCRA);
                return (new FincraTransferProcessor($transaction))->processQueue();
            default;
                return (new FincraTransferProcessor($transaction))->processQueue();
        }
    }

    public  static function requery($transaction)
    {
        switch ($transaction->chanel) {
            case (Chanel::VFD);
                return (new VFDTransferProcessor($transaction))->requery();
            case (Chanel::FINCRA);
                return (new FincraTransferProcessor($transaction))->requery();
            default;
                return (new FincraTransferProcessor($transaction))->requery();
        }
    }

    public  static function queueDisbursement($user, $data, $reference, $charge)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Chanel::VFD);
                return (new VFDTransfer($user, $data, $reference, $charge))->queue();
            case (Chanel::FINCRA);
                return (new FincraTransfer($user, $data, $reference, $charge))->queue();
            default;
                return (new FincraTransfer($user, $data, $reference, $charge))->queue();
        }
    }

    public  static function disburse($user, $data, $reference, $charge)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Chanel::VFD);
                return (new VFDTransfer($user, $data, $reference, $charge))->run();
            case (Chanel::FINCRA);
                return (new FincraTransfer($user, $data, $reference, $charge))->run();
            default;
                return (new FincraTransfer($user, $data, $reference, $charge))->run();
        }
    }

    public  static function lookup($data)
    {
        $service = (new self)->getService(Services::PAYOUT);
        switch ($service) {
            case (Chanel::VFD);
                return (new VFDAccount($data))->lookup();
            case (Chanel::FINCRA);
                return (new FincraAccount($data))->lookup();
            default;
                return (new FincraAccount($data))->lookup();
        }
    }
}
