<?php

namespace App\Services;

use App\Jobs\DeliverNotificationJob;
use App\Models\ModerationReport;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\OrderMessage;
use App\Models\PaystackChargeback;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RefundRequest;
use App\Models\Review;
use App\Models\ServiceBooking;
use App\Models\SiteReview;
use App\Models\StockAlert;
use App\Models\Store;
use App\Models\User;
use App\Models\UserNotification;
use Throwable;

class NotificationDispatcher
{
    public function notifyOrderPlaced(Order $order): void
    {
        $order->loadMissing(['store.user', 'seller', 'user', 'items.product']);
        $seller = $order->store?->user ?? $order->seller;
        $sellerName = $order->store?->name ?? $seller?->name ?? 'Direct seller';
        $sellerOrdersUrl = $order->store
            ? route('seller-admin.orders.index', ['store' => $order->store->slug])
            : route('sell.index');

        if ($seller && $seller->notify_seller_orders && filled($seller->email)) {
            $this->dispatchMail(
                user: $seller,
                recipient: $seller->email,
                eventType: 'seller.order_placed',
                idempotencyKey: "seller.order_placed:{$order->id}",
                subject: "New order {$order->order_number} for {$sellerName}",
                headline: "You received a new order (#{$order->order_number})",
                lines: [
                    "{$order->buyer_name} ({$order->buyer_phone}) placed an order totaling ₦" . number_format((float) $order->total, 2) . '.',
                    'Fulfillment: ' . ($order->fulfillment_type === 'hostel_delivery' ? 'Hostel Delivery' : 'Campus Pickup'),
                ],
                actionLabel: $order->store ? 'View in Seller Admin' : 'Open Direct Listings',
                actionUrl: $sellerOrdersUrl,
            );
        }

        if ($seller && $seller->notify_seller_orders) {
            $whatsapp = $seller->whatsapp_number ?: $order->store?->whatsapp_number ?: $seller->phone;
            $this->dispatchInstantAlerts(
                user: $seller,
                whatsappPhone: $whatsapp,
                telegramChatId: $seller->telegram_chat_id,
                eventType: 'seller.order_placed',
                idempotencyBase: "seller.order_placed:{$order->id}",
                message: "Campus Store: New order {$order->order_number} (₦" . number_format((float) $order->total, 2) . ") for {$sellerName}.",
            );
        }

        $buyerEmail = $order->buyer_email ?: $order->user?->email;
        $buyerWantsUpdates = $order->user ? (bool) $order->user->notify_order_updates : true;
        if ($buyerWantsUpdates && filled($buyerEmail)) {
            $this->dispatchMail(
                user: $order->user,
                recipient: $buyerEmail,
                eventType: 'buyer.order_placed',
                idempotencyKey: "buyer.order_placed:{$order->id}",
                subject: "Your order {$order->order_number} has been submitted",
                headline: "Your order {$order->order_number} has been submitted.",
                lines: [
                    "Thank you for shopping with {$sellerName}.",
                    'Order total: ₦' . number_format((float) ($order->payment_total ?? $order->total), 2),
                    'Track your order anytime using your order number and contact details.',
                ],
                actionLabel: 'Track Order',
                actionUrl: $order->user ? route('orders.show', ['orderNumber' => $order->order_number]) : route('orders.track.form'),
            );
        }
    }

    public function notifyPaymentConfirmed(Order $order): void
    {
        $order->loadMissing(['store.user', 'seller', 'user', 'items.product']);
        $buyerEmail = $order->buyer_email ?: $order->user?->email;
        $buyerWantsUpdates = $order->user ? (bool) $order->user->notify_order_updates : true;
        $sellerName = $order->store?->name ?? $order->seller?->name ?? 'Direct seller';
        $firstProductSlug = $order->items->first()?->product?->slug;

        if ($buyerWantsUpdates && filled($buyerEmail)) {
            $receiptUrl = $order->store
                ? route('storefront.order-confirmation', ['store' => $order->store->slug, 'order' => $order->order_number])
                : ($firstProductSlug
                    ? route('items.order-confirmation', ['productSlug' => $firstProductSlug, 'orderNumber' => $order->order_number])
                    : route('orders.show', ['orderNumber' => $order->order_number]));

            $this->dispatchMail(
                user: $order->user,
                recipient: $buyerEmail,
                eventType: 'buyer.payment_confirmed',
                idempotencyKey: "buyer.payment_confirmed:{$order->id}",
                subject: "Payment confirmed for order {$order->order_number}",
                headline: "Payment confirmed for {$order->order_number}",
                lines: [
                    "Your payment of ₦" . number_format((float) ($order->payment_total ?? $order->total), 2) . " to {$sellerName} is confirmed.",
                    'You can download or print your receipt from your order confirmation page.',
                ],
                actionLabel: 'View Order Receipt',
                actionUrl: $receiptUrl,
            );
        }

        $seller = $order->store?->user ?? $order->seller;
        if ($seller && $seller->notify_seller_orders && filled($seller->email)) {
            $this->dispatchMail(
                user: $seller,
                recipient: $seller->email,
                eventType: 'seller.payment_confirmed',
                idempotencyKey: "seller.payment_confirmed:{$order->id}",
                subject: "Paid order {$order->order_number} is ready to fulfill",
                headline: "Payment confirmed for order #{$order->order_number}",
                lines: [
                    "{$order->buyer_name}'s online payment cleared. You can now mark the order as preparing or ready for pickup.",
                ],
                actionLabel: 'Manage Order',
                actionUrl: $order->store
                    ? route('seller-admin.orders.index', ['store' => $order->store->slug])
                    : route('sell.index'),
            );
        }
    }

