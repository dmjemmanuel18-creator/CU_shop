<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImageUploadService
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'webp'];

    public function diskName(?string $disk = null): string
    {
        return $disk ?: (string) config('filesystems.media_disk', 'public');
    }

    public function store(UploadedFile $file, string $directory, int $maxWidth = 1600, ?string $disk = null): string
    {
        $targetDisk = $this->diskName($disk);
        $cleanDirectory = trim($directory, '/');
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: ''));

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                throw ValidationException::withMessages([
                    'image' => 'Unsupported image format. Please upload a JPG, PNG, or WebP photo.',
                ]);
            }

            $fallbackPath = $cleanDirectory . '/' . Str::ulid() . '.' . ($ext === 'jfif' ? 'jpg' : $ext);
            Storage::disk($targetDisk)->put($fallbackPath, file_get_contents($file->getRealPath()), ['visibility' => 'public']);

            return $fallbackPath;
        }

        try {
            $contents = file_get_contents($file->getRealPath());
            if ($contents === false || $contents === '') {
                throw ValidationException::withMessages([
                    'image' => 'The uploaded image file could not be read. Please choose another JPG, PNG, or WebP photo.',
                ]);
            }

            $image = @imagecreatefromstring($contents);
            if (! $image) {
                throw ValidationException::withMessages([
                    'image' => 'This image appears corrupted or unsupported. Please upload a valid JPG, PNG, or WebP photo.',
                ]);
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
                throw ValidationException::withMessages([
                    'image' => 'Could not optimize the uploaded image. Please try another JPG, PNG, or WebP photo.',
                ]);
            }

            $path = $cleanDirectory . '/' . Str::ulid() . '.webp';
            Storage::disk($targetDisk)->put($path, $webpBinary, ['visibility' => 'public']);

            return $path;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'image' => 'Could not process the uploaded image. Please upload a valid JPG, PNG, or WebP photo.',
            ]);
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
