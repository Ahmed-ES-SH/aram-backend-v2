<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\SendSmsRequest;
use App\Services\Messaging\SMSService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

class SMSController extends Controller
{
    /**
     * Send a text message to one or more phone numbers through the SMS gateway.
     *
     * return_code is the gateway's own answer.
     */
    public function send(SendSmsRequest $request, SMSService $sms)
    {
        try {
            $response = $sms->send(
                $request->message,
                $request->numbers,
                (int) ($request->lang ?? 0),
                $request->schedule,
                $request->referenceIds,
            );

            return response()->json([
                'status' => $response->successful() ? 'success' : 'failed',
                'return_code' => $response->body(),
            ]);
        } catch (RequestException $e) {
            Log::error('SMS gateway request failed.', ['error' => $e->getMessage()]);

            return response()->json(['status' => 'error', 'message' => 'Failed to connect to SMS gateway'], 500);
        }
    }
}