    public function notifyOrderStatusChanged(Order $order): void
    {
        $status = strtolower(trim((string) $order->status));
        if (in_array($status, ['pending', 'awaiting_payment'], true)) {
            return;
        }

        $order->loadMissing(['store', 'seller', 'user']);
        $buyerEmail = $order->buyer_email ?: $order->user?->email;
        $buyerWantsUpdates = $order->user ? (bool) $order->user->notify_order_updates : true;
        if (! $buyerWantsUpdates || blank($buyerEmail)) {
            return;
        }

        $sellerName = $order->store?->name ?? $order->seller?->name ?? 'Direct seller';
        $headline = match ($status) {
            'confirmed' => "Your order {$order->order_number} has been confirmed.",
            'preparing' => "Your order {$order->order_number} is now being prepared.",
            'ready_for_pickup', 'ready' => "Your order {$order->order_number} is ready for pickup.",
            'completed' => "Your order {$order->order_number} has been completed.",
            'cancelled' => "Your order {$order->order_number} has been cancelled.",
            'refunded' => "Your order {$order->order_number} has been refunded.",
            'payment_failed' => "Payment for your order {$order->order_number} could not be completed.",
            default => "Your order {$order->order_number} has been updated to " . str_replace('_', ' ', $status) . '.',
        };

        $this->dispatchMail(
            user: $order->user,
            recipient: $buyerEmail,
            eventType: "buyer.order_status.{$status}",
            idempotencyKey: "buyer.order_status:{$order->id}:{$status}",
            subject: $headline,
            headline: $headline,
            lines: [
                "Seller: {$sellerName}.",
            ],
            actionLabel: 'Track Order',
            actionUrl: $order->user ? route('orders.show', ['orderNumber' => $order->order_number]) : route('orders.track.form'),
        );

        $buyerPhone = $order->buyer_phone ?: $order->user?->whatsapp_number ?: $order->user?->phone;
        if ($order->user && $order->user->notify_order_updates) {
            $this->dispatchInstantAlerts(
                user: $order->user,
                whatsappPhone: $buyerPhone,
                telegramChatId: $order->user->telegram_chat_id,
                eventType: "buyer.order_status.{$status}",
                idempotencyBase: "buyer.order_status:{$order->id}:{$status}",
                message: "Campus Store: {$headline} ({$sellerName})",
            );
        }
    }

    public function notifyRefundSubmitted(RefundRequest $refund): void
    {
        $refund->loadMissing(['order', 'store.user', 'user']);
        $buyerEmail = $refund->order?->buyer_email ?: $refund->user?->email;
        $orderNo = $refund->order?->order_number ? " {$refund->order->order_number}" : '';
        $headline = "Your refund request for order{$orderNo} has been submitted.";
        $actionUrl = $refund->order?->order_number
            ? route('orders.show', ['orderNumber' => $refund->order->order_number])
            : route('orders.index');

        if ($refund->user || filled($buyerEmail)) {
            $this->dispatchMail(
                user: $refund->user,
                recipient: (string) ($buyerEmail ?: ''),
                eventType: 'buyer.refund.submitted',
                idempotencyKey: "buyer.refund_submitted:{$refund->id}",
                subject: $headline,
                headline: $headline,
                lines: array_values(array_filter([
                    'Amount requested: ₦' . number_format((float) $refund->amount, 2) . '.',
                    $refund->reason ? "Reason: {$refund->reason}" : null,
                ])),
                actionLabel: 'View Order',
                actionUrl: $actionUrl,
            );
        }
    }

    public function notifyRefundStatusChanged(RefundRequest $refund): void
    {
        $status = strtolower(trim((string) $refund->status));
        if (in_array($status, ['pending', 'requested'], true)) {
            return;
        }

        $refund->loadMissing(['order', 'store.user', 'user']);
        $buyerEmail = $refund->order?->buyer_email ?: $refund->user?->email;
        $orderNo = $refund->order?->order_number ? " {$refund->order->order_number}" : '';
        $headline = match ($status) {
            'approved' => "Your refund request for order{$orderNo} has been approved.",
            'processing' => "Your refund request for order{$orderNo} is being processed.",
            'refunded' => "Your refund request for order{$orderNo} has been refunded.",
            'rejected' => "Your refund request for order{$orderNo} has been rejected.",
            'failed' => "Your refund request for order{$orderNo} could not be processed.",
            default => "Your refund request for order{$orderNo} has been updated to " . str_replace('_', ' ', $status) . '.',
        };
        $actionUrl = $refund->order?->order_number
            ? route('orders.show', ['orderNumber' => $refund->order->order_number])
            : route('orders.index');

        if ($refund->user || filled($buyerEmail)) {
            $this->dispatchMail(
                user: $refund->user,
                recipient: (string) ($buyerEmail ?: ''),
                eventType: "buyer.refund.{$status}",
                idempotencyKey: "buyer.refund:{$refund->id}:{$status}",
                subject: $headline,
                headline: $headline,
                lines: array_values(array_filter([
                    'Amount: ₦' . number_format((float) $refund->amount, 2) . ($refund->store?->name ? " ({$refund->store->name})." : '.'),
                    $refund->review_note ? "Note: {$refund->review_note}" : null,
                ])),
                actionLabel: 'View Order',
                actionUrl: $actionUrl,
            );
        }
    }

