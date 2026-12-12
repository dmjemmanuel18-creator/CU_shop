<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ProvisionPlatformAdmin extends Command
{
    protected $signature = 'platform:provision-admin
                            {email : Email address for the platform admin}
                            {--name=Platform Admin : Display name for the admin user}
                            {--password= : Initial password (auto-generated if omitted)}';

    protected $description = 'Provision or promote the initial Campus Store platform administrator out-of-band.';

    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Provide a valid email address.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? '');
        $generated = false;
        if ($password === '') {
            $password = Str::password(16);
            $generated = true;
        }

        $existing = User::where('email', $email)->first();
        $before = $existing ? ['role' => $existing->role, 'is_suspended' => (bool) $existing->is_suspended] : [];

        if ($existing) {
            $existing->forceFill([
                'name' => $this->option('name') ?: $existing->name,
                'role' => 'admin',
                'is_suspended' => false,
                'suspended_at' => null,
                'suspension_reason' => null,
                'seller_plan_selected' => true,
                'email_verified_at' => $existing->email_verified_at ?? now(),
                'password' => $password,
            ])->save();
            $admin = $existing;
            $action = 'admin.promoted';
        } else {
            $admin = User::create([
                'name' => (string) ($this->option('name') ?: 'Platform Admin'),
                'email' => $email,
                'role' => 'admin',
                'is_suspended' => false,
                'seller_plan_selected' => true,
                'password' => $password,
            ]);
            $admin->forceFill(['email_verified_at' => now()])->save();
            $action = 'admin.provisioned';
        }

        $audit->log(
            actor: $admin,
            action: $action,
            targetType: 'user',
            targetId: (int) $admin->id,
            reason: 'Out-of-band CLI admin provisioning',
            before: $before,
            after: ['role' => 'admin', 'email' => $admin->email],
        );

        $this->info("Platform admin ready: {$admin->email}");
        if ($generated) {
            $this->warn("Generated password (save immediately): {$password}");
        }

        return self::SUCCESS;
    }
}
