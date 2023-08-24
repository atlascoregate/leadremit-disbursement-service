<?php

namespace App\Http\Controllers\Api;

use App\Models\Bank;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Transfer\VerifyRequest;
use App\Services\SwitchService;
use Illuminate\Support\Facades\Log;

class BanksController extends Controller
{
    public function banks()
    {
        $response = SwitchService::getBankList();
        return $this->successResponder($response);
    }

    public function verify(VerifyRequest $request)
    {
        $data = $request->all();
        $response = SwitchService::lookup($data);
        return $this->successResponder($response);
    }

    public function verifyDirect(VerifyRequest $request)
    {
        $data = $request->all();
        $response = SwitchService::lookup($data);
        return $this->successResponder($response);
    }
}
