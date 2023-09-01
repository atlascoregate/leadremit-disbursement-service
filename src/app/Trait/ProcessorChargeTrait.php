<?php

namespace App\Trait;

use App\Enum\ChargeType;
use App\Enum\Status;
use App\Models\ProcessorCharge;

trait ProcessorChargeTrait
{
    /**
     * @param string $transaction_type
     * @param string $service_type
     * @param string $amount
     * @param string $processor
     * @return mixed
     */
    public function getProcessorCost(
        string $transaction_type,
        string $service_type,
        string $amount,
        string $processor
    ): mixed
    {
        return ProcessorCharge::where('transaction_type', $transaction_type)
            ->where('processor', $processor)
            ->where('service_type', $service_type)
            ->where('status', Status::ACTIVE)
            ->where('minimum', '<=', $amount)
            ->where('maximum', '>=', $amount)
            ->orderBy('created_at', 'desc')
            ->first();
    }

    /**
     * @param $costSettings
     * @param $amount
     * @return float|int|mixed
     */
    public function getActualProcessorDeductible($costSettings, $amount): mixed
    {
        if($costSettings) {
            if($costSettings->charge_type === ChargeType::FLAT) {
                return $costSettings->charge_value;
            }
            return ($costSettings->charge_value / 100) * $amount;
        }
        return 0;
    }
}
