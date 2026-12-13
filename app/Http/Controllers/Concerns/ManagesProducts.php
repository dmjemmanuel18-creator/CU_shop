<?php

namespace App\Http\Controllers\Concerns;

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

        $product->variants()->whereNotIn('id', $keptIds)->delete();
        $product->syncStockFromVariants();
    }

    protected function syncImages(Request $request, Product $product, array $removeIds = [], ?int $primaryImageId = null): void
    {
        $uploader = app(ImageUploadService::class);

        if (! empty($removeIds)) {
            $toDelete = $product->images()->whereIn('id', $removeIds)->get();
            foreach ($toDelete as $img) {
                if ($img->path !== $product->image_path) {
                    $uploader->delete($img->path);
                }
                $img->delete();
            }
        }

        if ($product->image_path && $product->images()->count() === 0) {
            $product->images()->create([
                'path' => $product->image_path,
                'sort_order' => 0,
                'is_primary' => true,
            ]);
        }

        $uploadedFiles = $request->file('images', []);
        $maxOrder = (int) ($product->images()->max('sort_order') ?? 0);
        foreach ($uploadedFiles as $file) {
            if ($product->images()->count() >= 6) {
                break;
            }
            $maxOrder++;
            $path = $uploader->store($file, 'products', 1400);
            $product->images()->create([
                'path' => $path,
                'sort_order' => $maxOrder,
                'is_primary' => $product->images()->count() === 0,
            ]);
        }

        if ($primaryImageId) {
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
    }
}

