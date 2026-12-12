<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class MessengerGateway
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

    public function sendWhatsApp(string $phone, string $message): array
    {
        $recipient = $this->normalizePhone($phone);
        $driver = strtolower((string) config('messaging.driver', 'log'));

        if ($driver === 'log') {
            Log::info('WhatsApp notification dispatched via log driver', [
                'to' => $recipient,
                'message' => $message,
            ]);

            return ['channel' => 'whatsapp', 'driver' => 'log', 'to' => $recipient];
        }

        if (! config('messaging.whatsapp.enabled')) {
            throw new RuntimeException('WhatsApp messaging is disabled.');
        }

        $token = (string) config('messaging.whatsapp.access_token', '');
        $phoneNumberId = (string) config('messaging.whatsapp.phone_number_id', '');
        if ($token === '' || $phoneNumberId === '') {
            throw new RuntimeException('WhatsApp Cloud API credentials are missing.');
        }

        $baseUrl = rtrim((string) config('messaging.whatsapp.base_url', 'https://graph.facebook.com'), '/');
        $version = trim((string) config('messaging.whatsapp.api_version', 'v21.0'), '/');

        $response = Http::timeout(15)
            ->withToken($token)
            ->acceptJson()
            ->post("{$baseUrl}/{$version}/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => ltrim($recipient, '+'),
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $message,
                ],
            ]);

        $response->throw();

        return ['channel' => 'whatsapp', 'driver' => 'live', 'to' => $recipient, 'response' => $response->json()];
    }

    public function sendTelegram(string $chatId, string $message): array
    {
        $target = trim($chatId);
        if ($target === '') {
            throw new RuntimeException('Telegram chat ID is empty.');
        }

        $driver = strtolower((string) config('messaging.driver', 'log'));
        if ($driver === 'log') {
            Log::info('Telegram notification dispatched via log driver', [
                'chat_id' => $target,
                'message' => $message,
            ]);

            return ['channel' => 'telegram', 'driver' => 'log', 'chat_id' => $target];
        }

        if (! config('messaging.telegram.enabled')) {
            throw new RuntimeException('Telegram messaging is disabled.');
        }

        $botToken = (string) config('messaging.telegram.bot_token', '');
        if ($botToken === '') {
            throw new RuntimeException('Telegram bot token is missing.');
        }

        $baseUrl = rtrim((string) config('messaging.telegram.base_url', 'https://api.telegram.org'), '/');
        $response = Http::timeout(15)
            ->acceptJson()
            ->post("{$baseUrl}/bot{$botToken}/sendMessage", [
                'chat_id' => $target,
                'text' => $message,
                'disable_web_page_preview' => true,
            ]);

        $response->throw();

        return ['channel' => 'telegram', 'driver' => 'live', 'chat_id' => $target, 'response' => $response->json()];
    }
}
