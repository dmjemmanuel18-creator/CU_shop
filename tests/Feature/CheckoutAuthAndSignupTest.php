<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CheckoutAuthAndSignupTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_checkout_and_order_routes_require_authentication(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();

        $this->get("/{$store->slug}/checkout")
            ->assertRedirect(route('login.show'));

        $this->postJson("/{$store->slug}/orders", [
            'buyer_name' => 'Guest Buyer',
            'buyer_phone' => '08011112222',
            'fulfillment_type' => 'campus_pickup',
            'payment_method' => 'contact',
            'contact_method' => 'whatsapp',
            'quantities' => [$product->id => 1],
        ])->assertUnauthorized();

        $this->postJson('/cart/checkout-multi', [
            'buyer_name' => 'Guest Buyer',
            'buyer_phone' => '08011112222',
            'items' => [['store_slug' => $store->slug, 'product_id' => $product->id, 'quantity' => 1]],
            'shops' => [$store->slug => ['fulfillment_type' => 'campus_pickup', 'payment_method' => 'contact', 'contact_method' => 'whatsapp']],
        ])->assertUnauthorized();
    }

    public function test_guest_redirected_from_checkout_continues_to_checkout_after_login(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'cu-tees')->firstOrFail();
        $buyer = $this->verifiedUser([
            'name' => 'Checkout Login Buyer',
            'role' => 'customer',
            'email' => 'checkout-login@example.com',
            'password' => 'password123',
        ]);

        $this->get("/{$store->slug}/checkout")
            ->assertRedirect(route('login.show'));

        $this->post('/login', [
            'email' => 'CHECKOUT-LOGIN@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('storefront.checkout', ['store' => $store->slug]));

        $this->assertAuthenticatedAs($buyer);
    }

    public function test_guest_redirected_from_checkout_continues_to_checkout_after_signup(): void
    {
        Notification::fake();
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'cu-tees')->firstOrFail();

        $this->get("/{$store->slug}/checkout")
            ->assertRedirect(route('login.show'));

        $this->get('/register')
            ->assertOk();

        $this->post('/register', [
            'role' => 'customer',
            'name' => 'Checkout Signup Buyer',
            'email' => 'checkout-signup@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $this->assertGuest();

        $buyer = User::where('email', 'checkout-signup@example.com')->firstOrFail();
        $this->assertFalse($buyer->hasVerifiedEmail());

        $activationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $buyer->id,
            'hash' => sha1($buyer->getEmailForVerification()),
        ]);

        $this->get($activationUrl)
            ->assertRedirect(route('storefront.checkout', ['store' => $store->slug]));

        $this->assertAuthenticated();
        $this->assertTrue($buyer->fresh()->hasVerifiedEmail());
        $this->assertSame('customer', $buyer->role);
    }

    public function test_multi_store_cart_redirect_resumes_after_signup(): void
    {
        Notification::fake();
        $this->get('/login?redirect=' . urlencode('/cart?multi=1'))
            ->assertOk();

        $this->post('/register', [
            'role' => 'customer',
            'name' => 'Multi Cart Buyer',
            'email' => 'multicart@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $buyer = User::where('email', 'multicart@example.com')->firstOrFail();
        $activationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $buyer->id,
            'hash' => sha1($buyer->getEmailForVerification()),
        ]);

        $this->get($activationUrl)->assertRedirect('/cart?multi=1');
    }

    public function test_buyer_signup_without_checkout_redirects_to_explore_not_register(): void
    {
        Notification::fake();
        $this->post('/register', [
            'role' => 'customer',
            'open_shop' => null,
            'name' => 'Ada Buyer',
            'email' => 'ada.buyer@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $this->assertGuest();
        $buyer = User::where('email', 'ada.buyer@example.com')->firstOrFail();

        $activationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $buyer->id,
            'hash' => sha1($buyer->getEmailForVerification()),
        ]);

        $this->get($activationUrl)->assertRedirect(route('explore'));
        $this->assertAuthenticated();
        $this->assertTrue($buyer->fresh()->hasVerifiedEmail());
        $this->assertSame('customer', $buyer->role);
        $this->assertTrue((bool) $buyer->seller_plan_selected);
    }

    public function test_signup_rejects_duplicate_email_across_all_roles_and_casing(): void
    {
        User::create([
            'name' => 'Existing Seller',
            'role' => 'vendor',
            'email' => 'seller@example.com',
            'password' => 'password123',
        ]);

        $this->from('/register')
            ->post('/register', [
                'role' => 'customer',
                'name' => 'Duplicate Buyer',
                'email' => 'SELLER@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['seller@example.com'])->count());

        User::create([
            'name' => 'Existing Buyer',
            'role' => 'customer',
            'email' => 'buyer@example.com',
            'password' => 'password123',
        ]);

        $this->from('/register')
            ->post('/register', [
                'role' => 'vendor',
                'open_shop' => true,
                'name' => 'Duplicate Seller',
                'email' => '  Buyer@Example.com  ',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['buyer@example.com'])->count());
    }

    public function test_email_availability_endpoint_detects_existing_emails_across_roles_and_casing(): void
    {
        User::create([
            'name' => 'Seller Check',
            'role' => 'vendor',
            'email' => 'taken.seller@example.com',
            'password' => 'password123',
        ]);

        User::create([
            'name' => 'Buyer Check',
            'role' => 'customer',
            'email' => 'taken.buyer@example.com',
            'password' => 'password123',
        ]);

        $this->getJson('/api/auth/check-email?email=TAKEN.SELLER@example.com')
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('message', 'This email address is already in use by another account. Please log in instead.');

        $this->getJson('/api/auth/check-email?email=' . urlencode('  Taken.Buyer@Example.com '))
            ->assertOk()
            ->assertJsonPath('available', false);

        $this->getJson('/api/auth/check-email?email=fresh.student@example.com')
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('message', null);
    }
}
