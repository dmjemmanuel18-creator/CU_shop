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
                'phone' => '+15550100100',
                'password' => 'password',
            ],
            [
                'name' => 'Maya Lin',
                'email' => 'maya.lin@cushop.edu',
                'student_id' => 'CU-2026-0142',
                'role' => 'vendor',
                'phone' => '+15550142142',
                'password' => 'password',
            ],
            [
                'name' => 'Daniel Okafor',
                'email' => 'daniel.okafor@cushop.edu',
                'student_id' => 'CU-2026-0289',
                'role' => 'vendor',
                'phone' => '+15550289289',
                'password' => 'password',
            ],
            [
                'name' => 'Sofia Alvarez',
                'email' => 'sofia.alvarez@cushop.edu',
                'student_id' => 'CU-2026-0315',
                'role' => 'vendor',
                'phone' => '+15550315315',
                'password' => 'password',
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                $user
            );
        }
    }
}
