<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpirePaystackCheckouts extends Command
{
    protected $signature = 'orders:expire-paystack-checkouts';

    protected $description = 'Release inventory held by expired Paystack checkouts';

    public function handle(): int
    {
        Order::query()
            ->where('payment_method', 'paystack')
            ->where('payment_status', 'pending')
            ->where('stock_reserved', true)
            ->whereNotNull('checkout_expires_at')
            ->where('checkout_expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    DB::transaction(function () use ($order): void {
                        $locked = Order::with('items')->whereKey($order->id)->lockForUpdate()->first();
                        if (! $locked || ! $locked->stock_reserved || $locked->checkout_expires_at?->isFuture()) {
                            return;
                        }

                        foreach ($locked->items->sortBy('product_id') as $item) {
                            if ($item->product_variant_id) {
                                $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->first();
                                if ($variant) {
                                    $variant->increment('stock', $item->quantity);
                                    $variant->product?->syncStockFromVariants();
                                    continue;
                                }
                            }

                            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                            $product?->increment('stock', $item->quantity);
                        }

                        $locked->update([
                            'status' => 'expired',
                            'payment_status' => 'expired',
                            'stock_reserved' => false,
                        ]);
                    });
                }
            });

        $this->info('Expired Paystack checkouts were processed.');

        return self::SUCCESS;
    }
}
