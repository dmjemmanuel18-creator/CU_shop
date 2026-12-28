<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreDesignRevision extends Model
{
    public const MAX_AUTO_REVISIONS = 20;

    protected $fillable = [
        'store_id',
        'created_by',
        'label',
        'theme_snapshot',
        'pages_snapshot',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'theme_snapshot' => 'array',
            'pages_snapshot' => 'array',
            'is_published' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
