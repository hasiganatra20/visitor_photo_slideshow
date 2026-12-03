<?php
/**
 * Security utilities: input sanitization, HMAC hashing, magic-byte validation, and EXIF/GPS stripping.
 */

declare(strict_types=1);

class ValidationException extends RuntimeException
{
    public int $statusCode;

    public function __construct(string $message, int $statusCode = 400)
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
    }
}

function normalize_email(string $email): string
{
    $cleaned = strtolower(trim($email));
    if ($cleaned === '' || strlen($cleaned) > 254 || !filter_var($cleaned, FILTER_VALIDATE_EMAIL)) {
        throw new ValidationException('Please enter a valid email address for visitor recognition.', 400);
    }
    return $cleaned;
}

function hash_secret_value(string $value, string $secret): string
{
    return hash_hmac('sha256', $value, $secret);
}

function mask_email(string $email): string
{
    $parts = explode('@', $email, 2);
    $local = $parts[0] ?? '';
    $domain = $parts[1] ?? '';
    $prefix = strlen($local) <= 2 ? substr($local, 0, 1) : substr($local, 0, 2);
    return $prefix . '***@' . $domain;
}

function sanitize_display_name(string $name): string
{
    $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
    $cleaned = trim(preg_replace('/\s+/u', ' ', $cleaned) ?? '');
    $len = function_exists('mb_strlen') ? mb_strlen($cleaned, 'UTF-8') : strlen($cleaned);
    if ($len < 2 || $len > 60) {
        throw new ValidationException('Display name must be between 2 and 60 characters.', 400);
    }
    return $cleaned;
}

function sanitize_filename(?string $filename): string
{
    $raw = trim((string)($filename ?? 'photo'));
    $raw = preg_replace('/[\x00-\x1F\x7F]/u', '', $raw) ?? 'photo';
    $raw = basename(str_replace('\\', '/', $raw));
    $raw = preg_replace('/[^a-zA-Z0-9._\- ]/', '_', $raw) ?? 'photo';
    $raw = substr($raw, 0, 100);
    return $raw !== '' ? $raw : 'photo';
}

function generate_visitor_code(): string
{
    return 'VIS-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_visitor_token(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

function detect_magic_mime(string $bytes): ?string
{
    if (strlen($bytes) < 12) {
        return null;
    }
    if (substr($bytes, 0, 3) === "\xFF\xD8\xFF") {
        return 'image/jpeg';
    }
    if (substr($bytes, 0, 8) === "\x89PNG\r\n\x1a\n") {
        return 'image/png';
    }
    if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
        return 'image/webp';
    }
    return null;
}

function apply_gd_exif_orientation(\GdImage $img, string $tmpFilePath): \GdImage
{
    if (!function_exists('exif_read_data')) {
        return $img;
    }
    $exif = @exif_read_data($tmpFilePath);
    if (!is_array($exif) || empty($exif['Orientation'])) {
        return $img;
    }
    $orientation = (int)$exif['Orientation'];
    $rotated = match ($orientation) {
        2 => imageflip($img, IMG_FLIP_HORIZONTAL) ? $img : $img,
        3 => imagerotate($img, 180, 0) ?: $img,
        4 => imageflip($img, IMG_FLIP_VERTICAL) ? $img : $img,
        5 => (function () use ($img) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
            return imagerotate($img, -90, 0) ?: $img;
        })(),
        6 => imagerotate($img, -90, 0) ?: $img,
        7 => (function () use ($img) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
            return imagerotate($img, 90, 0) ?: $img;
        })(),
        8 => imagerotate($img, 90, 0) ?: $img,
        default => $img,
    };
    if ($rotated !== $img) {
        imagedestroy($img);
    }
    return $rotated;
}

