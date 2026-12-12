<?php

namespace App\Jobs;

use App\Mail\TransactionalMail;
use App\Models\NotificationLog;
use App\Services\Messaging\MessengerGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DeliverNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $notificationLogId,
    ) {}

    public function handle(MessengerGateway $messenger): void
    {
        $log = NotificationLog::find($this->notificationLogId);
        if (! $log || $log->status === 'sent') {
            return;
        }

        $payload = is_array($log->payload) ? $log->payload : [];

        try {
            if ($log->channel === 'whatsapp') {
                $body = (string) ($payload['messageBody'] ?? $log->subject ?? 'Campus Store update');
                $messenger->sendWhatsApp($log->recipient, $body);
            } elseif ($log->channel === 'telegram') {
                $body = (string) ($payload['messageBody'] ?? $log->subject ?? 'Campus Store update');
                $messenger->sendTelegram($log->recipient, $body);
            } else {
                Mail::to($log->recipient)->send(new TransactionalMail(
                    mailSubject: $log->subject ?? 'Campus Store notification',
                    headline: (string) ($payload['headline'] ?? $log->subject ?? 'Notification'),
                    lines: is_array($payload['lines'] ?? null) ? $payload['lines'] : [],
                    actionLabel: $payload['actionLabel'] ?? null,
                    actionUrl: $payload['actionUrl'] ?? null,
                ));
            }

            $log->forceFill([
                'status' => 'sent',
                'error_message' => null,
                'attempts' => $log->attempts + 1,
                'sent_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            report($exception);
            $log->forceFill([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage(), 0, 1000),
                'attempts' => $log->attempts + 1,
            ])->save();
        }
    }
}
