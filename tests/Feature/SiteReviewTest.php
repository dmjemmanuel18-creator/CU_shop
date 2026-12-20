<?php

namespace Tests\Feature;

use App\Models\SiteReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_authenticated_users_can_submit_site_reviews(): void
    {
        $this->postJson('/site-reviews', [
            'rating' => 5,
            'reviewer_name' => 'Tobi',
            'message' => 'Super clean campus marketplace!',
            'page_url' => '/explore',
        ])
            ->assertCreated()
            ->assertJson(['message' => 'Thanks for reviewing Campus Store!']);

        $this->assertDatabaseHas('site_reviews', [
            'user_id' => null,
            'reviewer_name' => 'Tobi',
            'rating' => 5,
            'page_url' => '/explore',
            'status' => 'published',
        ]);

        $user = $this->verifiedUser([
            'name' => 'Adaeze',
            'email' => 'adaeze@cushop.edu',
            'password' => 'password123',
        ]);

        $this->actingAs($user)
            ->from('/')
            ->post('/site-reviews', [
                'rating' => 4,
                'message' => 'Really easy to order food from my hall.',
                'page_url' => '/',
            ])
            ->assertRedirect('/');

        $review = SiteReview::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Adaeze', $review->reviewer_name);
        $this->assertSame(4, (int) $review->rating);
        $this->assertSame(2, SiteReview::count());
    }

    public function test_site_review_validates_rating_and_message(): void
    {
        $this->postJson('/site-reviews', [
            'rating' => 0,
            'message' => 'Hi',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['rating', 'message']);
    }

    public function test_platform_admin_can_view_filter_hide_and_delete_site_feedback(): void
    {
        $admin = $this->verifiedUser([
            'name' => 'Feedback Admin',
            'email' => 'feedback-admin@cushop.edu',
            'role' => 'admin',
            'password' => 'password123',
        ]);
        $buyer = $this->verifiedUser([
            'name' => 'Feedback Buyer',
            'email' => 'feedback-buyer@cushop.edu',
            'role' => 'customer',
            'password' => 'password123',
        ]);

        $publishedReview = SiteReview::create([
            'user_id' => $buyer->id,
            'reviewer_name' => 'Kemi',
            'reviewer_email' => $buyer->email,
            'rating' => 5,
            'message' => 'Fast delivery and friendly sellers.',
            'page_url' => '/explore',
            'status' => 'published',
        ]);

        SiteReview::create([
            'reviewer_name' => 'Guest One',
            'rating' => 2,
            'message' => 'Checkout took a second to load.',
            'page_url' => '/checkout',
            'status' => 'hidden',
        ]);

        $this->actingAs($buyer)->get('/admin/site-feedback')->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/site-feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/SiteFeedback')
                ->where('stats.total', 2)
                ->where('stats.published', 1)
                ->where('stats.hidden', 1)
                ->where('stats.average', 5)
                ->has('reviews.data', 2));

        $this->actingAs($admin)
            ->get('/admin/site-feedback?status=published&rating=5')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/SiteFeedback')
                ->has('reviews.data', 1)
                ->where('reviews.data.0.id', $publishedReview->id));

        $this->actingAs($admin)
            ->put("/admin/site-feedback/{$publishedReview->id}", ['status' => 'hidden'])
            ->assertRedirect();
        $this->assertSame('hidden', $publishedReview->fresh()->status);

        $this->actingAs($admin)
            ->delete("/admin/site-feedback/{$publishedReview->id}")
            ->assertRedirect();
        $this->assertDatabaseMissing('site_reviews', ['id' => $publishedReview->id]);
    }
}
