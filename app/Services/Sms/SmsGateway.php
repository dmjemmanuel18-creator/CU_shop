<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmsGateway
{
    public function normalizePhone(string $phone): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
        if ($cleaned === '') {
            throw new RuntimeException('Recipient phone number is empty.');
        }

        if (str_starts_with($cleaned, '+')) {
            return '+' . ltrim(substr($cleaned, 1), '0');
        }

        if (str_starts_with($cleaned, '00')) {
            return '+' . substr($cleaned, 2);
        }

        if (str_starts_with($cleaned, '0') && strlen($cleaned) === 11) {
            return '+234' . substr($cleaned, 1);
        }

        if (str_starts_with($cleaned, '234') && strlen($cleaned) >= 13) {
            return '+' . $cleaned;
        }

        return '+' . $cleaned;
    }

    public function send(string $to, string $message): array
    {
        $driver = strtolower((string) config('sms.driver', 'log'));
        $recipient = $this->normalizePhone($to);
        $senderId = (string) config('sms.sender_id', 'CampusStore');

        return match ($driver) {
            'log' => $this->sendViaLog($recipient, $message, $senderId),
            'termii' => $this->sendViaTermii($recipient, $message, $senderId),
            'africastalking' => $this->sendViaAfricasTalking($recipient, $message, $senderId),
            'twilio' => $this->sendViaTwilio($recipient, $message),
            default => throw new RuntimeException("Unsupported SMS driver [{$driver}]."),
        };
    }

    private function sendViaLog(string $recipient, string $message, string $senderId): array
    {
        Log::info('SMS notification dispatched via log driver', [
            'sender' => $senderId,
            'to' => $recipient,
            'message' => $message,
        ]);

        return ['driver' => 'log', 'to' => $recipient];
    }

    private function sendViaTermii(string $recipient, string $message, string $senderId): array
    {
        $apiKey = (string) config('sms.termii.api_key', '');
        if ($apiKey === '') {
            throw new RuntimeException('TERMII_API_KEY is missing.');
        }

        $baseUrl = rtrim((string) config('sms.termii.base_url', 'https://api.ng.termii.com'), '/');
        $response = Http::timeout(15)->acceptJson()->post("{$baseUrl}/api/sms/send", [
            'api_key' => $apiKey,
            'to' => ltrim($recipient, '+'),
            'from' => $senderId,
            'sms' => $message,
            'type' => 'plain',
            'channel' => (string) config('sms.termii.channel', 'generic'),
        ]);

        $response->throw();

        return ['driver' => 'termii', 'response' => $response->json()];
    }

    private function sendViaAfricasTalking(string $recipient, string $message, string $senderId): array
    {
        $username = (string) config('sms.africastalking.username', '');
        $apiKey = (string) config('sms.africastalking.api_key', '');
        if ($username === '' || $apiKey === '') {
            throw new RuntimeException('Africa\'s Talking credentials are missing.');
        }

        $baseUrl = rtrim((string) config('sms.africastalking.base_url', 'https://api.africastalking.com'), '/');
        $response = Http::timeout(15)
            ->asForm()
            ->acceptJson()
            ->withHeaders(['apiKey' => $apiKey])
            ->post("{$baseUrl}/version1/messaging", array_filter([
                'username' => $username,
                'to' => $recipient,
                'message' => $message,
                'from' => $senderId ?: null,
            ]));

        $response->throw();

        return ['driver' => 'africastalking', 'response' => $response->json()];
    }

    private function sendViaTwilio(string $recipient, string $message): array
    {
        $sid = (string) config('sms.twilio.sid', '');
        $token = (string) config('sms.twilio.token', '');
        $from = (string) config('sms.twilio.from', '');
        if ($sid === '' || $token === '' || $from === '') {
            throw new RuntimeException('Twilio SMS credentials are missing.');
        }

        $response = Http::timeout(15)
            ->asForm()
            ->withBasicAuth($sid, $token)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $recipient,
                'From' => $from,
                'Body' => $message,
            ]);

        $response->throw();

        return ['driver' => 'twilio', 'response' => $response->json()];
    }
}
