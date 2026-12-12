<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'name' => 'Campus Store Admin',
                'email' => 'admin@cushop.edu',
                'student_id' => 'STAFF-001',
                'role' => 'admin',
                'phone' => '+2348090000100',
                'password' => 'password',
            ],
            [
                'name' => 'Maya Lin',
                'email' => 'maya.lin@cushop.edu',
                'student_id' => 'CU-2026-0142',
                'role' => 'vendor',
                'phone' => '+2348035550142',
                'seller_tier' => 'basic',
                'seller_plan_selected' => true,
                'paystack_subscription_status' => 'active',
                'paystack_subscription_next_payment_at' => now()->addMonth(),
                'password' => 'password',
            ],
            [
                'name' => 'Daniel Okafor',
                'email' => 'daniel.okafor@cushop.edu',
                'student_id' => 'CU-2026-0289',
                'role' => 'vendor',
                'phone' => '+2348028928901',
                'seller_tier' => 'basic',
                'seller_plan_selected' => true,
                'paystack_subscription_status' => 'active',
                'paystack_subscription_next_payment_at' => now()->addMonth(),
                'password' => 'password',
            ],
            [
                'name' => 'Sofia Alvarez',
                'email' => 'sofia.alvarez@cushop.edu',
                'student_id' => 'CU-2026-0315',
                'role' => 'vendor',
                'phone' => '+2348031531531',
                'seller_tier' => 'basic',
                'seller_plan_selected' => true,
                'paystack_subscription_status' => 'active',
                'paystack_subscription_next_payment_at' => now()->addMonth(),
                'password' => 'password',
            ],
        ];

        foreach ($users as $user) {
            $record = User::updateOrCreate(
                ['email' => $user['email']],
                $user,
            );
            if ($record->email_verified_at === null) {
                $record->forceFill(['email_verified_at' => now()])->save();
            }
        }
    }
}
