<?php

namespace App\Http\Controllers\Api;

use App\Enum\Channel;
use App\Models\WebhookLog;
use Illuminate\Http\Request;
use App\Services\SwitchService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Notification\UssdNotificationRequest;

class NotificationController extends Controller
{

    /**
     * Payout Transaction Status change Webhook receiver
     * 
     */

    public function webhookReceiver(Request $request) 
    {
        $data = $request->all();
        $channel = Channel::PAYOUT_SERVICE;
        WebhookLog::log($channel, $data);
        $response = SwitchService::handleWebhook($channel, $data);
        return $this->successResponder($response);
    }
}
