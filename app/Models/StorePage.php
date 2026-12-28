<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorePage extends Model
{
    public const MAX_PAGES_PER_STORE = 8;

    protected $fillable = [
        'store_id',
        'title',
        'slug',
        'is_home',
        'show_in_nav',
        'nav_order',
        'seo_title',
        'seo_description',
        'draft_tree',
        'published_tree',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'is_home' => 'boolean',
            'show_in_nav' => 'boolean',
            'nav_order' => 'integer',
            'draft_tree' => 'array',
            'published_tree' => 'array',
            'is_published' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