    public function notifyDisputeUpdated(OrderDispute $dispute): void
    {
        $status = strtolower(trim((string) $dispute->status));
        if ($status === 'pending') {
            return;
        }

        $dispute->loadMissing(['order.seller', 'store.user', 'user']);
        $seller = $dispute->store?->user ?? $dispute->order?->seller;
        $orderNo = $dispute->order?->order_number ? " {$dispute->order->order_number}" : '';
        $buyerActionUrl = $dispute->order?->order_number
            ? route('orders.show', ['orderNumber' => $dispute->order->order_number])
            : route('orders.index');

        if ($status === 'open') {
            if ($seller && filled($seller->email)) {
                $this->dispatchMail(
                    user: $seller,
                    recipient: $seller->email,
                    eventType: 'seller.dispute_opened',
                    idempotencyKey: "seller.dispute_opened:{$dispute->id}",
                    subject: "New dispute opened on order{$orderNo}",
                    headline: "New dispute opened on order{$orderNo}.",
                    lines: [
                        "Reason: {$dispute->reason}",
                        $dispute->details,
                    ],
                    actionLabel: 'Review Order Issues',
                    actionUrl: $dispute->store
                        ? route('seller-admin.orders.index', ['store' => $dispute->store->slug])
                        : route('sell.index'),
                );
            }

            $buyerEmail = $dispute->order?->buyer_email ?: $dispute->user?->email;
            if ($dispute->user || filled($buyerEmail)) {
                $buyerHeadline = "Your dispute for order{$orderNo} has been submitted.";
                $this->dispatchMail(
                    user: $dispute->user,
                    recipient: (string) ($buyerEmail ?: ''),
                    eventType: 'buyer.dispute.submitted',
                    idempotencyKey: "buyer.dispute_submitted:{$dispute->id}",
                    subject: $buyerHeadline,
                    headline: $buyerHeadline,
                    lines: array_values(array_filter([
                        "Reason: {$dispute->reason}",
                        'We will notify you when there is an update on your dispute.',
                    ])),
                    actionLabel: 'View Order',
                    actionUrl: $buyerActionUrl,
                );
            }

            return;
        }

        $buyerEmail = $dispute->order?->buyer_email ?: $dispute->user?->email;
        if (in_array($status, ['seller_responded', 'resolved', 'closed'], true) && ($dispute->user || filled($buyerEmail))) {
            $headline = match ($status) {
                'seller_responded' => "The seller has responded to your dispute for order{$orderNo}.",
                'resolved' => "Your dispute for order{$orderNo} has been resolved.",
                'closed' => "Your dispute for order{$orderNo} has been closed.",
                default => "Your dispute for order{$orderNo} has been updated.",
            };

            $this->dispatchMail(
                user: $dispute->user,
                recipient: (string) ($buyerEmail ?: ''),
                eventType: "buyer.dispute.{$status}",
                idempotencyKey: "buyer.dispute:{$dispute->id}:{$status}",
                subject: $headline,
                headline: $headline,
                lines: array_values(array_filter([
                    $dispute->seller_response ? "Seller response: {$dispute->seller_response}" : null,
                    $dispute->admin_resolution ? "Platform resolution: {$dispute->admin_resolution}" : null,
                ])),
                actionLabel: 'View Order',
                actionUrl: $buyerActionUrl,
            );
        }
    }

    public function notifyLowStock(Product $product, ?ProductVariant $variant = null): void
    {
        $product->loadMissing(['store.user', 'user']);
        $seller = $product->store?->user ?? $product->user;
        $sellerName = $product->store?->name ?? 'Direct Listings';
        if (! $seller || ! $seller->notify_low_stock || blank($seller->email)) {
            return;
        }

        $stock = $variant ? $variant->stock : $product->stock;
        $threshold = $variant ? $variant->low_stock_threshold : $product->low_stock_threshold;
        if ($stock > $threshold) {
            return;
        }

        if ($variant === null && $product->low_stock_alerted_at !== null && $product->low_stock_alerted_at->gt(now()->subHours(12))) {
            return;
        }

        $label = $variant ? "{$product->name} ({$variant->name})" : $product->name;
        $idempotencySuffix = $variant ? "variant:{$variant->id}:{$stock}" : "product:{$product->id}:{$stock}";

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: 'seller.low_stock',
            idempotencyKey: "seller.low_stock:{$idempotencySuffix}:" . now()->format('Y-m-d-H'),
            subject: "Low stock alert: {$label}",
            headline: "Low stock alert for {$label}",
            lines: [
                "{$label} in {$sellerName} has {$stock} unit(s) remaining (threshold: {$threshold}).",
            ],
            actionLabel: $product->store ? 'Restock Inventory' : 'Update Listing',
            actionUrl: $product->store
                ? route('seller-admin.inventory.index', ['store' => $product->store->slug])
                : route('sell.index'),
        );

        if ($variant === null) {
            $product->forceFill(['low_stock_alerted_at' => now()])->save();
        }

