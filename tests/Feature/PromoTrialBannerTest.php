<?php

namespace Tests\Feature;

use App\Models\FreeTrial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PromoTrialBannerTest extends TestCase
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

    public function test_open_and_promo_code_trial_offers_are_shared_until_user_activates_trial(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        $openTrial = FreeTrial::create([
            'name' => 'Open Pro Week',
            'description' => 'Try Shop Pro free for 7 days',
            'plan_key' => 'pro',
            'target_type' => 'campaign',
            'code' => null,
            'eligibility' => 'all',
            'duration_value' => 7,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(5),
            'max_uses' => 50,
            'used_count' => 2,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $codeTrial = FreeTrial::create([
            'name' => 'Direct Plus Code Deal',
            'description' => 'Enter code for 14 days free',
            'modal_badge' => 'Launch Founder Pass',
            'modal_headline' => 'Enjoy 14 Days Free on Direct Plus',
            'modal_cta_label' => 'Unlock Founder Pass',
            'modal_footer_note' => 'No upfront billing · Cancel anytime',
            'plan_key' => 'direct_plus',
            'target_type' => 'campaign',
            'code' => 'PLUS14',
            'eligibility' => 'all',
            'duration_value' => 14,
            'duration_unit' => 'days',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(7),
            'max_uses' => 30,
            'used_count' => 0,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        // Expired campaign should never appear
        FreeTrial::create([
            'name' => 'Expired Promo',
            'plan_key' => 'basic',
            'target_type' => 'campaign',
            'code' => 'EXPIRED',
            'eligibility' => 'all',
            'duration_value' => 7,
            'duration_unit' => 'days',
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        // Guest sees both open offer & promo-code offer with end dates
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('promoTrialBanners.openOffer.id', $openTrial->id)
                ->where('promoTrialBanners.openOffer.kind', 'open')
                ->where('promoTrialBanners.openOffer.spotsLeft', 48)
                ->whereNot('promoTrialBanners.openOffer.endsAt', null)
                ->where('promoTrialBanners.promoCodeOffer.id', $codeTrial->id)
                ->where('promoTrialBanners.promoCodeOffer.kind', 'promo_code')
                ->where('promoTrialBanners.promoCodeOffer.code', 'PLUS14')
                ->where('promoTrialBanners.promoCodeOffer.modalBadge', 'Launch Founder Pass')
                ->where('promoTrialBanners.promoCodeOffer.modalHeadline', 'Enjoy 14 Days Free on Direct Plus')
                ->where('promoTrialBanners.promoCodeOffer.modalCtaLabel', 'Unlock Founder Pass')
                ->where('promoTrialBanners.promoCodeOffer.modalFooterNote', 'No upfront billing · Cancel anytime')
                ->whereNot('promoTrialBanners.promoCodeOffer.endsAt', null)
            );

        // Logged-in customer activates the promo-code trial
        $this->actingAs($customer)
            ->post('/seller-plan/claim-trial', ['code' => 'PLUS14'])
            ->assertRedirect(route('direct-admin.home'));

        // Once activated, neither banner offer is shared to that user
        $this->actingAs($customer->fresh())
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('promoTrialBanners.openOffer', null)
                ->where('promoTrialBanners.promoCodeOffer', null)
            );
    }
}
