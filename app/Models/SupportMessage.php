<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    public const CATEGORIES = [
        'orders' => 'Orders, Pickup & Delivery',
        'payments' => 'Payments & Refunds',
        'selling' => 'Selling, Shops & Listings',
        'subscriptions' => 'Plans, Promo Codes & Billing',
        'verification' => 'Seller Verification',
        'account' => 'Account & Login',
        'bug' => 'Something Isn’t Working',
        'other' => 'General Question',
    ];

    public const CONTACT_CHANNELS = [
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
        'snapchat' => 'Snapchat',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'email' => 'Email only',
    ];

    public const STATUSES = ['open', 'in_progress', 'resolved', 'closed'];

    protected $fillable = [
        'reference_code',
        'user_id',
        'name',
        'email',
        'contact_channel',
        'contact_handle',
        'category',
        'order_number',
        'subject',
        'message',
        'status',
        'admin_reply',
        'replied_by',
        'replied_at',
    ];

    protected function casts(): array
    {
        return [
            'replied_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }
}
