<?php

namespace App\Http\Middleware;

use App\Models\SiteReview;
use App\Models\UserNotification;
use App\Services\FreeTrialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'paystackTestMode' => fn () => str_starts_with(trim((string) config('paystack.secret_key', '')), 'sk_test_'),
            'auth' => [
                'user' => fn () => $user ? (function () use ($user) {
                    $activeStoreSlug = $user->accessibleStores()
                        ->whereNull('locked_at')
                        ->where('status', 'active')
                        ->where('is_active', true)
                        ->value('slug');
                    $fallbackStoreSlug = $activeStoreSlug ?? $user->accessibleStores()->whereNull('locked_at')->value('slug');

                    return [
                        ...$user->only('id', 'name', 'email', 'role'),
                        'storeSlug' => $fallbackStoreSlug,
                        'storeIsPublished' => $activeStoreSlug !== null,
                        'hasActiveShopPlan' => $user->hasActiveManagedShopAccess(),
                        'hasLockedStore' => $user->stores()->where('is_demo', false)->whereNotNull('locked_at')->exists(),
                        'hasDirectPlus' => $user->hasActiveDirectPlusPlan(),
                        'inGracePeriod' => $user->isInSubscriptionGracePeriod(),
                        'emailVerified' => $user->hasVerifiedEmail(),
                        'twoFactorEnabled' => $user->hasTwoFactorEnabled(),
                        'contactDefaults' => [
                            'phone' => $user->phone ?: ($user->whatsapp_number ?: ''),
                            'preferredChannel' => filled($user->whatsapp_number)
                                ? 'whatsapp'
                                : (filled($user->telegram_handle)
                                    ? 'telegram'
                                    : (filled($user->snapchat_handle)
                                        ? 'snapchat'
                                        : (filled($user->instagram_handle)
                                            ? 'instagram'
                                            : (filled($user->tiktok_handle) ? 'tiktok' : 'whatsapp')))),
                            'preferredHandle' => filled($user->whatsapp_number)
                                ? (string) $user->whatsapp_number
                                : (filled($user->telegram_handle)
                                    ? (string) $user->telegram_handle
                                    : (filled($user->snapchat_handle)
                                        ? (string) $user->snapchat_handle
                                        : (filled($user->instagram_handle)
                                            ? (string) $user->instagram_handle
                                            : (filled($user->tiktok_handle) ? (string) $user->tiktok_handle : '')))),
                            'billingHostel' => (string) ($user->billing_hostel ?? ''),
                            'billingRoom' => (string) ($user->billing_room ?? ''),
                        ],
                    ];
                })() : null,
            ],
            'favorites' => fn () => $user ? (function () use ($user) {
                $rows = $user->favorites()->get(['favoritable_type', 'favoritable_id']);
                $stores = [];
                $products = [];
                foreach ($rows as $row) {
                    if ($row->favoritable_type === 'store') {
                        $stores[] = (int) $row->favoritable_id;
                    } elseif ($row->favoritable_type === 'product') {
                        $products[] = (int) $row->favoritable_id;
                    }
                }

                return ['stores' => $stores, 'products' => $products];
            })() : ['stores' => [], 'products' => []],
            'notifications' => fn () => $user ? [
                'unreadCount' => (int) $user->userNotifications()->whereNull('read_at')->count(),
                'recent' => $user->userNotifications()
                    ->take(8)
                    ->get(['id', 'type', 'title', 'body', 'action_url', 'read_at', 'created_at'])
                    ->map(fn (UserNotification $n) => [
                        'id' => (int) $n->id,
                        'type' => $n->type,
                        'title' => $n->title,
                        'body' => $n->body,
                        'actionUrl' => $n->action_url,
                        'readAt' => $n->read_at?->toIso8601String(),
                        'createdAt' => $n->created_at?->toIso8601String(),
                    ])->values(),
            ] : ['unreadCount' => 0, 'recent' => []],
            'siteReviewSummary' => fn () => Schema::hasTable('site_reviews')
                ? (function () {
                    $stats = SiteReview::query()
                        ->where('status', 'published')
                        ->selectRaw('COUNT(*) as review_count, COALESCE(AVG(rating), 0) as avg_rating')
                        ->first();

                    return [
                        'count' => (int) ($stats->review_count ?? 0),
                        'average' => round((float) ($stats->avg_rating ?? 0), 1),
                    ];
                })()
                : ['count' => 0, 'average' => 0],
            'promoTrialBanners' => fn () => Schema::hasTable('free_trials')
                ? app(FreeTrialService::class)->activeSiteBannerOffers($user)
                : ['openOffer' => null, 'promoCodeOffer' => null],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'provisionedCredentials' => fn () => $request->session()->get('provisionedCredentials'),
            ],
        ];
    }
}
