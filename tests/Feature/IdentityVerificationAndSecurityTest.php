<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\NotificationLog;
use App\Models\Store;
use App\Models\StoreVerificationRequest;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IdentityVerificationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_any_email_domain_can_register_and_verify_account_email(): void
    {
        $response = $this->postJson('/register', [
            'role' => 'customer',
            'name' => 'Tolu Ade',
            'email' => 'tolu.ade@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $user = User::where('email', 'tolu.ade@gmail.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());

        $verifyUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($verifyUrl)->assertRedirect('/explore');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_login_throttles_after_five_failed_attempts(): void
    {
        User::create([
            'name' => 'Lock Test',
            'email' => 'lock.test@gmail.com',
            'role' => 'customer',
            'seller_plan_selected' => true,
            'password' => 'secret123',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', [
                'email' => 'lock.test@gmail.com',
                'password' => 'wrong-pass',
            ])->assertStatus(422);
        }

        $this->postJson('/login', [
            'email' => 'lock.test@gmail.com',
            'password' => 'wrong-pass',
        ])->assertStatus(429);
    }

    public function test_pro_gated_store_verification_via_student_email_link_and_admin_document_review(): void
    {
        Storage::fake('local');

        $seller = $this->subscribedVendor([
            'name' => 'Pro Seller',
            'email' => 'pro.seller@gmail.com',
            'password' => 'password123',
        ]);

        $freeStore = Store::create([
            'user_id' => $seller->id,
            'name' => 'Basic Crafts',
            'slug' => 'free-crafts',
            'whatsapp_number' => '+2348011112222',
            'category' => 'Apparel',
            'billing_tier' => 'basic',
            'verification_status' => 'pending',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($seller)
            ->postJson("/seller-admin/stores/{$freeStore->slug}/verification-request", [
                'method' => 'student_email',
                'student_email' => 'pro.seller@stu.cu.edu.ng',
            ])->assertStatus(422);

        $freeStore->update(['billing_tier' => 'paid']);

        $this->actingAs($seller)
            ->postJson("/seller-admin/stores/{$freeStore->slug}/verification-request", [
                'method' => 'student_email',
                'student_email' => 'notstudent@gmail.com',
            ])->assertStatus(422);

        $this->actingAs($seller)
            ->post("/seller-admin/stores/{$freeStore->slug}/verification-request", [
                'method' => 'student_email',
                'student_email' => 'pro.seller@stu.cu.edu.ng',
            ])->assertRedirect();

        $req = StoreVerificationRequest::where('store_id', $freeStore->id)->latest()->firstOrFail();
        $this->assertSame('student_email', $req->method);
        $this->assertSame('pending', $req->status);

        $linkLog = NotificationLog::where('event_type', 'seller.store_verification_link')->latest()->firstOrFail();
        $actionUrl = (string) ($linkLog->payload['actionUrl'] ?? '');
        $this->assertNotEmpty($actionUrl);

        $this->actingAs($seller)
            ->get($actionUrl)
            ->assertRedirect("/seller-admin/settings?store={$freeStore->slug}");

        $this->assertSame('verified', $freeStore->fresh()->verification_status);
        $this->assertSame('approved', $req->fresh()->status);

        $docStore = Store::create([
            'user_id' => $seller->id,
            'name' => 'Doc Shop',
            'slug' => 'doc-shop',
            'whatsapp_number' => '+2348011113333',
            'category' => 'Books & Study',
            'billing_tier' => 'paid',
            'verification_status' => 'pending',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($seller)
            ->post("/seller-admin/stores/{$docStore->slug}/verification-request", [
                'method' => 'document',
                'document_type' => 'student_id',
                'matric_number' => '22CU011111',
                'document' => UploadedFile::fake()->image('id-card.png', 600, 400),
            ])->assertRedirect();

        $docReq = StoreVerificationRequest::where('store_id', $docStore->id)->latest()->firstOrFail();
        Storage::disk('local')->assertExists((string) $docReq->document_path);

        $this->actingAs($seller)
            ->get("/admin/verification-requests/{$docReq->id}/document/document")
            ->assertForbidden();

        $admin = $this->verifiedUser([
            'name' => 'Admin',
            'email' => 'admin@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $this->actingAs($admin)
            ->get("/admin/verification-requests/{$docReq->id}/document/document")
            ->assertOk();

        $this->actingAs($admin)
            ->post("/admin/stores/{$docStore->slug}/verify", [
                'verification_status' => 'verified',
                'reason' => 'Valid CU student ID verified.',
            ])->assertRedirect();

        $this->assertSame('verified', $docStore->fresh()->verification_status);
        $this->assertSame('approved', $docReq->fresh()->status);
    }

    public function test_opt_in_admin_2fa_and_role_management_work_with_audit_guards(): void
    {
        $admin = $this->verifiedUser([
            'name' => 'Main Admin',
            'email' => 'main.admin@cushop.edu',
            'role' => 'admin',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $vendor = $this->verifiedUser([
            'name' => 'Helper User',
            'email' => 'helper@gmail.com',
            'role' => 'vendor',
            'seller_plan_selected' => true,
            'password' => 'password123',
        ]);

        $this->actingAs($admin)
            ->post('/admin/security/2fa/start')
            ->assertRedirect();

        $secret = (string) session('admin_2fa_pending_secret');
        $this->assertNotEmpty($secret);

        $code = app(TotpService::class)->codeAt($secret, time());
        $this->actingAs($admin)
            ->post('/admin/security/2fa/confirm', ['code' => $code])
            ->assertRedirect('/admin/security');

        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactorEnabled());
        $recoveryCodes = $admin->two_factor_recovery_codes;
        $this->assertCount(8, $recoveryCodes);

        $this->actingAs($admin)->post('/logout');

        $this->post('/login', [
            'email' => 'main.admin@cushop.edu',
            'password' => 'password123',
        ])->assertRedirect('/admin/2fa');

        $this->get('/admin')->assertRedirect('/admin/2fa');

        $this->post('/admin/2fa', ['code' => $recoveryCodes[0]])
            ->assertRedirect('/admin');

        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);

        $this->post("/admin/users/{$admin->id}/role", [
            'role' => 'customer',
            'reason' => 'Self change attempt',
        ])->assertSessionHasErrors('reason');

        $this->post("/admin/users/{$vendor->id}/role", [
            'role' => 'admin',
            'reason' => 'Promote trusted ops lead.',
        ])->assertRedirect();

        $this->assertSame('admin', $vendor->fresh()->role);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.role_updated', 'target_id' => $vendor->id]);
    }

    public function test_verification_expires_after_one_year_and_surfaces_expired_props_on_dashboards(): void
    {
        $owner = $this->verifiedUser([
            'name' => 'Shop Owner',
            'email' => 'expiry-owner@cushop.edu',
            'role' => 'vendor',
            'seller_tier' => 'paid',
            'paystack_subscription_status' => 'active',
            'paystack_subscription_next_payment_at' => now()->addMonths(15),
            'password' => 'password123',
        ]);

        $store = Store::create([
            'user_id' => $owner->id,
            'name' => 'Expiry Test Shop',
            'slug' => 'expiry-test-shop',
            'whatsapp_number' => '08012345678',
            'category' => 'Apparel',
            'billing_tier' => 'paid',
            'status' => 'active',
            'is_active' => true,
            'verification_status' => 'verified',
            'verified_at' => now(),
            'verification_expires_at' => Store::verificationExpiryDate(),
        ]);

        $directSeller = $this->verifiedUser([
            'name' => 'Direct Seller',
            'email' => 'expiry-direct@cushop.edu',
            'role' => 'vendor',
            'direct_tier' => 'plus',
            'direct_paystack_subscription_status' => 'active',
            'direct_paystack_subscription_next_payment_at' => now()->addMonths(15),
            'direct_verification_status' => 'verified',
            'direct_verified_at' => now(),
            'direct_verification_expires_at' => Store::verificationExpiryDate(),
            'password' => 'password123',
        ]);

        $this->assertTrue($store->isVerified());
        $this->assertTrue($directSeller->isDirectVerified());
        $this->assertTrue($store->verification_expires_at->isSameDay(now()->addYear()));
        $this->assertTrue($directSeller->direct_verification_expires_at->isSameDay(now()->addYear()));

        // Advance past the 1-year validity window
        $store->update(['verification_expires_at' => now()->subDay()]);
        $directSeller->forceFill(['direct_verification_expires_at' => now()->subDay()])->save();

        $this->assertFalse($store->fresh()->isVerified());
        $this->assertFalse($directSeller->fresh()->isDirectVerified());

        $this->artisan('seller-plans:expire')->assertSuccessful();

        $store->refresh();
        $directSeller->refresh();
        $this->assertSame('expired', $store->verification_status);
        $this->assertSame('expired', $directSeller->direct_verification_status);
        $this->assertStringContainsString('1-year verification expired', (string) $store->verification_note);
        $this->assertStringContainsString('1-year verification expired', (string) $directSeller->direct_verification_note);

        $this->actingAs($owner)
            ->get(route('seller-admin.settings', ['store' => $store->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Settings')
                ->where('verification.status', 'expired')
                ->where('verification.isExpired', true)
                ->where('verification.verified', false));

        $this->actingAs($directSeller)
            ->get('/direct-admin/verification')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('DirectAdmin/Workspace')
                ->where('verification.status', 'expired')
                ->where('verification.isExpired', true)
                ->where('verification.verified', false));
    }
}
