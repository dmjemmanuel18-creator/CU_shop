<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SellerSubscriptionLifecycleService
{
    public const GRACE_DAYS = 7;

    public const BASIC_DESIGN_DEFAULTS = [
        'background_color' => '#F8FAFC',
        'surface_color' => '#FFFFFF',
        'text_color' => '#0F172A',
        'muted_text_color' => '#64748B',
        'border_color' => '#E2E8F0',
        'banner_style' => 'emerald',
        'layout_style' => 'grid',
        'layout_config' => null,
        'announcement_banner' => null,
    ];

    /**
     * Transition an overdue Pro or Basic subscription into the 7-day Basic grace period,
     * archiving any custom Store Editor designs while preserving logos, banners, images, and accent color.
     */
    public function enterGracePeriod(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $previousTier = $user->seller_tier === 'paid'
                ? 'paid'
                : ($user->previous_seller_tier === 'paid' ? 'paid' : 'basic');

            $graceEndsAt = now()->addDays(self::GRACE_DAYS);

            foreach ($user->stores()->where('is_demo', false)->get() as $store) {
                $this->archiveAndRevertStoreToBasic($store);
                $store->update([
                    'billing_tier' => 'basic',
                    'locked_at' => null,
                    'is_active' => $store->status === 'active' && $store->suspended_at === null ? true : $store->is_active,
                ]);
            }

            $user->previous_seller_tier = $previousTier;
            $user->seller_tier = 'basic';
            $user->paystack_subscription_status = 'grace_period';
            $user->paystack_subscription_next_payment_at = null;
            $user->paystack_pending_plan_reference = null;
            $user->subscription_grace_ends_at = $graceEndsAt;
            $user->seller_plan_selected = false;
            $user->save();

            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'subscription_grace_warning',
                'title' => 'Missed payment - 7-day Basic grace period active',
                'body' => sprintf(
                    'Your %s subscription payment window passed. Custom Store Editor styling has been archived and your shop is temporarily on Basic until %s. Renew within 7 days to avoid losing shop access.',
                    $previousTier === 'paid' ? 'Pro' : 'Basic',
                    $graceEndsAt->format('M j, Y'),
                ),
                'action_url' => '/seller-plan?from=seller-admin',
            ]);
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Lock all shops for a seller whose 7-day grace window has ended (or who explicitly declined renewal),
     * hiding the storefront from buyers while keeping all active products purchasable as individual items.
     */
    public function lockSellerShops(User $user, string $status = 'expired'): void
    {
        DB::transaction(function () use ($user, $status): void {
            foreach ($user->stores()->where('is_demo', false)->get() as $store) {
                $this->archiveAndRevertStoreToBasic($store);

                foreach ($store->products()->get() as $product) {
                    $updates = [];
                    if ($product->user_id === null) {
                        $updates['user_id'] = $user->id;
                    }
                    if (Product::whereKeyNot($product->id)->where('slug', $product->slug)->exists()) {
                        $updates['slug'] = $product->slug . '-' . $product->id;
                    }
                    if ($updates !== []) {
                        $product->update($updates);
                    }
                }

                $store->update([
                    'billing_tier' => 'basic',
                    'locked_at' => $store->locked_at ?? now(),
                ]);
            }

            $user->seller_tier = 'none';
            $user->paystack_subscription_status = $status;
            $user->paystack_subscription_next_payment_at = null;
            $user->paystack_pending_plan_reference = null;
            $user->subscription_grace_ends_at = null;
            $user->seller_plan_selected = false;
            $user->save();

            if ($status === 'expired' && $user->stores()->where('is_demo', false)->exists()) {
                UserNotification::create([
                    'user_id' => $user->id,
                    'type' => 'shop_locked',
                    'title' => 'Your shop is now locked - items remain live individually',
                    'body' => 'Your 7-day subscription grace period ended. Your storefront is hidden from buyers, while your active products remain purchasable as individual listings. Renew anytime to unlock your shop and restore saved styling.',
                    'action_url' => '/seller-plan?from=seller-admin',
                ]);
            }
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Activate or renew a Basic or Pro subscription, unlocking any locked stores
     * and restoring archived Pro Store Editor customizations when activating Pro.
     */
    public function activatePlan(
        User $user,
        string $tier,
        ?string $subscriptionCode = null,
        ?Carbon $nextPaymentAt = null,
    ): void {
        $normalizedTier = $tier === 'paid' || $tier === 'pro' ? 'paid' : 'basic';

        DB::transaction(function () use ($user, $normalizedTier, $subscriptionCode, $nextPaymentAt): void {
            if ($subscriptionCode !== null && $subscriptionCode !== '') {
                $user->paystack_subscription_code = $subscriptionCode;
            }

            $user->paystack_subscription_status = 'active';
            $user->paystack_subscription_next_payment_at = $nextPaymentAt ?? now()->addMonth();
            $user->paystack_pending_plan_reference = null;
            $user->subscription_grace_ends_at = null;
            $user->previous_seller_tier = null;
            $user->seller_plan_selected = true;
            $user->seller_tier = $normalizedTier;
            if ((int) ($user->next_subscription_discount_percent ?? 0) > 0) {
                $user->next_subscription_discount_percent = 0;
            }
            $user->save();

            foreach ($user->stores()->where('is_demo', false)->get() as $store) {
                if ($normalizedTier === 'paid') {
                    $this->restoreStoreProDesign($store);
                } else {
                    $this->archiveAndRevertStoreToBasic($store);
                    $store->update([
                        'billing_tier' => 'basic',
                        'locked_at' => null,
                        'is_active' => $store->status === 'active' && $store->suspended_at === null ? true : $store->is_active,
                    ]);
                }
            }
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Transition an overdue Direct Plus subscription into its 7-day grace period,
     * keeping Plus benefits active temporarily with an urgent warning notification.
     */
    public function enterDirectGracePeriod(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $graceEndsAt = now()->addDays(self::GRACE_DAYS);

            $user->direct_tier = 'plus';
            $user->direct_paystack_subscription_status = 'grace_period';
            $user->direct_paystack_subscription_next_payment_at = null;
            $user->direct_paystack_pending_plan_reference = null;
            $user->direct_subscription_grace_ends_at = $graceEndsAt;
            $user->save();

            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'direct_subscription_grace_warning',
                'title' => 'Missed Direct Plus payment - 7-day grace period active',
                'body' => sprintf(
                    'Your Direct Plus payment window passed. Your unlimited listings, lower commission, and verified badge stay active until %s. Renew within 7 days to avoid reverting to Direct Free.',
                    $graceEndsAt->format('M j, Y'),
                ),
                'action_url' => '/seller-plan?mode=direct&from=sell',
            ]);
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Revert an expired Direct Plus seller back to Direct Free after the 7-day grace period ends.
     * Existing listings remain live, new listings past the Free cap are blocked, and any verified badge
     * is paused (while keeping direct_verified_at so renewal restores it automatically).
     */
    public function expireDirectPlusToFree(User $user, string $status = 'expired'): void
    {
        DB::transaction(function () use ($user, $status): void {
            $wasVerified = $user->direct_verification_status === 'verified';

            $user->direct_tier = 'free';
            $user->direct_paystack_subscription_status = $status;
            $user->direct_paystack_subscription_next_payment_at = null;
            $user->direct_paystack_pending_plan_reference = null;
            $user->direct_subscription_grace_ends_at = null;
            if ((int) ($user->next_subscription_discount_percent ?? 0) > 0) {
                $user->next_subscription_discount_percent = 0;
            }
            if ($wasVerified) {
                $user->direct_verification_status = 'pending';
                $user->direct_verification_note = 'Verified badge paused while Direct Plus is inactive. Renew Direct Plus to restore it automatically.';
            }
            $user->save();

            if ($status === 'expired') {
                UserNotification::create([
                    'user_id' => $user->id,
                    'type' => 'direct_plan_expired',
                    'title' => 'Direct Plus expired - reverted to Direct Free',
                    'body' => 'Your 7-day Direct Plus grace period ended. Your existing listings remain live, Paystack orders now use the Direct Free commission rate, and any verified badge is paused until you renew Direct Plus.',
                    'action_url' => '/seller-plan?mode=direct&from=sell',
                ]);
            }
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Activate or renew a Direct Plus subscription, clearing grace period and restoring any paused verified badge.
     */
    public function activateDirectPlusPlan(
        User $user,
        ?string $subscriptionCode = null,
        ?Carbon $nextPaymentAt = null,
    ): void {
        DB::transaction(function () use ($user, $subscriptionCode, $nextPaymentAt): void {
            if ($subscriptionCode !== null && $subscriptionCode !== '') {
                $user->direct_paystack_subscription_code = $subscriptionCode;
            }

            $user->direct_tier = 'plus';
            $user->direct_paystack_subscription_status = 'active';
            $user->direct_paystack_subscription_next_payment_at = $nextPaymentAt ?? now()->addMonth();
            $user->direct_paystack_pending_plan_reference = null;
            $user->direct_subscription_grace_ends_at = null;
            if ((int) ($user->next_subscription_discount_percent ?? 0) > 0) {
                $user->next_subscription_discount_percent = 0;
            }

            if ($user->direct_verified_at !== null && $user->direct_verification_status !== 'rejected' && ! $user->isDirectVerificationExpired()) {
                $user->direct_verification_status = 'verified';
                $user->direct_verification_note = 'Verified Campus Direct Seller.';
            }

            $user->save();
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Process scheduled expirations:
     * 1) Move newly overdue active/non_renewing shop plans into their 7-day Basic grace period.
     * 2) Lock shops whose 7-day grace period has elapsed.
     * 3) Move newly overdue active/non_renewing Direct Plus plans into their 7-day grace period.
     * 4) Revert Direct Plus accounts whose 7-day grace period has elapsed back to Direct Free.
     * 5) Expire shop and direct seller verifications whose 1-year validity has elapsed.
     * 6) Send 30-day and 7-day verification expiry reminders.
     *
     * @return array{grace_started: int, shops_locked: int, direct_grace_started: int, direct_reverted: int, verifications_expired: int, direct_verifications_expired: int, verification_reminders_sent: int}
     */
    public function processExpirations(): array
    {
        $graceStarted = 0;
        $shopsLocked = 0;
        $directGraceStarted = 0;
        $directReverted = 0;
        $verificationsExpired = 0;
        $directVerificationsExpired = 0;
        $verificationRemindersSent = 0;

        User::query()
            ->whereIn('seller_tier', ['basic', 'paid'])
            ->whereIn('paystack_subscription_status', ['active', 'non_renewing'])
            ->whereNotNull('paystack_subscription_next_payment_at')
            ->where('paystack_subscription_next_payment_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$graceStarted): void {
                foreach ($users as $user) {
                    $this->enterGracePeriod($user);
                    $graceStarted++;
                }
            });

        User::query()
            ->where('paystack_subscription_status', 'grace_period')
            ->whereNotNull('subscription_grace_ends_at')
            ->where('subscription_grace_ends_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$shopsLocked): void {
                foreach ($users as $user) {
                    $this->lockSellerShops($user, 'expired');
                    $shopsLocked++;
                }
            });

        User::query()
            ->where('direct_tier', 'plus')
            ->whereIn('direct_paystack_subscription_status', ['active', 'non_renewing'])
            ->whereNotNull('direct_paystack_subscription_next_payment_at')
            ->where('direct_paystack_subscription_next_payment_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$directGraceStarted): void {
                foreach ($users as $user) {
                    $this->enterDirectGracePeriod($user);
                    $directGraceStarted++;
                }
            });

        User::query()
            ->where('direct_paystack_subscription_status', 'grace_period')
            ->whereNotNull('direct_subscription_grace_ends_at')
            ->where('direct_subscription_grace_ends_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$directReverted): void {
                foreach ($users as $user) {
                    $this->expireDirectPlusToFree($user, 'expired');
                    $directReverted++;
                }
            });

        $notifications = app(NotificationDispatcher::class);

        Store::query()
            ->where('verification_status', 'verified')
            ->whereNotNull('verification_expires_at')
            ->where('verification_expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($stores) use (&$verificationsExpired, $notifications): void {
                foreach ($stores as $store) {
                    $expiredOn = $store->verification_expires_at?->format('M j, Y') ?? now()->format('M j, Y');
                    $note = "Your 1-year verification expired on {$expiredOn}. Re-verify to restore your Verified badge.";
                    $store->update([
                        'verification_status' => 'expired',
                        'verification_note' => $note,
                    ]);
                    $notifications->notifyStoreVerificationStatus($store, 'expired', $note);
                    $verificationsExpired++;
                }
            });

        User::query()
            ->where('direct_verification_status', 'verified')
            ->whereNotNull('direct_verification_expires_at')
            ->where('direct_verification_expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$directVerificationsExpired, $notifications): void {
                foreach ($users as $user) {
                    $expiredOn = $user->direct_verification_expires_at?->format('M j, Y') ?? now()->format('M j, Y');
                    $note = "Your 1-year verification expired on {$expiredOn}. Re-verify to restore your Verified badge.";
                    $user->forceFill([
                        'direct_verification_status' => 'expired',
                        'direct_verification_note' => $note,
                    ])->save();
                    $notifications->notifyDirectVerificationStatus($user, 'expired', $note);
                    $directVerificationsExpired++;
                }
            });

        // 30-day & 7-day verification expiry warnings (disjoint windows, idempotent via reminder timestamp columns)
        $now = now();
        $sevenDaysOut = $now->copy()->addDays(7);
        $thirtyDaysOut = $now->copy()->addDays(30);

        Store::query()
            ->where('verification_status', 'verified')
            ->whereNotNull('verification_expires_at')
            ->where('verification_expires_at', '>', $now)
            ->where('verification_expires_at', '<=', $sevenDaysOut)
            ->whereNull('verification_reminder_7d_sent_at')
            ->orderBy('id')
            ->chunkById(100, function ($stores) use ($notifications, &$verificationRemindersSent): void {
                foreach ($stores as $store) {
                    $daysLeft = max(1, (int) now()->diffInDays($store->verification_expires_at, false));
                    $notifications->notifyStoreVerificationExpiringSoon($store, min(7, $daysLeft));
                    $store->forceFill([
                        'verification_reminder_7d_sent_at' => now(),
                        'verification_reminder_30d_sent_at' => $store->verification_reminder_30d_sent_at ?? now(),
                    ])->save();
                    $verificationRemindersSent++;
                }
            });

        Store::query()
            ->where('verification_status', 'verified')
            ->whereNotNull('verification_expires_at')
            ->where('verification_expires_at', '>', $sevenDaysOut)
            ->where('verification_expires_at', '<=', $thirtyDaysOut)
            ->whereNull('verification_reminder_30d_sent_at')
            ->orderBy('id')
            ->chunkById(100, function ($stores) use ($notifications, &$verificationRemindersSent): void {
                foreach ($stores as $store) {
                    $daysLeft = max(1, (int) now()->diffInDays($store->verification_expires_at, false));
                    $notifications->notifyStoreVerificationExpiringSoon($store, min(30, $daysLeft));
                    $store->forceFill(['verification_reminder_30d_sent_at' => now()])->save();
                    $verificationRemindersSent++;
                }
            });

        User::query()
            ->where('direct_verification_status', 'verified')
            ->whereNotNull('direct_verification_expires_at')
            ->where('direct_verification_expires_at', '>', $now)
            ->where('direct_verification_expires_at', '<=', $sevenDaysOut)
            ->whereNull('direct_verification_reminder_7d_sent_at')
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($notifications, &$verificationRemindersSent): void {
                foreach ($users as $user) {
                    $daysLeft = max(1, (int) now()->diffInDays($user->direct_verification_expires_at, false));
                    $notifications->notifyDirectVerificationExpiringSoon($user, min(7, $daysLeft));
                    $user->forceFill([
                        'direct_verification_reminder_7d_sent_at' => now(),
                        'direct_verification_reminder_30d_sent_at' => $user->direct_verification_reminder_30d_sent_at ?? now(),
                    ])->save();
                    $verificationRemindersSent++;
                }
            });

        User::query()
            ->where('direct_verification_status', 'verified')
            ->whereNotNull('direct_verification_expires_at')
            ->where('direct_verification_expires_at', '>', $sevenDaysOut)
            ->where('direct_verification_expires_at', '<=', $thirtyDaysOut)
            ->whereNull('direct_verification_reminder_30d_sent_at')
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($notifications, &$verificationRemindersSent): void {
                foreach ($users as $user) {
                    $daysLeft = max(1, (int) now()->diffInDays($user->direct_verification_expires_at, false));
                    $notifications->notifyDirectVerificationExpiringSoon($user, min(30, $daysLeft));
                    $user->forceFill(['direct_verification_reminder_30d_sent_at' => now()])->save();
                    $verificationRemindersSent++;
                }
            });

        $expiredPromosCleared = Product::query()
            ->whereNotNull('promo_ends_at')
            ->where('promo_ends_at', '<=', $now)
            ->update([
                'promo_tag' => null,
                'promo_price' => null,
                'promo_starts_at' => null,
                'promo_ends_at' => null,
            ]);

        $trialSummary = app(FreeTrialService::class)->processLifecycle();

        return [
            'grace_started' => $graceStarted,
            'shops_locked' => $shopsLocked,
            'direct_grace_started' => $directGraceStarted,
            'direct_reverted' => $directReverted,
            'verifications_expired' => $verificationsExpired,
            'direct_verifications_expired' => $directVerificationsExpired,
            'verification_reminders_sent' => $verificationRemindersSent,
            'expired_promos_cleared' => $expiredPromosCleared,
            ...$trialSummary,
        ];
    }

    /**
     * Snapshot any custom Pro Store Editor design fields (without overwriting an existing Pro snapshot)
     * and revert the store's live editor fields to Basic defaults while keeping logos, banners, images, and accent_color intact.
     */
    public function archiveAndRevertStoreToBasic(Store $store): void
    {
        $promoTags = $store->products()
            ->whereNotNull('promo_tag')
            ->where('promo_tag', '!=', '')
            ->pluck('promo_tag', 'id')
            ->all();

        $hasProCustomizations = $store->billing_tier === 'paid'
            || $store->layout_config !== null
            || filled($store->announcement_banner)
            || $promoTags !== []
            || strtoupper((string) $store->background_color) !== '#F8FAFC'
            || strtoupper((string) $store->surface_color) !== '#FFFFFF'
            || strtoupper((string) $store->text_color) !== '#0F172A'
            || strtoupper((string) $store->muted_text_color) !== '#64748B'
            || strtoupper((string) $store->border_color) !== '#E2E8F0'
            || ($store->banner_style && $store->banner_style !== 'emerald')
            || ($store->layout_style && $store->layout_style !== 'grid')
            || $store->verification_status === 'verified';

        $archived = $store->archived_pro_design;
        if (! is_array($archived) && $hasProCustomizations) {
            $archived = [
                'background_color' => $store->background_color,
                'surface_color' => $store->surface_color,
                'text_color' => $store->text_color,
                'muted_text_color' => $store->muted_text_color,
                'border_color' => $store->border_color,
                'banner_style' => $store->banner_style,
                'layout_style' => $store->layout_style,
                'layout_config' => $store->layout_config,
                'announcement_banner' => $store->announcement_banner,
                'verification_status' => $store->verification_status,
                'promo_tags' => $promoTags,
            ];
        }

        $store->update(array_merge(self::BASIC_DESIGN_DEFAULTS, [
            'billing_tier' => 'basic',
            'verification_status' => $store->verification_status === 'verified' ? 'pending' : $store->verification_status,
            'archived_pro_design' => $archived,
        ]));

        if ($promoTags !== []) {
            $store->products()->update(['promo_tag' => null]);
        }
    }

    private function restoreStoreProDesign(Store $store): void
    {
        $archived = $store->archived_pro_design;
        $restoredFields = [
            'billing_tier' => 'paid',
            'locked_at' => null,
            'is_active' => $store->status === 'active' && $store->suspended_at === null ? true : $store->is_active,
        ];

        if (is_array($archived)) {
            foreach ([
                'background_color',
                'surface_color',
                'text_color',
                'muted_text_color',
                'border_color',
                'banner_style',
                'layout_style',
                'layout_config',
                'announcement_banner',
            ] as $field) {
                if (array_key_exists($field, $archived)) {
                    $restoredFields[$field] = $archived[$field];
                }
            }

            if (($archived['verification_status'] ?? null) === 'verified'
                && $store->verification_status !== 'rejected'
                && ! $store->isVerificationExpired()) {
                $restoredFields['verification_status'] = 'verified';
            }

            $promoTags = $archived['promo_tags'] ?? [];
            if (is_array($promoTags)) {
                foreach ($promoTags as $productId => $tag) {
                    if (is_string($tag) && $tag !== '') {
                        $store->products()
                            ->whereKey((int) $productId)
                            ->whereNull('promo_tag')
                            ->update(['promo_tag' => $tag]);
                    }
                }
            }

            $restoredFields['archived_pro_design'] = null;
        }

        $store->update($restoredFields);
    }

    private function refreshAuthenticatedUser(User $user): void
    {
        if (Auth::user()?->is($user)) {
            Auth::setUser($user->fresh());
        }
    }
}
