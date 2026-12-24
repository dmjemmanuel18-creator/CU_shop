<?php

namespace Tests\Feature;

use App\Models\FreeTrial;
use App\Models\FreeTrialRedemption;
use App\Models\User;
use App\Services\SellerSubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminFreeTrialsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . Str::random(8) . '@cushop.edu',
            'role' => $role,
            'password' => Hash::make('password123'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    public function test_non_admin_cannot_access_admin_free_trials(): void
    {
        $customer = $this->makeUser('customer');
        $vendor = $this->makeUser('vendor');

        $this->actingAs($customer)->get('/admin/free-trials')->assertForbidden();
        $this->actingAs($vendor)->get('/admin/free-trials')->assertForbidden();
    }

    public function test_admin_can_create_edit_extend_pause_resume_and_delete_trial_campaign(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/admin/free-trials')->assertOk();

        // Create
        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'Launch Week Pro Trial',
            'description' => '14-day Shop Pro trial for new sellers',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'code' => 'launchpro14',
            'eligibility' => 'all',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'max_uses' => 25,
            'auto_apply_on_signup' => true,
            'notify_user' => true,
        ])->assertRedirect();

        $trial = FreeTrial::where('code', 'LAUNCHPRO14')->firstOrFail();
        $this->assertSame('pro', $trial->plan_key);
        $this->assertSame('active', $trial->status);
        $this->assertSame(25, $trial->max_uses);

        // Edit
        $this->actingAs($admin)->put("/admin/free-trials/{$trial->id}", [
            'name' => 'Launch Month Pro Trial',
            'description' => 'Updated trial',
            'plan_key' => 'direct_plus',
            'code' => 'LAUNCHPLUS',
            'eligibility' => 'customers',
            'duration_value' => 30,
            'duration_unit' => 'days',
            'max_uses' => 50,
            'status' => 'active',
            'notify_user' => true,
            'reason' => 'Expanded trial window for testing.',
        ])->assertRedirect();

        $trial->refresh();
        $this->assertSame('Launch Month Pro Trial', $trial->name);
        $this->assertSame('direct_plus', $trial->plan_key);
        $this->assertSame('LAUNCHPLUS', $trial->code);

        // Extend
        $this->actingAs($admin)->post("/admin/free-trials/{$trial->id}/extend", [
            'amount' => 10,
            'unit' => 'days',
            'reason' => 'Added 10 extra days',
        ])->assertRedirect();
        $this->assertNotNull($trial->fresh()->ends_at);

        // Pause & Resume
        $this->actingAs($admin)->post("/admin/free-trials/{$trial->id}/status", [
            'status' => 'paused',
            'reason' => 'Temporarily pausing campaign',
        ])->assertRedirect();
        $this->assertSame('paused', $trial->fresh()->status);

        $this->actingAs($admin)->post("/admin/free-trials/{$trial->id}/status", [
            'status' => 'active',
            'reason' => 'Resuming campaign',
        ])->assertRedirect();
        $this->assertSame('active', $trial->fresh()->status);

        // Delete
        $this->actingAs($admin)->delete("/admin/free-trials/{$trial->id}", [
            'reason' => 'Campaign completed',
        ])->assertRedirect();
        $this->assertDatabaseMissing('free_trials', ['id' => $trial->id]);
    }

    public function test_admin_can_grant_direct_user_trial_and_revoke_it(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        $this->actingAs($admin)->post('/admin/free-trials', [
            'name' => 'VIP Shop Pro Grant',
            'plan_key' => 'pro',
            'target_type' => 'user',
            'user_id' => $customer->id,
            'duration_value' => 7,
            'duration_unit' => 'days',
            'notify_user' => true,
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('vendor', $customer->role);
        $this->assertSame('paid', $customer->seller_tier);
        $this->assertTrue($customer->hasActiveProPlan());

        $redemption = FreeTrialRedemption::where('user_id', $customer->id)->firstOrFail();
        $this->assertTrue($redemption->isActive());

        // Revoke
        $this->actingAs($admin)->post("/admin/free-trial-redemptions/{$redemption->id}/revoke", [
            'reason' => 'Test revoke complete',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertFalse($customer->hasActiveProPlan());
        $this->assertSame('revoked', $redemption->fresh()->status);
    }

    public function test_customer_can_claim_promo_code_trial_from_seller_plan_and_cannot_double_claim(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        $trial = FreeTrial::create([
            'name' => 'Direct Plus Launch',
            'plan_key' => 'direct_plus',
            'target_type' => 'campaign',
            'code' => 'DPLUS7',
            'eligibility' => 'all',
            'duration_value' => 7,
            'duration_unit' => 'days',
            'starts_at' => now()->subMinute(),
            'max_uses' => 5,
            'used_count' => 0,
            'status' => 'active',
            'notify_user' => true,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($customer)
            ->post('/seller-plan/claim-trial', ['code' => 'dplus7'])
            ->assertRedirect(route('direct-admin.home'));

        $customer->refresh();
        $this->assertSame('vendor', $customer->role);
        $this->assertTrue($customer->hasActiveDirectPlusPlan());
        $this->assertSame(1, $trial->fresh()->used_count);

        // Double claim blocked
        $this->actingAs($customer)
            ->post('/seller-plan/claim-trial', ['code' => 'DPLUS7'])
            ->assertSessionHasErrors('trial_code');
    }

    public function test_scheduled_user_trial_activates_when_lifecycle_runs(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        $trial = FreeTrial::create([
            'name' => 'Scheduled Basic Trial',
            'plan_key' => 'basic',
            'target_type' => 'user',
            'user_id' => $customer->id,
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addDays(14),
            'status' => 'scheduled',
            'notify_user' => true,
            'created_by' => $admin->id,
        ]);

        app(SellerSubscriptionLifecycleService::class)->processExpirations();

        $customer->refresh();
        $this->assertSame('active', $trial->fresh()->status);
        $this->assertSame('vendor', $customer->role);
        $this->assertTrue($customer->hasActiveBasicPlan());
    }
}
