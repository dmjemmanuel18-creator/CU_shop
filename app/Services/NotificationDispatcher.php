<?php

namespace App\Services;

use App\Jobs\DeliverNotificationJob;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\OrderMessage;
use App\Models\PaystackChargeback;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RefundRequest;
use App\Models\ServiceBooking;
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
                subject: "Order {$order->order_number} received by {$sellerName}",
                headline: "Order {$order->order_number} has been placed",
                lines: [
                    "Thank you for shopping with {$sellerName}.",
                    'Order total: ₦' . number_format((float) ($order->payment_total ?? $order->total), 2),
                    'Track your order anytime using your order number and contact details.',
                ],
                actionLabel: 'Track Order',
                actionUrl: route('orders.track.form'),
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
        $order->loadMissing(['store', 'seller', 'user']);
        $buyerEmail = $order->buyer_email ?: $order->user?->email;
        $buyerWantsUpdates = $order->user ? (bool) $order->user->notify_order_updates : true;
        if (! $buyerWantsUpdates || blank($buyerEmail)) {
            return;
        }

        $sellerName = $order->store?->name ?? $order->seller?->name ?? 'Direct seller';
        $statusLabel = str_replace('_', ' ', $order->status);
        $this->dispatchMail(
            user: $order->user,
            recipient: $buyerEmail,
            eventType: "buyer.order_status.{$order->status}",
            idempotencyKey: "buyer.order_status:{$order->id}:{$order->status}",
            subject: "Order {$order->order_number} is now {$statusLabel}",
            headline: "Order {$order->order_number} update",
            lines: [
                "{$sellerName} updated your order status to: {$statusLabel}.",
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
                eventType: "buyer.order_status.{$order->status}",
                idempotencyBase: "buyer.order_status:{$order->id}:{$order->status}",
                message: "Campus Store: Order {$order->order_number} from {$sellerName} is now {$statusLabel}.",
            );
        }
    }

    public function notifyRefundStatusChanged(RefundRequest $refund): void
    {
        $refund->loadMissing(['order', 'store.user', 'user']);
        $buyerEmail = $refund->order?->buyer_email ?: $refund->user?->email;

        if (filled($buyerEmail)) {
            $this->dispatchMail(
                user: $refund->user,
                recipient: $buyerEmail,
                eventType: "buyer.refund.{$refund->status}",
                idempotencyKey: "buyer.refund:{$refund->id}:{$refund->status}",
                subject: "Refund update for order {$refund->order?->order_number}",
                headline: 'Refund request status: ' . ucfirst($refund->status),
                lines: array_values(array_filter([
                    "Amount: ₦" . number_format((float) $refund->amount, 2) . " ({$refund->store?->name}).",
                    $refund->review_note ? "Note: {$refund->review_note}" : null,
                ])),
            );
        }
    }

    public function notifyDisputeUpdated(OrderDispute $dispute): void
    {
        $dispute->loadMissing(['order.seller', 'store.user', 'user']);
        $seller = $dispute->store?->user ?? $dispute->order?->seller;

        if ($dispute->status === 'open' && $seller && filled($seller->email)) {
            $this->dispatchMail(
                user: $seller,
                recipient: $seller->email,
                eventType: 'seller.dispute_opened',
                idempotencyKey: "seller.dispute_opened:{$dispute->id}",
                subject: "Dispute opened on order {$dispute->order?->order_number}",
                headline: "A buyer opened an order issue (#{$dispute->order?->order_number})",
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
        if (in_array($dispute->status, ['seller_responded', 'resolved', 'closed'], true) && filled($buyerEmail)) {
            $this->dispatchMail(
                user: $dispute->user,
                recipient: $buyerEmail,
                eventType: "buyer.dispute.{$dispute->status}",
                idempotencyKey: "buyer.dispute:{$dispute->id}:{$dispute->status}",
                subject: "Update on your order issue ({$dispute->order?->order_number})",
                headline: 'Order issue update: ' . str_replace('_', ' ', $dispute->status),
                lines: array_values(array_filter([
                    $dispute->seller_response ? "Seller response: {$dispute->seller_response}" : null,
                    $dispute->admin_resolution ? "Platform resolution: {$dispute->admin_resolution}" : null,
                ])),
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

    public function notifyStoreVerificationStatus(Store $store, string $status, ?string $note = null): void
    {
        $store->loadMissing('user');
        $seller = $store->user;
        if (! $seller || blank($seller->email)) {
            return;
        }

        $label = ucfirst($status);
        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: "seller.verification_{$status}",
            idempotencyKey: "seller.verification:{$store->id}:{$status}:" . now()->format('Y-m-d-H-i'),
            subject: "{$store->name} verification {$label}",
            headline: "Shop verification status: {$label}",
            lines: array_values(array_filter([
                "Your verification review for {$store->name} was updated to: {$label}.",
                $note ? "Reviewer note: {$note}" : null,
            ])),
            actionLabel: 'Open Shop Settings',
            actionUrl: route('seller-admin.settings', ['store' => $store->slug]),
        );

        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $seller->whatsapp_number ?: $store->whatsapp_number ?: $seller->phone,
            telegramChatId: $seller->telegram_chat_id,
            eventType: "seller.verification_{$status}",
            idempotencyBase: "seller.verification:{$store->id}:{$status}:" . now()->format('Y-m-d-H-i'),
            message: "Campus Store: {$store->name} verification status is now {$label}.",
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
        if (blank($seller->email)) {
            return;
        }

        $label = ucfirst($status);
        $this->dispatchMail(
            user: $seller,
            recipient: $seller->email,
            eventType: "seller.direct_verification_{$status}",
            idempotencyKey: "seller.direct_verification:{$seller->id}:{$status}:" . now()->format('Y-m-d-H-i'),
            subject: "Direct Seller verification {$label}",
            headline: "Direct seller verification status: {$label}",
            lines: array_values(array_filter([
                "Your Campus Store direct seller verification was updated to: {$label}.",
                $note ? "Reviewer note: {$note}" : null,
            ])),
            actionLabel: 'Open Direct Listings',
            actionUrl: route('sell.index'),
        );

        $this->dispatchInstantAlerts(
            user: $seller,
            whatsappPhone: $seller->whatsapp_number ?: $seller->phone,
            telegramChatId: $seller->telegram_chat_id,
            eventType: "seller.direct_verification_{$status}",
            idempotencyBase: "seller.direct_verification:{$seller->id}:{$status}:" . now()->format('Y-m-d-H-i'),
            message: "Campus Store: Your direct seller verification status is now {$label}.",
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
        $booking->loadMissing(['store.user', 'seller', 'product']);
        $seller = $booking->store?->user ?? $booking->seller;
        if (! $seller) {
            return;
        }

        $dateStr = $booking->scheduled_date?->format('M j, Y') ?? '';
        $actionUrl = $booking->store
            ? route('seller-admin.bookings.index', ['store' => $booking->store->slug])
            : ($seller->hasActiveDirectPlusPlan() ? route('direct-admin.orders') : route('sell.index'));
        $this->createInAppNotification(
            user: $seller,
            type: 'booking.requested',
            title: "New service booking: {$booking->product?->name}",
            body: "{$booking->buyer_name} requested {$dateStr} ({$booking->time_slot}).",
            actionUrl: $actionUrl,
        );

        if (filled($seller->email)) {
            $this->dispatchMail(
                user: $seller,
                recipient: $seller->email,
                eventType: 'seller.booking_requested',
                idempotencyKey: "booking.requested:{$booking->id}",
                subject: "New booking request for {$booking->product?->name}",
                headline: "Service booking requested by {$booking->buyer_name}",
                lines: [
                    "Service: {$booking->product?->name}",
                    "Slot: {$dateStr} · {$booking->time_slot}",
                ],
                actionLabel: 'Manage Bookings',
                actionUrl: $actionUrl,
            );
        }
    }

    public function notifyBookingStatus(ServiceBooking $booking): void
    {
        $booking->loadMissing(['store', 'seller', 'product', 'user']);
        $dateStr = $booking->scheduled_date?->format('M j, Y') ?? '';
        $recipientEmail = $booking->buyer_email ?: $booking->user?->email;
        $statusLabel = ucfirst($booking->status);
        $providerName = $booking->store?->name ?? $booking->seller?->name ?? 'Seller';

        if ($booking->user) {
            $this->createInAppNotification(
                user: $booking->user,
                type: 'booking.updated',
                title: "Booking {$statusLabel}: {$booking->product?->name}",
                body: "{$providerName} updated your slot ({$dateStr} · {$booking->time_slot}).",
                actionUrl: route('orders.index'),
            );
        }

        if (filled($recipientEmail)) {
            $this->dispatchMail(
                user: $booking->user,
                recipient: $recipientEmail,
                eventType: "buyer.booking_{$booking->status}",
                idempotencyKey: "booking.status:{$booking->id}:{$booking->status}:" . now()->format('Y-m-d-H-i'),
                subject: "Service booking {$statusLabel}: {$booking->product?->name}",
                headline: "Your booking status is now {$statusLabel}",
                lines: array_values(array_filter([
                    "Seller: {$providerName}",
                    "Slot: {$dateStr} · {$booking->time_slot}",
                    $booking->seller_note ? "Note: {$booking->seller_note}" : null,
                ])),
            );
        }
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
