<?php

namespace App\Http\Controllers;

use App\Models\ModerationReport;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Services\NotificationDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function store(Request $request, NotificationDispatcher $notifications): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'reportable_type' => ['required', Rule::in(['store', 'product', 'review'])],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:120'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        match ($validated['reportable_type']) {
            'store' => Store::whereKey($validated['reportable_id'])->firstOrFail(),
            'product' => Product::whereKey($validated['reportable_id'])->firstOrFail(),
            'review' => Review::whereKey($validated['reportable_id'])->firstOrFail(),
        };

        $report = ModerationReport::create([
            'reporter_id' => $request->user()?->id,
            'reportable_type' => $validated['reportable_type'],
            'reportable_id' => (int) $validated['reportable_id'],
            'reason' => $validated['reason'],
            'details' => $validated['details'] ?? null,
            'status' => 'open',
        ]);

        $notifications->notifyReportSubmitted($report);

        if ($request->expectsJson()) {
            return response()->json(['report' => $report], 201);
        }

        return back()->with('status', 'Report submitted. Our moderation team will review it.');
    }
}
