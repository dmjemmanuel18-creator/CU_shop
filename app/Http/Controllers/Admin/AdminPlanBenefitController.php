<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlanBenefit;
use App\Models\Store;
use App\Models\StoreBenefitOverride;
use App\Services\AuditLogger;
use App\Services\PlanBenefitService;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminPlanBenefitController extends Controller
{
    public function index(PlanBenefitService $benefitService): Response
    {
        $benefitService->ensureDefaultsSeeded();

        $benefits = PlanBenefit::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (PlanBenefit $benefit) => [
                'id' => (int) $benefit->id,
                'key' => $benefit->key,
                'name' => $benefit->name,
                'description' => $benefit->description,
                'valueType' => $benefit->value_type,
                'freeValue' => $benefit->free_value,
                'paidValue' => $benefit->paid_value,
                'sortOrder' => (int) $benefit->sort_order,
                'isActive' => (bool) $benefit->is_active,
                'isCustomized' => (bool) $benefit->is_customized,
                'isCore' => $benefit->isCore(),
            ])->values();

        $overrides = StoreBenefitOverride::query()
            ->with(['store:id,name,slug,billing_tier', 'benefit:id,key,name,value_type', 'grantor:id,name,email'])
            ->latest('updated_at')
            ->get()
            ->map(fn (StoreBenefitOverride $override) => [
                'id' => (int) $override->id,
                'storeId' => (int) $override->store_id,
                'storeName' => $override->store?->name ?? 'Unknown store',
                'storeSlug' => $override->store?->slug ?? '',
                'storeTier' => $override->store?->billing_tier ?? 'basic',
                'benefitId' => (int) $override->plan_benefit_id,
                'benefitKey' => $override->benefit?->key ?? '',
                'benefitName' => $override->benefit?->name ?? 'Benefit',
                'value' => $override->value,
                'note' => $override->note,
                'grantedBy' => $override->grantor?->name ?? 'Admin',
                'expiresAt' => $override->expires_at?->toIso8601String(),
                'isExpired' => $override->isExpired(),
            ])->values();

        $stores = Store::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'billing_tier'])
            ->map(fn (Store $store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'billingTier' => $store->billing_tier,
            ])->values();

        return Inertia::render('Admin/Benefits', [
            'badges' => AdminContext::badges(),
            'benefits' => $benefits,
            'overrides' => $overrides,
            'stores' => $stores,
        ]);
    }

    public function store(Request $request, PlanBenefitService $benefitService, AuditLogger $audit): RedirectResponse
    {
        $benefitService->ensureDefaultsSeeded();

        $request->merge([
            'key' => strtolower(trim((string) $request->input('key'))),
        ]);

        $validated = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', Rule::unique('plan_benefits', 'key')],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'value_type' => ['required', Rule::in(['boolean', 'number', 'text'])],
            'free_value' => ['nullable', 'string', 'max:120'],
            'paid_value' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $benefit = PlanBenefit::create([
            'key' => $validated['key'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'value_type' => $validated['value_type'],
            'free_value' => $validated['free_value'] ?? ($validated['value_type'] === 'boolean' ? 'false' : ''),
            'paid_value' => $validated['paid_value'] ?? ($validated['value_type'] === 'boolean' ? 'true' : ''),
            'sort_order' => (int) ($validated['sort_order'] ?? 50),
            'is_active' => $request->boolean('is_active', true),
            'is_customized' => true,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'plan_benefit.created',
            targetType: 'plan_benefit',
            targetId: (int) $benefit->id,
            reason: $validated['reason'],
            after: $benefit->only(['key', 'name', 'free_value', 'paid_value', 'is_active']),
            request: $request,
        );

        $benefitService->flushCache();

        return back()->with('status', "Plan benefit \"{$benefit->name}\" created.");
    }

    public function update(Request $request, PlanBenefit $benefit, PlanBenefitService $benefitService, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'value_type' => ['required', Rule::in(['boolean', 'number', 'text'])],
            'free_value' => ['nullable', 'string', 'max:120'],
            'paid_value' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = $benefit->only(['name', 'free_value', 'paid_value', 'is_active']);

        $benefit->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'value_type' => $validated['value_type'],
            'free_value' => $validated['free_value'] ?? '',
            'paid_value' => $validated['paid_value'] ?? '',
            'sort_order' => (int) ($validated['sort_order'] ?? $benefit->sort_order),
            'is_active' => $request->boolean('is_active', true),
            'is_customized' => true,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'plan_benefit.updated',
            targetType: 'plan_benefit',
            targetId: (int) $benefit->id,
            reason: $validated['reason'],
            before: $before,
            after: $benefit->only(['name', 'free_value', 'paid_value', 'is_active']),
            request: $request,
        );

        $benefitService->flushCache();

        return back()->with('status', "Plan benefit \"{$benefit->name}\" updated.");
    }

    public function destroy(Request $request, PlanBenefit $benefit, PlanBenefitService $benefitService, AuditLogger $audit): RedirectResponse
    {
        if ($benefit->isCore()) {
            throw ValidationException::withMessages([
                'reason' => 'Core system benefits cannot be deleted. Toggle them inactive or edit their values instead.',
            ]);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $snapshot = $benefit->only(['id', 'key', 'name']);
        $benefit->delete();
        $benefitService->flushCache();

        $audit->log(
            actor: $request->user(),
            action: 'plan_benefit.deleted',
            targetType: 'plan_benefit',
            targetId: (int) $snapshot['id'],
            reason: $validated['reason'],
            before: $snapshot,
            request: $request,
        );

        return back()->with('status', "Plan benefit \"{$snapshot['name']}\" deleted.");
    }

    public function upsertStoreOverride(Request $request, PlanBenefitService $benefitService, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'plan_benefit_id' => ['required', 'integer', 'exists:plan_benefits,id'],
            'value' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $store = Store::findOrFail($validated['store_id']);
        $benefit = PlanBenefit::findOrFail($validated['plan_benefit_id']);

        $existing = StoreBenefitOverride::where('store_id', $store->id)
            ->where('plan_benefit_id', $benefit->id)
            ->first();
        $before = $existing ? $existing->only(['value', 'expires_at']) : [];

        $override = StoreBenefitOverride::updateOrCreate(
            ['store_id' => $store->id, 'plan_benefit_id' => $benefit->id],
            [
                'value' => trim($validated['value']),
                'note' => $validated['note'] ?? null,
                'granted_by' => $request->user()->id,
                'expires_at' => $validated['expires_at'] ?? null,
            ],
        );
        $benefitService->flushCache();

        $audit->log(
            actor: $request->user(),
            action: 'store_benefit.overridden',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['benefit' => $benefit->key, 'value' => $override->value, 'expires_at' => $override->expires_at?->toIso8601String()],
            request: $request,
        );

        return back()->with('status', "Override saved for {$store->name} ({$benefit->name}).");
    }

    public function destroyStoreOverride(Request $request, StoreBenefitOverride $override, PlanBenefitService $benefitService, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $override->loadMissing(['store', 'benefit']);
        $before = ['store_id' => $override->store_id, 'benefit' => $override->benefit?->key, 'value' => $override->value];
        $storeName = $override->store?->name ?? 'Shop';
        $override->delete();
        $benefitService->flushCache();

        $audit->log(
            actor: $request->user(),
            action: 'store_benefit.override_removed',
            targetType: 'store',
            targetId: (int) $before['store_id'],
            reason: $validated['reason'],
            before: $before,
            request: $request,
        );

        return back()->with('status', "Shop benefit override removed for {$storeName}.");
    }
}
