<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Services\PayoutReconciliationService;
use App\Support\AdminContext;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function index(PayoutReconciliationService $reconciliation): Response
    {
        $badges = AdminContext::badges();
        $finance = $reconciliation->forPlatform();

        $kpiRow = DB::selectOne("
            SELECT
                (SELECT COUNT(*) FROM users) AS total_users,
                (SELECT COUNT(*) FROM users WHERE role = 'vendor') AS vendors_count,
                (SELECT COUNT(*) FROM users WHERE is_suspended = 1) AS suspended_users,
                (SELECT COUNT(*) FROM stores INNER JOIN users ON users.id = stores.user_id WHERE stores.is_active = 1 AND stores.status = 'active' AND stores.is_demo = 0 AND stores.locked_at IS NULL AND stores.suspended_at IS NULL AND users.is_suspended = 0) AS active_stores,
                (SELECT COUNT(*) FROM stores WHERE is_demo = 0) AS total_stores,
                (SELECT COUNT(*) FROM stores WHERE billing_tier = 'paid' AND is_demo = 0) AS pro_stores,
                (SELECT COUNT(*) FROM products WHERE is_active = 1 AND moderation_status != 'hidden') AS active_products,
                (SELECT COUNT(*) FROM orders) AS total_orders
        ");

        $recentAuditLogs = AdminAuditLog::with('actor:id,name,email')
            ->latest('id')
            ->take(8)
            ->get()
            ->map(fn (AdminAuditLog $log) => [
                'id' => (int) $log->id,
                'action' => $log->action,
                'targetType' => $log->target_type,
                'targetId' => (int) $log->target_id,
                'reason' => $log->reason,
                'actorName' => $log->actor?->name ?? 'System',
                'createdAt' => $log->created_at?->toIso8601String(),
            ])->values();

        return Inertia::render('Admin/Overview', [
            'badges' => $badges,
            'kpis' => [
                'totalUsers' => (int) ($kpiRow->total_users ?? 0),
                'vendorsCount' => (int) ($kpiRow->vendors_count ?? 0),
                'suspendedUsers' => (int) ($kpiRow->suspended_users ?? 0),
                'activeStores' => (int) ($kpiRow->active_stores ?? 0),
                'totalStores' => (int) ($kpiRow->total_stores ?? 0),
                'proStores' => (int) ($kpiRow->pro_stores ?? 0),
                'activeProducts' => (int) ($kpiRow->active_products ?? 0),
                'totalOrders' => (int) ($kpiRow->total_orders ?? 0),
                'grossSales' => $finance['grossSales'],
                'platformCommission' => $finance['platformCommission'],
                'refundsTotal' => $finance['refundsTotal'],
            ],
            'recentAuditLogs' => $recentAuditLogs,
        ]);
    }
}
