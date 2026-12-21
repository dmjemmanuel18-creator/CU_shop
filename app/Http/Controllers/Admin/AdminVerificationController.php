<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminVerificationController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));
        $method = trim((string) $request->query('method', 'all'));
        $scope = trim((string) $request->query('scope', 'all'));

        $query = StoreVerificationRequest::query()
            ->with(['store:id,name,slug', 'user:id,name,email,student_id'])
            ->latest();

        if (in_array($status, ['pending', 'approved', 'rejected', 'superseded'], true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        if (in_array($method, ['student_email', 'document'], true)) {
            $query->where('method', $method);
        } else {
            $method = 'all';
        }

        if ($scope === 'store') {
            $query->whereNotNull('store_id');
        } elseif ($scope === 'direct') {
            $query->whereNull('store_id');
        } else {
            $scope = 'all';
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('student_email', 'like', "%{$search}%")
                    ->orWhere('matric_number', 'like', "%{$search}%")
                    ->orWhere('document_type', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('student_id', 'like', "%{$search}%"));
            });
        }

        $requests = $query
            ->paginate(20)
            ->withQueryString()
            ->through(fn (StoreVerificationRequest $vr) => [
                'id' => (int) $vr->id,
                'storeId' => $vr->store_id ? (int) $vr->store_id : null,
                'isDirect' => $vr->store_id === null,
                'storeName' => $vr->store?->name ?? ($vr->user?->name ? "{$vr->user->name} (Direct Seller)" : 'Direct Seller'),
                'storeSlug' => $vr->store?->slug ?? '',
                'userName' => $vr->user?->name ?? '',
                'userEmail' => $vr->user?->email ?? '',
                'method' => $vr->method,
                'status' => $vr->status,
                'studentEmail' => $vr->student_email,
                'documentType' => $vr->document_type,
                'documentTypeLabel' => $vr->document_type ? (StoreVerificationRequest::DOCUMENT_TYPES[$vr->document_type] ?? $vr->document_type) : null,
                'matricNumber' => $vr->matric_number ?: ($vr->user?->student_id ?: null),
                'reviewNote' => $vr->review_note,
                'hasDocument' => filled($vr->document_path),
                'documentExists' => filled($vr->document_path) && Storage::disk('local')->exists((string) $vr->document_path),
                'documentIsPdf' => $this->isPdfPath($vr->document_path),
                'documentUrl' => filled($vr->document_path) ? route('admin.verification-requests.document', ['verificationRequest' => $vr->id, 'fileType' => 'document']) : null,
                'hasSelfie' => filled($vr->selfie_path),
                'selfieExists' => filled($vr->selfie_path) && Storage::disk('local')->exists((string) $vr->selfie_path),
                'selfieUrl' => filled($vr->selfie_path) ? route('admin.verification-requests.document', ['verificationRequest' => $vr->id, 'fileType' => 'selfie']) : null,
                'createdAt' => $vr->created_at?->toIso8601String(),
                'reviewedAt' => $vr->reviewed_at?->toIso8601String(),
            ]);

        $stats = [
            'pending' => StoreVerificationRequest::where('status', 'pending')->count(),
            'approved' => StoreVerificationRequest::where('status', 'approved')->count(),
            'documents' => StoreVerificationRequest::where('method', 'document')->count(),
        ];

        return Inertia::render('Admin/Verifications', [
            'badges' => AdminContext::badges(),
            'verificationRequests' => $requests,
            'stats' => $stats,
            'search' => $search,
            'statusFilter' => $status,
            'methodFilter' => $method,
            'scopeFilter' => $scope,
            'documentTypes' => StoreVerificationRequest::DOCUMENT_TYPES,
            'storeOptions' => Store::query()
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Store $s) => ['id' => (int) $s->id, 'name' => $s->name, 'slug' => $s->slug])
                ->values(),
            'userOptions' => User::query()
                ->where('role', 'vendor')
                ->where('is_suspended', false)
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => $u->name, 'email' => $u->email])
                ->values(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'target_type' => ['nullable', Rule::in(['store', 'direct'])],
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'method' => ['required', Rule::in(['student_email', 'document'])],
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'student_email' => ['nullable', 'email', 'max:255'],
            'document_type' => ['nullable', 'string', 'max:60'],
            'matric_number' => ['nullable', 'string', 'max:60'],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $targetType = $validated['target_type'] ?? 'store';
        $store = null;
        $user = null;

        if ($targetType === 'direct' && empty($validated['store_id'])) {
            if (empty($validated['user_id'])) {
                throw ValidationException::withMessages(['user_id' => 'Choose the direct seller account for this verification record.']);
            }
            $user = User::findOrFail($validated['user_id']);
        } else {
            if (empty($validated['store_id'])) {
                throw ValidationException::withMessages(['store_id' => 'Choose a shop for this verification record.']);
            }
            $store = Store::findOrFail($validated['store_id']);
            $user = $store->user;
        }

        $vr = StoreVerificationRequest::create([
            'store_id' => $store?->id,
            'user_id' => $user?->id,
            'method' => $validated['method'],
            'status' => $validated['status'],
            'student_email' => ($validated['student_email'] ?? null) ?: null,
            'document_type' => ($validated['document_type'] ?? null) ?: null,
            'matric_number' => ($validated['matric_number'] ?? null) ?: null,
            'review_note' => ($validated['review_note'] ?? null) ?: null,
            'reviewed_by' => $validated['status'] !== 'pending' ? $request->user()->id : null,
            'reviewed_at' => $validated['status'] !== 'pending' ? now() : null,
        ]);

        if (in_array($validated['status'], ['approved', 'rejected'], true)) {
            $mappedStatus = $validated['status'] === 'approved' ? 'verified' : 'rejected';
            if ($store) {
                $store->update([
                    'verification_status' => $mappedStatus,
                    'verified_at' => $mappedStatus === 'verified' ? now() : null,
                    'verification_expires_at' => $mappedStatus === 'verified' ? Store::verificationExpiryDate() : null,
                    'verification_reminder_30d_sent_at' => null,
                    'verification_reminder_7d_sent_at' => null,
                    'verification_note' => ($validated['review_note'] ?? null) ?: $store->verification_note,
                ]);
            } elseif ($user) {
                $user->forceFill([
                    'direct_verification_status' => $mappedStatus,
                    'direct_verified_at' => $mappedStatus === 'verified' ? now() : null,
                    'direct_verification_expires_at' => $mappedStatus === 'verified' ? Store::verificationExpiryDate() : null,
                    'direct_verification_reminder_30d_sent_at' => null,
                    'direct_verification_reminder_7d_sent_at' => null,
                    'direct_verification_note' => ($validated['review_note'] ?? null) ?: $user->direct_verification_note,
                ])->save();
                $notifications->notifyDirectVerificationStatus($user, $mappedStatus, ($validated['review_note'] ?? null) ?: null);
            }
        }

        $audit->log(
            actor: $request->user(),
            action: 'verification_request.created',
            targetType: 'store_verification_request',
            targetId: (int) $vr->id,
            reason: $validated['review_note'] ?? 'Created verification record via admin console.',
            after: ['store_id' => $store?->id, 'user_id' => $user?->id, 'status' => $vr->status],
            request: $request,
        );

        return back()->with('status', "Verification request #{$vr->id} created.");
    }

    public function update(
        Request $request,
        StoreVerificationRequest $verificationRequest,
        AuditLogger $audit,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'student_email' => ['nullable', 'email', 'max:255'],
            'document_type' => ['nullable', 'string', 'max:60'],
            'matric_number' => ['nullable', 'string', 'max:60'],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $before = ['status' => $verificationRequest->status];
        $verificationRequest->loadMissing(['store', 'user']);
        $verificationRequest->update([
            'status' => $validated['status'],
            'student_email' => ($validated['student_email'] ?? null) ?: $verificationRequest->student_email,
            'document_type' => ($validated['document_type'] ?? null) ?: $verificationRequest->document_type,
            'matric_number' => ($validated['matric_number'] ?? null) ?: $verificationRequest->matric_number,
            'review_note' => ($validated['review_note'] ?? null) ?: null,
            'reviewed_by' => $validated['status'] !== 'pending' ? $request->user()->id : null,
            'reviewed_at' => $validated['status'] !== 'pending' ? now() : null,
        ]);

        $mappedStatus = match ($validated['status']) {
            'approved' => 'verified',
            'rejected' => 'rejected',
            default => 'pending',
        };

        if ($verificationRequest->store) {
            $verificationRequest->store->update([
                'verification_status' => $mappedStatus,
                'verified_at' => $mappedStatus === 'verified' ? now() : ($mappedStatus === 'pending' ? $verificationRequest->store->verified_at : null),
                'verification_expires_at' => $mappedStatus === 'verified' ? Store::verificationExpiryDate() : ($mappedStatus === 'pending' ? $verificationRequest->store->verification_expires_at : null),
                'verification_reminder_30d_sent_at' => $mappedStatus === 'verified' ? null : $verificationRequest->store->verification_reminder_30d_sent_at,
                'verification_reminder_7d_sent_at' => $mappedStatus === 'verified' ? null : $verificationRequest->store->verification_reminder_7d_sent_at,
                'verification_note' => ($validated['review_note'] ?? null) ?: $verificationRequest->store->verification_note,
            ]);
            $notifications->notifyStoreVerificationStatus($verificationRequest->store, $mappedStatus, ($validated['review_note'] ?? null) ?: null);
        } elseif ($verificationRequest->user) {
            $directUser = $verificationRequest->user;
            $directUser->forceFill([
                'direct_verification_status' => $mappedStatus,
                'direct_verified_at' => $mappedStatus === 'verified' ? now() : ($mappedStatus === 'pending' ? $directUser->direct_verified_at : null),
                'direct_verification_expires_at' => $mappedStatus === 'verified' ? Store::verificationExpiryDate() : ($mappedStatus === 'pending' ? $directUser->direct_verification_expires_at : null),
                'direct_verification_reminder_30d_sent_at' => $mappedStatus === 'verified' ? null : $directUser->direct_verification_reminder_30d_sent_at,
                'direct_verification_reminder_7d_sent_at' => $mappedStatus === 'verified' ? null : $directUser->direct_verification_reminder_7d_sent_at,
                'direct_verification_note' => ($validated['review_note'] ?? null) ?: $directUser->direct_verification_note,
            ])->save();
            $notifications->notifyDirectVerificationStatus($directUser, $mappedStatus, ($validated['review_note'] ?? null) ?: null);
        }

        $audit->log(
            actor: $request->user(),
            action: 'verification_request.updated',
            targetType: 'store_verification_request',
            targetId: (int) $verificationRequest->id,
            reason: $validated['review_note'] ?? 'Updated verification request via admin console.',
            before: $before,
            after: ['status' => $verificationRequest->status],
            request: $request,
        );

        return back()->with('status', "Verification request #{$verificationRequest->id} updated to {$verificationRequest->status}.");
    }

    public function destroy(
        Request $request,
        StoreVerificationRequest $verificationRequest,
        AuditLogger $audit,
    ): RedirectResponse {
        $id = (int) $verificationRequest->id;
        foreach (['document_path', 'selfie_path'] as $col) {
            if (filled($verificationRequest->{$col}) && Storage::disk('local')->exists((string) $verificationRequest->{$col})) {
                Storage::disk('local')->delete((string) $verificationRequest->{$col});
            }
        }
        $verificationRequest->delete();

        $audit->log(
            actor: $request->user(),
            action: 'verification_request.deleted',
            targetType: 'store_verification_request',
            targetId: $id,
            reason: 'Deleted verification request via admin console.',
            request: $request,
        );

        return back()->with('status', "Verification request #{$id} deleted.");
    }

    public function viewDocument(
        Request $request,
        StoreVerificationRequest $verificationRequest,
        string $fileType,
    ): BinaryFileResponse {
        abort_unless(in_array($fileType, ['document', 'selfie'], true), 404);
        $path = $fileType === 'document' ? $verificationRequest->document_path : $verificationRequest->selfie_path;
        abort_unless(filled($path) && Storage::disk('local')->exists((string) $path), 404, 'Verification document file was not found on the server.');

        $fullPath = Storage::disk('local')->path((string) $path);
        $filename = basename($fullPath);
        $mime = Storage::disk('local')->mimeType((string) $path) ?: (str_ends_with(strtolower($filename), '.pdf') ? 'application/pdf' : 'application/octet-stream');

        if ($request->boolean('download')) {
            return response()->download($fullPath, $filename, [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function isPdfPath(?string $path): bool
    {
        return filled($path) && str_ends_with(strtolower((string) $path), '.pdf');
    }
}