        $whatsapp = $seller->whatsapp_number ?: $product->store?->whatsapp_number ?: $seller->phone;
        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $whatsapp,
            telegramChatId: $seller->telegram_chat_id,
            eventType: 'seller.low_stock',
            idempotencyBase: "seller.low_stock:{$idempotencySuffix}:" . now()->format('Y-m-d-H'),
            message: "Campus Store low stock alert: {$label} in {$sellerName} has {$stock} unit(s) left.",
        );
    }

    public function sendStoreVerificationEmail(Store $store, string $studentEmail, string $confirmUrl): void
    {
        $store->loadMissing('user');
        $this->dispatchMail(
            user: $store->user,
            recipient: $studentEmail,
            eventType: 'seller.store_verification_link',
            idempotencyKey: 'seller.store_verification_link:' . hash('sha256', $confirmUrl),
            subject: "Verify {$store->name} on Campus Store",
            headline: "Verify {$store->name} with your student email",
            lines: [
                "Click the button below to verify your Covenant University student status for {$store->name}.",
                'This verification link expires in ' . (int) config('campus.verification_token_ttl_hours', 24) . ' hours.',
            ],
            actionLabel: 'Verify my shop',
            actionUrl: $confirmUrl,
        );
    }

    public function notifyVerificationSubmitted(User $seller, ?Store $store = null, string $method = 'document'): void
    {
        $target = $store ? " for {$store->name}" : '';
        $headline = "Your verification request{$target} has been submitted.";
        $detail = $method === 'student_email'
            ? 'Check your Covenant University student email inbox for the confirmation link.'
            : 'Our admin team will review your submitted document and notify you once decided.';
        $actionUrl = $store
            ? route('seller-admin.settings', ['store' => $store->slug])
            : ($seller->hasActiveDirectPlusPlan() ? route('direct-admin.verification') : route('sell.index'));

        $this->dispatchMail(
            user: $seller,
            recipient: (string) $seller->email,
            eventType: $store ? 'seller.verification_submitted' : 'seller.direct_verification_submitted',
            idempotencyKey: 'verification.submitted:' . ($store ? "store:{$store->id}" : "user:{$seller->id}") . ':' . now()->format('Y-m-d-H-i'),
            subject: $headline,
            headline: $headline,
            lines: [$detail],
            actionLabel: $store ? 'Open Shop Settings' : 'View Verification',
            actionUrl: $actionUrl,
        );
    }

    public function notifyStoreVerificationStatus(Store $store, string $status, ?string $note = null): void
    {
        $normalized = strtolower(trim($status));
        if ($normalized === 'pending') {
            return;
        }

        $store->loadMissing('user');
        $seller = $store->user;
        if (! $seller || blank($seller->email)) {
            return;
        }

        $headline = match ($normalized) {
            'verified', 'approved' => "Your verification request for {$store->name} has been approved.",
            'rejected' => "Your verification request for {$store->name} has been rejected.",
            'expired' => "Your verification for {$store->name} has expired.",
            default => "Your verification request for {$store->name} has been updated to " . str_replace('_', ' ', $normalized) . '.',
        };

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: "seller.verification_{$normalized}",
            idempotencyKey: "seller.verification:{$store->id}:{$normalized}:" . now()->format('Y-m-d-H-i'),
            subject: $headline,
            headline: $headline,
            lines: array_values(array_filter([
                $note ? "Reviewer note: {$note}" : null,
            ])),
            actionLabel: 'Open Shop Settings',
            actionUrl: route('seller-admin.settings', ['store' => $store->slug]),
        );

        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $seller->whatsapp_number ?: $store->whatsapp_number ?: $seller->phone,
            telegramChatId: $seller->telegram_chat_id,
            eventType: "seller.verification_{$normalized}",
            idempotencyBase: "seller.verification:{$store->id}:{$normalized}:" . now()->format('Y-m-d-H-i'),
            message: "Campus Store: {$headline}",
        );
    }

    public function sendDirectSellerVerificationEmail(User $seller, string $studentEmail, string $confirmUrl): void
    {
        $this->dispatchMail(
            user: $seller,
            recipient: $studentEmail,
            eventType: 'seller.direct_verification_link',
            idempotencyKey: 'seller.direct_verification_link:' . hash('sha256', $confirmUrl),
            subject: 'Verify your Campus Store Direct Seller badge',
            headline: "Verify {$seller->name} with your student email",
            lines: [
                'Click the button below to verify your Covenant University student status for your Direct Plus seller badge.',
                'This verification link expires in ' . (int) config('campus.verification_token_ttl_hours', 24) . ' hours.',
            ],
            actionLabel: 'Verify my seller badge',
            actionUrl: $confirmUrl,
        );
    }

    public function notifyDirectVerificationStatus(User $seller, string $status, ?string $note = null): void
    {
        $normalized = strtolower(trim($status));
        if ($normalized === 'pending') {
            return;
        }

        if (blank($seller->email)) {
            return;
        }

        $headline = match ($normalized) {
            'verified', 'approved' => 'Your direct seller verification request has been approved.',
            'rejected' => 'Your direct seller verification request has been rejected.',
            'expired' => 'Your direct seller verification has expired.',
            default => 'Your direct seller verification request has been updated to ' . str_replace('_', ' ', $normalized) . '.',
        };

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: "seller.direct_verification_{$normalized}",
            idempotencyKey: "seller.direct_verification:{$seller->id}:{$normalized}:" . now()->format('Y-m-d-H-i'),
            subject: $headline,
            headline: $headline,
            lines: array_values(array_filter([
                $note ? "Reviewer note: {$note}" : null,
            ])),
            actionLabel: 'Open Direct Listings',
            actionUrl: $seller->hasActiveDirectPlusPlan() ? route('direct-admin.verification') : route('sell.index'),
        );

        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $seller->whatsapp_number ?: $seller->phone,
            telegramChatId: $seller->telegram_chat_id,
            eventType: "seller.direct_verification_{$normalized}",
            idempotencyBase: "seller.direct_verification:{$seller->id}:{$normalized}:" . now()->format('Y-m-d-H-i'),
            message: "Campus Store: {$headline}",
        );
    }

    public function notifyStoreVerificationExpiringSoon(Store $store, int $daysRemaining): void
    {
        $store->loadMissing('user');
        $seller = $store->user;
        if (! $seller || blank($seller->email)) {
            return;
        }

        $expiresOn = $store->verification_expires_at?->format('d/m/Y') ?? now()->addDays($daysRemaining)->format('d/m/Y');
        $headline = "Your verification for {$store->name} expires in {$daysRemaining} days.";

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: "seller.verification_reminder_{$daysRemaining}d",
            idempotencyKey: "seller.verification_reminder:{$store->id}:{$daysRemaining}d:" . ($store->verification_expires_at?->format('Y-m-d') ?? now()->format('Y-m-d')),
            subject: $headline,
            headline: $headline,
            lines: [
                "Your 1-year Verified badge for {$store->name} will expire on {$expiresOn}.",
                'Submit a quick student email or CU student ID re-verification in Shop Settings before then to keep your Verified badge uninterrupted.',
            ],
            actionLabel: 'Renew Shop Verification',
            actionUrl: route('seller-admin.settings', ['store' => $store->slug]),
        );
    }

    public function notifyDirectVerificationExpiringSoon(User $seller, int $daysRemaining): void
    {
        if (blank($seller->email)) {
            return;
        }

        $expiresOn = $seller->direct_verification_expires_at?->format('d/m/Y') ?? now()->addDays($daysRemaining)->format('d/m/Y');
        $headline = "Your direct seller verification expires in {$daysRemaining} days.";

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: "seller.direct_verification_reminder_{$daysRemaining}d",
            idempotencyKey: "seller.direct_verification_reminder:{$seller->id}:{$daysRemaining}d:" . ($seller->direct_verification_expires_at?->format('Y-m-d') ?? now()->format('Y-m-d')),
            subject: $headline,
            headline: $headline,
            lines: [
                "Your 1-year Verified Campus Direct Seller badge will expire on {$expiresOn}.",
                'Re-verify using your student email or CU student document before then to keep your Verified badge active.',
            ],
            actionLabel: 'Renew Seller Verification',
            actionUrl: $seller->hasActiveDirectPlusPlan() ? route('direct-admin.verification') : route('sell.index'),
        );
    }

    public function notifyBackInStock(StockAlert $alert): void
    {
        $alert->loadMissing(['product.store', 'variant', 'user']);
        $product = $alert->product;
        if (! $product || ! $product->is_active || blank($alert->email)) {
            return;
        }

        $itemLabel = $alert->variant
            ? "{$product->name} ({$alert->variant->name})"
            : $product->name;

        $productUrl = $product->isSoldAsStandalone()
            ? route('items.show', ['productSlug' => $product->slug])
            : ($product->store
                ? route('storefront.products.show', ['store' => $product->store->slug, 'productSlug' => $product->slug])
                : route('stores.list'));

        $headline = "{$itemLabel} is back in stock!";

        $this->dispatchMail(
            user: $alert->user,
            recipient: (string) $alert->email,
            eventType: 'buyer.back_in_stock',
            idempotencyKey: "buyer.back_in_stock:{$alert->id}",
            subject: $headline,
            headline: $headline,
            lines: [
                "Good news - {$itemLabel} has been restocked on Campus Store.",
                'Grab yours before it sells out again.',
            ],
            actionLabel: 'View Item',
            actionUrl: $productUrl,
        );
    }

    public function notifyChargebackReceived(Store $store, PaystackChargeback $chargeback): void
    {
        $store->loadMissing('user');
        $seller = $store->user;
        if (! $seller || blank($seller->email)) {
            return;
        }

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: 'seller.chargeback_received',
            idempotencyKey: "seller.chargeback:{$chargeback->id}:{$chargeback->status}",
            subject: "Paystack dispute alert ({$chargeback->status}) for {$store->name}",
            headline: "Paystack chargeback update ({$chargeback->paystack_dispute_id})",
            lines: array_values(array_filter([
                'Amount: ₦' . number_format((float) $chargeback->amount, 2) . " ({$chargeback->status}).",
                $chargeback->reason ? "Reason: {$chargeback->reason}" : null,
                $chargeback->payment_reference ? "Reference: {$chargeback->payment_reference}" : null,
            ])),
            actionLabel: 'View Payouts',
            actionUrl: route('seller-admin.payouts.index', ['store' => $store->slug]),
        );

        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $seller->whatsapp_number ?: $store->whatsapp_number ?: $seller->phone,
            telegramChatId: $seller->telegram_chat_id,
            eventType: 'seller.chargeback_received',
            idempotencyBase: "seller.chargeback:{$chargeback->id}:{$chargeback->status}",
            message: "Campus Store chargeback alert for {$store->name}: ₦" . number_format((float) $chargeback->amount, 2) . " ({$chargeback->status}).",
        );
    }

    public function notifyStandaloneChargebackReceived(User $seller, PaystackChargeback $chargeback): void
    {
        if (blank($seller->email)) {
            return;
        }

        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: 'seller.chargeback_received',
            idempotencyKey: "seller.chargeback:{$chargeback->id}:{$chargeback->status}",
            subject: "Paystack dispute alert ({$chargeback->status}) for your direct sale",
            headline: "Paystack chargeback update ({$chargeback->paystack_dispute_id})",
            lines: array_values(array_filter([
                'Amount: ₦' . number_format((float) $chargeback->amount, 2) . " ({$chargeback->status}).",
                $chargeback->reason ? "Reason: {$chargeback->reason}" : null,
                $chargeback->payment_reference ? "Reference: {$chargeback->payment_reference}" : null,
            ])),
            actionLabel: 'View Direct Payouts',
            actionUrl: route('sell.index'),
        );

        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $seller->whatsapp_number ?: $seller->phone,
            telegramChatId: $seller->telegram_chat_id,
            eventType: 'seller.chargeback_received',
            idempotencyBase: "seller.chargeback:{$chargeback->id}:{$chargeback->status}",
            message: "Campus Store chargeback alert for your direct sale: ₦" . number_format((float) $chargeback->amount, 2) . " ({$chargeback->status}).",
        );
    }

    public function notifyOrderMessage(Order $order, OrderMessage $message): void
    {
        $order->loadMissing(['store.user', 'seller', 'user']);
        $senderLabel = ucfirst($message->sender_role);

        if ($message->sender_role === 'buyer') {
            $seller = $order->store?->user ?? $order->seller;
            if ($seller) {
                $actionUrl = $order->store
                    ? route('seller-admin.orders.index', ['store' => $order->store->slug])
                    : route('sell.index');
                $this->createInAppNotification(
                    user: $seller,
                    type: 'order.message',
                    title: "New message on order #{$order->order_number}",
                    body: mb_substr($message->body, 0, 140),
                    actionUrl: $actionUrl,
                );
                if (filled($seller->email)) {
                    $this->dispatchMail(
                        user: $seller,
                        recipient: $seller->email,
                        eventType: 'order.message_received',
                        idempotencyKey: "order.message:{$message->id}:seller",
                        subject: "New message on order {$order->order_number}",
                        headline: "Buyer replied on order #{$order->order_number}",
                        lines: [$message->body],
                        actionLabel: 'Open Seller Orders',
                        actionUrl: $actionUrl,
                    );
                }
            }

            return;
        }

        if ($order->user) {
            $actionUrl = route('orders.show', ['orderNumber' => $order->order_number]);
            $this->createInAppNotification(
                user: $order->user,
                type: 'order.message',
                title: "{$senderLabel} reply on order #{$order->order_number}",
                body: mb_substr($message->body, 0, 140),
                actionUrl: $actionUrl,
            );
            $buyerEmail = $order->buyer_email ?: $order->user->email;
            if (filled($buyerEmail)) {
                $this->dispatchMail(
                    user: $order->user,
                    recipient: $buyerEmail,
                    eventType: 'order.message_received',
                    idempotencyKey: "order.message:{$message->id}:buyer",
                    subject: "Reply on order {$order->order_number}",
                    headline: "{$senderLabel} sent a message on order #{$order->order_number}",
                    lines: [$message->body],
                    actionLabel: 'View Order Conversation',
                    actionUrl: $actionUrl,
                );
            }
        }
    }

    public function notifyBookingCreated(ServiceBooking $booking): void
    {
        $booking->loadMissing(['store.user', 'seller', 'product', 'user']);
        $seller = $booking->store?->user ?? $booking->seller;
        $dateStr = $booking->scheduled_date?->format('d/m/Y') ?? '';
        $serviceName = $booking->product?->name ?? 'service';

        if ($seller) {
            $actionUrl = $booking->store
                ? route('seller-admin.bookings.index', ['store' => $booking->store->slug])
                : ($seller->hasActiveDirectPlusPlan() ? route('direct-admin.orders') : route('sell.index'));

            if (filled($seller->email)) {
                $this->dispatchMail(
                    user: $seller,
                    recipient: $seller->email,
                    eventType: 'seller.booking_requested',
                    idempotencyKey: "booking.requested:{$booking->id}",
                    subject: "New booking request for {$serviceName}",
                    headline: "New booking request for {$serviceName}.",
                    lines: [
                        "{$booking->buyer_name} requested {$dateStr} ({$booking->time_slot}).",
                    ],
                    actionLabel: 'Manage Bookings',
                    actionUrl: $actionUrl,
                );
            } else {
                $this->createInAppNotification(
                    user: $seller,
                    type: 'booking.requested',
                    title: "New booking request for {$serviceName}.",
                    body: "{$booking->buyer_name} requested {$dateStr} ({$booking->time_slot}).",
                    actionUrl: $actionUrl,
                );
            }
        }

        $buyerEmail = $booking->buyer_email ?: $booking->user?->email;
        if ($booking->user || filled($buyerEmail)) {
            $buyerHeadline = "Your booking request for {$serviceName} has been submitted.";
            if (filled($buyerEmail)) {
                $this->dispatchMail(
                    user: $booking->user,
                    recipient: $buyerEmail,
                    eventType: 'buyer.booking_submitted',
                    idempotencyKey: "booking.submitted:{$booking->id}",
                    subject: $buyerHeadline,
                    headline: $buyerHeadline,
                    lines: [
                        "Requested slot: {$dateStr} · {$booking->time_slot}.",
                        'We will notify you once the seller updates your booking.',
                    ],
                    actionLabel: 'View My Orders',
                    actionUrl: route('orders.index'),
                );
            } else {
                $this->createInAppNotification(
                    user: $booking->user,
                    type: 'buyer.booking_submitted',
                    title: $buyerHeadline,
                    body: "Requested slot: {$dateStr} · {$booking->time_slot}.",
                    actionUrl: route('orders.index'),
                );
            }
        }
    }

    public function notifyBookingStatus(ServiceBooking $booking): void
    {
        $status = strtolower(trim((string) $booking->status));
        if (in_array($status, ['pending', 'requested'], true)) {
            return;
        }

        $booking->loadMissing(['store', 'seller', 'product', 'user']);
        $dateStr = $booking->scheduled_date?->format('d/m/Y') ?? '';
        $recipientEmail = $booking->buyer_email ?: $booking->user?->email;
        $serviceName = $booking->product?->name ?? 'service';
        $providerName = $booking->store?->name ?? $booking->seller?->name ?? 'Seller';
        $headline = match ($status) {
            'confirmed' => "Your booking for {$serviceName} has been confirmed.",
            'completed' => "Your booking for {$serviceName} has been completed.",
            'cancelled' => "Your booking for {$serviceName} has been cancelled.",
            default => "Your booking for {$serviceName} has been updated to " . str_replace('_', ' ', $status) . '.',
        };

        if (filled($recipientEmail)) {
            $this->dispatchMail(
                user: $booking->user,
                recipient: $recipientEmail,
                eventType: "buyer.booking_{$status}",
                idempotencyKey: "booking.status:{$booking->id}:{$status}:" . now()->format('Y-m-d-H-i'),
                subject: $headline,
                headline: $headline,
                lines: array_values(array_filter([
                    "Seller: {$providerName}",
                    "Slot: {$dateStr} · {$booking->time_slot}",
                    $booking->seller_note ? "Note: {$booking->seller_note}" : null,
                ])),
                actionLabel: 'View My Orders',
                actionUrl: route('orders.index'),
            );
        } else {
            $this->createInAppNotification(
                user: $booking->user,
                type: "buyer.booking_{$status}",
                title: $headline,
                body: "{$providerName} ({$dateStr} · {$booking->time_slot}).",
                actionUrl: route('orders.index'),
            );
        }
    }

    public function notifyReportSubmitted(ModerationReport $report): void
    {
        $report->loadMissing('reporter');
        $reporter = $report->reporter;
        if (! $reporter) {
            return;
        }

        $headline = 'Your report has been submitted.';
        $this->dispatchMail(
            user: $reporter,
            recipient: (string) $reporter->email,
            eventType: 'user.report_submitted',
            idempotencyKey: "report.submitted:{$report->id}",
            subject: $headline,
            headline: $headline,
            lines: [
                "Reason: {$report->reason}",
                'Our moderation team will review it and notify you once resolved.',
            ],
        );
    }

    public function notifyReportStatusChanged(ModerationReport $report): void
    {
        $status = strtolower(trim((string) $report->status));
        if (in_array($status, ['pending', 'open'], true)) {
            return;
        }

        $report->loadMissing('reporter');
        $reporter = $report->reporter;
        if (! $reporter) {
            return;
        }

        $headline = match ($status) {
            'reviewing' => 'Your report is now being reviewed.',
            'resolved' => 'Your report has been resolved.',
            'dismissed' => 'Your report has been dismissed.',
            default => 'Your report has been updated to ' . str_replace('_', ' ', $status) . '.',
        };

        $this->dispatchMail(
            user: $reporter,
            recipient: (string) $reporter->email,
            eventType: "user.report_{$status}",
            idempotencyKey: "report.status:{$report->id}:{$status}",
            subject: $headline,
            headline: $headline,
            lines: array_values(array_filter([
                $report->resolution_note ? "Note: {$report->resolution_note}" : null,
            ])),
        );
    }

    public function notifyReviewSubmitted(Review $review): void
    {
        $review->loadMissing(['user', 'product', 'store']);
        $author = $review->user;
        if (! $author) {
            return;
        }

        $target = $review->product?->name
            ? " for {$review->product->name}"
            : ($review->store?->name ? " for {$review->store->name}" : '');
        $headline = "Your review{$target} has been submitted.";

        $this->createInAppNotification(
            user: $author,
            type: 'user.review_submitted',
            title: $headline,
            body: "Thank you for rating {$review->rating}/5 stars.",
            actionUrl: $review->store ? route('storefront.show', ['store' => $review->store->slug]) : null,
        );
    }

    public function notifyReviewStatusChanged(Review $review): void
    {
        $status = strtolower(trim((string) $review->status));
        if ($status === 'pending') {
            return;
        }

        $review->loadMissing(['user', 'product', 'store']);
        $author = $review->user;
        if (! $author) {
            return;
        }

        $headline = match ($status) {
            'published', 'approved' => 'Your review has been published.',
            'hidden', 'removed' => 'Your review has been hidden.',
            'rejected' => 'Your review has been rejected.',
            'flagged' => 'Your review has been flagged for review.',
            default => 'Your review has been updated to ' . str_replace('_', ' ', $status) . '.',
        };

        $this->dispatchMail(
            user: $author,
            recipient: (string) $author->email,
            eventType: "user.review_{$status}",
            idempotencyKey: "review.status:{$review->id}:{$status}:" . now()->format('Y-m-d-H-i'),
            subject: $headline,
            headline: $headline,
            lines: array_values(array_filter([
                $review->moderation_reason ? "Reason: {$review->moderation_reason}" : null,
            ])),
        );
    }

    public function notifySiteReviewSubmitted(SiteReview $review): void
    {
        $review->loadMissing('user');
        if (! $review->user) {
            return;
        }

        $this->createInAppNotification(
            user: $review->user,
            type: 'user.site_review_submitted',
            title: 'Your site review has been submitted.',
            body: "Thank you for rating Campus Store {$review->rating}/5 stars.",
        );
    }

    public function notifyProductModerationChanged(Product $product): void
    {
        $status = strtolower(trim((string) $product->moderation_status));
        if ($status === 'pending') {
            return;
        }

        $product->loadMissing(['store.user', 'user']);
        $seller = $product->store?->user ?? $product->user;
        if (! $seller) {
            return;
        }

        $headline = match ($status) {
            'approved' => "Your listing \"{$product->name}\" has been approved.",
            'flagged' => "Your listing \"{$product->name}\" has been flagged for review.",
            'hidden' => "Your listing \"{$product->name}\" has been hidden.",
            default => "Your listing \"{$product->name}\" has been updated to " . str_replace('_', ' ', $status) . '.',
        };
        $actionUrl = $product->store
            ? route('seller-admin.products.index', ['store' => $product->store->slug])
            : ($seller->hasActiveDirectPlusPlan() ? route('direct-admin.products') : route('sell.index'));

        $this->dispatchMail(
            user: $seller,
            recipient: (string) $seller->email,
            eventType: "seller.product_{$status}",
            idempotencyKey: "product.moderation:{$product->id}:{$status}:" . now()->format('Y-m-d-H-i'),
            subject: $headline,
            headline: $headline,
            lines: array_values(array_filter([
                $product->moderation_reason ? "Reason: {$product->moderation_reason}" : null,
            ])),
            actionLabel: 'Manage Listing',
            actionUrl: $actionUrl,
        );
    }

    public function notifyStoreModerationChanged(Store $store, string $action, ?string $reason = null): void
    {
        $normalized = strtolower(trim($action));
        if ($normalized === 'pending') {
            return;
        }

        $store->loadMissing('user');
        $seller = $store->user;
        if (! $seller) {
            return;
        }

        $headline = match ($normalized) {
            'suspended' => "Your shop \"{$store->name}\" has been suspended.",
            'reactivated' => "Your shop \"{$store->name}\" has been reactivated.",
            default => "Your shop \"{$store->name}\" has been {$normalized}.",
        };

        $this->dispatchMail(
            user: $seller,
            recipient: (string) $seller->email,
            eventType: "seller.store_{$normalized}",
            idempotencyKey: "store.moderation:{$store->id}:{$normalized}:" . now()->format('Y-m-d-H-i'),
            subject: $headline,
            headline: $headline,
            lines: array_values(array_filter([
                $reason ? "Reason: {$reason}" : null,
            ])),
            actionLabel: 'Open Shop Settings',
            actionUrl: route('seller-admin.settings', ['store' => $store->slug]),
        );
    }

    public function createInAppNotification(
        ?User $user,
        string $type,
        string $title,
        ?string $body = null,
        ?string $actionUrl = null,
    ): void {
        if (! $user) {
            return;
        }

        UserNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => mb_substr($title, 0, 160),
            'body' => $body ? mb_substr($body, 0, 500) : null,
            'action_url' => $actionUrl ? mb_substr($actionUrl, 0, 500) : null,
        ]);
    }

    public function retry(NotificationLog $log): NotificationLog
    {
        $log->forceFill(['status' => 'queued'])->save();
        DeliverNotificationJob::dispatchSync($log->id);

        return $log->fresh() ?? $log;
    }

    public function dispatchInstantAlerts(
        ?User $user,
        ?string $whatsappPhone,
        ?string $telegramChatId,
        string $eventType,
        string $idempotencyBase,
        string $message,
    ): void {
        $wantsWhatsApp = $user ? (bool) ($user->notify_whatsapp ?? true) : true;
        $wantsTelegram = $user ? (bool) ($user->notify_telegram ?? true) : true;

        if ($wantsWhatsApp && filled($whatsappPhone)) {
            $this->dispatchChannelMessage(
                user: $user,
                channel: 'whatsapp',
                recipient: (string) $whatsappPhone,
                eventType: "{$eventType}.whatsapp",
                idempotencyKey: "whatsapp:{$idempotencyBase}",
                message: $message,
            );
        }

        if ($wantsTelegram && filled($telegramChatId)) {
            $this->dispatchChannelMessage(
                user: $user,
                channel: 'telegram',
                recipient: (string) $telegramChatId,
                eventType: "{$eventType}.telegram",
                idempotencyKey: "telegram:{$idempotencyBase}",
                message: $message,
            );
        }
    }

    public function dispatchChannelMessage(
        ?User $user,
        string $channel,
        string $recipient,
        string $eventType,
        string $idempotencyKey,
        string $message,
    ): NotificationLog {
        $existing = NotificationLog::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $log = NotificationLog::create([
            'user_id' => $user?->id,
            'recipient' => $recipient,
            'channel' => $channel,
            'event_type' => $eventType,
            'idempotency_key' => $idempotencyKey,
            'subject' => mb_substr($message, 0, 120),
            'payload' => ['messageBody' => $message],
            'status' => 'queued',
            'attempts' => 0,
        ]);

        try {
            DeliverNotificationJob::dispatch($log->id);
        } catch (Throwable $exception) {
            report($exception);
            $log->forceFill([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage(), 0, 1000),
            ])->save();
        }

        return $log->fresh() ?? $log;
    }

    private function dispatchMail(
        ?User $user,
        string $recipient,
        string $eventType,
        string $idempotencyKey,
        string $subject,
        string $headline,
        array $lines,
        ?string $actionLabel = null,
        ?string $actionUrl = null,
    ): NotificationLog {
        if (blank($recipient)) {
            if ($user && $eventType !== 'order.message_received') {
                $this->createInAppNotification(
                    user: $user,
                    type: $eventType,
                    title: $headline,
                    body: implode(' ', array_slice($lines, 0, 2)),
                    actionUrl: $actionUrl,
                );
            }

            return new NotificationLog([
                'user_id' => $user?->id,
                'channel' => 'mail',
                'event_type' => $eventType,
                'idempotency_key' => $idempotencyKey,
                'status' => 'skipped',
            ]);
        }

        $existing = NotificationLog::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $payload = [
            'headline' => $headline,
            'lines' => $lines,
            'actionLabel' => $actionLabel,
            'actionUrl' => $actionUrl,
        ];

        $log = NotificationLog::create([
            'user_id' => $user?->id,
            'recipient' => $recipient,
            'channel' => 'mail',
            'event_type' => $eventType,
            'idempotency_key' => $idempotencyKey,
            'subject' => $subject,
            'payload' => $payload,
            'status' => 'queued',
            'attempts' => 0,
        ]);

        if ($user && $eventType !== 'order.message_received') {
            $this->createInAppNotification(
                user: $user,
                type: $eventType,
                title: $headline,
                body: implode(' ', array_slice($lines, 0, 2)),
                actionUrl: $actionUrl,
            );
        }

        try {
            DeliverNotificationJob::dispatch($log->id);
        } catch (Throwable $exception) {
            report($exception);
            $log->forceFill([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage(), 0, 1000),
            ])->save();
        }

        return $log->fresh() ?? $log;
    }
}
