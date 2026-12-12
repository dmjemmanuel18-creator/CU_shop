<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminStoreController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $verification = trim((string) $request->query('verification', 'all'));
        $status = trim((string) $request->query('status', 'all'));

        $query = Store::query()
            ->with(['user:id,name,email', 'verificationRequests' => fn ($q) => $q->latest()])
            ->withCount(['products', 'orders'])
            ->latest();

        if (in_array($verification, ['pending', 'verified', 'rejected'], true)) {
            $query->where('verification_status', $verification);
        } else {
            $verification = 'all';
        }

        if ($status === 'suspended') {
            $query->whereNotNull('suspended_at');
        } elseif ($status === 'inactive') {
            $query->where(fn ($q) => $q->where('is_active', false)->orWhere('status', '!=', 'active'));
        } elseif ($status === 'active') {
            $query->active();
        } else {
            $status = 'all';
        }

        if ($search !== '') {
            $query->where(function ($stores) use ($search): void {
                $stores->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $stores = $query->paginate(20)->withQueryString()->through(function (Store $store) {
            $latestVerification = $store->verificationRequests->first();

            return [
                'id' => (int) $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'category' => $store->category,
                'status' => $store->status,
                'isActive' => (bool) $store->is_active,
                'billingTier' => $store->billing_tier,
                'verificationStatus' => $store->verification_status,
                'verificationNote' => $store->verification_note,
                'isSuspended' => $store->suspended_at !== null,
                'suspensionReason' => $store->suspension_reason,
                'ownerName' => $store->user?->name ?? 'Unknown',
                'ownerEmail' => $store->user?->email ?? '',
                'productsCount' => (int) $store->products_count,
                'ordersCount' => (int) $store->orders_count,
                'createdAt' => $store->created_at?->toIso8601String(),
                'latestVerification' => $latestVerification ? [
                    'id' => (int) $latestVerification->id,
                    'method' => $latestVerification->method,
                    'status' => $latestVerification->status,
                    'studentEmail' => $latestVerification->student_email,
                    'documentType' => $latestVerification->document_type,
                    'hasDocument' => filled($latestVerification->document_path),
                    'hasSelfie' => filled($latestVerification->selfie_path),
                    'createdAt' => $latestVerification->created_at?->toIso8601String(),
                ] : null,
            ];
        });

        return Inertia::render('Admin/Stores', [
            'badges' => AdminContext::badges(),
            'stores' => $stores,
            'search' => $search,
            'verificationFilter' => $verification,
            'statusFilter' => $status,
        ]);
    }

    public function verify(
        Request $request,
        Store $store,
        AuditLogger $audit,
        NotificationDispatcher $notifications,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'verification_status' => ['required', Rule::in(['verified', 'rejected', 'pending'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['verification_status' => $store->verification_status];
        $store->update([
            'verification_status' => $validated['verification_status'],
            'verification_note' => $validated['reason'],
        ]);

        $latestPending = $store->verificationRequests()->where('status', 'pending')->latest()->first();
        if ($latestPending && in_array($validated['verification_status'], ['verified', 'rejected'], true)) {
            $latestPending->update([
                'status' => $validated['verification_status'] === 'verified' ? 'approved' : 'rejected',
                'review_note' => $validated['reason'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }

        $notifications->notifyStoreVerificationStatus($store, $validated['verification_status'], $validated['reason']);

        $audit->log(
            actor: $request->user(),
            action: "store.verification_{$validated['verification_status']}",
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['verification_status' => $validated['verification_status']],
            request: $request,
        );

        return back()->with('status', "{$store->name} verification updated to {$validated['verification_status']}.");
    }

    public function viewVerificationDocument(StoreVerificationRequest $verificationRequest, string $fileType): BinaryFileResponse
    {
        abort_unless(in_array($fileType, ['document', 'selfie'], true), 404);
        $path = $fileType === 'document' ? $verificationRequest->document_path : $verificationRequest->selfie_path;
        abort_unless(filled($path) && Storage::disk('local')->exists((string) $path), 404);

        return response()->file(Storage::disk('local')->path((string) $path));
    }

    public function suspend(Request $request, Store $store, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_active' => (bool) $store->is_active, 'suspended_at' => $store->suspended_at?->toIso8601String()];
        $store->update([
            'is_active' => false,
            'suspended_at' => now(),
            'suspension_reason' => $validated['reason'],
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'store.suspended',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_active' => false, 'suspended' => true],
            request: $request,
        );

        return back()->with('status', "{$store->name} has been suspended.");
    }

    public function reactivate(Request $request, Store $store, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['is_active' => (bool) $store->is_active, 'suspended_at' => $store->suspended_at?->toIso8601String()];
        $store->update([
            'is_active' => true,
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'store.reactivated',
            targetType: 'store',
            targetId: (int) $store->id,
            reason: $validated['reason'],
            before: $before,
            after: ['is_active' => true, 'suspended' => false],
            request: $request,
        );

        return back()->with('status', "{$store->name} has been reactivated.");
    }
}
