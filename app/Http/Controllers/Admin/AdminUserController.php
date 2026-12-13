<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\AdminContext;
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

        $query = User::query()->withCount(['stores', 'orders'])->latest();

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
            'sellerTier' => $user->seller_tier,
            'emailVerified' => $user->hasVerifiedEmail(),
            'emailVerifiedAt' => $user->email_verified_at?->toIso8601String(),
            'isSuspended' => (bool) $user->is_suspended,
            'suspensionReason' => $user->suspension_reason,
            'suspendedAt' => $user->suspended_at?->toIso8601String(),
            'storesCount' => (int) $user->stores_count,
            'ordersCount' => (int) $user->orders_count,
            'createdAt' => $user->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Admin/Users', [
            'badges' => AdminContext::badges(),
            'users' => $users,
            'search' => $search,
            'roleFilter' => $role,
            'statusFilter' => $status,
        ]);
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
