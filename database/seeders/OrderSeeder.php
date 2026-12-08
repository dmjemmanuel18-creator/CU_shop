<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $daniel = User::where('email', 'daniel.okafor@cushop.edu')->firstOrFail();
        $sofia = User::where('email', 'sofia.alvarez@cushop.edu')->firstOrFail();

        $cuTees = Store::with('products')->where('slug', 'cu-tees')->firstOrFail();
        $byteHub = Store::with('products')->where('slug', 'byte-hub')->firstOrFail();

        $orders = [
            [
                'order_number' => 'CU-ORD-1001',
                'store' => $cuTees,
                'user_id' => $daniel->id,
                'buyer_name' => $daniel->name,
                'buyer_phone' => $daniel->phone ?? '+2348028928901',
                'status' => 'completed',
                'fulfillment_type' => 'campus_pickup',
                'pickup_location' => 'Student Union Desk',
                'notes' => 'Picked up after 2pm lecture.',
                'items' => [
                    ['slug' => 'cu-crest-heavyweight-hoodie', 'quantity' => 1],
                    ['slug' => 'cu-varsity-cotton-tee', 'quantity' => 1],
                ],
            ],
            [
                'order_number' => 'CU-ORD-1002',
                'store' => $byteHub,
                'user_id' => $sofia->id,
                'buyer_name' => $sofia->name,
                'buyer_phone' => $sofia->phone ?? '+2348031531531',
                'status' => 'ready_for_pickup',
                'fulfillment_type' => 'campus_pickup',
                'pickup_location' => 'Engineering Atrium',
                'notes' => null,
                'items' => [
                    ['slug' => '6-in-1-usb-c-campus-hub', 'quantity' => 1],
                    ['slug' => 'braided-100w-usb-c-cable-2m', 'quantity' => 2],
                ],
            ],
        ];

        foreach ($orders as $orderData) {
            /** @var Store $store */
            $store = $orderData['store'];
            $items = $orderData['items'];
            unset($orderData['store'], $orderData['items']);

            $productsBySlug = $store->products->keyBy('slug');
            $subtotal = 0;
            $preparedItems = [];

            foreach ($items as $item) {
                $product = $productsBySlug[$item['slug']];
                $lineTotal = round((float) $product->price * $item['quantity'], 2);
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $product->price,
                    'quantity' => $item['quantity'],
                    'line_total' => $lineTotal,
                ];
            }

            $order = Order::updateOrCreate(
                ['order_number' => $orderData['order_number']],
                array_merge($orderData, [
                    'store_id' => $store->id,
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                ])
            );

            $order->items()->delete();
            foreach ($preparedItems as $preparedItem) {
                OrderItem::create(array_merge($preparedItem, [
                    'order_id' => $order->id,
                ]));
            }
        }
    }
}
