<?php

namespace App\Services;

use App\Models\FreeTrialRedemption;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\StoreThemeCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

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

    public const SHARED_PROFILE_FIELDS = [
        'whatsapp_number',
        'telegram_handle',
        'instagram_handle',
        'snapchat_handle',
        'tiktok_handle',
        'campus_zone',
        'pickup_location',
    ];

    public const SHARED_PAYOUT_FIELDS = [
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'paystack_subaccount_code',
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
                    $graceEndsAt->format('d/m/Y'),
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
        bool $consumeReferralCredit = false,
        bool $consumePromoDiscount = false,
        ?string $authorizationCode = null,
        ?bool $autoRenew = null,
    ): void {
        $normalizedTier = $tier === 'paid' || $tier === 'pro' ? 'paid' : 'basic';

        DB::transaction(function () use (
            $user,
            $normalizedTier,
            $subscriptionCode,
            $nextPaymentAt,
            $consumeReferralCredit,
            $consumePromoDiscount,
            $authorizationCode,
            $autoRenew,
        ): void {
            if ($subscriptionCode !== null && $subscriptionCode !== '') {
                $user->paystack_subscription_code = $subscriptionCode;
            }
            if ($authorizationCode !== null && trim($authorizationCode) !== '') {
                $user->paystack_authorization_code = trim($authorizationCode);
            }
            if ($autoRenew !== null) {
                $user->paystack_auto_renew = $autoRenew;
            } elseif ($subscriptionCode !== null && $subscriptionCode !== '' && ! str_starts_with($subscriptionCode, 'TRIAL-')) {
                $user->paystack_auto_renew = true;
            }

            $user->paystack_subscription_status = 'active';
            $user->paystack_subscription_next_payment_at = $nextPaymentAt ?? now()->addMonth();
            $user->paystack_pending_plan_reference = null;
            $user->subscription_grace_ends_at = null;
            $user->previous_seller_tier = null;
            $user->seller_plan_selected = true;
            $user->seller_tier = $normalizedTier;
            $this->applyConsumedDiscounts($user, $consumeReferralCredit, $consumePromoDiscount, $normalizedTier === 'paid' ? 'pro' : 'basic');
            $user->save();

            foreach ($user->stores()->where('is_demo', false)->get() as $store) {
                $this->syncSharedDetailsFromUserToStore($user, $store);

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
                    $graceEndsAt->format('d/m/Y'),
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
            $archived = is_array($user->archived_direct_features) ? $user->archived_direct_features : [];

            $standalonePreorders = Product::query()
                ->whereNull('store_id')
                ->where('user_id', $user->id)
                ->where(function ($query): void {
                    $query->where('is_preorder', true)->orWhereNotNull('preorder_date');
                })
                ->get();

            if ($standalonePreorders->isNotEmpty()) {
                $existingPreorders = is_array($archived['preorders'] ?? null) ? $archived['preorders'] : [];
                foreach ($standalonePreorders as $product) {
                    if (! array_key_exists((string) $product->id, $existingPreorders) && ! array_key_exists($product->id, $existingPreorders)) {
                        $existingPreorders[$product->id] = [
                            'is_preorder' => (bool) $product->is_preorder,
                            'preorder_date' => $product->preorder_date?->toDateString(),
                        ];
                    }
                    $product->update([
                        'is_preorder' => false,
                        'preorder_date' => null,
                    ]);
                }
                $archived['preorders'] = $existingPreorders;
            }

            if ($wasVerified) {
                $archived['verification_status'] = 'verified';
            }

            $user->direct_tier = 'free';
            $user->direct_paystack_subscription_status = $status;
            $user->direct_paystack_subscription_next_payment_at = null;
            $user->direct_paystack_pending_plan_reference = null;
            $user->direct_subscription_grace_ends_at = null;
            $user->direct_paystack_auto_renew = false;
            $user->archived_direct_features = $archived !== [] ? $archived : null;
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
                    'body' => 'Your 7-day Direct Plus grace period ended. Your existing listings remain live, Paystack orders now use the Direct Free commission rate, and any verified badge or pre-order settings are archived until you renew Direct Plus.',
                    'action_url' => '/seller-plan?mode=direct&from=sell',
                ]);
            }
        });

        $this->refreshAuthenticatedUser($user);
    }

    /**
     * Activate or renew a Direct Plus subscription, carrying over shared contact/payout details
     * from any existing shop and restoring paused verified badges and standalone pre-order settings.
     */
    public function activateDirectPlusPlan(
        User $user,
        ?string $subscriptionCode = null,
        ?Carbon $nextPaymentAt = null,
        bool $consumeReferralCredit = false,
        bool $consumePromoDiscount = false,
        ?string $authorizationCode = null,
        ?bool $autoRenew = null,
    ): void {
        DB::transaction(function () use (
            $user,
            $subscriptionCode,
            $nextPaymentAt,
            $consumeReferralCredit,
            $consumePromoDiscount,
            $authorizationCode,
            $autoRenew,
        ): void {
            $this->syncSharedDetailsFromStoresToUser($user);

            if ($subscriptionCode !== null && $subscriptionCode !== '') {
                $user->direct_paystack_subscription_code = $subscriptionCode;
            }
            if ($authorizationCode !== null && trim($authorizationCode) !== '') {
                $user->paystack_authorization_code = trim($authorizationCode);
            }
            if ($autoRenew !== null) {
                $user->direct_paystack_auto_renew = $autoRenew;
            } elseif ($subscriptionCode !== null && $subscriptionCode !== '' && ! str_starts_with($subscriptionCode, 'TRIAL-')) {
                $user->direct_paystack_auto_renew = true;
            }

            $user->direct_tier = 'plus';
            $user->direct_paystack_subscription_status = 'active';
            $user->direct_paystack_subscription_next_payment_at = $nextPaymentAt ?? now()->addMonth();
            $user->direct_paystack_pending_plan_reference = null;
            $user->direct_subscription_grace_ends_at = null;
            $this->applyConsumedDiscounts($user, $consumeReferralCredit, $consumePromoDiscount, 'direct_plus');

            $archived = $user->archived_direct_features;
            if (is_array($archived)) {
                $preorders = $archived['preorders'] ?? [];
                if (is_array($preorders)) {
                    foreach ($preorders as $productId => $data) {
                        if (! is_array($data)) {
                            continue;
                        }
                        Product::query()
                            ->whereNull('store_id')
                            ->where('user_id', $user->id)
                            ->whereKey((int) $productId)
                            ->where('is_preorder', false)
                            ->whereNull('preorder_date')
                            ->update([
                                'is_preorder' => (bool) ($data['is_preorder'] ?? true),
                                'preorder_date' => $data['preorder_date'] ?? null,
                            ]);
                    }
                }
                $user->archived_direct_features = null;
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
        $autoRenewed = 0;
        $verificationsExpired = 0;
        $directVerificationsExpired = 0;
        $verificationRemindersSent = 0;

        // 0) Safety net: pause full-price Paystack subscriptions due within 36h if user has queued referral credits.
        $referrals = app(ReferralService::class);
        $upcomingCutoff = now()->addHours(36);
        User::query()
            ->where('referral_discount_credits', '>', 0)
            ->where(function ($query) use ($upcomingCutoff): void {
                $query->where(function ($q) use ($upcomingCutoff): void {
                    $q->whereIn('seller_tier', ['basic', 'paid'])
                        ->where('paystack_subscription_status', 'active')
                        ->whereNotNull('paystack_subscription_next_payment_at')
                        ->where('paystack_subscription_next_payment_at', '<=', $upcomingCutoff);
                })->orWhere(function ($q) use ($upcomingCutoff): void {
                    $q->where('direct_tier', 'plus')
                        ->where('direct_paystack_subscription_status', 'active')
                        ->whereNotNull('direct_paystack_subscription_next_payment_at')
                        ->where('direct_paystack_subscription_next_payment_at', '<=', $upcomingCutoff);
                });
            })
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($referrals): void {
                foreach ($users as $user) {
                    $referrals->prepareAutoRenewalForReferralCredit($user);
                }
            });

        // 0b) Attempt automated renewal via saved reusable card authorization for due auto-renewing plans
        // (charging 50% off automatically while referral_discount_credits > 0).
        $autoRenewed += $this->processDueAutoRenewals();

        $retryCutoff = now()->subHours(6);

        User::query()
            ->whereIn('seller_tier', ['basic', 'paid'])
            ->whereIn('paystack_subscription_status', ['active', 'non_renewing'])
            ->whereNotNull('paystack_subscription_next_payment_at')
            ->where('paystack_subscription_next_payment_at', '<=', now())
            ->where(function ($query) use ($retryCutoff): void {
                // Allow a 6-hour retry window for transient Paystack outages on reusable auto-renewals.
                $query->where('paystack_auto_renew', false)
                    ->orWhereNull('paystack_authorization_code')
                    ->orWhere('paystack_subscription_status', 'non_renewing')
                    ->orWhere('paystack_subscription_next_payment_at', '<=', $retryCutoff);
            })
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
            ->where(function ($query) use ($retryCutoff): void {
                $query->where('direct_paystack_auto_renew', false)
                    ->orWhereNull('paystack_authorization_code')
                    ->orWhere('direct_paystack_subscription_status', 'non_renewing')
                    ->orWhere('direct_paystack_subscription_next_payment_at', '<=', $retryCutoff);
            })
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
                    $expiredOn = $store->verification_expires_at?->format('d/m/Y') ?? now()->format('d/m/Y');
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
                    $expiredOn = $user->direct_verification_expires_at?->format('d/m/Y') ?? now()->format('d/m/Y');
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
            'auto_renewed' => $autoRenewed,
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
     * Charge due auto-renewing Shop and Direct Plus subscriptions using a saved reusable Paystack authorization.
     * Applies 1 queued referral reward credit (50% off) automatically per due renewal cycle.
     */
    public function processDueAutoRenewals(): int
    {
        $paystack = app(PaystackService::class);
        if (! $paystack->isConfigured()) {
            return 0;
        }

        $renewed = 0;

        // Shop subscriptions due for automated renewal
        User::query()
            ->whereIn('seller_tier', ['basic', 'paid'])
            ->where('paystack_subscription_status', 'active')
            ->where('paystack_auto_renew', true)
            ->whereNotNull('paystack_authorization_code')
            ->whereNotNull('paystack_subscription_next_payment_at')
            ->where('paystack_subscription_next_payment_at', '<=', now())
            ->orderBy('id')
            ->chunkById(50, function ($users) use ($paystack, &$renewed): void {
                foreach ($users as $user) {
                    $code = (string) ($user->paystack_subscription_code ?? '');
                    if (str_starts_with($code, 'TRIAL-')) {
                        continue;
                    }
                    if ($this->attemptAutoRenew($user, $paystack, 'shop')) {
                        $renewed++;
                    }
                }
            });

        // Direct Plus subscriptions due for automated renewal
        User::query()
            ->where('direct_tier', 'plus')
            ->where('direct_paystack_subscription_status', 'active')
            ->where('direct_paystack_auto_renew', true)
            ->whereNotNull('paystack_authorization_code')
            ->whereNotNull('direct_paystack_subscription_next_payment_at')
            ->where('direct_paystack_subscription_next_payment_at', '<=', now())
            ->orderBy('id')
            ->chunkById(50, function ($users) use ($paystack, &$renewed): void {
                foreach ($users as $user) {
                    $code = (string) ($user->direct_paystack_subscription_code ?? '');
                    if (str_starts_with($code, 'TRIAL-')) {
                        continue;
                    }
                    if ($this->attemptAutoRenew($user, $paystack, 'direct')) {
                        $renewed++;
                    }
                }
            });

        return $renewed;
    }

    private function attemptAutoRenew(User $user, PaystackService $paystack, string $scope): bool
    {
        $planKey = $scope === 'direct'
            ? 'direct_plus'
            : ($user->seller_tier === 'paid' ? 'pro' : 'basic');
        $planLabel = match ($planKey) {
            'pro' => 'Shop Pro',
            'basic' => 'Shop Basic',
            default => 'Direct Plus',
        };
        $useReferral = $user->hasReferralDiscountCredits();
        $promoDiscount = $useReferral ? 0 : $user->nonReferralPromoDiscountPercent($planKey);
        $discountPercent = $useReferral ? 50 : $promoDiscount;

        $prefix = match ($planKey) {
            'pro' => 'CS-PRO-AUTO-',
            'basic' => 'CS-BASIC-AUTO-',
            default => 'CS-DPLUS-AUTO-',
        };
        $reference = $prefix . strtoupper(Str::random(18));

        // Persist the pending reference before charging so webhook charge.success can reconcile timeouts.
        $pendingColumn = $scope === 'direct'
            ? 'direct_paystack_pending_plan_reference'
            : 'paystack_pending_plan_reference';
        $user->forceFill([$pendingColumn => $reference])->save();

        try {
            $charge = $paystack->chargeAuthorization(
                $user,
                $planKey,
                $reference,
                $discountPercent,
                [
                    'referral_credit_used' => $useReferral ? true : null,
                    'promo_code_discount_used' => (! $useReferral && $promoDiscount > 0) ? true : null,
                ],
            );

            if (($charge['status'] ?? null) !== 'success') {
                return false;
            }

            $nextDate = now()->addMonth();
            $auth = is_array($charge['authorization'] ?? null) ? $charge['authorization'] : [];
            $authCode = ((bool) ($auth['reusable'] ?? false) && is_string($auth['authorization_code'] ?? null))
                ? trim($auth['authorization_code'])
                : null;

            if ($scope === 'direct') {
                $this->activateDirectPlusPlan(
                    $user,
                    'REF-AUTO-' . $user->id . '-' . now()->timestamp,
                    $nextDate,
                    consumeReferralCredit: $useReferral,
                    consumePromoDiscount: ! $useReferral && $promoDiscount > 0,
                    authorizationCode: $authCode,
                    autoRenew: true,
                );
            } else {
                $this->activatePlan(
                    $user,
                    $planKey === 'pro' ? 'paid' : 'basic',
                    'REF-AUTO-' . $user->id . '-' . now()->timestamp,
                    $nextDate,
                    consumeReferralCredit: $useReferral,
                    consumePromoDiscount: ! $useReferral && $promoDiscount > 0,
                    authorizationCode: $authCode,
                    autoRenew: true,
                );
            }

            $fresh = $user->fresh() ?? $user;
            $remainingCredits = $fresh->referralDiscountCreditsCount();
            $chargedNaira = number_format(((int) ($charge['amount'] ?? 0)) / 100, 0);

            if ($useReferral) {
                $remainingNote = $remainingCredits > 0
                    ? sprintf(
                        ' You still have %d referral %s queued for your next %d due full %s (50%% off each).',
                        $remainingCredits,
                        $remainingCredits === 1 ? 'reward' : 'rewards',
                        $remainingCredits,
                        $remainingCredits === 1 ? 'payment' : 'payments',
                    )
                    : ' All queued referral reward credits have been applied.';

                UserNotification::create([
                    'user_id' => $fresh->id,
                    'type' => 'subscription_auto_renewed_discount',
                    'title' => sprintf('%s auto-renewed at 50%% off (₦%s)', $planLabel, $chargedNaira),
                    'body' => sprintf(
                        'Your %s subscription automatically renewed at 50%% off (₦%s) using 1 referral reward credit. Next billing date: %s.%s',
                        $planLabel,
                        $chargedNaira,
                        $nextDate->format('d/m/Y'),
                        $remainingNote,
                    ),
                    'action_url' => '/subscriptions',
                ]);
            }

            // Once all referral credits are used, seamlessly hand future full-price billing back to Paystack recurring.
            if ($remainingCredits === 0 && filled($fresh->paystack_authorization_code)) {
                try {
                    $sub = $paystack->createSubscription(
                        $fresh,
                        $planKey,
                        (string) $fresh->paystack_authorization_code,
                        $nextDate,
                    );
                    $subCode = is_string($sub['subscription_code'] ?? null) ? $sub['subscription_code'] : null;
                    if ($subCode) {
                        $fresh->forceFill(
                            $scope === 'direct'
                                ? ['direct_paystack_subscription_code' => $subCode, 'direct_paystack_auto_renew' => true]
                                : ['paystack_subscription_code' => $subCode, 'paystack_auto_renew' => true]
                        )->save();
                    }
                } catch (Throwable $exception) {
                    // Keep auto_renew = true so future cycles still bill cleanly via charge_authorization.
                    report($exception);
                }
            }

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function applyConsumedDiscounts(User $user, bool $consumeReferralCredit, bool $consumePromoDiscount, ?string $planKey = null): void
    {
        if ($consumePromoDiscount) {
            FreeTrialRedemption::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->where('discount_percentage', '<', 100)
                ->where('discount_percentage', '>', 0)
                ->when($planKey !== null, fn ($q) => $q->where('plan_key', $planKey))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->update([
                    'status' => 'expired',
                    'ends_at' => now(),
                ]);
        }

        $remainingPromoDiscount = (int) (FreeTrialRedemption::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('discount_percentage', '<', 100)
            ->where('discount_percentage', '>', 0)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->max('discount_percentage') ?? 0);

        if ($consumeReferralCredit) {
            $existingNonReferralPromo = $remainingPromoDiscount > 0
                ? $remainingPromoDiscount
                : ($consumePromoDiscount ? 0 : $user->nonReferralPromoDiscountPercent());
            $remaining = max(0, $user->referralDiscountCreditsCount() - 1);
            $user->referral_discount_credits = $remaining;

            $user->next_subscription_discount_percent = $remaining > 0
                ? max($existingNonReferralPromo, 50)
                : $existingNonReferralPromo;
        } elseif ($consumePromoDiscount) {
            $user->next_subscription_discount_percent = max(
                $remainingPromoDiscount,
                $user->hasReferralDiscountCredits() ? 50 : 0,
            );
        }
    }

    /**
     * Snapshot any Pro-only features that the Basic plan does not support (respecting PlanBenefitService
     * overrides so features supported by both plans remain live) and revert unsupported fields to Basic defaults.
     * Shared details (logos, banners, images, accent_color, bio, contacts, payouts, products) stay intact.
     */
    public function archiveAndRevertStoreToBasic(Store $store): void
    {
        $benefits = app(PlanBenefitService::class);
        $basicStore = clone $store;
        $basicStore->billing_tier = 'basic';

        $archiveEditor = ! $benefits->hasStorefrontEditor($basicStore);
        $archivePromos = ! $benefits->hasPromoTags($basicStore);
        $archivePreorders = ! $benefits->hasPreorder($basicStore);
        $archiveVerification = ! $benefits->hasShopVerification($basicStore);

        $productPromos = [];
        $promoTags = [];
        if ($archivePromos) {
            $promoProducts = $store->products()
                ->where(function ($query): void {
                    $query->where(function ($q): void {
                        $q->whereNotNull('promo_tag')->where('promo_tag', '!=', '');
                    })
                        ->orWhereNotNull('promo_price')
                        ->orWhereNotNull('promo_starts_at')
                        ->orWhereNotNull('promo_ends_at');
                })
                ->get();

            foreach ($promoProducts as $product) {
                $productPromos[$product->id] = [
                    'promo_tag' => filled($product->promo_tag) ? $product->promo_tag : null,
                    'promo_price' => $product->promo_price !== null ? (string) $product->promo_price : null,
                    'promo_starts_at' => $product->promo_starts_at?->toIso8601String(),
                    'promo_ends_at' => $product->promo_ends_at?->toIso8601String(),
                ];
                if (filled($product->promo_tag)) {
                    $promoTags[$product->id] = $product->promo_tag;
                }
            }
        }

        $preorders = [];
        if ($archivePreorders) {
            $preorderProducts = $store->products()
                ->where(function ($query): void {
                    $query->where('is_preorder', true)->orWhereNotNull('preorder_date');
                })
                ->get();

            foreach ($preorderProducts as $product) {
                $preorders[$product->id] = [
                    'is_preorder' => (bool) $product->is_preorder,
                    'preorder_date' => $product->preorder_date?->toDateString(),
                ];
            }
        }

        $hasValidStarterPreset = is_string($store->color_preset)
            && isset(StoreThemeCatalog::COLOR_PRESETS[$store->color_preset]);

        $hasEditorCustomizations = (int) ($store->builder_version ?? 1) >= 2
            || $store->layout_config !== null
            || $store->draft_theme_config !== null
            || $store->published_theme_config !== null
            || filled($store->announcement_banner)
            || (! $hasValidStarterPreset && (
                strtoupper((string) $store->background_color) !== '#F8FAFC'
                || strtoupper((string) $store->surface_color) !== '#FFFFFF'
                || strtoupper((string) $store->text_color) !== '#0F172A'
                || strtoupper((string) $store->muted_text_color) !== '#64748B'
                || strtoupper((string) $store->border_color) !== '#E2E8F0'
            ))
            || ($store->banner_style && $store->banner_style !== 'emerald')
            || ($store->layout_style && $store->layout_style !== 'grid');

        $hasProCustomizations = $store->billing_tier === 'paid'
            || ($archiveEditor && $hasEditorCustomizations)
            || ($archivePromos && $productPromos !== [])
            || ($archivePreorders && $preorders !== [])
            || ($archiveVerification && $store->verification_status === 'verified');

        $archived = is_array($store->archived_pro_design) ? $store->archived_pro_design : null;

        if ($archived === null && $hasProCustomizations) {
            $archived = [];
        }

        if (is_array($archived)) {
            if ($archiveEditor && ! array_key_exists('background_color', $archived)) {
                $archived = array_merge($archived, [
                    'builder_version' => (int) ($store->builder_version ?? 1),
                    'color_preset' => $store->color_preset,
                    'background_color' => $store->background_color,
                    'surface_color' => $store->surface_color,
                    'text_color' => $store->text_color,
                    'muted_text_color' => $store->muted_text_color,
                    'border_color' => $store->border_color,
                    'banner_style' => $store->banner_style,
                    'layout_style' => $store->layout_style,
                    'layout_config' => $store->layout_config,
                    'draft_theme_config' => $store->draft_theme_config,
                    'published_theme_config' => $store->published_theme_config,
                    'announcement_banner' => $store->announcement_banner,
                ]);
            }

            if ($archiveVerification && $store->verification_status === 'verified') {
                $archived['verification_status'] = 'verified';
            }

            if ($archivePromos && $productPromos !== []) {
                $existingPromos = is_array($archived['product_promos'] ?? null) ? $archived['product_promos'] : [];
                $existingTags = is_array($archived['promo_tags'] ?? null) ? $archived['promo_tags'] : [];
                foreach ($productPromos as $productId => $data) {
                    if (! array_key_exists((string) $productId, $existingPromos) && ! array_key_exists($productId, $existingPromos)) {
                        $existingPromos[$productId] = $data;
                    }
                }
                foreach ($promoTags as $productId => $tag) {
                    if (! array_key_exists((string) $productId, $existingTags) && ! array_key_exists($productId, $existingTags)) {
                        $existingTags[$productId] = $tag;
                    }
                }
                $archived['product_promos'] = $existingPromos;
                $archived['promo_tags'] = $existingTags;
            }

            if ($archivePreorders && $preorders !== []) {
                $existingPreorders = is_array($archived['preorders'] ?? null) ? $archived['preorders'] : [];
                foreach ($preorders as $productId => $data) {
                    if (! array_key_exists((string) $productId, $existingPreorders) && ! array_key_exists($productId, $existingPreorders)) {
                        $existingPreorders[$productId] = $data;
                    }
                }
                $archived['preorders'] = $existingPreorders;
            }

            if ($archived === []) {
                $archived = null;
            }
        }

        $storeUpdates = [
            'billing_tier' => 'basic',
            'archived_pro_design' => $archived,
        ];

        if ($archiveEditor) {
            if ($hasValidStarterPreset) {
                $preset = StoreThemeCatalog::COLOR_PRESETS[$store->color_preset];
                $storeUpdates = array_merge([
                    'builder_version' => 1,
                    'background_color' => $preset['background_color'],
                    'surface_color' => $preset['surface_color'],
                    'text_color' => $preset['text_color'],
                    'muted_text_color' => $preset['muted_text_color'],
                    'border_color' => $preset['border_color'],
                    'banner_style' => 'emerald',
                    'layout_style' => 'grid',
                    'layout_config' => null,
                    'announcement_banner' => null,
                ], $storeUpdates);
            } else {
                $storeUpdates = array_merge(self::BASIC_DESIGN_DEFAULTS, [
                    'builder_version' => 1,
                ], $storeUpdates);
            }
        }

        if ($archiveVerification && $store->verification_status === 'verified') {
            $storeUpdates['verification_status'] = 'pending';
        }

        $store->update($storeUpdates);

        if ($archivePromos && $productPromos !== []) {
            $store->products()->whereIn('id', array_keys($productPromos))->update([
                'promo_tag' => null,
                'promo_price' => null,
                'promo_starts_at' => null,
                'promo_ends_at' => null,
            ]);
        }

        if ($archivePreorders && $preorders !== []) {
            $store->products()->whereIn('id', array_keys($preorders))->update([
                'is_preorder' => false,
                'preorder_date' => null,
            ]);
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
                'builder_version',
                'color_preset',
                'background_color',
                'surface_color',
                'text_color',
                'muted_text_color',
                'border_color',
                'banner_style',
                'layout_style',
                'layout_config',
                'draft_theme_config',
                'published_theme_config',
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

            $restoredPromoProductIds = [];
            $productPromos = $archived['product_promos'] ?? [];
            if (is_array($productPromos)) {
                foreach ($productPromos as $productId => $data) {
                    if (! is_array($data)) {
                        continue;
                    }
                    $endsAt = isset($data['promo_ends_at']) && $data['promo_ends_at'] !== null
                        ? Carbon::parse((string) $data['promo_ends_at'])
                        : null;
                    if ($endsAt !== null && $endsAt->isPast()) {
                        continue;
                    }
                    $product = $store->products()->whereKey((int) $productId)->first();
                    if (! $product) {
                        continue;
                    }
                    $updates = [];
                    if ($product->promo_tag === null && filled($data['promo_tag'] ?? null)) {
                        $updates['promo_tag'] = $data['promo_tag'];
                    }
                    if ($product->promo_price === null && ($data['promo_price'] ?? null) !== null) {
                        $updates['promo_price'] = $data['promo_price'];
                    }
                    if ($product->promo_starts_at === null && filled($data['promo_starts_at'] ?? null)) {
                        $updates['promo_starts_at'] = Carbon::parse((string) $data['promo_starts_at']);
                    }
                    if ($product->promo_ends_at === null && $endsAt !== null) {
                        $updates['promo_ends_at'] = $endsAt;
                    }
                    if ($updates !== []) {
                        $product->update($updates);
                    }
                    $restoredPromoProductIds[] = (int) $productId;
                }
            }

            $promoTags = $archived['promo_tags'] ?? [];
            if (is_array($promoTags)) {
                foreach ($promoTags as $productId => $tag) {
                    if (in_array((int) $productId, $restoredPromoProductIds, true)) {
                        continue;
                    }
                    if (is_string($tag) && $tag !== '') {
                        $store->products()
                            ->whereKey((int) $productId)
                            ->whereNull('promo_tag')
                            ->update(['promo_tag' => $tag]);
                    }
                }
            }

            $preorders = $archived['preorders'] ?? [];
            if (is_array($preorders)) {
                foreach ($preorders as $productId => $data) {
                    if (! is_array($data)) {
                        continue;
                    }
                    $store->products()
                        ->whereKey((int) $productId)
                        ->where('is_preorder', false)
                        ->whereNull('preorder_date')
                        ->update([
                            'is_preorder' => (bool) ($data['is_preorder'] ?? true),
                            'preorder_date' => $data['preorder_date'] ?? null,
                        ]);
                }
            }

            $restoredFields['archived_pro_design'] = null;
        }

        $store->update($restoredFields);
    }

    /**
     * Copy shared contact & payout details from a seller's most recent non-demo store to their
     * User profile (only filling empty fields so explicit Direct settings are never overwritten).
     */
    public function syncSharedDetailsFromStoresToUser(User $user): void
    {
        $sourceStore = $user->stores()
            ->where('is_demo', false)
            ->latest('updated_at')
            ->first();

        if (! $sourceStore) {
            return;
        }

        $updates = [];
        foreach (self::SHARED_PROFILE_FIELDS as $field) {
            if (blank($user->{$field}) && filled($sourceStore->{$field})) {
                $updates[$field] = $sourceStore->{$field};
            }
        }

        $copiedPayout = false;
        foreach (self::SHARED_PAYOUT_FIELDS as $field) {
            if (blank($user->{$field}) && filled($sourceStore->{$field})) {
                $updates[$field] = $sourceStore->{$field};
                $copiedPayout = true;
            }
        }

        if ($copiedPayout && ! $user->accepts_online_payment && $sourceStore->accepts_online_payment) {
            $updates['accepts_online_payment'] = true;
        }
        if (array_key_exists('whatsapp_number', $updates) && ! $user->accepts_whatsapp_orders && $sourceStore->accepts_whatsapp_orders) {
            $updates['accepts_whatsapp_orders'] = true;
        }
        if (array_key_exists('pickup_location', $updates) && ! $user->offers_pickup && $sourceStore->offers_pickup) {
            $updates['offers_pickup'] = true;
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }
    }

    /**
     * Copy shared contact & payout details from a seller's User profile to a Store
     * (only filling empty fields so explicit Store settings are never overwritten).
     */
    public function syncSharedDetailsFromUserToStore(User $user, Store $store): void
    {
        $updates = [];
        foreach (self::SHARED_PROFILE_FIELDS as $field) {
            if (blank($store->{$field}) && filled($user->{$field})) {
                $updates[$field] = $user->{$field};
            }
        }

        $copiedPayout = false;
        foreach (self::SHARED_PAYOUT_FIELDS as $field) {
            if (blank($store->{$field}) && filled($user->{$field})) {
                $updates[$field] = $user->{$field};
                $copiedPayout = true;
            }
        }

        if ($copiedPayout && ! $store->accepts_online_payment && $user->accepts_online_payment) {
            $updates['accepts_online_payment'] = true;
        }
        if (array_key_exists('whatsapp_number', $updates) && ! $store->accepts_whatsapp_orders && $user->accepts_whatsapp_orders) {
            $updates['accepts_whatsapp_orders'] = true;
        }
        if (array_key_exists('pickup_location', $updates) && ! $store->offers_pickup && $user->offers_pickup) {
            $updates['offers_pickup'] = true;
        }

        if ($updates !== []) {
            $store->forceFill($updates)->save();
        }
    }

    private function refreshAuthenticatedUser(User $user): void
    {
        if (Auth::user()?->is($user)) {
            Auth::setUser($user->fresh());
        }
    }
}
