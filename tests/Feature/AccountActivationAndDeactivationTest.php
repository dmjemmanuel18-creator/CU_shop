<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Notifications\VerifyAccountNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountActivationAndDeactivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_requires_email_activation_before_login_and_resending_works(): void
    {
        Notification::fake();

        $this->post('/register', [
            'role' => 'vendor',
            'open_shop' => true,
            'name' => 'Seller Activate',
            'email' => 'seller.activate@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $this->assertGuest();

        $seller = User::where('email', 'seller.activate@example.com')->firstOrFail();
        $this->assertFalse($seller->hasVerifiedEmail());

        Notification::assertSentTo($seller, VerifyAccountNotification::class);

        // Login is blocked until activation link is clicked.
        $this->post('/login', [
            'email' => 'seller.activate@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('verification.notice'));
        $this->assertGuest();

        // Resending activation link sends a fresh notification.
        $this->from('/email/verify')
            ->post('/email/verification-notification', ['email' => 'seller.activate@example.com'])
            ->assertRedirect('/email/verify');
        Notification::assertSentToTimes($seller, VerifyAccountNotification::class, 2);

        // Clicking signed activation link activates and routes seller to plan selection.
        $activationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $seller->id,
            'hash' => sha1($seller->getEmailForVerification()),
        ]);

        $this->get($activationUrl)
            ->assertRedirect(route('seller-plan.show', ['from' => 'signup']));

        $this->assertAuthenticatedAs($seller->fresh());
        $this->assertTrue($seller->fresh()->hasVerifiedEmail());
    }

    public function test_admin_accounts_are_activated_and_skip_email_activation_link(): void
    {
        $admin = User::create([
            'name' => 'No Link Admin',
            'email' => 'nolink.admin@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $this->assertNull($admin->email_verified_at);
        $this->assertTrue($admin->hasVerifiedEmail());

        $this->post('/login', [
            'email' => 'nolink.admin@cushop.edu',
            'password' => 'password123',
        ])->assertRedirect(route('admin.overview'));

        $this->assertAuthenticatedAs($admin->fresh());
        $this->assertNotNull($admin->fresh()->email_verified_at);
        $this->get(route('admin.overview'))->assertOk();
    }

    public function test_admin_deactivation_completely_disables_all_account_usage_and_storefronts(): void
    {
        Notification::fake();
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@cushop.edu')->firstOrFail();
        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $store = Store::where('user_id', $seller->id)->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();

        $buyer = $this->verifiedUser([
            'name' => 'Active Shopper',
            'email' => 'active.shopper@example.com',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        // Store and product are live before deactivation.
        $this->get("/{$store->slug}")->assertOk();
        $this->get("/{$store->slug}/products/{$product->slug}")->assertOk();

        // Admin deactivates the seller account.
        $this->actingAs($admin)
            ->post("/admin/users/{$seller->id}/deactivate", ['reason' => 'Account compromised and shut down.'])
            ->assertRedirect();

        $this->assertTrue($seller->fresh()->is_suspended);
        $this->assertFalse((bool) $store->fresh()->is_active);
        $this->assertNotNull($store->fresh()->suspended_at);

        // Authenticated requests from the deactivated user are immediately rejected & logged out.
        $this->actingAs($seller->fresh())
            ->get('/profile')
            ->assertRedirect(route('login.show'));
        $this->assertGuest();

        // Storefront, product page, and checkout for deactivated owner's shop return 404.
        $this->get("/{$store->slug}")->assertNotFound();
        $this->get("/{$store->slug}/products/{$product->slug}")->assertNotFound();
        $this->actingAs($buyer)->get("/{$store->slug}/checkout")->assertNotFound();

        // Public marketplace feeds exclude deactivated account stores and products.
        $this->getJson('/explore')
            ->assertOk()
            ->assertJsonMissing(['slug' => $store->slug]);
        $this->getJson('/stores')
            ->assertOk()
            ->assertJsonMissing(['slug' => $product->slug]);

        // Login and password reset are both blocked.
        $this->post('/logout');
        $this->post('/login', [
            'email' => $seller->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/forgot-password', ['email' => $seller->email])
            ->assertSessionHas('status', 'If that email matches a Campus Store account, a password reset link has been sent.');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $seller->email]);

        // Unverified activation links also cannot activate a deactivated account.
        $seller->forceFill(['email_verified_at' => null])->save();
        $activationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $seller->id,
            'hash' => sha1($seller->getEmailForVerification()),
        ]);
        $this->get($activationUrl)
            ->assertRedirect(route('login.show'))
            ->assertSessionHasErrors('email');
        $this->assertFalse($seller->fresh()->hasVerifiedEmail());

        // Reactivating restores access and stores auto-disabled by deactivation; manual activation marks verified.
        $this->actingAs($admin)
            ->post("/admin/users/{$seller->id}/reactivate", ['reason' => 'Identity cleared after review.'])
            ->assertRedirect();

        $this->assertFalse($seller->fresh()->is_suspended);
        $this->assertTrue((bool) $store->fresh()->is_active);

        $this->actingAs($admin)
            ->post("/admin/users/{$seller->id}/activate", ['reason' => 'Verified via admin support.'])
            ->assertRedirect();

        $this->assertTrue($seller->fresh()->hasVerifiedEmail());

        $this->post('/logout');
        $this->post('/login', [
            'email' => $seller->email,
            'password' => 'password',
        ])->assertRedirect(route('explore'));
        $this->assertAuthenticatedAs($seller->fresh());
    }
}
