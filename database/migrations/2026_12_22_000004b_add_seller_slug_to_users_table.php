<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('seller_slug', 100)->nullable()->unique()->after('name');
        });

        // Backfill existing sellers with a clean unique slug
        $users = DB::table('users')
            ->whereIn('role', ['vendor', 'admin'])
            ->get(['id', 'name']);

        foreach ($users as $user) {
            $base = Str::slug((string) $user->name) ?: 'seller';
            $slug = Str::limit($base, 80, '') . '-' . $user->id;
            DB::table('users')->where('id', $user->id)->update(['seller_slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['seller_slug']);
            $table->dropColumn('seller_slug');
        });
    }
};
