<?php

namespace App\Http\Controllers\Api;

use App\Models\WebhookLog;
use Illuminate\Http\Request;
use App\Services\SwitchService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Notification\UssdNotificationRequest;

class NotificationController extends Controller
{
    public function payout($channel, Request $request) 
    {
        $data = $request->all();
        WebhookLog::log($channel, $data);
        $response = SwitchService::handleWebhook($channel, $data);
        return $this->successResponder($response);
    }
}
