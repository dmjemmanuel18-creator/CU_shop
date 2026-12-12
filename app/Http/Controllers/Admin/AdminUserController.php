<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        if ($status === 'suspended') {
            $query->where('is_suspended', true);
        } elseif ($status === 'active') {
            $query->where('is_suspended', false);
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
            throw ValidationException::withMessages(['reason' => 'You cannot suspend your own administrator account.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_suspended' => (bool) $user->is_suspended];
        $user->forceFill([
            'is_suspended' => true,
            'suspended_at' => now(),
            'suspension_reason' => $validated['reason'],
        ])->save();

        $audit->log(
            actor: $request->user(),
            action: 'user.suspended',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_suspended' => true],
            request: $request,
        );

        return back()->with('status', "User {$user->email} has been suspended.");
    }

    public function reactivate(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_suspended' => (bool) $user->is_suspended];
        $user->forceFill([
            'is_suspended' => false,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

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
