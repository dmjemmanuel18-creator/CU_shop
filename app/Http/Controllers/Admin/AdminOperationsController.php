<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminOperationsController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $tier = trim((string) $request->query('tier', 'all'));
        $subStatus = trim((string) $request->query('sub_status', 'all'));
        $logStatus = trim((string) $request->query('log_status', 'all'));
        $channel = trim((string) $request->query('channel', 'all'));

        $subQuery = User::query()
            ->where('role', 'vendor')
            ->latest('updated_at');

        if ($tier === 'direct_free') {
            $subQuery->where(fn ($q) => $q->whereNull('direct_tier')->orWhere('direct_tier', 'free'));
        } elseif ($tier === 'direct_plus') {
            $subQuery->where('direct_tier', 'plus');
        } elseif (in_array($tier, ['none', 'basic', 'paid'], true)) {
            $subQuery->where('seller_tier', $tier);
        } else {
            $tier = 'all';
        }

        if (in_array($subStatus, ['active', 'non_renewing', 'grace_period', 'cancelled', 'expired'], true)) {
            $subQuery->where(function ($q) use ($subStatus): void {
                $q->where('paystack_subscription_status', $subStatus)
                    ->orWhere('direct_paystack_subscription_status', $subStatus);
            });
        } else {
            $subStatus = 'all';
        }

        if ($search !== '') {
            $subQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $subscriptions = $subQuery
            ->paginate(15, ['*'], 'subs_page')
            ->withQueryString()
            ->through(fn (User $vendor) => [
                'id' => (int) $vendor->id,
                'name' => $vendor->name,
                'email' => $vendor->email,
                'sellerTier' => $vendor->seller_tier,
                'subscriptionStatus' => $vendor->paystack_subscription_status,
                'nextPaymentAt' => $vendor->paystack_subscription_next_payment_at?->toIso8601String(),
                'directTier' => $vendor->effectiveDirectTier(),
                'directSubscriptionStatus' => $vendor->direct_paystack_subscription_status,
                'directNextPaymentAt' => $vendor->direct_paystack_subscription_next_payment_at?->toIso8601String(),
                'directVerified' => $vendor->isDirectVerified(),
            ]);

        $logQuery = NotificationLog::query()->latest();

        if (in_array($logStatus, ['sent', 'failed', 'pending'], true)) {
            $logQuery->where('status', $logStatus);
        } else {
            $logStatus = 'all';
        }

        if (in_array($channel, ['mail', 'whatsapp', 'telegram'], true)) {
            $logQuery->where('channel', $channel);
        } else {
            $channel = 'all';
        }

        if ($search !== '') {
            $logQuery->where(function ($q) use ($search): void {
                $q->where('recipient', 'like', "%{$search}%")
                    ->orWhere('event_type', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%");
            });
        }

        $notifications = $logQuery
            ->paginate(20, ['*'], 'logs_page')
            ->withQueryString()
            ->through(fn (NotificationLog $log) => [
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
            ]);

        return Inertia::render('Admin/Operations', [
            'badges' => AdminContext::badges(),
            'subscriptions' => $subscriptions,
            'notifications' => $notifications,
            'search' => $search,
            'tierFilter' => $tier,
            'subStatusFilter' => $subStatus,
            'logStatusFilter' => $logStatus,
            'channelFilter' => $channel,
            'vendorOptions' => User::query()
                ->where('role', 'vendor')
                ->where('is_suspended', false)
                ->orderBy('name')
                ->limit(150)
                ->get([
                    'id',
                    'name',
                    'email',
                    'seller_tier',
                    'paystack_subscription_status',
                    'paystack_subscription_next_payment_at',
                    'direct_tier',
                    'direct_paystack_subscription_status',
                    'direct_paystack_subscription_next_payment_at',
                    'direct_subscription_grace_ends_at',
                ])
                ->map(fn (User $v) => [
                    'id' => (int) $v->id,
                    'name' => $v->name,
                    'email' => $v->email,
                    'sellerTier' => $v->seller_tier,
                    'subscriptionStatus' => $v->paystack_subscription_status,
                    'nextPaymentAt' => $v->paystack_subscription_next_payment_at?->format('Y-m-d'),
                    'directTier' => $v->direct_tier ?: 'free',
                    'directSubscriptionStatus' => $v->direct_paystack_subscription_status,
                    'directNextPaymentAt' => $v->direct_paystack_subscription_next_payment_at?->format('Y-m-d'),
                ])->values(),
        ]);
    }

    public function updateSubscription(
        Request $request,
        User $user,
        AuditLogger $audit,
        \App\Services\SellerSubscriptionLifecycleService $lifecycle,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'seller_tier' => ['required', Rule::in(['none', 'basic', 'paid'])],
            'subscription_status' => ['nullable', Rule::in(['active', 'non_renewing', 'grace_period', 'cancelled', 'expired'])],
            'next_payment_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $before = [
            'seller_tier' => $user->seller_tier,
            'paystack_subscription_status' => $user->paystack_subscription_status,
            'next_payment_at' => $user->paystack_subscription_next_payment_at?->toDateString(),
        ];

        $tier = $validated['seller_tier'];
        $status = $tier === 'none'
            ? (($validated['subscription_status'] ?? null) ?: 'expired')
            : (($validated['subscription_status'] ?? null) ?: 'active');
        $nextPayment = $tier === 'none'
            ? null
            : (filled($validated['next_payment_at'] ?? null) ? Carbon::parse($validated['next_payment_at'])->endOfDay() : now()->addDays(30));

        if ($tier === 'none' || in_array($status, ['expired', 'cancelled'], true)) {
            $lifecycle->lockSellerShops($user, in_array($status, ['expired', 'cancelled'], true) ? $status : 'expired');
        } elseif ($status === 'grace_period') {
            $lifecycle->enterGracePeriod($user);
            if ($nextPayment !== null) {
                $user->forceFill(['subscription_grace_ends_at' => $nextPayment])->save();
            }
        } else {
            $lifecycle->activatePlan($user, $tier, $user->paystack_subscription_code, $nextPayment);
            if ($status !== 'active') {
                $user->forceFill(['paystack_subscription_status' => $status])->save();
            }
        }

        $user->refresh();

        $audit->log(
            actor: $request->user(),
            action: 'subscription.updated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'] ?? 'Updated seller subscription via admin console.',
            before: $before,
            after: [
                'seller_tier' => $tier,
                'paystack_subscription_status' => $status,
                'next_payment_at' => $nextPayment?->toDateString(),
            ],
            request: $request,
        );

        return back()->with('status', "Subscription for {$user->email} updated ({$tier}).");
    }

    public function updateDirectSubscription(
        Request $request,
        User $user,
        AuditLogger $audit,
        \App\Services\SellerSubscriptionLifecycleService $lifecycle,
    ): RedirectResponse {
        $validated = $request->validate([
            'direct_tier' => ['required', Rule::in(['free', 'plus'])],
            'direct_subscription_status' => ['nullable', Rule::in(['active', 'non_renewing', 'grace_period', 'cancelled', 'expired'])],
            'direct_next_payment_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $before = [
            'direct_tier' => $user->direct_tier ?: 'free',
            'direct_paystack_subscription_status' => $user->direct_paystack_subscription_status,
            'direct_next_payment_at' => $user->direct_paystack_subscription_next_payment_at?->toDateString(),
        ];

        $tier = $validated['direct_tier'];
        $status = $tier === 'free'
            ? (($validated['direct_subscription_status'] ?? null) ?: 'expired')
            : (($validated['direct_subscription_status'] ?? null) ?: 'active');
        $nextPayment = $tier === 'free'
            ? null
            : (filled($validated['direct_next_payment_at'] ?? null) ? Carbon::parse($validated['direct_next_payment_at'])->endOfDay() : now()->addDays(30));

        if ($tier === 'free' || in_array($status, ['expired', 'cancelled'], true)) {
            $lifecycle->expireDirectPlusToFree($user, in_array($status, ['expired', 'cancelled'], true) ? $status : 'expired');
        } elseif ($status === 'grace_period') {
            $lifecycle->enterDirectGracePeriod($user);
            if ($nextPayment !== null) {
                $user->forceFill(['direct_subscription_grace_ends_at' => $nextPayment])->save();
            }
        } else {
            $lifecycle->activateDirectPlusPlan($user, $user->direct_paystack_subscription_code, $nextPayment);
            if ($status !== 'active') {
                $user->forceFill(['direct_paystack_subscription_status' => $status])->save();
            }
        }

        $user->refresh();

        $audit->log(
            actor: $request->user(),
            action: 'direct_subscription.updated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'] ?? 'Updated direct seller subscription via admin console.',
            before: $before,
            after: [
                'direct_tier' => $user->direct_tier,
                'direct_paystack_subscription_status' => $user->direct_paystack_subscription_status,
                'direct_next_payment_at' => $user->direct_paystack_subscription_next_payment_at?->toDateString(),
            ],
            request: $request,
        );

        return back()->with('status', "Direct seller tier for {$user->email} updated ({$user->direct_tier}).");
    }

    public function destroyNotificationLog(Request $request, NotificationLog $notificationLog, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $notificationLog->id;
        $notificationLog->delete();

        $audit->log(
            actor: $request->user(),
            action: 'notification_log.deleted',
            targetType: 'notification_log',
            targetId: $id,
            reason: 'Deleted notification log entry via admin console.',
            request: $request,
        );

        return back()->with('status', "Notification log #{$id} deleted.");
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
