<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ModerationReport;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditLogger;
use App\Services\NotificationDispatcher;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AdminModerationController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $reportStatus = trim((string) $request->query('report_status', 'all'));
        $reportType = trim((string) $request->query('report_type', 'all'));
        $reviewStatus = trim((string) $request->query('review_status', 'all'));
        $minRating = trim((string) $request->query('min_rating', 'all'));

        $reportQuery = ModerationReport::query()
            ->with('reporter:id,name,email')
            ->latest();

        if (in_array($reportStatus, ['open', 'reviewing', 'resolved', 'dismissed'], true)) {
            $reportQuery->where('status', $reportStatus);
        } else {
            $reportStatus = 'all';
        }

        if (in_array($reportType, ['store', 'product', 'review'], true)) {
            $reportQuery->where('reportable_type', $reportType);
        } else {
            $reportType = 'all';
        }

        if ($search !== '') {
            $reportQuery->where(function ($q) use ($search): void {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhere('details', 'like', "%{$search}%")
                    ->orWhereHas('reporter', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $reports = $reportQuery
            ->paginate(15, ['*'], 'reports_page')
            ->withQueryString()
            ->through(fn (ModerationReport $report) => [
                'id' => (int) $report->id,
                'reporterId' => $report->reporter_id ? (int) $report->reporter_id : null,
                'reportableType' => $report->reportable_type,
                'reportableId' => (int) $report->reportable_id,
                'reason' => $report->reason,
                'details' => $report->details,
                'status' => $report->status,
                'resolutionNote' => $report->resolution_note,
                'reporterName' => $report->reporter?->name ?? 'Guest',
                'createdAt' => $report->created_at?->toIso8601String(),
            ]);

        $reviewQuery = Review::query()
            ->with(['user:id,name,email', 'store:id,name,slug', 'product:id,name', 'adminReplier:id,name'])
            ->latest();

        if (in_array($reviewStatus, ['published', 'hidden', 'flagged'], true)) {
            $reviewQuery->where('status', $reviewStatus);
        } else {
            $reviewStatus = 'all';
        }

        if (in_array($minRating, ['1', '2', '3', '4', '5'], true)) {
            $reviewQuery->where('rating', '>=', (int) $minRating);
        } else {
            $minRating = 'all';
        }

        if ($search !== '') {
            $reviewQuery->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        $reviews = $reviewQuery
            ->paginate(15, ['*'], 'reviews_page')
            ->withQueryString()
            ->through(fn (Review $review) => [
                'id' => (int) $review->id,
                'storeId' => $review->store_id ? (int) $review->store_id : null,
                'productId' => $review->product_id ? (int) $review->product_id : null,
                'userId' => (int) $review->user_id,
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'sellerReply' => $review->seller_reply,
                'adminReply' => $review->admin_reply,
                'adminRepliedBy' => $review->adminReplier?->name,
                'adminRepliedAt' => $review->admin_replied_at?->toIso8601String(),
                'status' => $review->status,
                'moderationReason' => $review->moderation_reason,
                'authorName' => $review->user?->name ?? 'Buyer',
                'authorEmail' => $review->user?->email,
                'storeName' => $review->store?->name ?? 'Standalone item',
                'productName' => $review->product?->name,
                'createdAt' => $review->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Moderation', [
            'badges' => AdminContext::badges(),
            'reports' => $reports,
            'reviews' => $reviews,
            'search' => $search,
            'reportStatusFilter' => $reportStatus,
            'reportTypeFilter' => $reportType,
            'reviewStatusFilter' => $reviewStatus,
            'minRatingFilter' => $minRating,
            'storeOptions' => Store::query()
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Store $s) => ['id' => (int) $s->id, 'name' => $s->name, 'slug' => $s->slug])
                ->values(),
            'productOptions' => Product::query()
                ->with('store:id,name')
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'store_id', 'name'])
                ->map(fn (Product $p) => [
                    'id' => (int) $p->id,
                    'storeId' => $p->store_id ? (int) $p->store_id : null,
                    'name' => $p->name,
                    'storeName' => $p->store?->name ?? 'Standalone',
                ])->values(),
            'userOptions' => User::query()
                ->where('is_suspended', false)
                ->orderBy('name')
                ->limit(150)
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => $u->name, 'email' => $u->email])
                ->values(),
        ]);
    }

    public function storeReport(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reportable_type' => ['required', Rule::in(['store', 'product', 'review'])],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
            'details' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['open', 'resolved', 'dismissed'])],
            'resolution_note' => ['nullable', 'string', 'max:500'],
        ]);

        $report = ModerationReport::create([
            'reporter_id' => $request->user()->id,
            'reportable_type' => $validated['reportable_type'],
            'reportable_id' => $validated['reportable_id'],
            'reason' => trim($validated['reason']),
            'details' => ($validated['details'] ?? null) ?: null,
            'status' => $validated['status'],
            'resolution_note' => ($validated['resolution_note'] ?? null) ?: null,
            'resolved_by' => $validated['status'] !== 'open' ? $request->user()->id : null,
            'resolved_at' => $validated['status'] !== 'open' ? now() : null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'report.created',
            targetType: 'moderation_report',
            targetId: (int) $report->id,
            reason: $report->reason,
            after: ['reportable_type' => $report->reportable_type, 'reportable_id' => $report->reportable_id, 'status' => $report->status],
            request: $request,
        );

        return back()->with('status', "Report #{$report->id} created.");
    }

    public function updateReport(Request $request, ModerationReport $report, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:200'],
            'details' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['open', 'resolved', 'dismissed'])],
            'resolution_note' => ['nullable', 'string', 'max:500'],
        ]);

        $before = ['status' => $report->status, 'reason' => $report->reason];
        $report->update([
            'reason' => trim($validated['reason']),
            'details' => ($validated['details'] ?? null) ?: null,
            'status' => $validated['status'],
            'resolution_note' => ($validated['resolution_note'] ?? null) ?: null,
            'resolved_by' => $validated['status'] !== 'open' ? $request->user()->id : null,
            'resolved_at' => $validated['status'] !== 'open' ? ($report->resolved_at ?? now()) : null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'report.updated',
            targetType: 'moderation_report',
            targetId: (int) $report->id,
            reason: $validated['resolution_note'] ?? 'Updated report via admin console.',
            before: $before,
            after: ['status' => $report->status, 'reason' => $report->reason],
            request: $request,
        );

        if ($before['status'] !== $report->status) {
            $notifications->notifyReportStatusChanged($report->fresh() ?? $report);
        }

        return back()->with('status', "Report #{$report->id} updated.");
    }

    public function destroyReport(Request $request, ModerationReport $report, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $report->id;
        $before = ['reportable_type' => $report->reportable_type, 'reportable_id' => $report->reportable_id];
        $report->delete();

        $audit->log(
            actor: $request->user(),
            action: 'report.deleted',
            targetType: 'moderation_report',
            targetId: $id,
            reason: 'Deleted moderation report via admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Report #{$id} deleted.");
    }

    public function storeReview(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:1000'],
            'seller_reply' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['published', 'hidden'])],
            'moderation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $product = ! empty($validated['product_id']) ? Product::find($validated['product_id']) : null;
        $storeId = $validated['store_id'] ?? $product?->store_id;

        $review = Review::create([
            'order_id' => null,
            'store_id' => $storeId,
            'product_id' => $product?->id,
            'user_id' => $validated['user_id'],
            'rating' => $validated['rating'],
            'title' => ($validated['title'] ?? null) ?: null,
            'body' => ($validated['body'] ?? null) ?: null,
            'seller_reply' => ($validated['seller_reply'] ?? null) ?: null,
            'seller_replied_at' => filled($validated['seller_reply'] ?? null) ? now() : null,
            'status' => $validated['status'],
            'moderated_by' => $validated['status'] === 'hidden' ? $request->user()->id : null,
            'moderation_reason' => ($validated['moderation_reason'] ?? null) ?: null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'review.created',
            targetType: 'review',
            targetId: (int) $review->id,
            reason: 'Created review via platform admin console.',
            after: ['store_id' => $review->store_id, 'product_id' => $review->product_id, 'rating' => $review->rating],
            request: $request,
        );

        return back()->with('status', "Review #{$review->id} created.");
    }

    public function updateReview(Request $request, Review $review, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:1000'],
            'seller_reply' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['published', 'hidden'])],
            'moderation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $before = ['rating' => (int) $review->rating, 'status' => $review->status];
        $review->update([
            'rating' => $validated['rating'],
            'title' => ($validated['title'] ?? null) ?: null,
            'body' => ($validated['body'] ?? null) ?: null,
            'seller_reply' => ($validated['seller_reply'] ?? null) ?: null,
            'seller_replied_at' => filled($validated['seller_reply'] ?? null) ? ($review->seller_replied_at ?? now()) : null,
            'status' => $validated['status'],
            'moderated_by' => $request->user()->id,
            'moderation_reason' => ($validated['moderation_reason'] ?? null) ?: null,
        ]);

        $audit->log(
            actor: $request->user(),
            action: 'review.updated',
            targetType: 'review',
            targetId: (int) $review->id,
            reason: $validated['moderation_reason'] ?? 'Updated review via admin console.',
            before: $before,
            after: ['rating' => (int) $review->rating, 'status' => $review->status],
            request: $request,
        );

        if ($before['status'] !== $review->status) {
            $notifications->notifyReviewStatusChanged($review->fresh() ?? $review);
        }

        return back()->with('status', "Review #{$review->id} updated.");
    }

    public function destroyReview(Request $request, Review $review, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $review->id;
        $before = ['store_id' => $review->store_id, 'rating' => (int) $review->rating];
        $review->delete();

        $audit->log(
            actor: $request->user(),
            action: 'review.deleted',
            targetType: 'review',
            targetId: $id,
            reason: 'Deleted review via admin console.',
            before: $before,
            request: $request,
        );

        return back()->with('status', "Review #{$id} deleted.");
    }

    public function resolveReport(Request $request, ModerationReport $report, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['status' => $report->status];
        $report->update([
            'status' => $validated['status'],
            'resolution_note' => $validated['reason'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $audit->log(
            actor: $request->user(),
            action: "report.{$validated['status']}",
            targetType: 'moderation_report',
            targetId: (int) $report->id,
            reason: $validated['reason'],
            before: $before,
            after: ['status' => $validated['status']],
            request: $request,
        );

        $notifications->notifyReportStatusChanged($report->fresh() ?? $report);

        return back()->with('status', "Report #{$report->id} {$validated['status']}.");
    }

    public function moderateReview(Request $request, Review $review, AuditLogger $audit, NotificationDispatcher $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['published', 'hidden'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $before = ['status' => $review->status];
        $review->update([
            'status' => $validated['status'],
            'moderated_by' => $request->user()->id,
            'moderation_reason' => $validated['reason'],
        ]);

        $audit->log(
            actor: $request->user(),
            action: "review.{$validated['status']}",
            targetType: 'review',
            targetId: (int) $review->id,
            reason: $validated['reason'],
            before: $before,
            after: ['status' => $validated['status']],
            request: $request,
        );

        $notifications->notifyReviewStatusChanged($review->fresh() ?? $review);

        return back()->with('status', "Review #{$review->id} marked {$validated['status']}.");
    }

    public function replyReview(Request $request, Review $review, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'admin_reply' => ['required', 'string', 'min:2', 'max:2000'],
            'send_email' => ['sometimes', 'boolean'],
        ]);

        $before = ['admin_reply' => $review->admin_reply];
        $replyText = trim($validated['admin_reply']);

        $review->update([
            'admin_reply' => $replyText,
            'admin_replied_by' => $request->user()->id,
            'admin_replied_at' => now(),
        ]);

        $review->loadMissing(['user:id,name,email', 'store:id,name,slug', 'product:id,name']);

        if ($review->user_id) {
            UserNotification::create([
                'user_id' => $review->user_id,
                'type' => 'review_admin_replied',
                'title' => 'Campus Store replied to your review',
                'body' => str($replyText)->limit(180)->toString(),
                'action_url' => $review->store ? '/' . $review->store->slug : '/orders',
            ]);
        }

        if ($review->user?->email && $request->boolean('send_email', true)) {
            try {
                $targetLabel = $review->product?->name ?? $review->store?->name ?? 'your recent review';
                $body = implode("\n", [
                    "Hi {$review->user->name},",
                    '',
                    "Campus Store admin replied to your review on {$targetLabel}:",
                    '',
                    $replyText,
                    '',
                    'Warm regards,',
                    'Campus Store Team',
                ]);

                Mail::raw($body, function ($mail) use ($review): void {
                    $mail->to($review->user->email, $review->user->name)
                        ->subject('Campus Store replied to your review');
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $audit->log(
            actor: $request->user(),
            action: 'review.admin_replied',
            targetType: 'review',
            targetId: (int) $review->id,
            reason: "Admin replied to review #{$review->id}.",
            before: $before,
            after: ['admin_reply' => $replyText],
            request: $request,
        );

        return back()->with('status', "Reply sent for review #{$review->id}.");
    }
}
