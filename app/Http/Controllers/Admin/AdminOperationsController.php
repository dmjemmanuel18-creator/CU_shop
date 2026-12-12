<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminOperationsController extends Controller
{
    public function index(): Response
    {
        $subscriptions = User::query()
            ->where('role', 'vendor')
            ->where(function ($query): void {
                $query->whereIn('seller_tier', ['basic', 'paid'])
                    ->orWhereNotNull('paystack_subscription_status');
            })
            ->latest('updated_at')
            ->take(40)
            ->get()
            ->map(fn (User $vendor) => [
                'id' => (int) $vendor->id,
                'name' => $vendor->name,
                'email' => $vendor->email,
                'sellerTier' => $vendor->seller_tier,
                'subscriptionStatus' => $vendor->paystack_subscription_status,
                'nextPaymentAt' => $vendor->paystack_subscription_next_payment_at?->toIso8601String(),
            ])->values();

        $notifications = NotificationLog::query()
            ->latest()
            ->take(50)
            ->get()
            ->map(fn (NotificationLog $log) => [
                'id' => (int) $log->id,
                'recipient' => $log->recipient,
                'channel' => $log->channel,
                'eventType' => $log->event_type,
                'subject' => $log->subject,
                'status' => $log->status,
                'errorMessage' => $log->error_message,
                'attempts' => (int) $log->attempts,
                'sentAt' => $log->sent_at?->toIso8601String(),
                'createdAt' => $log->created_at?->toIso8601String(),
            ])->values();

        return Inertia::render('Admin/Operations', [
            'badges' => AdminContext::badges(),
            'subscriptions' => $subscriptions,
            'notifications' => $notifications,
        ]);
    }

    public function retryNotification(
        Request $request,
        NotificationLog $notificationLog,
        NotificationDispatcher $dispatcher,
        AuditLogger $audit,
    ): RedirectResponse {
        $before = ['status' => $notificationLog->status, 'attempts' => (int) $notificationLog->attempts];
        $updated = $dispatcher->retry($notificationLog);

        $audit->log(
            actor: $request->user(),
            action: 'notification.retried',
            targetType: 'notification_log',
            targetId: (int) $notificationLog->id,
            reason: 'Manual notification retry from operations console',
            before: $before,
            after: ['status' => $updated->status, 'attempts' => (int) $updated->attempts],
            request: $request,
        );

        return back()->with('status', "Notification #{$notificationLog->id} status: {$updated->status}.");
    }

    public function auditLogs(Request $request): Response
    {
        $action = trim((string) $request->query('action', ''));
        $query = AdminAuditLog::query()->with('actor:id,name,email')->latest('id');

        if ($action !== '') {
            $query->where('action', 'like', "%{$action}%");
        }

        $logs = $query->paginate(30)->withQueryString()->through(fn (AdminAuditLog $log) => [
            'id' => (int) $log->id,
            'action' => $log->action,
            'targetType' => $log->target_type,
            'targetId' => (int) $log->target_id,
            'reason' => $log->reason,
            'beforeState' => $log->before_state,
            'afterState' => $log->after_state,
            'ipAddress' => $log->ip_address,
            'actorName' => $log->actor?->name ?? 'System',
            'actorEmail' => $log->actor?->email ?? '',
            'createdAt' => $log->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/AuditLogs', [
            'badges' => AdminContext::badges(),
            'logs' => $logs,
            'actionFilter' => $action,
        ]);
    }
}
