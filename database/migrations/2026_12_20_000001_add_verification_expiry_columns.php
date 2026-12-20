<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            if (! Schema::hasColumn('stores', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verification_note');
            }
            if (! Schema::hasColumn('stores', 'verification_expires_at')) {
                $table->timestamp('verification_expires_at')->nullable()->after('verified_at')->index();
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'direct_verification_expires_at')) {
                $table->timestamp('direct_verification_expires_at')->nullable()->after('direct_verified_at')->index();
            }
        });

        $validityYears = max(1, (int) config('campus.verification_validity_years', 1));

        DB::table('stores')
            ->where('verification_status', 'verified')
            ->whereNull('verification_expires_at')
            ->select(['id', 'updated_at'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($validityYears): void {
                foreach ($rows as $row) {
                    $verifiedAt = $row->updated_at ? Carbon::parse($row->updated_at) : now();
                    DB::table('stores')->where('id', $row->id)->update([
                        'verified_at' => $verifiedAt,
                        'verification_expires_at' => $verifiedAt->copy()->addYears($validityYears),
                    ]);
                }
            });

        DB::table('users')
            ->whereNotNull('direct_verified_at')
            ->whereNull('direct_verification_expires_at')
            ->select(['id', 'direct_verified_at'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($validityYears): void {
                foreach ($rows as $row) {
                    $verifiedAt = Carbon::parse($row->direct_verified_at);
                    DB::table('users')->where('id', $row->id)->update([
                        'direct_verification_expires_at' => $verifiedAt->copy()->addYears($validityYears),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            if (Schema::hasColumn('stores', 'verification_expires_at')) {
                $table->dropIndex(['verification_expires_at']);
                $table->dropColumn('verification_expires_at');
            }
            if (Schema::hasColumn('stores', 'verified_at')) {
                $table->dropColumn('verified_at');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'direct_verification_expires_at')) {
                $table->dropIndex(['direct_verification_expires_at']);
                $table->dropColumn('direct_verification_expires_at');
            }
        });
    }
};
