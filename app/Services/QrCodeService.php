<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class QrCodeService
{
    /**
     * Render a QR code as a base64 SVG data URI for inline <img> tags.
     */
    public function renderDataUri(string $payload, int $scale = 6): string
    {
        $options = new QROptions([
            'eccLevel'     => EccLevel::M,
            'scale'        => $scale,
            'outputBase64' => true,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Render a QR code as raw SVG XML string for file downloads.
     */
    public function renderSvg(string $payload, int $scale = 8): string
    {
        $options = new QROptions([
            'eccLevel'     => EccLevel::M,
            'scale'        => $scale,
            'outputBase64' => false,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Extract clean qr_token from scanned payload (supports LEGACY_ASSET:<token> or raw token).
     */
    public function extractToken(string $rawPayload): string
    {
        $trimmed = trim($rawPayload);

        if (str_starts_with($trimmed, 'LEGACY_ASSET:')) {
            return trim(substr($trimmed, strlen('LEGACY_ASSET:')));
        }

        return $trimmed;
    }

    /**
     * Validate extracted QR token or asset_code format (blocks control chars, XSS, SQL/path injection).
     */
    public function isValidTokenOrCode(string $token): bool
    {
        if ($token === '' || strlen($token) < 3 || strlen($token) > 100) {
            return false;
        }

        return (bool) preg_match('/^[A-Za-z0-9\-_]+$/', $token);
    }
}
