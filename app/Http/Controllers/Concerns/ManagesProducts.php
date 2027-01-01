<?php

namespace App\Http\Controllers\Concerns;

use App\Models\CartItem;
use App\Models\Product;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

trait ManagesProducts
{
    /**
     * @return array<int, array{label: string, value: string}>
     */
    protected function normalizeSpecifications(?array $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($label === '' && $value === '') {
                continue;
            }
            if ($label === '' || $value === '') {
                throw ValidationException::withMessages([
                    "specifications.{$index}." . ($label === '' ? 'label' : 'value') => 'Each specification needs both a label and a value.',
                ]);
            }
            $normalized[] = [
                'label' => $label,
                'value' => $value,
            ];
        }

        return $normalized;
    }

    protected function syncVariants(Product $product, ?array $variants): void
    {
        if ($variants === null) {
            return;
        }

        $keptIds = [];
        foreach ($variants as $entry) {
            $payload = [
                'name' => trim((string) $entry['name']),
                'sku' => filled($entry['sku'] ?? null) ? trim((string) $entry['sku']) : null,
                'size' => filled($entry['size'] ?? null) ? trim((string) $entry['size']) : null,
                'color' => filled($entry['color'] ?? null) ? trim((string) $entry['color']) : null,
                'price' => isset($entry['price']) && $entry['price'] !== '' ? (float) $entry['price'] : null,
                'stock' => (int) $entry['stock'],
                'low_stock_threshold' => (int) ($entry['low_stock_threshold'] ?? 5),
                'is_active' => array_key_exists('is_active', $entry) ? (bool) $entry['is_active'] : true,
            ];

            if (! empty($entry['id'])) {
                $existing = $product->variants()->whereKey($entry['id'])->first();
                if ($existing) {
                    $existing->update($payload);
                    $keptIds[] = $existing->id;
                    continue;
                }
            }

            $created = $product->variants()->create($payload);
            $keptIds[] = $created->id;
        }

        $removedVariantIds = $product->variants()
            ->when($keptIds !== [], fn ($q) => $q->whereNotIn('id', $keptIds))
            ->pluck('id')
            ->all();

        if ($removedVariantIds !== []) {
            // Remove stale cart rows referencing deleted variants so buyers aren't silently repriced.
            CartItem::whereIn('product_variant_id', $removedVariantIds)->delete();
            $product->variants()->whereIn('id', $removedVariantIds)->delete();
        }

        $product->syncStockFromVariants();
    }

    /**
     * @param array<int, int|string> $removeIds
     * @param array<int, string>|null $uploadedPaths
     */
    protected function syncImages(
        Request $request,
        Product $product,
        array $removeIds = [],
        ?int $primaryImageId = null,
        ?string $newPrimaryImagePath = null,
        ?array &$uploadedPaths = null,
    ): void {
        $uploader = app(ImageUploadService::class);
        $deferredDeletes = [];

        if (! empty($removeIds)) {
            $toDelete = $product->images()->whereIn('id', $removeIds)->get();
            foreach ($toDelete as $img) {
                if ($img->path === $product->image_path && $img->path !== $newPrimaryImagePath) {
                    $deferredDeletes[] = $img->path;
                } elseif ($img->path !== $newPrimaryImagePath) {
                    $uploader->delete($img->path);
                }
                $img->delete();
            }
        }

        // If a brand-new primary image file was explicitly uploaded, promote it inside product_images
        // so it does NOT get overwritten back to the old primary image below.
        if (filled($newPrimaryImagePath)) {
            $product->images()->update(['is_primary' => false]);
            $existingNew = $product->images()->where('path', $newPrimaryImagePath)->first();
            if ($existingNew) {
                $existingNew->update(['is_primary' => true, 'sort_order' => 0]);
            } else {
                $product->images()->create([
                    'path' => $newPrimaryImagePath,
                    'sort_order' => 0,
                    'is_primary' => true,
                ]);
            }
        } elseif ($product->image_path && empty($removeIds) && $product->images()->count() === 0) {
            $product->images()->create([
                'path' => $product->image_path,
                'sort_order' => 0,
                'is_primary' => true,
            ]);
        }

        $uploadedFiles = $request->file('images', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = $uploadedFiles ? [$uploadedFiles] : [];
        }
        $imageCount = $product->images()->count();
        $maxOrder = (int) ($product->images()->max('sort_order') ?? 0);
        foreach ($uploadedFiles as $file) {
            if (! $file) {
                continue;
            }
            if ($imageCount >= 6) {
                break;
            }
            $maxOrder++;
            $path = $uploader->store($file, 'products', 1400);
            if (is_array($uploadedPaths)) {
                $uploadedPaths[] = $path;
            }
            $product->images()->create([
                'path' => $path,
                'sort_order' => $maxOrder,
                'is_primary' => $imageCount === 0,
            ]);
            $imageCount++;
        }

        // Only honor an explicit primary_image_id choice when the seller did not just upload a new cover image.
        if (! filled($newPrimaryImagePath) && $primaryImageId) {
            $chosen = $product->images()->whereKey($primaryImageId)->first();
            if ($chosen) {
                $product->images()->update(['is_primary' => false]);
                $chosen->update(['is_primary' => true]);
            }
        }

        $first = $product->images()->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->first();
        if ($first) {
            if (! $first->is_primary) {
                $first->update(['is_primary' => true]);
            }
            $product->update(['image_path' => $first->path]);
        } elseif (! empty($removeIds)) {
            $product->update(['image_path' => null]);
        }

        // Delete any previously primary removed file once it is no longer referenced anywhere.
        foreach (array_unique($deferredDeletes) as $oldPath) {
            if ($oldPath !== $product->image_path && ! $product->images()->where('path', $oldPath)->exists()) {
                $uploader->delete($oldPath);
            }
        }
    }
}

