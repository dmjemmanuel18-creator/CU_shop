<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\SiteReview;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUnseenBadgesAndRepliesTest extends TestCase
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

    public function test_admin_unseen_section_badges_increment_for_new_records_and_clear_on_visit(): void
    {
        $admin = $this->makeUser('admin');

        // Visit site-feedback first so its last_viewed_at is recorded
        $this->actingAs($admin)->get('/admin/site-feedback')->assertOk();

        // New feedback arrives 1 second later
        $this->travel(2)->seconds();
        SiteReview::create([
            'reviewer_name' => 'Ada Buyer',
            'reviewer_email' => 'ada@stu.cu.edu.ng',
            'rating' => 5,
            'message' => 'Super clean experience!',
            'status' => 'published',
        ]);

        // From /admin overview, site-feedback unseen count should be 1
        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('badges.unseen.site-feedback', 1)
            );

        // Visiting /admin/site-feedback clears unseen count to 0
        $this->actingAs($admin)
            ->get('/admin/site-feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('badges.unseen.site-feedback', 0)
            );
    }

    public function test_admin_can_reply_to_site_feedback_and_product_reviews(): void
    {
        Mail::fake();

        $admin = $this->makeUser('admin');
        $vendor = $this->makeUser('vendor');
        $buyer = $this->makeUser('customer');

        $feedback = SiteReview::create([
            'user_id' => $buyer->id,
            'reviewer_name' => $buyer->name,
            'reviewer_email' => $buyer->email,
            'rating' => 4,
            'message' => 'Love the marketplace, would love faster filters.',
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->post("/admin/site-feedback/{$feedback->id}/reply", [
                'admin_reply' => 'Thanks! We just shipped instant filters on Explore.',
                'send_email' => true,
            ])
            ->assertRedirect();

        $feedback->refresh();
        $this->assertSame('Thanks! We just shipped instant filters on Explore.', $feedback->admin_reply);
        $this->assertSame($admin->id, $feedback->replied_by);

        $store = Store::create([
            'user_id' => $vendor->id,
            'name' => 'Campus Kicks',
            'slug' => 'campus-kicks-' . Str::random(5),
            'category' => Store::CATEGORIES[0],
            'status' => 'active',
            'is_active' => true,
        ]);

        $review = Review::create([
            'store_id' => $store->id,
            'user_id' => $buyer->id,
            'rating' => 5,
            'title' => 'Fast delivery',
            'body' => 'Arrived in 20 minutes!',
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->post("/admin/reviews/{$review->id}/reply", [
                'admin_reply' => 'Glad to hear your campus delivery went smoothly!',
                'send_email' => true,
            ])
            ->assertRedirect();

        $review->refresh();
        $this->assertSame('Glad to hear your campus delivery went smoothly!', $review->admin_reply);
        $this->assertSame($admin->id, $review->admin_replied_by);
    }
}
