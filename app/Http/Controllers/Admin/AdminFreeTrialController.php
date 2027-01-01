<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FreeTrial;
use App\Models\FreeTrialRedemption;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FreeTrialService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminFreeTrialController extends Controller
{
    public function index(Request $request, FreeTrialService $trialService): Response
    {
        $trialService->processLifecycle();

        $search = trim((string) $request->query('q', ''));
        $planFilter = trim((string) $request->query('plan', 'all'));
        $kindFilter = trim((string) $request->query('kind', 'all'));
        $typeFilter = trim((string) $request->query('type', 'all'));
        $statusFilter = trim((string) $request->query('status', 'all'));

        $query = FreeTrial::query()
            ->with(['user:id,name,email,role', 'creator:id,name,email'])
            ->withCount(['redemptions', 'redemptions as active_redemptions_count' => fn ($q) => $q->where('status', 'active')->where('ends_at', '>', now())])
            ->latest();

        if (in_array($planFilter, FreeTrial::PLAN_KEYS, true)) {
            $query->where(function ($q) use ($planFilter): void {
                $q->where('plan_key', $planFilter)
                    ->orWhereJsonContains('applicable_plans', $planFilter);
            });
        } else {
            $planFilter = 'all';
        }

        if ($kindFilter === 'free_trial') {
            $query->where('discount_percentage', '>=', 100);
        } elseif ($kindFilter === 'discount') {
            $query->where('discount_percentage', '<', 100);
        } else {
            $kindFilter = 'all';
        }

        if (in_array($typeFilter, FreeTrial::TARGET_TYPES, true)) {
            $query->where('target_type', $typeFilter);
        } else {
            $typeFilter = 'all';
        }

        if (in_array($statusFilter, FreeTrial::STATUSES, true)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $trials = $query
            ->paginate(20, ['*'], 'trials_page')
            ->withQueryString()
            ->through(fn (FreeTrial $trial) => [
                'id' => (int) $trial->id,
                'name' => $trial->name,
                'description' => $trial->description,
                'modalBadge' => $trial->modal_badge,
                'modalHeadline' => $trial->modal_headline,
                'modalCtaLabel' => $trial->modal_cta_label,
                'modalFooterNote' => $trial->modal_footer_note,
                'headerTagLabel' => $trial->header_tag_label,
                'defaultHeaderTagLabel' => $trial->defaultHeaderTagLabel(),
                'resolvedHeaderTagLabel' => $trial->resolvedHeaderTagLabel(),
                'planKey' => $trial->plan_key,
                'planKeys' => $trial->planKeys(),
                'planOptions' => $trial->planOptions(),
                'isMultiPlan' => $trial->isMultiPlan(),
                'planLabel' => $trial->planLabel(),
                'discountPercentage' => (int) ($trial->discount_percentage ?? 100),
                'isFreeTrial' => $trial->isFreeTrial(),
                'targetType' => $trial->target_type,
                'userId' => $trial->user_id ? (int) $trial->user_id : null,
                'userName' => $trial->user?->name,
                'userEmail' => $trial->user?->email,
                'code' => $trial->code,
                'eligibility' => $trial->eligibility,
                'durationValue' => (int) $trial->duration_value,
                'durationUnit' => $trial->duration_unit,
                'durationLabel' => $trial->durationLabel(),
                'startsAt' => $trial->starts_at?->toIso8601String(),
                'startsAtInput' => $trial->starts_at?->format('Y-m-d\TH:i'),
                'claimDeadlineAt' => $trial->claim_deadline_at?->toIso8601String(),
                'claimDeadlineAtInput' => $trial->claim_deadline_at?->format('Y-m-d\TH:i'),
                'claimDeadlinePassed' => $trial->hasClaimDeadlinePassed(),
                'endsAt' => $trial->ends_at?->toIso8601String(),
                'endsAtInput' => $trial->ends_at?->format('Y-m-d\TH:i'),
                'maxUses' => $trial->max_uses,
                'usedCount' => (int) $trial->used_count,
                'redemptionsCount' => (int) $trial->redemptions_count,
                'activeRedemptionsCount' => (int) $trial->active_redemptions_count,
                'status' => $trial->status,
                'effectiveStatus' => $trial->effectiveStatus(),
                'autoApplyOnSignup' => (bool) $trial->auto_apply_on_signup,
                'notifyUser' => (bool) $trial->notify_user,
                'createdBy' => $trial->creator?->name ?? 'Admin',
                'createdAt' => $trial->created_at?->toIso8601String(),
            ]);

        $redemptions = FreeTrialRedemption::query()
            ->with(['trial:id,name,plan_key,code,target_type', 'user:id,name,email,role'])
            ->latest('started_at')
            ->paginate(15, ['*'], 'redemptions_page')
            ->withQueryString()
            ->through(fn (FreeTrialRedemption $r) => [
                'id' => (int) $r->id,
                'trialId' => (int) $r->free_trial_id,
                'trialName' => $r->trial?->name ?? 'Deleted trial',
                'trialCode' => $r->trial?->code,
                'trialTargetType' => $r->trial?->target_type ?? 'campaign',
                'userId' => (int) $r->user_id,
                'userName' => $r->user?->name ?? 'Unknown',
                'userEmail' => $r->user?->email ?? '',
                'planKey' => $r->plan_key,
                'planLabel' => FreeTrial::PLAN_LABELS[$r->plan_key] ?? $r->plan_key,
                'discountPercentage' => (int) ($r->discount_percentage ?? 100),
                'isFreeTrial' => (int) ($r->discount_percentage ?? 100) >= 100,
                'startedAt' => $r->started_at->toIso8601String(),
                'endsAt' => $r->ends_at->toIso8601String(),
                'status' => $r->status,
                'isActive' => $r->isActive(),
                'daysRemaining' => $r->ends_at->isFuture()
                    ? max(1, (int) ceil(now()->diffInSeconds($r->ends_at, false) / 86400))
                    : 0,
            ]);

        $userOptions = User::query()
            ->where('role', '!=', 'admin')
            ->where('is_suspended', false)
            ->orderBy('name')
            ->limit(250)
            ->get(['id', 'name', 'email', 'role', 'seller_tier', 'direct_tier'])
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'sellerTier' => $u->seller_tier ?: 'none',
                'directTier' => $u->effectiveDirectTier(),
            ])->values();

        return Inertia::render('Admin/FreeTrials', [
            'badges' => AdminContext::badges(),
            'trials' => $trials,
            'redemptions' => $redemptions,
            'userOptions' => $userOptions,
            'stats' => [
                'total' => FreeTrial::count(),
                'active' => FreeTrial::where('status', 'active')->count(),
                'scheduled' => FreeTrial::where('status', 'scheduled')->count(),
                'paused' => FreeTrial::where('status', 'paused')->count(),
                'activeRedemptions' => FreeTrialRedemption::where('status', 'active')->where('ends_at', '>', now())->count(),
                'totalRedemptions' => FreeTrialRedemption::count(),
            ],
            'filters' => [
                'q' => $search,
                'plan' => $planFilter,
                'kind' => $kindFilter,
                'type' => $typeFilter,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function store(Request $request, FreeTrialService $trialService, AuditLogger $audit): RedirectResponse
    {
        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        } else {
            $request->merge(['code' => null]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'modal_badge' => ['nullable', 'string', 'max:80'],
            'modal_headline' => ['nullable', 'string', 'max:160'],
            'modal_cta_label' => ['nullable', 'string', 'max:80'],
            'modal_footer_note' => ['nullable', 'string', 'max:200'],
            'header_tag_label' => ['nullable', 'string', 'max:60'],
            'plan_key' => ['nullable', 'required_without:applicable_plans', Rule::in(FreeTrial::PLAN_KEYS)],
            'applicable_plans' => ['nullable', 'array', 'min:1'],
            'applicable_plans.*' => [Rule::in(FreeTrial::PLAN_KEYS)],
            'discount_percentage' => ['nullable', 'integer', 'min:1', 'max:100'],
            'target_type' => ['required', Rule::in(FreeTrial::TARGET_TYPES)],
            'user_id' => ['nullable', 'required_if:target_type,user', 'integer', 'exists:users,id'],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('free_trials', 'code')],
            'eligibility' => ['nullable', Rule::in(FreeTrial::ELIGIBILITY_OPTIONS)],
            'duration_value' => ['nullable', 'integer', 'min:1', 'max:365'],
            'duration_unit' => ['nullable', Rule::in(FreeTrial::DURATION_UNITS)],
            'starts_at' => ['nullable', 'date'],
            'claim_deadline_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'auto_apply_on_signup' => ['sometimes', 'boolean'],
            'notify_user' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ], [
            'code.regex' => 'Promo codes may only contain uppercase letters, numbers, hyphens, and underscores.',
            'user_id.required_if' => 'Select a user account for a direct user trial.',
        ]);

        $startsAt = filled($validated['starts_at'] ?? null)
            ? Carbon::parse($validated['starts_at'])
            : now();
        $isScheduled = $startsAt->isFuture();

        $claimDeadlineAt = $validated['target_type'] === 'campaign' && filled($validated['claim_deadline_at'] ?? null)
            ? Carbon::parse($validated['claim_deadline_at'])
            : null;

        $durationValue = (int) ($validated['duration_value'] ?? 14);
        $durationUnit = (string) ($validated['duration_unit'] ?? 'days');

        $endsAt = filled($validated['ends_at'] ?? null)
            ? Carbon::parse($validated['ends_at'])
            : ($validated['target_type'] === 'user' ? $this->computeEnd($startsAt, $durationValue, $durationUnit) : null);

        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'End date/time must be after the start date/time.',
            ]);
        }

        if ($claimDeadlineAt !== null && $claimDeadlineAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'claim_deadline_at' => 'Eligibility cutoff must be after the start date/time.',
            ]);
        }

        if ($claimDeadlineAt !== null && $endsAt !== null && $claimDeadlineAt->greaterThan($endsAt)) {
            throw ValidationException::withMessages([
                'claim_deadline_at' => 'Eligibility cutoff must be on or before the promo end date/time.',
            ]);
        }

        $targetUser = null;
        if ($validated['target_type'] === 'user') {
            $targetUser = User::findOrFail((int) $validated['user_id']);
            if ($targetUser->isAdmin()) {
                throw ValidationException::withMessages([
                    'user_id' => 'Cannot assign a free trial to an admin account.',
                ]);
            }
        }

        $hasBothDates = filled($validated['starts_at'] ?? null) && filled($validated['ends_at'] ?? null);
        if ($hasBothDates && $endsAt !== null && (! filled($validated['duration_value'] ?? null))) {
            [$durationValue, $durationUnit] = $this->deriveDurationFromWindow($startsAt, $endsAt);
        }

        $discountPercentage = (int) ($validated['discount_percentage'] ?? 100);
        $headerTagLabel = filled($validated['header_tag_label'] ?? null) ? trim((string) $validated['header_tag_label']) : null;
        $applicablePlans = $this->resolveApplicablePlans(
            $validated['applicable_plans'] ?? null,
            $validated['plan_key'] ?? null,
            $validated['target_type'] === 'user',
        );

        $trial = FreeTrial::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'modal_badge' => filled($validated['modal_badge'] ?? null) ? trim((string) $validated['modal_badge']) : null,
            'modal_headline' => filled($validated['modal_headline'] ?? null) ? trim((string) $validated['modal_headline']) : null,
            'modal_cta_label' => filled($validated['modal_cta_label'] ?? null) ? trim((string) $validated['modal_cta_label']) : null,
            'modal_footer_note' => filled($validated['modal_footer_note'] ?? null) ? trim((string) $validated['modal_footer_note']) : null,
            'header_tag_label' => $headerTagLabel,
            'plan_key' => $applicablePlans[0],
            'applicable_plans' => $applicablePlans,
            'discount_percentage' => $discountPercentage,
            'target_type' => $validated['target_type'],
            'user_id' => $validated['target_type'] === 'user' ? $targetUser?->id : null,
            'code' => $validated['target_type'] === 'campaign' ? ($validated['code'] ?? null) : null,
            'eligibility' => $validated['target_type'] === 'campaign' ? ($validated['eligibility'] ?? 'all') : 'all',
            'duration_value' => $durationValue,
            'duration_unit' => $durationUnit,
            'starts_at' => $startsAt,
            'claim_deadline_at' => $claimDeadlineAt,
            'ends_at' => $endsAt,
            'max_uses' => $validated['target_type'] === 'campaign' ? ($validated['max_uses'] ?? null) : 1,
            'used_count' => 0,
            'status' => $isScheduled ? 'scheduled' : 'active',
            'auto_apply_on_signup' => $validated['target_type'] === 'campaign' && $request->boolean('auto_apply_on_signup'),
            'notify_user' => $request->boolean('notify_user', true),
            'created_by' => $request->user()->id,
        ]);

        if ($targetUser && ! $isScheduled) {
            $trialService->activateForUser($trial, $targetUser, $startsAt, $endsAt);
        }
        $trialService->forgetBannerCache();

        $offerKind = $trial->isFreeTrial() ? 'free trial' : "{$trial->discount_percentage}% off promo";
        $audit->log(
            actor: $request->user(),
            action: 'free_trial.created',
            targetType: 'free_trial',
            targetId: (int) $trial->id,
            reason: $validated['reason'] ?? "Created {$trial->planLabel()} {$offerKind} ({$trial->target_type}).",
            before: [],
            after: [
                'name' => $trial->name,
                'plan_key' => $trial->plan_key,
                'applicable_plans' => $trial->planKeys(),
                'discount_percentage' => $trial->discount_percentage,
                'header_tag_label' => $trial->header_tag_label,
                'target_type' => $trial->target_type,
                'user_id' => $trial->user_id,
                'code' => $trial->code,
                'duration' => $trial->durationLabel(),
                'starts_at' => $trial->starts_at?->toIso8601String(),
                'claim_deadline_at' => $trial->claim_deadline_at?->toIso8601String(),
                'ends_at' => $trial->ends_at?->toIso8601String(),
                'status' => $trial->status,
            ],
            request: $request,
        );

        $msg = $targetUser
            ? ($isScheduled
                ? "Scheduled {$trial->planLabel()} {$offerKind} for {$targetUser->email} starting {$startsAt->format('d/m/Y H:i')}."
                : ($trial->isFreeTrial()
                    ? "Activated {$trial->planLabel()} free trial for {$targetUser->email} until {$endsAt?->format('d/m/Y H:i')}."
                    : "Applied {$trial->discount_percentage}% off {$trial->planLabel()} promo for {$targetUser->email}."))
            : "Created {$trial->planLabel()} {$offerKind} campaign \"{$trial->name}\".";

        return back()->with('status', $msg);
    }

    public function update(Request $request, FreeTrial $freeTrial, FreeTrialService $trialService, AuditLogger $audit): RedirectResponse
    {
        if ($request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        } else {
            $request->merge(['code' => null]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'modal_badge' => ['nullable', 'string', 'max:80'],
            'modal_headline' => ['nullable', 'string', 'max:160'],
            'modal_cta_label' => ['nullable', 'string', 'max:80'],
            'modal_footer_note' => ['nullable', 'string', 'max:200'],
            'header_tag_label' => ['nullable', 'string', 'max:60'],
            'plan_key' => ['nullable', 'required_without:applicable_plans', Rule::in(FreeTrial::PLAN_KEYS)],
            'applicable_plans' => ['nullable', 'array', 'min:1'],
            'applicable_plans.*' => [Rule::in(FreeTrial::PLAN_KEYS)],
            'discount_percentage' => ['nullable', 'integer', 'min:1', 'max:100'],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('free_trials', 'code')->ignore($freeTrial->id)],
            'eligibility' => ['nullable', Rule::in(FreeTrial::ELIGIBILITY_OPTIONS)],
            'duration_value' => ['required', 'integer', 'min:1', 'max:365'],
            'duration_unit' => ['required', Rule::in(FreeTrial::DURATION_UNITS)],
            'starts_at' => ['nullable', 'date'],
            'claim_deadline_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['required', Rule::in(FreeTrial::STATUSES)],
            'auto_apply_on_signup' => ['sometimes', 'boolean'],
            'notify_user' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $startsAt = filled($validated['starts_at'] ?? null)
            ? Carbon::parse($validated['starts_at'])
            : $freeTrial->starts_at;
        $claimDeadlineAt = $freeTrial->target_type === 'campaign'
            ? (filled($validated['claim_deadline_at'] ?? null)
                ? Carbon::parse($validated['claim_deadline_at'])
                : null)
            : null;
        $endsAt = filled($validated['ends_at'] ?? null)
            ? Carbon::parse($validated['ends_at'])
            : $freeTrial->ends_at;

        if ($startsAt && $endsAt && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'End date/time must be after the start date/time.',
            ]);
        }

        if ($claimDeadlineAt !== null && $startsAt && $claimDeadlineAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'claim_deadline_at' => 'Eligibility cutoff must be after the start date/time.',
            ]);
        }

        if ($claimDeadlineAt !== null && $endsAt && $claimDeadlineAt->greaterThan($endsAt)) {
            throw ValidationException::withMessages([
                'claim_deadline_at' => 'Eligibility cutoff must be on or before the promo end date/time.',
            ]);
        }

        $before = $freeTrial->only(['name', 'plan_key', 'applicable_plans', 'discount_percentage', 'header_tag_label', 'code', 'duration_value', 'duration_unit', 'starts_at', 'claim_deadline_at', 'ends_at', 'max_uses', 'status']);

        $durationValue = (int) $validated['duration_value'];
        $durationUnit = (string) $validated['duration_unit'];
        $applicablePlans = $this->resolveApplicablePlans(
            $validated['applicable_plans'] ?? null,
            $validated['plan_key'] ?? $freeTrial->plan_key,
            $freeTrial->target_type === 'user',
        );
        $discountPercentage = array_key_exists('discount_percentage', $validated) && $validated['discount_percentage'] !== null
            ? (int) $validated['discount_percentage']
            : (int) ($freeTrial->discount_percentage ?? 100);
        $headerTagLabel = array_key_exists('header_tag_label', $validated)
            ? (filled($validated['header_tag_label']) ? trim((string) $validated['header_tag_label']) : null)
            : $freeTrial->header_tag_label;

        $freeTrial->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'modal_badge' => filled($validated['modal_badge'] ?? null) ? trim((string) $validated['modal_badge']) : null,
            'modal_headline' => filled($validated['modal_headline'] ?? null) ? trim((string) $validated['modal_headline']) : null,
            'modal_cta_label' => filled($validated['modal_cta_label'] ?? null) ? trim((string) $validated['modal_cta_label']) : null,
            'modal_footer_note' => filled($validated['modal_footer_note'] ?? null) ? trim((string) $validated['modal_footer_note']) : null,
            'header_tag_label' => $headerTagLabel,
            'plan_key' => $applicablePlans[0],
            'applicable_plans' => $applicablePlans,
            'discount_percentage' => $discountPercentage,
            'code' => $freeTrial->target_type === 'campaign' ? ($validated['code'] ?? null) : null,
            'eligibility' => $freeTrial->target_type === 'campaign' ? ($validated['eligibility'] ?? 'all') : 'all',
            'duration_value' => $durationValue,
            'duration_unit' => $durationUnit,
            'starts_at' => $startsAt,
            'claim_deadline_at' => $claimDeadlineAt,
            'ends_at' => $endsAt,
            'max_uses' => $freeTrial->target_type === 'campaign' ? ($validated['max_uses'] ?? null) : 1,
            'status' => $validated['status'],
            'auto_apply_on_signup' => $freeTrial->target_type === 'campaign' && $request->boolean('auto_apply_on_signup'),
            'notify_user' => $request->boolean('notify_user', true),
        ]);

        if ($freeTrial->target_type === 'user' && $freeTrial->user) {
            if ($validated['status'] === 'active' && $endsAt && $endsAt->isFuture()) {
                $trialService->activateForUser($freeTrial->fresh(), $freeTrial->user, $startsAt ?? now(), $endsAt, false);
            } elseif (in_array($validated['status'], ['ended', 'expired', 'paused', 'scheduled'], true)) {
                $trialService->revokeAllForTrial($freeTrial, $validated['status'] === 'expired' ? 'expired' : 'revoked');
            }
        }
        $trialService->forgetBannerCache();

        $audit->log(
            actor: $request->user(),
            action: 'free_trial.updated',
            targetType: 'free_trial',
            targetId: (int) $freeTrial->id,
            reason: $validated['reason'],
            before: $before,
            after: $freeTrial->fresh()->only(['name', 'plan_key', 'applicable_plans', 'discount_percentage', 'header_tag_label', 'code', 'duration_value', 'duration_unit', 'starts_at', 'claim_deadline_at', 'ends_at', 'max_uses', 'status']),
            request: $request,
        );

        return back()->with('status', "Free trial \"{$freeTrial->name}\" updated.");
    }

    public function extend(Request $request, FreeTrial $freeTrial, FreeTrialService $trialService, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:365'],
            'unit' => ['required', Rule::in(FreeTrial::DURATION_UNITS)],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $base = $freeTrial->ends_at && $freeTrial->ends_at->isFuture()
            ? $freeTrial->ends_at->copy()
            : now();
        $newEndsAt = $this->computeEnd($base, (int) $validated['amount'], $validated['unit']);
        $beforeEnd = $freeTrial->ends_at?->toIso8601String();

        $trialService->syncExtendedEndDate($freeTrial, $newEndsAt);

        $audit->log(
            actor: $request->user(),
            action: 'free_trial.extended',
            targetType: 'free_trial',
            targetId: (int) $freeTrial->id,
            reason: $validated['reason'] ?? "Extended free trial by {$validated['amount']} {$validated['unit']}.",
            before: ['ends_at' => $beforeEnd],
            after: ['ends_at' => $newEndsAt->toIso8601String()],
            request: $request,
        );

        return back()->with('status', "Extended \"{$freeTrial->name}\" until {$newEndsAt->format('d/m/Y H:i')}.");
    }

    public function updateStatus(Request $request, FreeTrial $freeTrial, FreeTrialService $trialService, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'paused', 'ended'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $beforeStatus = $freeTrial->status;
        $newStatus = $validated['status'];

        $freeTrial->update(['status' => $newStatus]);

        if ($newStatus === 'ended') {
            $trialService->revokeAllForTrial($freeTrial, 'revoked');
        } elseif ($newStatus === 'paused' && $freeTrial->target_type === 'user') {
            $trialService->revokeAllForTrial($freeTrial, 'revoked');
        } elseif ($newStatus === 'active' && $freeTrial->target_type === 'user' && $freeTrial->user) {
            $end = $freeTrial->ends_at && $freeTrial->ends_at->isFuture()
                ? $freeTrial->ends_at
                : $freeTrial->computeEndsAt(now());
            $freeTrial->update(['ends_at' => $end]);
            $trialService->activateForUser($freeTrial->fresh(), $freeTrial->user, now(), $end, false);
        }
        $trialService->forgetBannerCache();

        $audit->log(
            actor: $request->user(),
            action: "free_trial.{$newStatus}",
            targetType: 'free_trial',
            targetId: (int) $freeTrial->id,
            reason: $validated['reason'],
            before: ['status' => $beforeStatus],
            after: ['status' => $newStatus],
            request: $request,
        );

        return back()->with('status', "Free trial \"{$freeTrial->name}\" is now {$newStatus}.");
    }

    public function destroy(Request $request, FreeTrial $freeTrial, FreeTrialService $trialService, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $snapshot = $freeTrial->only(['id', 'name', 'plan_key', 'target_type', 'code', 'status']);
        $trialService->revokeAllForTrial($freeTrial, 'revoked');
        $freeTrial->delete();
        $trialService->forgetBannerCache();

        $audit->log(
            actor: $request->user(),
            action: 'free_trial.deleted',
            targetType: 'free_trial',
            targetId: (int) $snapshot['id'],
            reason: $validated['reason'],
            before: $snapshot,
            after: [],
            request: $request,
        );

        return back()->with('status', "Free trial \"{$snapshot['name']}\" deleted.");
    }

    public function revokeRedemption(
        Request $request,
        FreeTrialRedemption $redemption,
        FreeTrialService $trialService,
        AuditLogger $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $trialService->revokeRedemption($redemption, 'revoked');

        $audit->log(
            actor: $request->user(),
            action: 'free_trial_redemption.revoked',
            targetType: 'free_trial_redemption',
            targetId: (int) $redemption->id,
            reason: $validated['reason'],
            before: ['status' => 'active'],
            after: ['status' => 'revoked'],
            request: $request,
        );

        return back()->with('status', 'User trial access revoked.');
    }

    /**
     * @param  array<int, string>|null  $applicablePlans
     * @return array<int, string>
     */
    private function resolveApplicablePlans(?array $applicablePlans, ?string $fallbackPlanKey, bool $singleOnly = false): array
    {
        $normalized = array_values(array_unique(array_filter(
            $applicablePlans ?? [],
            fn ($key) => is_string($key) && in_array($key, FreeTrial::PLAN_KEYS, true),
        )));

        if ($normalized === [] && $fallbackPlanKey !== null && in_array($fallbackPlanKey, FreeTrial::PLAN_KEYS, true)) {
            $normalized = [$fallbackPlanKey];
        }

        if ($normalized === []) {
            $normalized = ['pro'];
        }

        return $singleOnly ? [$normalized[0]] : $normalized;
    }

    private function computeEnd(Carbon $start, int $value, string $unit): Carbon
    {
        $base = $start->copy();

        return match ($unit) {
            'hours' => $base->addHours($value),
            'weeks' => $base->addWeeks($value),
            'months' => $base->addMonths($value),
            default => $base->addDays($value),
        };
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function deriveDurationFromWindow(Carbon $start, Carbon $end): array
    {
        $hours = max(1, (int) round($start->diffInMinutes($end, true) / 60));

        if ($hours < 48) {
            return [$hours, 'hours'];
        }

        $days = max(1, (int) round($hours / 24));
        if ($days >= 28 && $days <= 31) {
            return [1, 'months'];
        }
        if ($days >= 58 && $days <= 62) {
            return [2, 'months'];
        }
        if ($days >= 88 && $days <= 93) {
            return [3, 'months'];
        }
        if ($days >= 7 && $days < 28 && $days % 7 === 0) {
            return [(int) ($days / 7), 'weeks'];
        }

        return [min(365, $days), 'days'];
    }
}
