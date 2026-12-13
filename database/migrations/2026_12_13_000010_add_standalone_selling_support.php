<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'campus_zone')) {
                $table->string('campus_zone', 100)->nullable()->after('whatsapp_number');
            }
            if (! Schema::hasColumn('users', 'offers_pickup')) {
                $table->boolean('offers_pickup')->default(true)->after('campus_zone');
            }
            if (! Schema::hasColumn('users', 'pickup_location')) {
                $table->string('pickup_location', 100)->nullable()->after('offers_pickup');
            }
            if (! Schema::hasColumn('users', 'bank_code')) {
                $table->string('bank_code', 40)->nullable()->after('pickup_location');
            }
            if (! Schema::hasColumn('users', 'bank_name')) {
                $table->string('bank_name', 120)->nullable()->after('bank_code');
            }
            if (! Schema::hasColumn('users', 'account_number')) {
                $table->text('account_number')->nullable()->after('bank_name');
            }
            if (! Schema::hasColumn('users', 'account_name')) {
                $table->string('account_name', 160)->nullable()->after('account_number');
            }
            if (! Schema::hasColumn('users', 'paystack_subaccount_code')) {
                $table->string('paystack_subaccount_code', 120)->nullable()->index()->after('account_name');
            }
        });

        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('store_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('products', 'category')) {
                $table->string('category', 100)->nullable()->after('subcategory');
            }
        });

        $this->makeStoreIdNullable('products');
        $this->makeStoreIdNullable('orders');
        $this->makeStoreIdNullable('cart_items');
        $this->makeStoreIdNullable('reviews');

        if (Schema::hasColumn('products', 'user_id')) {
            $storeOwners = DB::table('stores')->pluck('user_id', 'id');
            foreach ($storeOwners as $storeId => $ownerId) {
                DB::table('products')
                    ->where('store_id', $storeId)
                    ->whereNull('user_id')
                    ->update(['user_id' => $ownerId]);
            }
        }

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'seller_user_id')) {
                $table->foreignId('seller_user_id')->nullable()->after('store_id')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('cart_items', 'seller_user_id')) {
                $table->foreignId('seller_user_id')->nullable()->after('store_id')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table): void {
            if (Schema::hasColumn('cart_items', 'seller_user_id')) {
                if (DB::getDriverName() !== 'sqlite') {
                    try {
                        $table->dropForeign(['seller_user_id']);
                    } catch (\Throwable) {
                    }
                }
                $table->dropColumn('seller_user_id');
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'seller_user_id')) {
                if (DB::getDriverName() !== 'sqlite') {
                    try {
                        $table->dropForeign(['seller_user_id']);
                    } catch (\Throwable) {
                    }
                }
                $table->dropColumn('seller_user_id');
            }
        });

        Schema::table('products', function (Blueprint $table): void {
            if (Schema::hasColumn('products', 'user_id')) {
                if (DB::getDriverName() !== 'sqlite') {
                    try {
                        $table->dropForeign(['user_id']);
                    } catch (\Throwable) {
                    }
                }
                $table->dropColumn('user_id');
            }
            if (Schema::hasColumn('products', 'category')) {
                $table->dropColumn('category');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                'campus_zone',
                'offers_pickup',
                'pickup_location',
                'bank_code',
                'bank_name',
                'account_number',
                'account_name',
                'paystack_subaccount_code',
            ], fn (string $column) => Schema::hasColumn('users', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    private function makeStoreIdNullable(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'store_id')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('store_id')->nullable()->change();
            });

            return;
        }

        try {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropForeign(['store_id']);
            });
        } catch (\Throwable) {
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->unsignedBigInteger('store_id')->nullable()->change();
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });
    }
};

