<?php

namespace App\Services\Messaging;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SMSService
{
    /**
     * Sends a message through the iSmart SMS gateway.
     *
     * @param  int  $lang  0 for English, 64 for Arabic (gateway codes).
     * @param  string|null  $schedule  Send time in m/d/Y H:i:s, or null to send now.
     *
     * @throws ConnectionException when the gateway can't be reached
     * @throws RequestException when the gateway answers with an error status
     */
    public function send(string $message, array $numbers, int $lang = 0, ?string $schedule = null, ?string $referenceIds = null): Response
    {
        $payload = [
            'UserId' => config('services.ismartsms.user'),
            'Password' => config('services.ismartsms.password'),
            'MobileNo' => implode(',', $numbers),
            'Message' => $message,
            'PushDateTime' => $schedule ?? '',
            'Lang' => $lang,
            'Header' => config('services.ismartsms.header'),
            'referenceIds' => $referenceIds ?? '',
        ];

        return Http::asForm()->timeout(10)->post(config('services.ismartsms.url'), $payload)->throw();
    }
}
