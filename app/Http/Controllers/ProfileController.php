<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Store;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        $orders = $user->orders()
            ->with([
                'store:id,name,slug,status,is_active',
                'items:id,order_id,product_name,quantity',
            ])
            ->latest()
            ->paginate(8)
            ->through(fn (Order $order) => [
                'id' => (int) $order->id,
                'orderNumber' => $order->order_number,
                'storeName' => $order->store?->name ?? 'Campus shop',
                'storeSlug' => $order->store?->slug,
                'storeActive' => (bool) ($order->store?->is_active && $order->store?->status === 'active'),
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'paymentMethod' => $order->payment_method,
                'total' => (float) $order->total,
                'createdAt' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->product_name,
                    'quantity' => (int) $item->quantity,
                ])->values(),
            ]);

        $shops = $user->accessibleStores()
            ->latest()
            ->get(['id', 'name', 'slug', 'status', 'is_active'])
            ->map(fn ($store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'status' => $store->status,
                'isActive' => (bool) $store->is_active,
            ])
            ->values();

        $referralCode = $user->ensureReferralCode();
        $recentReferrals = $user->referralsMade()
            ->with('referredUser:id,name,created_at')
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($ref) => [
                'id' => (int) $ref->id,
                'referredName' => $ref->referredUser?->name ?? 'Campus student',
                'status' => $ref->status,
                'rewardType' => $ref->reward_type,
                'rewardNote' => $ref->reward_note,
                'createdAt' => $ref->created_at?->toIso8601String(),
            ])->values();

        $rewardedCount = $user->referralsMade()->where('status', 'rewarded')->count();

        return Inertia::render('Profile/Show', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'whatsappNumber' => $user->whatsapp_number,
                'telegramHandle' => $user->telegram_handle,
                'snapchatHandle' => $user->snapchat_handle,
                'instagramHandle' => $user->instagram_handle,
                'tiktokHandle' => $user->tiktok_handle,
                'telegramChatId' => $user->telegram_chat_id,
                'studentId' => $user->student_id,
                'role' => $user->role,
                'billingHostel' => $user->billing_hostel,
                'billingRoom' => $user->billing_room,
                'notifyOrderUpdates' => (bool) $user->notify_order_updates,
                'notifySellerOrders' => (bool) $user->notify_seller_orders,
                'notifyLowStock' => (bool) $user->notify_low_stock,
                'notifyWhatsapp' => (bool) ($user->notify_whatsapp ?? true),
                'notifyTelegram' => (bool) ($user->notify_telegram ?? true),
            ],
            'orders' => $orders,
            'shops' => $shops,
            'campusZones' => Store::CAMPUS_ZONES,
            'referral' => [
                'code' => $referralCode,
                'shareUrl' => route('register.show', ['ref' => $referralCode]),
                'totalReferred' => $user->referralsMade()->count(),
                'rewardedCount' => $rewardedCount,
                'maxReferrals' => ReferralService::MAX_REWARDED_REFERRALS,
                'remainingReferrals' => max(0, ReferralService::MAX_REWARDED_REFERRALS - $rewardedCount),
                'isPaidPlanMember' => $user->isPaidPlanMember(),
                'hasActivePromoOrTrial' => $user->hasActivePromoOrTrial(),
                'commissionFreeUntil' => $user->hasActiveCommissionFreeWeek() ? $user->commission_free_until?->toIso8601String() : null,
                'nextSubscriptionDiscountPercent' => $user->effectiveNextSubscriptionDiscountPercent(),
                'referralDiscountCredits' => $user->referralDiscountCreditsCount(),
                'recent' => $recentReferrals,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $normalizedEmail = strtolower(trim((string) $request->input('email', '')));
        $request->merge(['email' => $normalizedEmail]);
        $emailChanged = $normalizedEmail !== strtolower((string) $user->email);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                    $normalized = strtolower(trim((string) $value));
                    if (\App\Models\User::whereRaw('LOWER(email) = ?', [$normalized])->whereKeyNot($user->id)->exists()) {
                        $fail('This email address is already in use by another account.');
                    }
                },
            ],
            'current_password' => $emailChanged ? ['required', 'current_password'] : ['nullable', 'string'],
            'student_id' => ['nullable', 'string', 'max:50', Rule::unique('users', 'student_id')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:80'],
            'snapchat_handle' => ['nullable', 'string', 'max:80'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'tiktok_handle' => ['nullable', 'string', 'max:80'],
        ], [], [
            'student_id' => 'Matric/Reg No.',
            'current_password' => 'current password',
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $normalizedEmail,
            'student_id' => $validated['student_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'whatsapp_number' => array_key_exists('whatsapp_number', $validated) ? (filled($validated['whatsapp_number']) ? trim((string) $validated['whatsapp_number']) : null) : $user->whatsapp_number,
            'telegram_handle' => array_key_exists('telegram_handle', $validated) ? (filled($validated['telegram_handle']) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null) : $user->telegram_handle,
            'snapchat_handle' => array_key_exists('snapchat_handle', $validated) ? (filled($validated['snapchat_handle']) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null) : $user->snapchat_handle,
            'instagram_handle' => array_key_exists('instagram_handle', $validated) ? (filled($validated['instagram_handle']) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null) : $user->instagram_handle,
            'tiktok_handle' => array_key_exists('tiktok_handle', $validated) ? (filled($validated['tiktok_handle']) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null) : $user->tiktok_handle,
        ]);

        if ($emailChanged) {
            $user->forceFill(['email_verified_at' => null])->save();
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }

            return back()->with('status', 'Account details updated. Please verify your new email address using the link we sent.');
        }

        return back()->with('status', 'Account details updated.');
    }

    public function updateBilling(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'billing_hostel' => ['nullable', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
        ]);

        if (filled($validated['billing_room'] ?? null) && blank($validated['billing_hostel'] ?? null)) {
            throw ValidationException::withMessages(['billing_hostel' => 'Choose your hostel or hall before adding a room.']);
        }

        $request->user()->update([
            'billing_hostel' => $validated['billing_hostel'] ?? null,
            'billing_room' => filled($validated['billing_hostel'] ?? null) ? ($validated['billing_room'] ?? null) : null,
        ]);

        return back()->with('status', 'Billing information updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->forceFill([
            'password' => $validated['password'],
        ])->setRememberToken(Str::random(60))->save();
        $request->session()->regenerate();

        return back()->with('status', 'Password updated.');
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'notify_order_updates' => ['boolean'],
            'notify_seller_orders' => ['boolean'],
            'notify_low_stock' => ['boolean'],
            'notify_whatsapp' => ['boolean'],
            'notify_telegram' => ['boolean'],
            'notify_sms' => ['boolean'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64'],
        ]);

        $user = $request->user();
        $user->update([
            'notify_order_updates' => $request->boolean('notify_order_updates'),
            'notify_seller_orders' => $request->boolean('notify_seller_orders'),
            'notify_low_stock' => $request->boolean('notify_low_stock'),
            'notify_whatsapp' => $request->has('notify_whatsapp') ? $request->boolean('notify_whatsapp') : (bool) ($user->notify_whatsapp ?? true),
            'notify_telegram' => $request->has('notify_telegram') ? $request->boolean('notify_telegram') : (bool) ($user->notify_telegram ?? true),
            'notify_sms' => $request->has('notify_sms') ? $request->boolean('notify_sms') : ($request->boolean('notify_whatsapp') || $request->boolean('notify_telegram')),
            'whatsapp_number' => array_key_exists('whatsapp_number', $validated) ? ($validated['whatsapp_number'] ?: null) : $user->whatsapp_number,
            'telegram_chat_id' => array_key_exists('telegram_chat_id', $validated) ? ($validated['telegram_chat_id'] ?: null) : $user->telegram_chat_id,
        ]);

        return back()->with('status', 'Notification preferences saved.');
    }
}
