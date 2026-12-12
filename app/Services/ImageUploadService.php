<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ImageUploadService
{
    public function diskName(?string $disk = null): string
    {
        return $disk ?: (string) config('filesystems.media_disk', 'public');
    }

    public function store(UploadedFile $file, string $directory, int $maxWidth = 1600, ?string $disk = null): string
    {
        $targetDisk = $this->diskName($disk);
        $cleanDirectory = trim($directory, '/');

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return (string) $file->store($cleanDirectory, $targetDisk);
        }

        try {
            $contents = file_get_contents($file->getRealPath());
            if ($contents === false) {
                return (string) $file->store($cleanDirectory, $targetDisk);
            }

            $image = @imagecreatefromstring($contents);
            if (! $image) {
                return (string) $file->store($cleanDirectory, $targetDisk);
            }

            $image = $this->applyExifOrientation($image, $file);

            if (function_exists('imagepalettetotruecolor') && ! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            imagealphablending($image, true);
            imagesavealpha($image, true);

            $width = imagesx($image);
            if ($maxWidth > 0 && $width > $maxWidth) {
                $resized = imagescale($image, $maxWidth, -1, IMG_BICUBIC);
                if ($resized !== false) {
                    imagedestroy($image);
                    $image = $resized;
                }
            }

            ob_start();
            $encoded = imagewebp($image, null, 82);
            $webpBinary = ob_get_clean();
            imagedestroy($image);

            if (! $encoded || ! is_string($webpBinary) || $webpBinary === '') {
                return (string) $file->store($cleanDirectory, $targetDisk);
            }

            $path = $cleanDirectory . '/' . Str::ulid() . '.webp';
            Storage::disk($targetDisk)->put($path, $webpBinary, ['visibility' => 'public']);

            return $path;
        } catch (Throwable) {
            return (string) $file->store($cleanDirectory, $targetDisk);
        }
    }

    public function delete(?string $path, ?string $disk = null): void
    {
        if (! $path || Str::startsWith($path, ['http://', 'https://', '/'])) {
            return;
        }

        $targetDisk = $this->diskName($disk);
        Storage::disk($targetDisk)->delete($path);
    }

    private function applyExifOrientation($image, UploadedFile $file)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        try {
            $exif = @exif_read_data($file->getRealPath());
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => false,
            };

            if ($rotated !== false) {
                imagedestroy($image);

                return $rotated;
            }
        } catch (Throwable) {
            // Ignore unreadable EXIF metadata.
        }

        return $image;
    }
}
