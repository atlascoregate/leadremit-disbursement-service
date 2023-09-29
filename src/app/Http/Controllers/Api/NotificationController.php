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
        $response = SwitchService::handleWebhook($data);
        return $this->successResponder($response);
    }
}
