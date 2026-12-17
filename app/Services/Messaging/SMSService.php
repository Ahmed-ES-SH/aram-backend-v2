<?php

namespace App\Services\Messaging;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SMSService
{
    /**
     * Sends a message through the iSmart SMS gateway.
     *
     * @param  int  $lang  0 for English, 64 for Arabic (gateway codes).
     * @param  string|null  $schedule  Send time in m/d/Y H:i:s, or null to send now.
     */
    public function send(string $message, array $numbers, int $lang = 0, ?string $schedule = null, ?string $referenceIds = null): Response
    {
        $payload = [
            'UserId' => env('ISMARTSMS_USER'),
            'Password' => env('ISMARTSMS_PASS'),
            'MobileNo' => implode(',', $numbers),
            'Message' => $message,
            'PushDateTime' => $schedule ?? '',
            'Lang' => $lang,
            'Header' => env('ISMARTSMS_HEADER'),
            'referenceIds' => $referenceIds ?? '',
        ];

        return Http::asForm()->timeout(10)->post(env('ISMARTSMS_URL'), $payload);
    }
}