function strip_jpeg_metadata(string $bytes): string
{
    $len = strlen($bytes);
    if ($len < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") {
        return $bytes;
    }

    $out = "\xFF\xD8";
    $pos = 2;

    while ($pos + 1 < $len) {
        while ($pos < $len && ord($bytes[$pos]) !== 0xFF) {
            $pos++;
        }
        while ($pos + 1 < $len && ord($bytes[$pos + 1]) === 0xFF) {
            $pos++;
        }
        if ($pos + 1 >= $len) {
            break;
        }

        $markerByte = ord($bytes[$pos + 1]);
        if ($markerByte === 0xDA) { // Start of Scan: copy compressed image stream to EOI
            $out .= substr($bytes, $pos);
            return $out;
        }
        if ($markerByte === 0xD9) { // EOI
            $out .= "\xFF\xD9";
            return $out;
        }
        if ($markerByte === 0x01 || ($markerByte >= 0xD0 && $markerByte <= 0xD7)) {
            $out .= substr($bytes, $pos, 2);
            $pos += 2;
            continue;
        }

        if ($pos + 4 > $len) {
            break;
        }
        $segLenData = unpack('nlen', substr($bytes, $pos + 2, 2));
        $segLen = (int)($segLenData['len'] ?? 0);
        if ($segLen < 2 || $pos + 2 + $segLen > $len) {
            return $bytes;
        }

        // Drop APP1 (EXIF/GPS/XMP), APP3..APP15 (including IPTC), and COM comments
        $isMetadata = ($markerByte === 0xE1) || ($markerByte >= 0xE3 && $markerByte <= 0xEF) || ($markerByte === 0xFE);
        if (!$isMetadata) {
            $out .= substr($bytes, $pos, 2 + $segLen);
        }
        $pos += 2 + $segLen;
    }

    return strlen($out) > 4 ? $out : $bytes;
}

function strip_png_metadata(string $bytes): string
{
    $sig = "\x89PNG\r\n\x1a\n";
    $len = strlen($bytes);
    if ($len < 24 || substr($bytes, 0, 8) !== $sig) {
        return $bytes;
    }

    $out = $sig;
    $pos = 8;
    $dropTypes = ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'];

    while ($pos + 12 <= $len) {
        $chunkLenData = unpack('Nlen', substr($bytes, $pos, 4));
        $chunkLen = (int)($chunkLenData['len'] ?? 0);
        $chunkType = substr($bytes, $pos + 4, 4);
        $totalChunkBytes = 12 + $chunkLen;
        if ($chunkLen < 0 || $pos + $totalChunkBytes > $len) {
            return $bytes;
        }
        if (!in_array($chunkType, $dropTypes, true)) {
            $out .= substr($bytes, $pos, $totalChunkBytes);
        }
        $pos += $totalChunkBytes;
        if ($chunkType === 'IEND') {
            break;
        }
    }

    return strlen($out) > 24 ? $out : $bytes;
}

function strip_webp_metadata(string $bytes): string
{
    $len = strlen($bytes);
    if ($len < 20 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
        return $bytes;
    }

    $body = '';
    $pos = 12;
    while ($pos + 8 <= $len) {
        $fourCC = substr($bytes, $pos, 4);
        $sizeData = unpack('Vlen', substr($bytes, $pos + 4, 4));
        $chunkSize = (int)($sizeData['len'] ?? 0);
        $paddedSize = $chunkSize + ($chunkSize % 2);
        if ($chunkSize < 0 || $pos + 8 + $paddedSize > $len) {
            return $bytes;
        }
        if ($fourCC !== 'EXIF' && $fourCC !== 'XMP ') {
            $body .= substr($bytes, $pos, 8 + $paddedSize);
        }
        $pos += 8 + $paddedSize;
    }

    if ($body === '') {
        return $bytes;
    }
    return 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
}

function sanitize_without_gd(string $rawBytes, string $detectedMime, string $safeOriginal, int $width, int $height): array
{
    $cleanBytes = match ($detectedMime) {
        'image/jpeg' => strip_jpeg_metadata($rawBytes),
        'image/png' => strip_png_metadata($rawBytes),
        'image/webp' => strip_webp_metadata($rawBytes),
        default => throw new ValidationException("Unsupported image '{$safeOriginal}'.", 415),
    };
    $ext = match ($detectedMime) {
        'image/png' => '.png',
        'image/webp' => '.webp',
        default => '.jpg',
    };

    return [
        'content' => $cleanBytes,
        'mime_type' => $detectedMime,
        'extension' => $ext,
        'width' => $width,
        'height' => $height,
        'safe_original_name' => $safeOriginal,
    ];
}

/**
 * Validate uploaded image bytes, strip EXIF/GPS metadata via GD re-encoding
 * (or pure-PHP binary chunk stripping if GD is disabled), and return sanitized image + metadata.
 */
