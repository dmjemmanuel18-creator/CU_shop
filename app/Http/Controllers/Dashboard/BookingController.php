<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Services\NotificationDispatcher;
use App\Support\SellerAdminContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $store = SellerAdminContext::resolveStore($request);
        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $status = trim((string) $request->query('status', 'all'));
        $query = $store->serviceBookings()->with(['product:id,name,service_duration_minutes'])->latest();

        if (in_array($status, ['requested', 'confirmed', 'rescheduled', 'completed', 'cancelled'], true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        $bookings = $query->paginate(20)->withQueryString()->through(fn (ServiceBooking $booking) => [
            'id' => (int) $booking->id,
            'productName' => $booking->product?->name ?? 'Service',
            'durationMinutes' => $booking->product?->service_duration_minutes,
            'buyerName' => $booking->buyer_name,
            'buyerPhone' => $booking->buyer_phone,
            'buyerEmail' => $booking->buyer_email,
            'scheduledDate' => $booking->scheduled_date?->toDateString(),
            'timeSlot' => $booking->time_slot,
            'locationNote' => $booking->location_note,
            'customRequirements' => $booking->custom_requirements,
            'status' => $booking->status,
            'sellerNote' => $booking->seller_note,
            'createdAt' => $booking->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Dashboard/Bookings', array_merge(
            SellerAdminContext::pageProps($request, $store),
            [
                'bookings' => $bookings,
                'statusFilter' => $status,
            ],
        ));
    }

    public function updateStatus(
        Request $request,
        Store $store,
        ServiceBooking $booking,
        NotificationDispatcher $notifications,
    ): RedirectResponse {
        abort_unless($store->user_id === $request->user()->id && $booking->store_id === $store->id, 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'rescheduled', 'completed', 'cancelled'])],
            'scheduled_date' => ['nullable', 'date'],
            'time_slot' => ['nullable', 'string', 'max:60'],
            'seller_note' => ['nullable', 'string', 'max:500'],
        ]);

        $booking->update(array_filter([
            'status' => $validated['status'],
            'scheduled_date' => $validated['scheduled_date'] ?? $booking->scheduled_date,
            'time_slot' => $validated['time_slot'] ?? $booking->time_slot,
            'seller_note' => $validated['seller_note'] ?? $booking->seller_note,
        ], fn ($value) => $value !== null));

        $notifications->notifyBookingStatus($booking->fresh() ?? $booking);

        return back()->with('status', "Booking #{$booking->id} marked {$validated['status']}.");
    }
}
