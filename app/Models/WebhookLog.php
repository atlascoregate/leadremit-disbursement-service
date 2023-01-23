<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebhookLog extends Model
{
    use HasFactory;


    public static function log($source, $request, $response = [])
    {
        $log = new WebhookLog;
        $log->source = $source;
        $log->request = json_encode($request);
        $log->response = json_encode($response);
        $log->save();
    }
}