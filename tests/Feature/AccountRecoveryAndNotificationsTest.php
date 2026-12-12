<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\NotificationDispatcher;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountRecoveryAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_request_password_reset_and_reset_password(): void
    {
        Notification::fake();

        $user = User::create([
            'name' => 'Reset Student',
            'email' => 'reset@cushop.edu',
            'role' => 'customer',
            'password' => 'old-password-123',
        ]);

        $this->get('/forgot-password')->assertOk();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect();

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->assertNotNull($token);
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_notifications_are_idempotent_and_preferences_persist(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $order = Order::with(['store.user', 'user'])->firstOrFail();
        $dispatcher = app(NotificationDispatcher::class);

        $dispatcher->notifyOrderPlaced($order);
        $dispatcher->notifyOrderPlaced($order);

        $this->assertSame(1, NotificationLog::where('idempotency_key', "seller.order_placed:{$order->id}")->count());
        $this->assertSame('sent', NotificationLog::where('idempotency_key', "seller.order_placed:{$order->id}")->value('status'));

        $seller = User::where('email', 'maya.lin@cushop.edu')->firstOrFail();
        $this->actingAs($seller)
            ->put('/profile/notifications', [
                'notify_order_updates' => false,
                'notify_seller_orders' => true,
                'notify_low_stock' => false,
                'notify_sms' => true,
            ])->assertRedirect();

        $fresh = $seller->fresh();
        $this->assertFalse($fresh->notify_order_updates);
        $this->assertTrue($fresh->notify_seller_orders);
        $this->assertFalse($fresh->notify_low_stock);
        $this->assertTrue($fresh->notify_sms);
    }
}
