<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', 'all'));
        $status = trim((string) $request->query('status', 'all'));

        $query = User::query()->withCount(['stores', 'managedStores', 'orders'])->latest();

        if (in_array($role, ['customer', 'vendor', 'admin'], true)) {
            $query->where('role', $role);
        } else {
            $role = 'all';
        }

        if ($status === 'suspended' || $status === 'deactivated') {
            $query->where('is_suspended', true);
            $status = 'suspended';
        } elseif ($status === 'unverified') {
            $query->where('is_suspended', false)->whereNull('email_verified_at');
        } elseif ($status === 'active') {
            $query->where('is_suspended', false)->whereNotNull('email_verified_at');
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->where(function ($users) use ($search): void {
                $users->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('student_id', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate(20)->withQueryString()->through(fn (User $user) => [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'studentId' => $user->student_id,
            'phone' => $user->phone,
            'whatsappNumber' => $user->whatsapp_number,
            'telegramChatId' => $user->telegram_chat_id,
            'campusZone' => $user->campus_zone,
            'pickupLocation' => $user->pickup_location,
            'billingHostel' => $user->billing_hostel,
            'billingRoom' => $user->billing_room,
            'sellerTier' => $user->seller_tier,
            'subscriptionStatus' => $user->paystack_subscription_status,
            'nextPaymentAt' => $user->paystack_subscription_next_payment_at?->format('Y-m-d'),
            'emailVerified' => $user->hasVerifiedEmail(),
            'emailVerifiedAt' => $user->email_verified_at?->toIso8601String(),
            'isSuspended' => (bool) $user->is_suspended,
            'suspensionReason' => $user->suspension_reason,
            'suspendedAt' => $user->suspended_at?->toIso8601String(),
            'storesCount' => (int) $user->stores_count,
            'linkedStoresCount' => (int) $user->managed_stores_count,
            'ordersCount' => (int) $user->orders_count,
            'createdAt' => $user->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/Users', [
            'badges' => AdminContext::badges(),
            'users' => $users,
            'search' => $search,
            'roleFilter' => $role,
            'statusFilter' => $status,
            'campusZones' => Store::CAMPUS_ZONES,
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $normalizedEmail = strtolower(trim((string) $request->input('email', '')));
        $request->merge(['email' => $normalizedEmail]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
            'role' => ['required', Rule::in(['customer', 'vendor', 'admin'])],
            'student_id' => ['nullable', 'string', 'max:50', 'unique:users,student_id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_chat_id' => ['nullable', 'string', 'max:60'],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_hostel' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
            'seller_tier' => ['nullable', Rule::in(['none', 'basic', 'paid'])],
            'subscription_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'mark_verified' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        if (User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
        }

        $tier = $validated['role'] === 'vendor'
            ? ($validated['seller_tier'] ?? 'none')
            : 'none';
        $hasPaidTier = in_array($tier, ['basic', 'paid'], true);
        $markVerified = $request->boolean('mark_verified', true) || $validated['role'] === 'admin';

        $user = DB::transaction(function () use ($validated, $normalizedEmail, $tier, $hasPaidTier, $markVerified): User {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => $normalizedEmail,
                'password' => $validated['password'],
                'role' => $validated['role'],
                'student_id' => filled($validated['student_id'] ?? null) ? trim((string) $validated['student_id']) : null,
                'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
                'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
                'telegram_chat_id' => filled($validated['telegram_chat_id'] ?? null) ? trim((string) $validated['telegram_chat_id']) : null,
                'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
                'billing_hostel' => ($validated['billing_hostel'] ?? null) ?: null,
                'billing_room' => filled($validated['billing_room'] ?? null) ? trim((string) $validated['billing_room']) : null,
                'seller_tier' => $tier,
                'seller_plan_selected' => $validated['role'] !== 'vendor' || $hasPaidTier,
                'paystack_subscription_status' => $hasPaidTier ? 'active' : null,
                'paystack_subscription_next_payment_at' => $hasPaidTier
                    ? now()->addDays((int) ($validated['subscription_days'] ?? 30))
                    : null,
            ]);

            if ($markVerified) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $user;
        });

        $audit->log(
            actor: $request->user(),
            action: 'user.created',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'] ?? 'Created via platform admin console.',
            after: ['email' => $user->email, 'role' => $user->role, 'seller_tier' => $user->seller_tier],
            request: $request,
        );

        return back()->with('status', "User {$user->email} created.");
    }

    public function update(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $normalizedEmail = strtolower(trim((string) $request->input('email', $user->email)));
        $request->merge(['email' => $normalizedEmail]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
            'role' => ['required', Rule::in(['customer', 'vendor', 'admin'])],
            'student_id' => ['nullable', 'string', 'max:50', Rule::unique('users', 'student_id')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_chat_id' => ['nullable', 'string', 'max:60'],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'pickup_location' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_hostel' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
            'seller_tier' => ['nullable', Rule::in(['none', 'basic', 'paid'])],
            'subscription_status' => ['nullable', Rule::in(['active', 'non_renewing', 'cancelled', 'expired'])],
            'next_payment_at' => ['nullable', 'date'],
            'email_verified' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        if (User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address is already used by another account.']);
        }

        if ($user->is($request->user()) && $validated['role'] !== $user->role) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own role.']);
        }

        if ($user->role === 'admin' && $validated['role'] !== 'admin') {
            $otherActiveAdmins = User::where('role', 'admin')
                ->where('is_suspended', false)
                ->whereKeyNot($user->id)
                ->count();

            if ($otherActiveAdmins === 0) {
                throw ValidationException::withMessages(['role' => 'Cannot demote the last active platform administrator.']);
            }
        }

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'seller_tier' => $user->seller_tier,
        ];

        $tier = $validated['seller_tier'] ?? $user->seller_tier;
        $updates = [
            'name' => trim($validated['name']),
            'email' => $normalizedEmail,
            'role' => $validated['role'],
            'student_id' => filled($validated['student_id'] ?? null) ? trim((string) $validated['student_id']) : null,
            'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
            'telegram_chat_id' => filled($validated['telegram_chat_id'] ?? null) ? trim((string) $validated['telegram_chat_id']) : null,
            'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
            'pickup_location' => ($validated['pickup_location'] ?? null) ?: null,
            'billing_hostel' => ($validated['billing_hostel'] ?? null) ?: null,
            'billing_room' => filled($validated['billing_room'] ?? null) ? trim((string) $validated['billing_room']) : null,
            'seller_tier' => $tier,
        ];

        if (filled($validated['password'] ?? null)) {
            $updates['password'] = $validated['password'];
        }

        if (array_key_exists('subscription_status', $validated)) {
            $updates['paystack_subscription_status'] = ($validated['subscription_status'] ?? null) ?: null;
        } elseif (in_array($tier, ['basic', 'paid'], true) && blank($user->paystack_subscription_status)) {
            $updates['paystack_subscription_status'] = 'active';
        }

        if (filled($validated['next_payment_at'] ?? null)) {
            $updates['paystack_subscription_next_payment_at'] = Carbon::parse($validated['next_payment_at'])->endOfDay();
        } elseif (in_array($tier, ['basic', 'paid'], true) && $user->paystack_subscription_next_payment_at === null) {
            $updates['paystack_subscription_next_payment_at'] = now()->addDays(30);
        }

        if (in_array($tier, ['basic', 'paid'], true)) {
            $updates['seller_plan_selected'] = true;
        }

        if ($request->has('email_verified')) {
            $updates['email_verified_at'] = $request->boolean('email_verified') || $validated['role'] === 'admin'
                ? ($user->email_verified_at ?? now())
                : null;
        }

        DB::transaction(function () use ($user, $updates, $tier): void {
            $user->forceFill($updates)->save();

            if (in_array($tier, ['basic', 'paid'], true)) {
                $user->stores()->update(['billing_tier' => $tier]);
            }
        });

        $audit->log(
            actor: $request->user(),
            action: 'user.updated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'] ?? 'Updated via platform admin console.',
            before: $before,
            after: ['email' => $user->email, 'role' => $user->role, 'seller_tier' => $user->seller_tier],
            request: $request,
        );

        return back()->with('status', "User {$user->email} updated.");
    }

    public function destroy(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'You cannot delete your own administrator account.']);
        }

        if ($user->role === 'admin' && User::where('role', 'admin')->where('is_suspended', false)->whereKeyNot($user->id)->count() === 0) {
            throw ValidationException::withMessages(['user' => 'Cannot delete the last active platform administrator.']);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['name' => $user->name, 'email' => $user->email, 'role' => $user->role];
        $deletedId = (int) $user->id;
        $deletedEmail = $user->email;

        DB::transaction(function () use ($user): void {
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $user->cartItems()->delete();
            $user->delete();
        });

        $audit->log(
            actor: $request->user(),
            action: 'user.deleted',
            targetType: 'user',
            targetId: $deletedId,
            reason: $validated['reason'] ?? 'Deleted via platform admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "User {$deletedEmail} deleted.");
    }

    public function suspend(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['reason' => 'You cannot deactivate your own administrator account.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_suspended' => (bool) $user->is_suspended];
        $storesDisabled = 0;

        DB::transaction(function () use ($user, $validated, &$storesDisabled): void {
            $user->forceFill([
                'is_suspended' => true,
                'suspended_at' => now(),
                'suspension_reason' => $validated['reason'],
                'remember_token' => null,
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $user->cartItems()->delete();

            $storesDisabled = $user->stores()
                ->whereNull('suspended_at')
                ->update([
                    'is_active' => false,
                    'suspended_at' => now(),
                    'suspension_reason' => 'Account deactivated: ' . $validated['reason'],
                ]);
            $user->stores()->where('is_active', true)->update(['is_active' => false]);
        });

        $audit->log(
            actor: $request->user(),
            action: 'user.suspended',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_suspended' => true, 'stores_disabled' => $storesDisabled],
            request: $request,
        );

        return back()->with('status', "Account {$user->email} has been deactivated and all usage has been disabled.");
    }

    public function reactivate(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_suspended' => (bool) $user->is_suspended];

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'is_suspended' => false,
                'suspended_at' => null,
                'suspension_reason' => null,
            ])->save();

            $user->stores()
                ->where('suspension_reason', 'like', 'Account deactivated:%')
                ->update([
                    'is_active' => true,
                    'suspended_at' => null,
                    'suspension_reason' => null,
                ]);
        });

        $audit->log(
            actor: $request->user(),
            action: 'user.reactivated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_suspended' => false],
            request: $request,
        );

        return back()->with('status', "User {$user->email} has been reactivated.");
    }

    public function activate(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($user->is_suspended) {
            throw ValidationException::withMessages([
                'reason' => 'Reactivate this deactivated account before activating its email.',
            ]);
        }

        $before = ['email_verified_at' => $user->email_verified_at?->toIso8601String()];
        $user->markEmailAsVerified();

        $audit->log(
            actor: $request->user(),
            action: 'user.activated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: $before,
            after: ['email_verified_at' => $user->fresh()?->email_verified_at?->toIso8601String()],
            request: $request,
        );

        return back()->with('status', "Account {$user->email} has been activated.");
    }

    public function updateRole(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['reason' => 'You cannot change your own role.']);
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(['customer', 'vendor', 'admin'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($user->role === 'admin' && $validated['role'] !== 'admin') {
            $otherActiveAdmins = User::where('role', 'admin')
                ->where('is_suspended', false)
                ->whereKeyNot($user->id)
                ->count();

            if ($otherActiveAdmins === 0) {
                throw ValidationException::withMessages(['reason' => 'Cannot demote the last active platform administrator.']);
            }
        }

        $before = ['role' => $user->role];
        $updates = ['role' => $validated['role']];
        if ($validated['role'] === 'admin') {
            $updates['seller_plan_selected'] = true;
            if ($user->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }
        }
        $user->forceFill($updates)->save();

        $audit->log(
            actor: $request->user(),
            action: 'user.role_updated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: $before,
            after: ['role' => $validated['role']],
            request: $request,
        );

        return back()->with('status', "{$user->email} role updated to {$validated['role']}.");
    }
}
