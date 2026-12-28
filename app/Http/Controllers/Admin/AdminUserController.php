<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SellerSubscriptionLifecycleService;
use App\Support\AdminContext;
use Illuminate\Support\Carbon;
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

        $query = User::query()
            ->withCount([
                'stores' => fn ($s) => $s->where('is_demo', false),
                'managedStores',
                'orders',
            ])
            ->latest();

        if ($role === 'buyer' || $role === 'customer') {
            $query->where('role', 'customer');
            $role = 'buyer';
        } elseif ($role === 'shop_owner') {
            $query->where('role', 'vendor')->where(function ($sub): void {
                $sub->whereIn('seller_tier', ['basic', 'paid'])
                    ->orWhereHas('stores', fn ($s) => $s->where('is_demo', false))
                    ->orWhereHas('managedStores');
            });
        } elseif ($role === 'seller') {
            $query->where('role', 'vendor')
                ->where(fn ($sub) => $sub->whereNull('seller_tier')->orWhereNotIn('seller_tier', ['basic', 'paid']))
                ->whereDoesntHave('stores', fn ($s) => $s->where('is_demo', false))
                ->whereDoesntHave('managedStores');
        } elseif ($role === 'vendor') {
            $query->where('role', 'vendor');
        } elseif ($role === 'admin') {
            $query->where('role', 'admin');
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

        $users = $query->paginate(20)->withQueryString()->through(function (User $user) {
            $adminRole = $this->resolveAdminRole(
                $user,
                (int) $user->stores_count,
                (int) $user->managed_stores_count,
            );

            return [
                'id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'adminRole' => $adminRole,
                'studentId' => $user->student_id,
                'phone' => $user->phone,
                'whatsappNumber' => $user->whatsapp_number,
                'telegramHandle' => $user->telegram_handle,
                'snapchatHandle' => $user->snapchat_handle,
                'instagramHandle' => $user->instagram_handle,
                'tiktokHandle' => $user->tiktok_handle,
                'telegramChatId' => $user->telegram_chat_id,
                'campusZone' => $user->campus_zone,
                'pickupLocation' => $user->pickup_location,
                'billingHostel' => $user->billing_hostel,
                'billingRoom' => $user->billing_room,
                'sellerTier' => $user->seller_tier ?: 'none',
                'subscriptionStatus' => $user->paystack_subscription_status,
                'nextPaymentAt' => $user->paystack_subscription_next_payment_at?->format('Y-m-d'),
                'directTier' => $user->effectiveDirectTier(),
                'directSubscriptionStatus' => $user->direct_paystack_subscription_status,
                'directNextPaymentAt' => $user->direct_paystack_subscription_next_payment_at?->format('Y-m-d'),
                'directVerified' => $user->isDirectVerified(),
                'emailVerified' => $user->hasVerifiedEmail(),
                'emailVerifiedAt' => $user->email_verified_at?->toIso8601String(),
                'isSuspended' => (bool) $user->is_suspended,
                'suspensionReason' => $user->suspension_reason,
                'suspendedAt' => $user->suspended_at?->toIso8601String(),
                'storesCount' => (int) $user->stores_count,
                'linkedStoresCount' => (int) $user->managed_stores_count,
                'ordersCount' => (int) $user->orders_count,
                'createdAt' => $user->created_at?->toIso8601String(),
            ];
        });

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
            'role' => ['required', Rule::in(['buyer', 'seller', 'shop_owner', 'customer', 'vendor', 'admin'])],
            'student_id' => ['nullable', 'string', 'max:50', 'unique:users,student_id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:80'],
            'snapchat_handle' => ['nullable', 'string', 'max:80'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'tiktok_handle' => ['nullable', 'string', 'max:80'],
            'telegram_chat_id' => ['nullable', 'string', 'max:60'],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_hostel' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
            'seller_tier' => ['nullable', Rule::in(['none', 'basic', 'paid', 'direct_free', 'direct_plus'])],
            'direct_tier' => ['nullable', Rule::in(['free', 'plus'])],
            'subscription_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'mark_verified' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        if (User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
        }

        $inputRole = $validated['role'];
        $dbRole = $this->toDatabaseRole($inputRole);
        $rawSellerTier = $validated['seller_tier'] ?? null;
        $rawDirectTier = $validated['direct_tier'] ?? null;

        // Support unified tier dropdown values (direct_free / direct_plus) as well as separate direct_tier.
        if ($rawSellerTier === 'direct_plus') {
            $tier = 'none';
            $directTier = 'plus';
        } elseif ($rawSellerTier === 'direct_free') {
            $tier = 'none';
            $directTier = 'free';
        } elseif ($inputRole === 'shop_owner') {
            $tier = in_array($rawSellerTier, ['basic', 'paid'], true) ? $rawSellerTier : 'basic';
            $directTier = $rawDirectTier === 'plus' ? 'plus' : 'free';
        } elseif ($inputRole === 'seller') {
            $tier = 'none';
            $directTier = $rawDirectTier === 'plus' ? 'plus' : 'free';
        } elseif ($dbRole === 'vendor') {
            $tier = in_array($rawSellerTier, ['basic', 'paid'], true) ? $rawSellerTier : 'none';
            $directTier = $rawDirectTier === 'plus' ? 'plus' : 'free';
        } else {
            $tier = 'none';
            $directTier = 'free';
        }

        $hasPaidTier = in_array($tier, ['basic', 'paid'], true);
        $hasDirectPlus = $dbRole === 'vendor' && $directTier === 'plus';
        $activeDays = max(1, (int) ($validated['subscription_days'] ?? 30));
        $markVerified = $request->boolean('mark_verified', true) || $dbRole === 'admin';

        $user = DB::transaction(function () use ($validated, $normalizedEmail, $dbRole, $tier, $directTier, $hasPaidTier, $hasDirectPlus, $activeDays, $markVerified): User {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => $normalizedEmail,
                'password' => $validated['password'],
                'role' => $dbRole,
                'student_id' => filled($validated['student_id'] ?? null) ? trim((string) $validated['student_id']) : null,
                'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
                'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
                'telegram_handle' => filled($validated['telegram_handle'] ?? null) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null,
                'snapchat_handle' => filled($validated['snapchat_handle'] ?? null) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null,
                'instagram_handle' => filled($validated['instagram_handle'] ?? null) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null,
                'tiktok_handle' => filled($validated['tiktok_handle'] ?? null) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null,
                'telegram_chat_id' => filled($validated['telegram_chat_id'] ?? null) ? trim((string) $validated['telegram_chat_id']) : null,
                'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
                'billing_hostel' => ($validated['billing_hostel'] ?? null) ?: null,
                'billing_room' => filled($validated['billing_room'] ?? null) ? trim((string) $validated['billing_room']) : null,
                'seller_tier' => $tier,
                'seller_plan_selected' => $dbRole !== 'vendor' || $hasPaidTier,
                'paystack_subscription_status' => $hasPaidTier ? 'active' : null,
                'paystack_subscription_next_payment_at' => $hasPaidTier ? now()->addDays($activeDays) : null,
                'direct_tier' => $directTier,
                'direct_paystack_subscription_status' => $hasDirectPlus ? 'active' : null,
                'direct_paystack_subscription_next_payment_at' => $hasDirectPlus ? now()->addDays($activeDays) : null,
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
            after: [
                'email' => $user->email,
                'role' => $user->role,
                'admin_role' => $inputRole,
                'seller_tier' => $user->seller_tier,
                'direct_tier' => $user->direct_tier,
            ],
            request: $request,
        );

        return back()->with('status', "User {$user->email} created.");
    }

    public function update(Request $request, User $user, AuditLogger $audit, SellerSubscriptionLifecycleService $lifecycle): RedirectResponse
    {
        $normalizedEmail = strtolower(trim((string) $request->input('email', $user->email)));
        $request->merge(['email' => $normalizedEmail]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'min:8', 'max:120'],
            'role' => ['required', Rule::in(['buyer', 'seller', 'shop_owner', 'customer', 'vendor', 'admin'])],
            'student_id' => ['nullable', 'string', 'max:50', Rule::unique('users', 'student_id')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'telegram_handle' => ['nullable', 'string', 'max:80'],
            'snapchat_handle' => ['nullable', 'string', 'max:80'],
            'instagram_handle' => ['nullable', 'string', 'max:80'],
            'tiktok_handle' => ['nullable', 'string', 'max:80'],
            'telegram_chat_id' => ['nullable', 'string', 'max:60'],
            'campus_zone' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'pickup_location' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_hostel' => ['nullable', 'string', Rule::in(Store::CAMPUS_ZONES)],
            'billing_room' => ['nullable', 'string', 'max:40'],
            'seller_tier' => ['nullable', Rule::in(['none', 'basic', 'paid', 'direct_free', 'direct_plus'])],
            'subscription_status' => ['nullable', Rule::in(['active', 'non_renewing', 'grace_period', 'cancelled', 'expired'])],
            'next_payment_at' => ['nullable', 'date'],
            'direct_tier' => ['nullable', Rule::in(['free', 'plus'])],
            'direct_subscription_status' => ['nullable', Rule::in(['active', 'non_renewing', 'grace_period', 'cancelled', 'expired'])],
            'direct_next_payment_at' => ['nullable', 'date'],
            'email_verified' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);

        if (User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address is already used by another account.']);
        }

        $inputRole = $validated['role'];
        $dbRole = $this->toDatabaseRole($inputRole);

        if ($user->is($request->user()) && $dbRole !== $user->role) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own role.']);
        }

        if ($user->role === 'admin' && $dbRole !== 'admin') {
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
            'direct_tier' => $user->direct_tier ?: 'free',
        ];

        $rawSellerTier = $validated['seller_tier'] ?? null;
        $rawDirectTier = $validated['direct_tier'] ?? null;

        if ($rawSellerTier === 'direct_plus') {
            $tier = 'none';
            $directTier = 'plus';
        } elseif ($rawSellerTier === 'direct_free') {
            $tier = 'none';
            $directTier = 'free';
        } elseif ($dbRole !== 'vendor') {
            $tier = 'none';
            $directTier = 'free';
        } elseif ($inputRole === 'shop_owner') {
            $tier = in_array($rawSellerTier, ['basic', 'paid'], true)
                ? $rawSellerTier
                : (in_array($user->seller_tier, ['basic', 'paid'], true) ? $user->seller_tier : 'basic');
            $directTier = $rawDirectTier ?? ($user->direct_tier ?: 'free');
        } elseif ($inputRole === 'seller') {
            $tier = 'none';
            $directTier = $rawDirectTier ?? ($user->direct_tier ?: 'free');
        } else {
            $tier = $rawSellerTier ?? ($user->seller_tier ?: 'none');
            $directTier = $rawDirectTier ?? ($user->direct_tier ?: 'free');
        }

        $updates = [
            'name' => trim($validated['name']),
            'email' => $normalizedEmail,
            'role' => $dbRole,
            'student_id' => filled($validated['student_id'] ?? null) ? trim((string) $validated['student_id']) : null,
            'phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : null,
            'whatsapp_number' => filled($validated['whatsapp_number'] ?? null) ? trim((string) $validated['whatsapp_number']) : null,
            'telegram_handle' => filled($validated['telegram_handle'] ?? null) ? ltrim(trim((string) $validated['telegram_handle']), '@') : null,
            'snapchat_handle' => filled($validated['snapchat_handle'] ?? null) ? ltrim(trim((string) $validated['snapchat_handle']), '@') : null,
            'instagram_handle' => filled($validated['instagram_handle'] ?? null) ? ltrim(trim((string) $validated['instagram_handle']), '@') : null,
            'tiktok_handle' => filled($validated['tiktok_handle'] ?? null) ? ltrim(trim((string) $validated['tiktok_handle']), '@') : null,
            'telegram_chat_id' => filled($validated['telegram_chat_id'] ?? null) ? trim((string) $validated['telegram_chat_id']) : null,
            'campus_zone' => ($validated['campus_zone'] ?? null) ?: null,
            'pickup_location' => ($validated['pickup_location'] ?? null) ?: null,
            'billing_hostel' => ($validated['billing_hostel'] ?? null) ?: null,
            'billing_room' => filled($validated['billing_room'] ?? null) ? trim((string) $validated['billing_room']) : null,
        ];

        if (filled($validated['password'] ?? null)) {
            $updates['password'] = $validated['password'];
        }

        if ($request->has('email_verified')) {
            $updates['email_verified_at'] = $request->boolean('email_verified') || $dbRole === 'admin'
                ? ($user->email_verified_at ?? now())
                : null;
        }

        $shopStatus = $validated['subscription_status'] ?? null;
        $shopNext = filled($validated['next_payment_at'] ?? null)
            ? Carbon::parse($validated['next_payment_at'])->endOfDay()
            : ($user->paystack_subscription_next_payment_at ?? now()->addDays(30));

        $directStatus = $validated['direct_subscription_status'] ?? null;
        $directNext = filled($validated['direct_next_payment_at'] ?? null)
            ? Carbon::parse($validated['direct_next_payment_at'])->endOfDay()
            : ($user->direct_paystack_subscription_next_payment_at ?? now()->addDays(30));

        $shouldSyncShopTier = array_key_exists('seller_tier', $validated)
            || in_array($inputRole, ['buyer', 'customer', 'seller', 'shop_owner'], true)
            || array_key_exists('subscription_status', $validated)
            || filled($validated['next_payment_at'] ?? null);

        $shouldSyncDirectTier = array_key_exists('direct_tier', $validated)
            || in_array($rawSellerTier, ['direct_free', 'direct_plus'], true)
            || in_array($inputRole, ['buyer', 'customer', 'admin'], true)
            || array_key_exists('direct_subscription_status', $validated)
            || filled($validated['direct_next_payment_at'] ?? null);

        DB::transaction(function () use (
            $user,
            $updates,
            $dbRole,
            $tier,
            $shopStatus,
            $shopNext,
            $directTier,
            $directStatus,
            $directNext,
            $shouldSyncShopTier,
            $shouldSyncDirectTier,
            $lifecycle,
        ): void {
            $user->forceFill($updates)->save();

            if ($shouldSyncShopTier) {
                if ($dbRole !== 'vendor' || $tier === 'none') {
                    if ($user->stores()->where('is_demo', false)->exists() || in_array($user->seller_tier, ['basic', 'paid'], true) || $shopStatus === 'expired' || $shopStatus === 'cancelled') {
                        $lifecycle->lockSellerShops($user, in_array($shopStatus, ['expired', 'cancelled'], true) ? $shopStatus : 'expired');
                    } else {
                        $user->forceFill([
                            'seller_tier' => 'none',
                            'seller_plan_selected' => $dbRole !== 'vendor',
                            'paystack_subscription_status' => null,
                            'paystack_subscription_next_payment_at' => null,
                            'subscription_grace_ends_at' => null,
                        ])->save();
                    }
                } elseif (in_array($shopStatus, ['expired', 'cancelled'], true)) {
                    $lifecycle->lockSellerShops($user, $shopStatus);
                } elseif ($shopStatus === 'grace_period') {
                    $lifecycle->enterGracePeriod($user);
                    if (filled($shopNext)) {
                        $user->forceFill(['subscription_grace_ends_at' => $shopNext])->save();
                    }
                } else {
                    $lifecycle->activatePlan($user, $tier, $user->paystack_subscription_code, $shopNext);
                    if ($shopStatus && $shopStatus !== 'active') {
                        $user->forceFill(['paystack_subscription_status' => $shopStatus])->save();
                    }
                }
            }

            if ($shouldSyncDirectTier) {
                if ($dbRole !== 'vendor' || $directTier === 'free') {
                    if ($user->direct_tier === 'plus' || in_array($directStatus, ['expired', 'cancelled'], true) || $user->direct_verification_status === 'verified') {
                        $lifecycle->expireDirectPlusToFree($user, in_array($directStatus, ['expired', 'cancelled'], true) ? $directStatus : 'expired');
                    } else {
                        $user->forceFill([
                            'direct_tier' => 'free',
                            'direct_paystack_subscription_status' => null,
                            'direct_paystack_subscription_next_payment_at' => null,
                            'direct_subscription_grace_ends_at' => null,
                        ])->save();
                    }
                } elseif (in_array($directStatus, ['expired', 'cancelled'], true)) {
                    $lifecycle->expireDirectPlusToFree($user, $directStatus);
                } elseif ($directStatus === 'grace_period') {
                    $lifecycle->enterDirectGracePeriod($user);
                    if (filled($directNext)) {
                        $user->forceFill(['direct_subscription_grace_ends_at' => $directNext])->save();
                    }
                } else {
                    $lifecycle->activateDirectPlusPlan($user, $user->direct_paystack_subscription_code, $directNext);
                    if ($directStatus && $directStatus !== 'active') {
                        $user->forceFill(['direct_paystack_subscription_status' => $directStatus])->save();
                    }
                }
            }
        });

        $user->refresh();

        $audit->log(
            actor: $request->user(),
            action: 'user.updated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'] ?? 'Updated via platform admin console.',
            before: $before,
            after: [
                'email' => $user->email,
                'role' => $user->role,
                'admin_role' => $inputRole,
                'seller_tier' => $user->seller_tier,
                'direct_tier' => $user->direct_tier,
            ],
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

    public function updateRole(Request $request, User $user, AuditLogger $audit, SellerSubscriptionLifecycleService $lifecycle): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['buyer', 'seller', 'shop_owner', 'customer', 'vendor', 'admin'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $inputRole = $validated['role'];
        $dbRole = $this->toDatabaseRole($inputRole);

        if ($user->is($request->user()) && $dbRole !== $user->role) {
            throw ValidationException::withMessages(['reason' => 'You cannot change your own role.']);
        }

        if ($user->role === 'admin' && $dbRole !== 'admin') {
            $otherActiveAdmins = User::where('role', 'admin')
                ->where('is_suspended', false)
                ->whereKeyNot($user->id)
                ->count();

            if ($otherActiveAdmins === 0) {
                throw ValidationException::withMessages(['reason' => 'Cannot demote the last active platform administrator.']);
            }
        }

        $before = [
            'role' => $user->role,
            'seller_tier' => $user->seller_tier,
            'direct_tier' => $user->direct_tier ?: 'free',
        ];

        DB::transaction(function () use ($user, $inputRole, $dbRole, $lifecycle): void {
            if ($inputRole === 'admin') {
                $user->forceFill([
                    'role' => 'admin',
                    'seller_plan_selected' => true,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
            } elseif ($dbRole === 'customer') {
                if ($user->stores()->where('is_demo', false)->exists() || in_array($user->seller_tier, ['basic', 'paid'], true)) {
                    $lifecycle->lockSellerShops($user, 'expired');
                }
                if ($user->direct_tier === 'plus') {
                    $lifecycle->expireDirectPlusToFree($user, 'expired');
                }
                $user->forceFill([
                    'role' => 'customer',
                    'seller_tier' => 'none',
                    'seller_plan_selected' => true,
                ])->save();
            } elseif ($inputRole === 'shop_owner') {
                $user->forceFill(['role' => 'vendor'])->save();
                if (! $user->hasActiveShopPlan()) {
                    $targetTier = in_array($user->previous_seller_tier, ['basic', 'paid'], true)
                        ? $user->previous_seller_tier
                        : (in_array($user->seller_tier, ['basic', 'paid'], true) ? $user->seller_tier : 'basic');
                    $lifecycle->activatePlan($user, $targetTier, $user->paystack_subscription_code, now()->addDays(30));
                }
            } elseif ($inputRole === 'seller') {
                $user->forceFill(['role' => 'vendor'])->save();
                if ($user->stores()->where('is_demo', false)->exists() || in_array($user->seller_tier, ['basic', 'paid'], true)) {
                    $lifecycle->lockSellerShops($user, 'expired');
                } else {
                    $user->forceFill([
                        'seller_tier' => 'none',
                        'seller_plan_selected' => false,
                    ])->save();
                }
            } else {
                $user->forceFill(['role' => 'vendor'])->save();
            }
        });

        $user->refresh();

        $audit->log(
            actor: $request->user(),
            action: 'user.role_updated',
            targetType: 'user',
            targetId: (int) $user->id,
            reason: $validated['reason'],
            before: $before,
            after: [
                'role' => $user->role,
                'admin_role' => $inputRole,
                'seller_tier' => $user->seller_tier,
                'direct_tier' => $user->direct_tier,
            ],
            request: $request,
        );

        $roleLabel = match ($inputRole) {
            'buyer', 'customer' => 'buyer',
            'seller' => 'seller (direct)',
            'shop_owner' => 'shop owner',
            'admin' => 'admin',
            default => $dbRole,
        };

        return back()->with('status', "{$user->email} role updated to {$roleLabel}.");
    }

    private function toDatabaseRole(string $inputRole): string
    {
        return match ($inputRole) {
            'buyer', 'customer' => 'customer',
            'seller', 'shop_owner', 'vendor' => 'vendor',
            'admin' => 'admin',
            default => 'customer',
        };
    }

    private function resolveAdminRole(User $user, int $storesCount, int $linkedStoresCount): string
    {
        if ($user->role === 'admin') {
            return 'admin';
        }
        if ($user->role === 'customer') {
            return 'buyer';
        }
        if (in_array($user->seller_tier, ['basic', 'paid'], true) || $storesCount > 0 || $linkedStoresCount > 0) {
            return 'shop_owner';
        }

        return 'seller';
    }
}
