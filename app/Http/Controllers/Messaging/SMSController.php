<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\SendSmsRequest;
use App\Services\Messaging\SMSService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

class SMSController extends Controller
{
    /**
     * Send a text message to one or more phone numbers through the SMS gateway.
     *
     * `return_code` is the gateway's own answer. Answers 502 when the gateway can't be reached
     * or answers with an error status.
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
                'status' => 'success',
                'return_code' => $response->body(),
            ]);
        } catch (ConnectionException|RequestException $e) {
            Log::error('SMS gateway request failed.', ['error' => $e->getMessage()]);

            return response()->json(['status' => 'error', 'message' => __('messaging.sms_failed')], 502);
        }
    }
}
