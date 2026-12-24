<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    public function sendOtp($mobile, $otp)
    {
        $cfg = config('services.smswala', []);
        $apiKey = (string) ($cfg['key'] ?? '');

        // Sanitize and format phone number for domestic SMS (extract last 10 digits)
        $digits = preg_replace('/[^0-9]/', '', (string) $mobile);
        if (strlen($digits) >= 10) {
            $digits = substr($digits, -10);
        }

        if ($apiKey === '') {
            Log::warning('SMSWALA_API_KEY is not configured; skipping SMS delivery.');
            return null;
        }

        $url = (string) ($cfg['url'] ?? 'https://sms.smswala.in/app/smsapi/index.php');
        $params = [
            'key'         => $apiKey,
            'campaign'    => (string) ($cfg['campaign'] ?? '16867'),
            'routeid'     => (string) ($cfg['routeid'] ?? '30'),
            'type'        => 'text',
            'contacts'    => $digits,
            'senderid'    => (string) ($cfg['senderid'] ?? 'LCARRY'),
            'msg'         => "Your verification OTP is {$otp}. Enter this to verify your mobile number. Legacy Carry Private Limited",
            'template_id' => (string) ($cfg['template_id'] ?? '1707177407603964179'),
        ];

        $response = Http::timeout(10)->get($url, $params);
        $body = $response->body();

        // Never log plaintext OTPs or API credentials
        $maskedPhone = strlen($digits) >= 4 ? str_repeat('*', strlen($digits) - 4) . substr($digits, -4) : '****';
        Log::info('SMSWALA OTP dispatched', [
            'contacts_masked' => $maskedPhone,
            'http_status'     => $response->status(),
        ]);

        return $body;
    }
}
