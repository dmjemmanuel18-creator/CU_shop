<?php

namespace Tests\Feature;

use App\Models\SiteReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
