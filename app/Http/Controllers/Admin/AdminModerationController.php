<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ModerationReport;
use App\Models\Review;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminModerationController extends Controller
{
    public function index(): Response
    {
        $reports = ModerationReport::query()
            ->with('reporter:id,name,email')
            ->latest()
            ->take(50)
            ->get()
            ->map(fn (ModerationReport $report) => [
                'id' => (int) $report->id,
                'reportableType' => $report->reportable_type,
                'reportableId' => (int) $report->reportable_id,
                'reason' => $report->reason,
                'details' => $report->details,
                'status' => $report->status,
                'resolutionNote' => $report->resolution_note,
                'reporterName' => $report->reporter?->name ?? 'Guest',
                'createdAt' => $report->created_at?->toIso8601String(),
            ])->values();

        $reviews = Review::query()
            ->with(['user:id,name', 'store:id,name,slug', 'product:id,name'])
            ->latest()
            ->take(40)
            ->get()
            ->map(fn (Review $review) => [
                'id' => (int) $review->id,
                'rating' => (int) $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'status' => $review->status,
                'moderationReason' => $review->moderation_reason,
                'authorName' => $review->user?->name ?? 'Buyer',
                'storeName' => $review->store?->name ?? '',
                'productName' => $review->product?->name,
                'createdAt' => $review->created_at?->toIso8601String(),
            ])->values();

        return Inertia::render('Admin/Moderation', [
            'badges' => AdminContext::badges(),
            'reports' => $reports,
            'reviews' => $reviews,
        ]);
    }

    public function resolveReport(Request $request, ModerationReport $report, AuditLogger $audit): RedirectResponse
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

        return back()->with('status', "Report #{$report->id} {$validated['status']}.");
    }

    public function moderateReview(Request $request, Review $review, AuditLogger $audit): RedirectResponse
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

        return back()->with('status', "Review #{$review->id} marked {$validated['status']}.");
    }
}
