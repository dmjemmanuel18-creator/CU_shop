<?php

namespace App\Http\Controllers;

use App\Models\SiteReview;
use App\Services\NotificationDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SiteReviewController extends Controller
{
    public function store(Request $request, NotificationDispatcher $notifications): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'message' => ['required', 'string', 'min:5', 'max:1000'],
            'reviewer_name' => ['nullable', 'string', 'max:120'],
            'page_url' => ['nullable', 'string', 'max:255'],
        ], [
            'rating.required' => 'Please pick a star rating from 1 to 5.',
            'rating.min' => 'Please pick a star rating from 1 to 5.',
            'rating.max' => 'Please pick a star rating from 1 to 5.',
            'message.required' => 'Please share a short note about your experience.',
            'message.min' => 'Please write at least 5 characters in your review.',
        ]);

        $user = $request->user();
        $rawName = trim((string) ($validated['reviewer_name'] ?? ''));
        $reviewerName = $rawName !== ''
            ? $rawName
            : ($user?->name ?: 'Anonymous');

        $review = SiteReview::create([
            'user_id' => $user?->id,
            'reviewer_name' => $reviewerName,
            'reviewer_email' => $user?->email,
            'rating' => (int) $validated['rating'],
            'message' => trim($validated['message']),
            'page_url' => filled($validated['page_url'] ?? null) ? mb_substr(trim((string) $validated['page_url']), 0, 255) : null,
            'status' => 'published',
        ]);

        $notifications->notifySiteReviewSubmitted($review);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Thanks for reviewing Campus Store!',
                'review' => [
                    'id' => (int) $review->id,
                    'rating' => (int) $review->rating,
                ],
            ], 201);
        }

        return back()->with('status', 'Thanks for reviewing Campus Store! Your feedback helps us improve.');
    }
}
