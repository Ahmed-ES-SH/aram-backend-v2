<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Services\Messaging\SMSService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;


class SMSController extends Controller
{


    public function send(Request $request, SMSService $smsService)
    {
        // ✅ Validate request
        $request->validate([
            'message' => 'required|string|max:918', // SMS max length
            'numbers' => 'required|array',
            'numbers.*' => 'string|regex:/^[0-9]+$/',
            'lang'    => 'nullable|in:0,64', // 0 = English, 64 = Arabic
            'schedule' => 'nullable|date_format:m/d/Y H:i:s',
            'referenceIds' => 'nullable|string'
        ]);

        try {
            $response = $smsService->send(
                $request->message,
                $request->numbers,
                (int) ($request->lang ?? 0),
                $request->schedule,
                $request->referenceIds,
            );

            return response()->json([
                'status'      => $response->successful() ? 'success' : 'failed',
                'return_code' => $response->body()
            ]);
        } catch (RequestException $e) {
            // ✅ Network/connection errors
            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to connect to SMS gateway',
                'error'   => $e->getMessage()
            ], 500);
        } catch (\Exception $e) {
            // ✅ Any other errors
            return response()->json([
                'status'  => 'error',
                'message' => 'Unexpected error occurred',
                'error'   => $e->getMessage()
            ], 500);
        }
    }
}
