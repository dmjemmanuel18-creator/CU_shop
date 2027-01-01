<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Services\NotificationDispatcher;
use App\Services\PlanBenefitService;
use App\Support\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreVerificationController extends Controller
{
    public function submit(
        Request $request,
        Store $store,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        abort_unless($store->isManagedBy($request->user()), 403);

        if (! app(PlanBenefitService::class)->hasShopVerification($store)) {
            throw ValidationException::withMessages([
                'verification' => 'Upgrade your shop to the Pro plan before verifying your seller identity.',
            ]);
        }

        UploadLimits::guardIncomingVerificationUpload($request);

        $maxKb = UploadLimits::effectiveMaxKilobytes();
        $validated = $request->validate([
            'method' => ['required', Rule::in(['student_email', 'document'])],
            'student_email' => ['nullable', 'email', 'max:255'],
            'document_type' => ['nullable', Rule::in(array_keys(StoreVerificationRequest::DOCUMENT_TYPES))],
            'matric_number' => ['nullable', 'string', 'max:60'],
            'document' => ['nullable', 'file', 'mimes:jpg,jpeg,jfif,png,webp,pdf', "max:{$maxKb}"],
            'selfie' => ['nullable', 'file', 'mimes:jpg,jpeg,jfif,png,webp', "max:{$maxKb}"],
        ], UploadLimits::verificationMessages());

        if ($validated['method'] === 'student_email') {
            $studentEmail = strtolower(trim((string) ($validated['student_email'] ?? '')));
            $domains = config('campus.student_email_domains', ['stu.cu.edu.ng']);
            $emailDomain = Str::after($studentEmail, '@');

            if ($studentEmail === '' || ! str_contains($studentEmail, '@') || ! in_array($emailDomain, $domains, true)) {
                $allowedList = implode(', ', array_map(fn (string $d) => '@' . $d, $domains));
                throw ValidationException::withMessages([
                    'student_email' => "Enter a valid Covenant University student email ({$allowedList}).",
                ]);
            }

            $rawToken = Str::random(64);
            $ttlHours = max(1, (int) config('campus.verification_token_ttl_hours', 24));

            StoreVerificationRequest::where('store_id', $store->id)
                ->where('status', 'pending')
                ->update(['status' => 'superseded']);

            $verification = StoreVerificationRequest::create([
                'store_id' => $store->id,
                'user_id' => $request->user()->id,
                'method' => 'student_email',
                'student_email' => $studentEmail,
                'verification_token_hash' => hash('sha256', $rawToken),
                'token_expires_at' => now()->addHours($ttlHours),
                'status' => 'pending',
            ]);

            $confirmUrl = route('seller-verification.confirm', [
                'verificationRequest' => $verification->id,
                'token' => $rawToken,
            ]);

            $notifications->sendStoreVerificationEmail($store, $studentEmail, $confirmUrl);
            $notifications->notifyVerificationSubmitted($request->user(), $store, 'student_email');

            $store->update([
                'verification_status' => 'pending',
                'verification_note' => "Verification link sent to {$studentEmail}.",
            ]);

            return redirect()->route('seller-admin.settings', ['store' => $store->slug])
                ->with('status', "Verification link sent to {$studentEmail}. Open the link in your inbox to verify {$store->name}.");
        }

        if (! $request->hasFile('document')) {
            throw ValidationException::withMessages([
                'document' => 'Upload a valid student ID, course form, admission letter, or school fees receipt.',
            ]);
        }

        $documentType = $validated['document_type'] ?: 'student_id';
        $documentPath = $request->file('document')->store('verifications/' . $store->id, 'local');
        $selfiePath = $request->hasFile('selfie')
            ? $request->file('selfie')->store('verifications/' . $store->id, 'local')
            : null;

        try {
            StoreVerificationRequest::where('store_id', $store->id)
                ->where('status', 'pending')
                ->update(['status' => 'superseded']);

            StoreVerificationRequest::create([
                'store_id' => $store->id,
                'user_id' => $request->user()->id,
                'method' => 'document',
                'document_type' => $documentType,
                'document_path' => $documentPath,
                'selfie_path' => $selfiePath,
                'matric_number' => filled($validated['matric_number'] ?? null) ? trim((string) $validated['matric_number']) : null,
                'status' => 'pending',
            ]);

            if (filled($validated['matric_number'] ?? null)) {
                $store->matric_number = trim((string) $validated['matric_number']);
            }
            $store->verification_status = 'pending';
            $store->verification_note = 'Student document submitted for platform admin verification.';
            $store->save();
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete(array_filter([$documentPath, $selfiePath]));
            throw $exception;
        }

        $notifications->notifyVerificationSubmitted($request->user(), $store, 'document');

        return redirect()->route('seller-admin.settings', ['store' => $store->slug])
            ->with('status', 'Your student document has been sent to the platform admin for verification.');
    }

    public function confirmEmail(
        Request $request,
        StoreVerificationRequest $verificationRequest,
        string $token,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        $verificationRequest->loadMissing(['store', 'user']);
        $store = $verificationRequest->store;
        $seller = $verificationRequest->user;
        $isDirect = $verificationRequest->store_id === null;

        if (($isDirect && ! $seller) || (! $isDirect && ! $store) || $verificationRequest->method !== 'student_email' || $verificationRequest->status !== 'pending') {
            return redirect()->route('explore')
                ->with('status', 'That verification link has already been used or is no longer active.');
        }

        if ($verificationRequest->token_expires_at === null || $verificationRequest->token_expires_at->isPast()) {
            return redirect()->route('explore')
                ->with('status', $isDirect
                    ? 'That verification link has expired. Request a new one from Direct Listings.'
                    : 'That shop verification link has expired. Request a new one from Shop Settings.');
        }

        if (! filled($verificationRequest->verification_token_hash)
            || ! hash_equals((string) $verificationRequest->verification_token_hash, hash('sha256', $token))) {
            abort(403, 'Invalid verification link.');
        }

        if ($isDirect) {
            if (! $seller->hasActiveDirectPlusPlan()) {
                return redirect()->route('seller-plan.show', ['mode' => 'direct', 'from' => 'sell'])
                    ->with('status', 'An active Direct Plus plan is required to complete seller verification.');
            }

            $verificationRequest->update([
                'status' => 'approved',
                'verification_token_hash' => null,
                'review_note' => 'Verified via Covenant University student email link.',
                'reviewed_at' => now(),
            ]);

            $seller->forceFill([
                'direct_verification_status' => 'verified',
                'direct_verified_at' => now(),
                'direct_verification_expires_at' => Store::verificationExpiryDate(),
                'direct_verification_reminder_30d_sent_at' => null,
                'direct_verification_reminder_7d_sent_at' => null,
                'direct_verification_note' => "Verified via {$verificationRequest->student_email}",
            ])->save();

            $notifications->notifyDirectVerificationStatus($seller, 'verified', "Verified via {$verificationRequest->student_email}");

            if ($request->user()?->is($seller)) {
                return redirect()->route('direct-admin.verification')
                    ->with('status', 'Your Verified Direct Seller badge is now active!');
            }

            return redirect()->route('login.show')
                ->with('status', 'Your Verified Direct Seller badge is now active! Sign in to manage your direct listings.');
        }

        if (! app(PlanBenefitService::class)->hasShopVerification($store)) {
            return redirect()->route('seller-plan.show', ['from' => 'seller-admin', 'store' => $store->slug])
                ->with('status', 'Your shop needs an active Pro plan to complete seller verification.');
        }

        $verificationRequest->update([
            'status' => 'approved',
            'verification_token_hash' => null,
            'review_note' => 'Verified via Covenant University student email link.',
            'reviewed_at' => now(),
        ]);

        $store->update([
            'verification_status' => 'verified',
            'verified_at' => now(),
            'verification_expires_at' => Store::verificationExpiryDate(),
            'verification_reminder_30d_sent_at' => null,
            'verification_reminder_7d_sent_at' => null,
            'verification_note' => "Verified via {$verificationRequest->student_email}",
        ]);

        $notifications->notifyStoreVerificationStatus($store, 'verified', "Verified via {$verificationRequest->student_email}");

        if ($store->isManagedBy($request->user())) {
            return redirect()->route('seller-admin.settings', ['store' => $store->slug])
                ->with('status', "{$store->name} is now verified!");
        }

        return redirect()->route('login.show')
            ->with('status', "{$store->name} is now verified! Sign in to manage your shop.");
    }
}
