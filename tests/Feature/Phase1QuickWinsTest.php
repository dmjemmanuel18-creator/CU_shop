<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\UserNotification;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase1QuickWinsTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_receives_contact_defaults_for_checkout_autofill(): void
    {
        $buyer = $this->verifiedUser([
            'name' => 'Autofill Buyer',
            'email' => 'autofill@cushop.edu',
            'role' => 'buyer',
            'phone' => '08012345678',
            'telegram_handle' => 'cu_buyer_tg',
            'billing_hostel' => 'Peter Hall',
            'billing_room' => 'C204',
            'password' => 'password123',
        ]);

        $this->actingAs($buyer)
            ->get('/explore')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.contactDefaults.phone', '08012345678')
                ->where('auth.user.contactDefaults.preferredChannel', 'telegram')
                ->where('auth.user.contactDefaults.preferredHandle', 'cu_buyer_tg')
                ->where('auth.user.contactDefaults.billingHostel', 'Peter Hall')
                ->where('auth.user.contactDefaults.billingRoom', 'C204'));
    }

    public function test_verification_expiry_reminders_fire_once_at_30d_and_7d_for_shops_and_direct_sellers(): void
    {
        $shopOwner = $this->verifiedUser([
            'name' => 'Verified Shop Owner',
            'email' => 'shop-verify@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonths(2),
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $shopOwner->id,
            'name' => 'Reminder Shop',
            'slug' => 'reminder-shop',
            'whatsapp_number' => '08011112222',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'verification_status' => 'verified',
            'verified_at' => now()->subDays(345),
            'verification_expires_at' => now()->addDays(20),
        ]);

        $directSeller = $this->verifiedUser([
            'name' => 'Verified Direct Seller',
            'email' => 'direct-verify@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonths(2),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now()->subDays(360),
            'direct_verification_expires_at' => now()->addDays(5),
            'password' => 'password123',
        ]);

        $service = app(SellerSubscriptionLifecycleService::class);
        $first = $service->processExpirations();

        $this->assertSame(2, $first['verification_reminders_sent']);

        $store->refresh();
        $directSeller->refresh();

        $this->assertNotNull($store->verification_reminder_30d_sent_at);
        $this->assertNull($store->verification_reminder_7d_sent_at);
        $this->assertNotNull($directSeller->direct_verification_reminder_7d_sent_at);

        $this->assertSame(
            1,
            UserNotification::where('user_id', $shopOwner->id)
                ->where('type', 'like', 'seller.verification_reminder_%')
                ->count()
        );
        $this->assertSame(
            1,
            UserNotification::where('user_id', $directSeller->id)
                ->where('type', 'like', 'seller.direct_verification_reminder_%')
                ->count()
        );

        // Running again immediately is idempotent - no duplicate reminders.
        $second = $service->processExpirations();
        $this->assertSame(0, $second['verification_reminders_sent']);

        // When the shop reaches the 7-day window, the 7d reminder fires once.
        $store->update(['verification_expires_at' => now()->addDays(4)]);
        $third = $service->processExpirations();
        $this->assertSame(1, $third['verification_reminders_sent']);
        $this->assertNotNull($store->fresh()->verification_reminder_7d_sent_at);
    }
}
