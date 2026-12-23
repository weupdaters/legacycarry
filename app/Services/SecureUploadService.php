<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

class SecureUploadService
{
    public const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public const ALLOWED_ATTACHMENT_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    /**
     * Verify actual file content (magic bytes + image dimensions) strictly rejecting SVG/HTML/disguised scripts.
     *
     * @return string|null Error message when invalid, null when valid.
     */
    public static function validateImageFile(?UploadedFile $file): ?string
    {
        if (!$file) {
            return null;
        }

        if (!$file->isValid()) {
            return 'Uploaded image file is invalid or incomplete.';
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === 'svg' || $ext === 'svgz' || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return 'Only JPG, JPEG, PNG, and WebP images are allowed. SVG uploads are prohibited.';
        }

        $realMime = self::detectRealMime($file);
        if (!$realMime || !in_array($realMime, self::ALLOWED_IMAGE_MIMES, true)) {
            return 'Invalid image file content. Only genuine JPG, PNG, and WebP images are accepted.';
        }

        $path = $file->getRealPath();
        if (!$path || @getimagesize($path) === false) {
            return 'Uploaded file does not contain valid image dimensions.';
        }

        return null;
    }

    /**
     * Validate image or PDF attachment using magic bytes (blocks SVG/HTML/executables).
     *
     * @return string|null Error message when invalid, null when valid.
     */
    public static function validateImageOrPdfFile(?UploadedFile $file): ?string
    {
        if (!$file) {
            return null;
        }

        if (!$file->isValid()) {
            return 'Uploaded file is invalid or incomplete.';
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === 'svg' || $ext === 'svgz' || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            return 'Only JPG, JPEG, PNG, WebP, and PDF files are allowed.';
        }

        $realMime = self::detectRealMime($file);
        if (!$realMime || !in_array($realMime, self::ALLOWED_ATTACHMENT_MIMES, true)) {
            return 'Invalid file content. Only genuine JPG, PNG, WebP, and PDF files are accepted.';
        }

        if (str_starts_with($realMime, 'image/')) {
            $path = $file->getRealPath();
            if (!$path || @getimagesize($path) === false) {
                return 'Uploaded image file does not contain valid image dimensions.';
            }
        }

        return null;
    }

    protected static function detectRealMime(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        if (!$path || !is_file($path)) {
            return null;
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = @finfo_file($finfo, $path) ?: null;
                @finfo_close($finfo);
                if ($mime) {
                    return strtolower(trim($mime));
                }
            }
        }

        return $file->getMimeType() ? strtolower(trim($file->getMimeType())) : null;
    }
}
