<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'student_id',
        'role',
        'phone',
        'billing_hostel',
        'billing_room',
        'seller_tier',
        'seller_plan_selected',
        'paystack_subscription_code',
        'paystack_subscription_status',
        'paystack_subscription_next_payment_at',
        'paystack_pending_plan_reference',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'billing_hostel',
        'billing_room',
        'billing_address',
        'billing_address_line_2',
        'billing_city',
        'billing_state',
        'billing_postal_code',
        'billing_country',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'seller_plan_selected' => 'boolean',
            'paystack_subscription_next_payment_at' => 'datetime',
        ];
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
