<?php

namespace Tests\Feature;

use App\Models\ModerationReport;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\Store;
use App\Models\UserNotification;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSubmissionNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_submissions_create_consistent_notifications_and_pending_status_updates_are_skipped(): void
    {
        $notifications = app(NotificationDispatcher::class);

        $seller = $this->verifiedUser([
            'name' => 'Seller One',
            'email' => 'notif-seller@cushop.edu',
            'role' => 'vendor',
            'password' => 'password123',
        ]);
        $buyer = $this->verifiedUser([
            'name' => 'Buyer One',
            'email' => 'notif-buyer@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $seller->id,
            'name' => 'Campus Tees',
            'slug' => 'campus-tees',
            'whatsapp_number' => '+2348012345678',
            'category' => Store::CATEGORIES[0],
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
        ]);

        $product = Product::create([
            'store_id' => $store->id,
            'user_id' => $seller->id,
            'name' => 'Classic Tee',
            'slug' => 'classic-tee',
            'price' => 5000,
            'stock' => 10,
            'is_active' => true,
            'is_service' => true,
        ]);

        $order = Order::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'order_number' => 'CS-NOTIF-1',
            'buyer_name' => $buyer->name,
            'buyer_phone' => '+2348011110000',
            'buyer_email' => $buyer->email,
            'buyer_phone_normalized' => '2348011110000',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'payment_status' => 'paid',
            'status' => 'pending',
            'subtotal' => 5000,
            'total' => 5000,
        ]);

        // 1) Order submitted notification + pending skipped + completed formatted
        $notifications->notifyOrderPlaced($order);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your order CS-NOTIF-1 has been submitted.',
        ]);

        $countBeforePending = UserNotification::where('user_id', $buyer->id)->count();
        $notifications->notifyOrderStatusChanged($order); // status is 'pending'
        $this->assertSame($countBeforePending, UserNotification::where('user_id', $buyer->id)->count());

        $order->update(['status' => 'completed']);
        $notifications->notifyOrderStatusChanged($order->fresh());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your order CS-NOTIF-1 has been completed.',
        ]);

        // 2) Service booking submitted to buyer + requested/pending skipped + confirmed
        $booking = ServiceBooking::create([
            'store_id' => $store->id,
            'seller_user_id' => $seller->id,
            'product_id' => $product->id,
            'user_id' => $buyer->id,
            'buyer_name' => $buyer->name,
            'buyer_phone' => '+2348011110000',
            'buyer_email' => $buyer->email,
            'scheduled_date' => now()->addDays(2),
            'time_slot' => '10:00 AM',
            'status' => 'requested',
        ]);
        $notifications->notifyBookingCreated($booking);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your booking request for Classic Tee has been submitted.',
        ]);

        $countBeforePending = UserNotification::where('user_id', $buyer->id)->count();
        $notifications->notifyBookingStatus($booking); // 'requested' skipped
        $this->assertSame($countBeforePending, UserNotification::where('user_id', $buyer->id)->count());

        $booking->update(['status' => 'confirmed']);
        $notifications->notifyBookingStatus($booking->fresh());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your booking for Classic Tee has been confirmed.',
        ]);

        // 3) Verification submitted + pending skipped + approved formatted
        $notifications->notifyVerificationSubmitted($seller, $store, 'document');
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $seller->id,
            'title' => 'Your verification request for Campus Tees has been submitted.',
        ]);

        $sellerCountBeforePending = UserNotification::where('user_id', $seller->id)->count();
        $notifications->notifyStoreVerificationStatus($store, 'pending');
        $notifications->notifyDirectVerificationStatus($seller, 'pending');
        $this->assertSame($sellerCountBeforePending, UserNotification::where('user_id', $seller->id)->count());

        $notifications->notifyStoreVerificationStatus($store, 'verified');
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $seller->id,
            'title' => 'Your verification request for Campus Tees has been approved.',
        ]);

        // 4) Refund submitted + pending/requested skipped + approved formatted
        $refund = RefundRequest::create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'amount' => 5000,
            'reason' => 'Damaged item',
            'status' => 'requested',
        ]);
        $notifications->notifyRefundSubmitted($refund);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your refund request for order CS-NOTIF-1 has been submitted.',
        ]);

        $countBeforePending = UserNotification::where('user_id', $buyer->id)->count();
        $notifications->notifyRefundStatusChanged($refund);
        $this->assertSame($countBeforePending, UserNotification::where('user_id', $buyer->id)->count());

        $refund->update(['status' => 'approved']);
        $notifications->notifyRefundStatusChanged($refund->fresh());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your refund request for order CS-NOTIF-1 has been approved.',
        ]);

        // 5) Dispute submitted + pending skipped + resolved formatted
        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'reason' => 'Missing item',
            'details' => 'One shirt missing.',
            'status' => 'open',
        ]);
        $notifications->notifyDisputeUpdated($dispute);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your dispute for order CS-NOTIF-1 has been submitted.',
        ]);

        $dispute->update(['status' => 'resolved', 'admin_resolution' => 'Resolved in buyer favor.']);
        $notifications->notifyDisputeUpdated($dispute->fresh());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your dispute for order CS-NOTIF-1 has been resolved.',
        ]);

        // 6) Report submitted + pending/open skipped + resolved formatted
        $report = ModerationReport::create([
            'reporter_id' => $buyer->id,
            'reportable_type' => 'product',
            'reportable_id' => $product->id,
            'reason' => 'Inappropriate listing',
            'status' => 'open',
        ]);
        $notifications->notifyReportSubmitted($report);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your report has been submitted.',
        ]);

        $countBeforePending = UserNotification::where('user_id', $buyer->id)->count();
        $notifications->notifyReportStatusChanged($report);
        $this->assertSame($countBeforePending, UserNotification::where('user_id', $buyer->id)->count());

        $report->update(['status' => 'resolved']);
        $notifications->notifyReportStatusChanged($report->fresh());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your report has been resolved.',
        ]);

        // 7) Review & Site review submitted + hidden status update
        $this->actingAs($buyer)
            ->post('/site-reviews', [
                'rating' => 5,
                'message' => 'Great marketplace experience!',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your site review has been submitted.',
        ]);

        $review = Review::create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $buyer->id,
            'rating' => 5,
            'body' => 'Great tee!',
            'status' => 'published',
        ]);
        $notifications->notifyReviewSubmitted($review);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your review for Classic Tee has been submitted.',
        ]);

        $review->update(['status' => 'hidden', 'moderation_reason' => 'Spam']);
        $notifications->notifyReviewStatusChanged($review->fresh());
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $buyer->id,
            'title' => 'Your review has been hidden.',
        ]);
    }
}
