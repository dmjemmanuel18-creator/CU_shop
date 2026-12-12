<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\PayoutReconciliationService;
use App\Support\AdminContext;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function index(PayoutReconciliationService $reconciliation): Response
    {
        $badges = AdminContext::badges();
        $finance = $reconciliation->forPlatform();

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
                'totalUsers' => User::count(),
                'vendorsCount' => User::where('role', 'vendor')->count(),
                'suspendedUsers' => User::where('is_suspended', true)->count(),
                'activeStores' => Store::active()->count(),
                'totalStores' => Store::count(),
                'proStores' => Store::where('billing_tier', 'paid')->count(),
                'activeProducts' => Product::where('is_active', true)->where('moderation_status', '!=', 'hidden')->count(),
                'totalOrders' => Order::count(),
                'grossSales' => $finance['grossSales'],
                'platformCommission' => $finance['platformCommission'],
                'refundsTotal' => $finance['refundsTotal'],
            ],
            'recentAuditLogs' => $recentAuditLogs,
        ]);
    }
}
