<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReferralService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminReferralController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));

        $query = Referral::query()
            ->with([
                'referrer:id,name,email,role,referral_code,seller_tier,direct_tier',
                'referredUser:id,name,email,role,email_verified_at',
            ])
            ->latest();

        if (in_array($status, ['pending', 'qualified', 'rewarded'], true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('code_used', 'like', "%{$search}%")
                    ->orWhereHas('referrer', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('referredUser', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $referrals = $query
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Referral $referral) => [
                'id' => (int) $referral->id,
                'codeUsed' => $referral->code_used,
                'status' => $referral->status,
                'rewardType' => $referral->reward_type,
                'rewardNote' => $referral->reward_note,
                'createdAt' => $referral->created_at?->toIso8601String(),
                'rewardedAt' => $referral->rewarded_at?->toIso8601String(),
                'referrer' => $referral->referrer ? [
                    'id' => (int) $referral->referrer->id,
                    'name' => $referral->referrer->name,
                    'email' => $referral->referrer->email,
                    'role' => $referral->referrer->role,
                ] : null,
                'referredUser' => $referral->referredUser ? [
                    'id' => (int) $referral->referredUser->id,
                    'name' => $referral->referredUser->name,
                    'email' => $referral->referredUser->email,
                    'role' => $referral->referredUser->role,
                    'emailVerified' => $referral->referredUser->email_verified_at !== null,
                ] : null,
            ]);

        $topAmbassadors = User::query()
            ->withCount([
                'referralsMade as total_referrals',
                'referralsMade as rewarded_referrals' => fn ($q) => $q->where('status', 'rewarded'),
            ])
            ->has('referralsMade')
            ->orderByDesc('rewarded_referrals')
            ->orderByDesc('total_referrals')
            ->take(10)
            ->get(['id', 'name', 'email', 'role', 'referral_code', 'commission_free_until', 'next_subscription_discount_percent', 'referral_discount_credits'])
            ->map(fn (User $ambassador) => [
                'id' => (int) $ambassador->id,
                'name' => $ambassador->name,
                'email' => $ambassador->email,
                'code' => $ambassador->referral_code,
                'totalReferrals' => (int) $ambassador->total_referrals,
                'rewardedReferrals' => (int) $ambassador->rewarded_referrals,
                'commissionFreeUntil' => $ambassador->hasActiveCommissionFreeWeek() ? $ambassador->commission_free_until?->toIso8601String() : null,
                'nextSubscriptionDiscountPercent' => $ambassador->effectiveNextSubscriptionDiscountPercent(),
                'referralDiscountCredits' => $ambassador->referralDiscountCreditsCount(),
            ])->values();

        return Inertia::render('Admin/Referrals', [
            'badges' => AdminContext::badges(),
            'referrals' => $referrals,
            'topAmbassadors' => $topAmbassadors,
            'stats' => [
                'total' => Referral::count(),
                'rewarded' => Referral::where('status', 'rewarded')->count(),
                'pending' => Referral::where('status', 'pending')->count(),
                'commissionFreeRewards' => Referral::where('reward_type', 'commission_free_week')->count(),
                'subscriptionDiscountRewards' => Referral::where('reward_type', 'subscription_50_off')->count(),
            ],
            'search' => $search,
            'statusFilter' => $status,
        ]);
    }

    public function grantReward(Request $request, Referral $referral, ReferralService $referrals): RedirectResponse
    {
        $referrals->grantReward($referral, 'Manually approved by platform admin');

        AuditLogger::record(
            $request->user(),
            'referral.reward_granted',
            $referral,
            "Granted referral reward for referral #{$referral->id} ({$referral->code_used}).",
        );

        return back()->with('status', 'Referral reward granted to referrer.');
    }
}
