<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            if (! Schema::hasColumn('stores', 'verification_reminder_30d_sent_at')) {
                $table->timestamp('verification_reminder_30d_sent_at')->nullable()->after('verification_expires_at');
            }
            if (! Schema::hasColumn('stores', 'verification_reminder_7d_sent_at')) {
                $table->timestamp('verification_reminder_7d_sent_at')->nullable()->after('verification_reminder_30d_sent_at');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'direct_verification_reminder_30d_sent_at')) {
                $table->timestamp('direct_verification_reminder_30d_sent_at')->nullable()->after('direct_verification_expires_at');
            }
            if (! Schema::hasColumn('users', 'direct_verification_reminder_7d_sent_at')) {
                $table->timestamp('direct_verification_reminder_7d_sent_at')->nullable()->after('direct_verification_reminder_30d_sent_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $cols = array_values(array_filter([
                Schema::hasColumn('stores', 'verification_reminder_30d_sent_at') ? 'verification_reminder_30d_sent_at' : null,
                Schema::hasColumn('stores', 'verification_reminder_7d_sent_at') ? 'verification_reminder_7d_sent_at' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $cols = array_values(array_filter([
                Schema::hasColumn('users', 'direct_verification_reminder_30d_sent_at') ? 'direct_verification_reminder_30d_sent_at' : null,
                Schema::hasColumn('users', 'direct_verification_reminder_7d_sent_at') ? 'direct_verification_reminder_7d_sent_at' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
