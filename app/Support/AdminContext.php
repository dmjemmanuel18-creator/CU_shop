<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminContext
{
    /**
     * Maps each admin sidebar section key to the database tables whose new rows
     * count as "not yet viewed" until the admin opens that section.
     *
     * @var array<string, list<string>>
     */
    private const SECTION_TABLES = [
        'users' => ['users'],
        'stores' => ['stores'],
        'verifications' => ['store_verification_requests'],
        'catalog' => ['products'],
        'orders' => ['orders'],
        'disputes' => ['refund_requests', 'order_disputes'],
        'moderation' => ['moderation_reports', 'reviews'],
        'coupons' => ['coupons'],
        'bookings' => ['service_bookings'],
        'categories' => ['category_artworks'],
        'engagement' => ['user_notifications', 'favorites'],
        'site-feedback' => ['site_reviews'],
        'support' => ['support_messages'],
        'referrals' => ['referrals'],
        'free-trials' => ['free_trials', 'free_trial_redemptions'],
        'operations' => ['notification_logs'],
        'benefits' => ['plan_benefits', 'store_benefit_overrides'],
        'audit' => ['admin_audit_logs'],
    ];

    public static function resolveCurrentSection(): ?string
    {
        $request = request();
        if (! $request || strtoupper($request->method()) !== 'GET') {
            return null;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        return match (true) {
            str_starts_with($routeName, 'admin.users') => 'users',
            str_starts_with($routeName, 'admin.stores') => 'stores',
            str_starts_with($routeName, 'admin.verifications') => 'verifications',
            str_starts_with($routeName, 'admin.catalog') => 'catalog',
            str_starts_with($routeName, 'admin.orders') || str_starts_with($routeName, 'admin.payments') => 'orders',
            str_starts_with($routeName, 'admin.disputes') => 'disputes',
            str_starts_with($routeName, 'admin.moderation') => 'moderation',
            str_starts_with($routeName, 'admin.coupons') => 'coupons',
            str_starts_with($routeName, 'admin.bookings') => 'bookings',
            str_starts_with($routeName, 'admin.categories') => 'categories',
            str_starts_with($routeName, 'admin.engagement') => 'engagement',
            str_starts_with($routeName, 'admin.site-feedback') => 'site-feedback',
            str_starts_with($routeName, 'admin.support') => 'support',
            str_starts_with($routeName, 'admin.referrals') => 'referrals',
            str_starts_with($routeName, 'admin.free-trials') => 'free-trials',
            str_starts_with($routeName, 'admin.operations') => 'operations',
            str_starts_with($routeName, 'admin.benefits') => 'benefits',
            str_starts_with($routeName, 'admin.audit-logs') => 'audit',
            default => null,
        };
    }

    public static function badges(): array
    {
        $row = DB::selectOne("
            SELECT
                (SELECT COUNT(*) FROM store_verification_requests WHERE status = 'pending') AS pending_verifications,
                (SELECT COUNT(*) FROM moderation_reports WHERE status = 'open') AS open_reports,
                (SELECT COUNT(*) FROM refund_requests WHERE status IN ('requested', 'failed')) AS open_refunds,
                (SELECT COUNT(*) FROM order_disputes WHERE status IN ('open', 'seller_responded')) AS open_disputes,
                (SELECT COUNT(*) FROM notification_logs WHERE status = 'failed') AS failed_notifications
        ");

        $openSupportTickets = Schema::hasTable('support_messages')
            ? (int) DB::table('support_messages')->whereIn('status', ['open', 'in_progress'])->count()
            : 0;

        $unseen = self::computeUnseenCounts();

        return [
            'pendingVerifications' => (int) ($row->pending_verifications ?? 0),
            'openReports' => (int) ($row->open_reports ?? 0),
            'openRefunds' => (int) ($row->open_refunds ?? 0),
            'openDisputes' => (int) ($row->open_disputes ?? 0),
            'failedNotifications' => (int) ($row->failed_notifications ?? 0),
            'openSupportTickets' => $openSupportTickets,
            'unseen' => $unseen,
        ];
    }

    /**
     * @return array<string, int>
     */
    private static function computeUnseenCounts(): array
    {
        $user = request()?->user();
        if (! $user || ! Schema::hasTable('admin_section_views')) {
            return [];
        }

        $currentSection = self::resolveCurrentSection();
        $now = now();

        if ($currentSection !== null) {
            DB::table('admin_section_views')->updateOrInsert(
                [
                    'user_id' => $user->id,
                    'section_key' => $currentSection,
                ],
                [
                    'last_viewed_at' => $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }

        $lastViewedMap = DB::table('admin_section_views')
            ->where('user_id', $user->id)
            ->pluck('last_viewed_at', 'section_key');

        $counts = [];
        foreach (self::SECTION_TABLES as $sectionKey => $tables) {
            if ($sectionKey === $currentSection) {
                $counts[$sectionKey] = 0;
                continue;
            }

            $rawLastViewed = $lastViewedMap[$sectionKey] ?? null;
            $lastViewedAt = $rawLastViewed ? Carbon::parse($rawLastViewed) : null;
            $sectionTotal = 0;

            foreach ($tables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $query = DB::table($table);
                if ($lastViewedAt !== null && Schema::hasColumn($table, 'created_at')) {
                    $query->where('created_at', '>', $lastViewedAt);
                }
                $sectionTotal += (int) $query->count();
            }

            $counts[$sectionKey] = $sectionTotal;
        }

        return $counts;
    }
}
