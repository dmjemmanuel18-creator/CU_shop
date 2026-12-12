<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\ModerationReport;
use App\Models\NotificationLog;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admins_cannot_access_admin_routes_and_public_signup_cannot_grant_admin(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get('/admin')->assertRedirect('/login');

        $customer = $this->verifiedUser([
            'name' => 'Regular Buyer',
            'email' => 'buyer@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);
        $this->actingAs($customer)->get('/admin')->assertForbidden();

        $vendor = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $this->actingAs($vendor)->get('/admin')->assertForbidden();

        $this->post('/logout');
        $this->post('/register', [
            'name' => 'Attacker',
            'email' => 'attacker@cushop.edu',
            'role' => 'admin',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('role');
    }

    public function test_admin_cli_provisioning_and_full_moderation_audit_workflow(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $this->artisan('platform:provision-admin', [
            'email' => 'ops-admin@cushop.edu',
            '--name' => 'Ops Admin',
            '--password' => 'StrongAdminPass123!',
        ])->assertExitCode(0);

        $admin = User::where('email', 'ops-admin@cushop.edu')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'admin.provisioned',
            'target_type' => 'user',
            'target_id' => $admin->id,
        ]);

        $store = Store::where('slug', 'late-night-bites')->firstOrFail();
        $store->update([
            'bank_code' => '058',
            'account_number' => '0123456789',
            'paystack_subaccount_code' => 'ACCT_secret_subaccount',
        ]);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Overview'));

        // Verify admin stores response never leaks bank/subaccount fields.
        $storesResponse = $this->actingAs($admin)->get('/admin/stores')->assertOk();
        $this->assertStringNotContainsString('ACCT_secret_subaccount', $storesResponse->getContent());
        $this->assertStringNotContainsString('0123456789', $storesResponse->getContent());

        // Approve store verification.
        $this->actingAs($admin)
            ->post("/admin/stores/{$store->slug}/verify", [
                'verification_status' => 'verified',
                'reason' => 'Valid matric card verified.',
            ])->assertRedirect();
        $this->assertSame('verified', $store->fresh()->verification_status);

        // Suspend and reactivate store.
        $this->actingAs($admin)
            ->post("/admin/stores/{$store->slug}/suspend", ['reason' => 'Temporary compliance hold'])
            ->assertRedirect();
        $this->assertNotNull($store->fresh()->suspended_at);
        $this->get('/late-night-bites')->assertNotFound();

        $this->actingAs($admin)
            ->post("/admin/stores/{$store->slug}/reactivate", ['reason' => 'Compliance cleared'])
            ->assertRedirect();
        $this->assertNull($store->fresh()->suspended_at);

        // Moderate a product listing.
        $product = Product::where('store_id', $store->id)->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/products/{$product->id}/moderate", [
                'moderation_status' => 'hidden',
                'reason' => 'Prohibited item report confirmed.',
            ])->assertRedirect();
        $this->assertSame('hidden', $product->fresh()->moderation_status);
        $this->assertFalse($product->fresh()->is_active);

        // Suspend user and verify login is blocked.
        $seller = User::where('email', 'sofia.alvarez@cushop.edu')->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/users/{$seller->id}/suspend", ['reason' => 'Repeated policy violations'])
            ->assertRedirect();
        $this->assertTrue($seller->fresh()->is_suspended);

        $this->post('/logout');
        $this->post('/login', [
            'email' => $seller->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Resolve report and retry failed notification.
        $report = ModerationReport::create([
            'reportable_type' => 'store',
            'reportable_id' => $store->id,
            'reason' => 'Misleading description',
            'status' => 'open',
        ]);
        $this->actingAs($admin)
            ->post("/admin/reports/{$report->id}/resolve", [
                'status' => 'resolved',
                'reason' => 'Contacted vendor to update bio.',
            ])->assertRedirect();
        $this->assertSame('resolved', $report->fresh()->status);

        $failedLog = NotificationLog::create([
            'user_id' => $seller->id,
            'recipient' => $seller->email,
            'channel' => 'mail',
            'event_type' => 'buyer.order_placed',
            'idempotency_key' => 'test-retry-1',
            'subject' => 'Test retry',
            'payload' => ['headline' => 'Hello', 'lines' => ['Line 1']],
            'status' => 'failed',
            'attempts' => 1,
        ]);
        $this->actingAs($admin)
            ->post("/admin/notifications/{$failedLog->id}/retry")
            ->assertRedirect();
        $this->assertSame('sent', $failedLog->fresh()->status);
        $this->assertSame(2, $failedLog->fresh()->attempts);

        $this->assertGreaterThanOrEqual(7, AdminAuditLog::count());
    }
}
