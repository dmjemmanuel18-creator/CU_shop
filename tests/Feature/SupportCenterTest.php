<?php

namespace Tests\Feature;

use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupportCenterTest extends TestCase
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

    public function test_guest_and_logged_in_users_can_view_support_and_submit_help_request(): void
    {
        Mail::fake();

        $this->get('/support')->assertOk();

        $this->post('/support', [
            'name' => 'Tobi Student',
            'email' => 'tobi@stu.cu.edu.ng',
            'contact_channel' => 'telegram',
            'contact_handle' => '@tobistudent',
            'category' => 'orders',
            'order_number' => 'CS-2026-0099',
            'subject' => 'Question about campus pickup',
            'message' => 'Hello, I want to know how long the seller holds my pickup order.',
        ])->assertRedirect();

        $ticket = SupportMessage::where('email', 'tobi@stu.cu.edu.ng')->firstOrFail();
        $this->assertStringStartsWith('SUP-', $ticket->reference_code);
        $this->assertSame('telegram', $ticket->contact_channel);
        $this->assertSame('open', $ticket->status);
    }

    public function test_admin_can_view_reply_and_delete_support_requests_while_non_admin_is_blocked(): void
    {
        Mail::fake();

        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');

        $this->actingAs($customer)->get('/admin/support')->assertForbidden();

        $this->actingAs($customer)->post('/support', [
            'name' => $customer->name,
            'email' => $customer->email,
            'contact_channel' => 'whatsapp',
            'contact_handle' => '+2348000000001',
            'category' => 'subscriptions',
            'subject' => 'Promo code help',
            'message' => 'How do I check when my promo code expires on my account?',
        ])->assertRedirect();

        $ticket = SupportMessage::where('user_id', $customer->id)->firstOrFail();

        $this->actingAs($admin)->get('/admin/support')->assertOk();

        $this->actingAs($admin)->put("/admin/support/{$ticket->id}", [
            'status' => 'resolved',
            'admin_reply' => 'Open Redeem Promo Code from your account menu to see your expiry date.',
            'send_email' => true,
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status);
        $this->assertNotNull($ticket->replied_at);

        $this->actingAs($admin)->delete("/admin/support/{$ticket->id}", [
            'reason' => 'Resolved test ticket cleanup',
        ])->assertRedirect();

        $this->assertDatabaseMissing('support_messages', ['id' => $ticket->id]);
    }
}
