<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\PayoutReconciliationService;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

class PayoutController extends Controller
{
    public function index(Request $request, PayoutReconciliationService $reconciliation)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        return Inertia::render('Dashboard/Payouts', array_merge(
            SellerAdminContext::pageProps($request, $store),
            $reconciliation->forStore($store),
        ));
    }

    public function syncSettlements(Request $request, Store $store): RedirectResponse
    {
        abort_unless($store->user_id === $request->user()->id, 403);

        Artisan::call('paystack:sync-settlements', array_filter([
            '--subaccount' => $store->paystack_subaccount_code ?: null,
        ]));

        return redirect()->route('seller-admin.payouts.index', ['store' => $store->slug])
            ->with('status', trim(Artisan::output()) ?: 'Paystack settlements synced.');
    }
}
