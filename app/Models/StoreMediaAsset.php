<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class StoreMediaAsset extends Model
{
    public const MAX_ASSETS_PER_STORE = 50;
    public const MAX_BYTES_PER_STORE = 52428800; // 50 MB

    public const FOLDERS = [
        'general' => 'General',
        'banners' => 'Banners & Covers',
        'gallery' => 'Gallery & Lookbook',
        'stickers' => 'Stickers & Badges',
        'logos' => 'Brand & Logos',
    ];

    protected $fillable = [
        'store_id',
        'path',
        'filename',
        'folder',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'focal_x',
        'focal_y',
        'alt_text',
    ];

    protected $appends = [
        'url',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'focal_x' => 'integer',
            'focal_y' => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function getUrlAttribute(): string
    {
        if (Str::startsWith($this->path, ['http://', 'https://', '/'])) {
            return $this->path;
        }

        return asset('storage/' . ltrim($this->path, '/'));
    }

    /** @return array<string, mixed> */
    public function toBuilderPayload(): array
    {
        return [
            'id' => (int) $this->id,
            'path' => $this->path,
            'url' => $this->url,
            'filename' => $this->filename,
            'folder' => $this->folder,
            'mimeType' => $this->mime_type,
            'sizeBytes' => (int) $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'focalX' => (int) ($this->focal_x ?? 50),
            'focalY' => (int) ($this->focal_y ?? 50),
            'altText' => $this->alt_text ?? '',
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
