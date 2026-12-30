<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UploadLimits
{
    public const APP_VERIFICATION_MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    public static function parseIniBytes(string|false|null $value): int
    {
        if (! is_string($value) || trim($value) === '') {
            return 0;
        }

        $trimmed = trim($value);
        $unit = strtolower(substr($trimmed, -1));
        $number = (float) $trimmed;

        return match ($unit) {
            'g' => (int) round($number * 1024 * 1024 * 1024),
            'm' => (int) round($number * 1024 * 1024),
            'k' => (int) round($number * 1024),
            default => (int) round($number),
        };
    }

    public static function effectiveMaxBytes(int $appCapBytes = self::APP_VERIFICATION_MAX_BYTES): int
    {
        $limits = [$appCapBytes];
        $uploadMax = self::parseIniBytes(ini_get('upload_max_filesize'));
        $postMax = self::parseIniBytes(ini_get('post_max_size'));

        if ($uploadMax > 0) {
            $limits[] = $uploadMax;
        }
        if ($postMax > 0) {
            $limits[] = $postMax;
        }

        return max(1024, min($limits));
    }

    public static function effectiveMaxKilobytes(int $appCapBytes = self::APP_VERIFICATION_MAX_BYTES): int
    {
        return max(1, (int) floor(self::effectiveMaxBytes($appCapBytes) / 1024));
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            $mb = $bytes / (1024 * 1024);
            return (floor($mb) === $mb ? number_format($mb, 0) : number_format($mb, 1)) . ' MB';
        }

        return number_format(max(1, (int) round($bytes / 1024)), 0) . ' KB';
    }

    public static function verificationProps(): array
    {
        $bytes = self::effectiveMaxBytes();

        return [
            'maxUploadBytes' => $bytes,
            'maxUploadLabel' => self::formatBytes($bytes),
        ];
    }

    /**
     * Surface a clear error when a multipart request exceeds PHP post_max_size and wipes $_POST/$_FILES.
     */
    public static function guardIncomingPostSize(
        Request $request,
        string $field = 'image',
        int $appCapBytes = self::APP_VERIFICATION_MAX_BYTES,
    ): void {
        $maxLabel = self::formatBytes(self::effectiveMaxBytes($appCapBytes));
        $postMax = self::parseIniBytes(ini_get('post_max_size'));
        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);

        if ($postMax > 0 && $contentLength > $postMax && empty($_POST) && empty($_FILES)) {
            throw ValidationException::withMessages([
                $field => "Your upload is too large for this server (maximum total request size: {$maxLabel}). Compress your file(s) or upload smaller JPG, PNG, or WebP images.",
            ]);
        }
    }

    /**
     * Surface clear human-readable errors when PHP rejects uploads before Laravel runs validation
     * (e.g. post_max_size overflow wipes $_POST/$_FILES, or UPLOAD_ERR_INI_SIZE leaves an invalid file).
     */
    public static function guardIncomingVerificationUpload(Request $request): void
    {
        $maxLabel = self::formatBytes(self::effectiveMaxBytes());
        self::guardIncomingPostSize($request, 'document', self::APP_VERIFICATION_MAX_BYTES);

        foreach (['document' => 'Student document', 'selfie' => 'Selfie photo'] as $field => $label) {
            $fileError = $_FILES[$field]['error'] ?? null;
            if (! is_int($fileError) || $fileError === UPLOAD_ERR_OK || $fileError === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $message = match ($fileError) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "{$label} exceeds the server upload limit of {$maxLabel}. Compress the image or PDF and try again.",
                UPLOAD_ERR_PARTIAL => "{$label} was only partially uploaded. Check your connection and try again.",
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => "The server could not save your {$label} right now. Please try again or contact support.",
                default => "{$label} failed to upload. Please choose a valid JPG, PNG, WebP, or PDF under {$maxLabel}.",
            };

            throw ValidationException::withMessages([$field => $message]);
        }
    }

    public static function verificationMessages(): array
    {
        $maxLabel = self::formatBytes(self::effectiveMaxBytes());

        return [
            'method.required' => 'Choose a verification method (student email or student document).',
            'method.in' => 'Choose a valid verification method.',
            'student_email.email' => 'Enter a valid Covenant University student email address.',
            'document_type.in' => 'Choose a valid document type from the list.',
            'document.file' => 'Upload a valid student ID, course form, admission letter, or school fees receipt.',
            'document.uploaded' => "Your student document could not be uploaded. Make sure it is under {$maxLabel} and is a JPG, PNG, WebP, or PDF.",
            'document.mimes' => 'Unsupported student document format. Upload a JPG, JPEG, JFIF, PNG, WebP, or PDF file.',
            'document.max' => "Student document must be {$maxLabel} or smaller. Compress the file and try again.",
            'selfie.file' => 'Upload a valid selfie image file.',
            'selfie.uploaded' => "Your selfie photo could not be uploaded. Make sure it is under {$maxLabel} and is a JPG, PNG, or WebP image.",
            'selfie.mimes' => 'Unsupported selfie format. Upload a JPG, JPEG, JFIF, PNG, or WebP image.',
            'selfie.max' => "Selfie photo must be {$maxLabel} or smaller. Compress the image and try again.",
        ];
    }
}
