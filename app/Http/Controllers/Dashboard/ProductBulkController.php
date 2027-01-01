<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Services\PlanBenefitService;
use App\Support\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductBulkController extends Controller
{
    public function exportCsv(Request $request, Store $store): StreamedResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        $filename = Str::slug($store->slug) . '-products-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($store): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['slug', 'name', 'subcategory', 'price', 'stock', 'description', 'active', 'is_preorder', 'preorder_date']);

            $store->products()->orderBy('id')->chunk(200, function ($products) use ($out): void {
                foreach ($products as $product) {
                    fputcsv($out, [
                        $product->slug,
                        $product->name,
                        $product->subcategory ?? '',
                        number_format((float) $product->price, 2, '.', ''),
                        (int) $product->stock,
                        $product->description ?? '',
                        $product->is_active ? 'yes' : 'no',
                        $product->is_preorder ? 'yes' : 'no',
                        $product->preorder_date?->toDateString() ?? '',
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function templateCsv(Request $request, Store $store): StreamedResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);

        return response()->streamDownload(function () use ($store): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            $sampleCategory = $store->subcategories[0] ?? '';
            fputcsv($out, ['slug', 'name', 'subcategory', 'price', 'stock', 'description', 'active', 'is_preorder', 'preorder_date']);
            fputcsv($out, ['', 'Campus Hoodie (Large)', $sampleCategory, '15000', '10', 'Warm cotton hoodie for lecture halls', 'yes', 'no', '']);
            fputcsv($out, ['', 'Study Desk Lamp', $sampleCategory, '6500', '5', 'Rechargeable LED desk lamp', 'yes', 'no', '']);
            fclose($out);
        }, 'campus-store-products-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importCsv(Request $request, Store $store): RedirectResponse
    {
        abort_unless($store->isManagedBy($request->user()), 403);
        UploadLimits::guardIncomingPostSize($request, 'csv_file', 2 * 1024 * 1024);

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $file = $request->file('csv_file');
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return back()->withErrors(['csv_file' => 'Could not read the uploaded CSV file.']);
        }

        $headerRow = fgetcsv($handle);
        if (! is_array($headerRow) || $headerRow === []) {
            fclose($handle);

            return back()->withErrors(['csv_file' => 'The CSV file is empty or missing a header row.']);
        }

        $headers = array_map(
            fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h) ?? '')),
            $headerRow
        );

        if (! in_array('name', $headers, true) || ! in_array('price', $headers, true)) {
            fclose($handle);

            return back()->withErrors(['csv_file' => 'CSV must include at least "name" and "price" columns.']);
        }

        $benefits = app(PlanBenefitService::class);
        $limit = $benefits->listingLimit($store);
        $canPreorder = $benefits->hasPreorder($store);
        $allowedSubcategories = is_array($store->subcategories) ? $store->subcategories : [];

        $created = 0;
        $updated = 0;
        $errors = [];
        $rowNumber = 1;

        DB::transaction(function () use (
            $handle,
            $headers,
            $store,
            $limit,
            $canPreorder,
            $allowedSubcategories,
            &$created,
            &$updated,
            &$errors,
            &$rowNumber,
        ): void {
            $currentCount = $store->products()->count();

            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;
                if ($rowNumber > 501) {
                    $errors[] = 'Maximum 500 rows per import reached; remaining rows were skipped.';
                    break;
                }

                if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $assoc = [];
                foreach ($headers as $idx => $col) {
                    $assoc[$col] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
                }

                $name = $assoc['name'] ?? '';
                $rawPrice = str_replace([',', '₦', ' '], '', $assoc['price'] ?? '');
                $rawStock = $assoc['stock'] ?? '1';

                if ($name === '' || mb_strlen($name) > 160) {
                    $errors[] = "Row {$rowNumber}: product name is required (max 160 characters).";
                    continue;
                }

                if (! is_numeric($rawPrice) || (float) $rawPrice <= 0 || (float) $rawPrice > 9999999.99) {
                    $errors[] = "Row {$rowNumber} ({$name}): invalid price.";
                    continue;
                }

                $stock = is_numeric($rawStock) ? max(0, min(100000, (int) $rawStock)) : 1;
                $subcategory = ($assoc['subcategory'] ?? '') !== '' && in_array($assoc['subcategory'], $allowedSubcategories, true)
                    ? $assoc['subcategory']
                    : null;
                $description = ($assoc['description'] ?? '') !== '' ? Str::limit($assoc['description'], 1000, '') : null;
                $activeRaw = strtolower($assoc['active'] ?? 'yes');
                $isActive = ! in_array($activeRaw, ['no', '0', 'false', 'paused', 'inactive'], true);

                $isPreorder = $canPreorder && in_array(strtolower($assoc['is_preorder'] ?? 'no'), ['yes', '1', 'true'], true);
                $preorderDate = ($isPreorder && preg_match('/^\d{4}-\d{2}-\d{2}$/', $assoc['preorder_date'] ?? ''))
                    ? $assoc['preorder_date']
                    : null;

                $slugInput = $assoc['slug'] ?? '';
                $existing = $slugInput !== ''
                    ? $store->products()->where('slug', $slugInput)->first()
                    : null;

                if ($existing) {
                    $isHiddenByAdmin = $existing->moderation_status === 'hidden';
                    $threshold = (int) ($existing->low_stock_threshold ?? 5);
                    $existing->update([
                        'name' => $name,
                        'subcategory' => $subcategory ?? $existing->subcategory,
                        'price' => round((float) $rawPrice, 2),
                        'stock' => $stock,
                        'low_stock_alerted_at' => $stock > $threshold ? null : $existing->low_stock_alerted_at,
                        'description' => $description ?? $existing->description,
                        'is_active' => $isHiddenByAdmin ? false : $isActive,
                        'is_preorder' => $canPreorder ? $isPreorder : $existing->is_preorder,
                        'preorder_date' => $canPreorder ? $preorderDate : $existing->preorder_date,
                    ]);
                    $updated++;
                } else {
                    if ($limit !== null && $currentCount >= $limit) {
                        $errors[] = "Row {$rowNumber} ({$name}): skipped - plan listing limit ({$limit}) reached. Upgrade to Pro for unlimited imports.";
                        continue;
                    }

                    $base = Str::slug($slugInput !== '' ? $slugInput : $name) ?: 'product';
                    $slug = $base;
                    $counter = 2;
                    while ($store->products()->where('slug', $slug)->exists()) {
                        $slug = "{$base}-{$counter}";
                        $counter++;
                    }

                    $store->products()->create([
                        'user_id' => $store->user_id,
                        'name' => $name,
                        'slug' => $slug,
                        'subcategory' => $subcategory,
                        'price' => round((float) $rawPrice, 2),
                        'stock' => $stock,
                        'low_stock_threshold' => 5,
                        'description' => $description,
                        'is_active' => $isActive,
                        'is_preorder' => $isPreorder,
                        'preorder_date' => $preorderDate,
                    ]);
                    $created++;
                    $currentCount++;
                }
            }
        });

        fclose($handle);

        $summary = "CSV import complete: {$created} created, {$updated} updated.";
        if ($errors !== []) {
            $summary .= ' ' . count($errors) . ' row(s) skipped: ' . implode(' ', array_slice($errors, 0, 3));
        }

        return redirect()->route('seller-admin.products.index', ['store' => $store->slug])
            ->with('status', $summary);
    }
}
