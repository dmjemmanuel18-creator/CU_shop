<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteReview;
use App\Services\AuditLogger;
use App\Support\AdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminSiteFeedbackController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', 'all'));
        $ratingRaw = trim((string) $request->query('rating', 'all'));
        $rating = in_array($ratingRaw, ['1', '2', '3', '4', '5'], true) ? (int) $ratingRaw : null;

        $query = SiteReview::query()
            ->with('user:id,name,email,role')
            ->latest();

        if (in_array($status, ['published', 'hidden'], true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        if ($rating !== null) {
            $query->where('rating', $rating);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('reviewer_name', 'like', "%{$search}%")
                    ->orWhere('reviewer_email', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('page_url', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $reviews = $query
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SiteReview $review) => [
                'id' => (int) $review->id,
                'userId' => $review->user_id ? (int) $review->user_id : null,
                'reviewerName' => $review->reviewer_name ?: ($review->user?->name ?? 'Anonymous'),
                'reviewerEmail' => $review->reviewer_email ?: $review->user?->email,
                'userRole' => $review->user?->role,
                'rating' => (int) $review->rating,
                'message' => $review->message,
                'pageUrl' => $review->page_url,
                'status' => $review->status,
                'createdAt' => $review->created_at?->toIso8601String(),
            ]);

        $total = SiteReview::count();
        $published = SiteReview::where('status', 'published')->count();
        $hidden = SiteReview::where('status', 'hidden')->count();
        $average = $published > 0
            ? round((float) SiteReview::where('status', 'published')->avg('rating'), 1)
            : 0.0;

        $countsByRating = SiteReview::query()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $breakdown = collect([5, 4, 3, 2, 1])->map(function (int $star) use ($countsByRating, $total): array {
            $count = (int) ($countsByRating[$star] ?? 0);

            return [
                'star' => $star,
                'count' => $count,
                'percent' => $total > 0 ? (int) round(($count / $total) * 100) : 0,
            ];
        })->values()->all();

        return Inertia::render('Admin/SiteFeedback', [
            'badges' => AdminContext::badges(),
            'reviews' => $reviews,
            'stats' => [
                'total' => $total,
                'published' => $published,
                'hidden' => $hidden,
                'average' => $average,
            ],
            'breakdown' => $breakdown,
            'search' => $search,
            'statusFilter' => $status,
            'ratingFilter' => $rating !== null ? (string) $rating : 'all',
        ]);
    }

    public function updateStatus(Request $request, SiteReview $siteReview, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['published', 'hidden'])],
        ]);

        $before = ['status' => $siteReview->status];
        $siteReview->update(['status' => $validated['status']]);

        $audit->log(
            actor: $request->user(),
            action: 'site_review.status_updated',
            targetType: 'site_review',
            targetId: (int) $siteReview->id,
            reason: "Marked site feedback #{$siteReview->id} as {$validated['status']}.",
            before: $before,
            after: ['status' => $siteReview->status],
            request: $request,
        );

        return back()->with('status', "Site feedback #{$siteReview->id} marked as {$siteReview->status}.");
    }

    public function destroy(Request $request, SiteReview $siteReview, AuditLogger $audit): RedirectResponse
    {
        $id = (int) $siteReview->id;
        $before = [
            'reviewer_name' => $siteReview->reviewer_name,
            'rating' => (int) $siteReview->rating,
            'status' => $siteReview->status,
        ];
        $siteReview->delete();

        $audit->log(
            actor: $request->user(),
            action: 'site_review.deleted',
            targetType: 'site_review',
            targetId: $id,
            reason: "Deleted site feedback #{$id} via admin console.",
            before: $before,
            request: $request,
        );

        return back()->with('status', "Site feedback #{$id} deleted.");
    }
}