function validate_and_sanitize_image(
    string $rawBytes,
    ?string $declaredMime,
    ?string $originalName,
    int $maxBytes,
    int $maxDimension,
    int $tvRenderMaxDimension,
    array $allowedMimes
): array {
    $safeOriginal = sanitize_filename($originalName);

    if ($rawBytes === '') {
        throw new ValidationException("Uploaded file '{$safeOriginal}' is empty.", 400);
    }
    if (strlen($rawBytes) > $maxBytes) {
        $maxMb = (int)max(1, floor($maxBytes / (1024 * 1024)));
        throw new ValidationException("File '{$safeOriginal}' exceeds the {$maxMb} MB upload limit.", 413);
    }

    $detectedMime = detect_magic_mime($rawBytes);
    if ($detectedMime === null || !in_array($detectedMime, $allowedMimes, true)) {
        throw new ValidationException(
            "Unsupported or invalid file '{$safeOriginal}'. Only valid JPEG, PNG, and WebP photos are allowed.",
            415
        );
    }

    if ($declaredMime !== null && $declaredMime !== '' && strtolower($declaredMime) !== 'application/octet-stream') {
        $normDeclared = str_replace('image/jpg', 'image/jpeg', strtolower(trim($declaredMime)));
        if (!in_array($normDeclared, $allowedMimes, true)) {
            throw new ValidationException("Rejected MIME type '{$declaredMime}'.", 415);
        }
    }

    $info = @getimagesizefromstring($rawBytes);
    if ($info === false || empty($info[0]) || empty($info[1])) {
        throw new ValidationException("Corrupted or invalid image file '{$safeOriginal}'.", 400);
    }

    $width = (int)$info[0];
    $height = (int)$info[1];
    if ($width < 32 || $height < 32) {
        throw new ValidationException("Image '{$safeOriginal}' is too small (minimum 32x32 px).", 400);
    }
    if ($width > $maxDimension || $height > $maxDimension) {
        throw new ValidationException("Image '{$safeOriginal}' exceeds {$maxDimension}px dimension limit.", 400);
    }

    // Fallback cleanly to pure-PHP EXIF/metadata stripping if GD is not enabled in php.ini
    if (!function_exists('imagecreatefromstring')) {
        return sanitize_without_gd($rawBytes, $detectedMime, $safeOriginal, $width, $height);
    }

    $img = @imagecreatefromstring($rawBytes);
    if (!$img instanceof \GdImage) {
        // Fallback to pure-PHP metadata strip if GD cannot decode a valid image variant
        return sanitize_without_gd($rawBytes, $detectedMime, $safeOriginal, $width, $height);
    }

    if (function_exists('imageistruecolor') && !imageistruecolor($img) && function_exists('imagepalettetotruecolor')) {
        imagepalettetotruecolor($img);
    }

    // Apply EXIF orientation for JPEG before stripping metadata
    if ($detectedMime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exifTmp = tempnam(sys_get_temp_dir(), 'vps_exif_');
        if ($exifTmp !== false) {
            file_put_contents($exifTmp, $rawBytes);
            $img = apply_gd_exif_orientation($img, $exifTmp);
            @unlink($exifTmp);
        }
    }

    $curW = imagesx($img);
    $curH = imagesy($img);
    if (max($curW, $curH) > $tvRenderMaxDimension) {
        $scale = $tvRenderMaxDimension / max($curW, $curH);
        $newW = max(1, (int)round($curW * $scale));
        $newH = max(1, (int)round($curH * $scale));
        $resized = imagecreatetruecolor($newW, $newH);
        if ($resized instanceof \GdImage) {
            if ($detectedMime !== 'image/jpeg') {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
            }
            imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $curW, $curH);
            imagedestroy($img);
            $img = $resized;
            $curW = $newW;
            $curH = $newH;
        }
    }

    ob_start();
    $ext = '.jpg';
    if ($detectedMime === 'image/png') {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagepng($img, null, 6);
        $ext = '.png';
    } elseif ($detectedMime === 'image/webp' && function_exists('imagewebp')) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagewebp($img, null, 88);
        $ext = '.webp';
    } else {
        imagejpeg($img, null, 88);
        $detectedMime = 'image/jpeg';
        $ext = '.jpg';
    }
    $cleanBytes = (string)ob_get_clean();
    imagedestroy($img);

    if ($cleanBytes === '') {
        throw new ValidationException("Failed to re-encode image '{$safeOriginal}'.", 500);
    }

    return [
        'content' => $cleanBytes,
        'mime_type' => $detectedMime,
        'extension' => $ext,
        'width' => $curW,
        'height' => $curH,
        'safe_original_name' => $safeOriginal,
    ];
}
