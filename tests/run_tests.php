<?php
/**
 * Zero-dependency PHP automated test runner.
 * Usage:
 *   php tests/run_tests.php           (unit tests: validation, security, interleaving)
 *   php tests/run_tests.php --with-db (also runs live MySQL integration tests against config DB)
 */

declare(strict_types=1);

$baseDir = dirname(__DIR__);
require_once $baseDir . '/includes/helpers.php';
require_once $baseDir . '/includes/security.php';

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assert_throws(callable $fn, int $expectedCode, string $label): void
{
    global $passed, $failed;
    try {
        $fn();
        $failed++;
        echo "[FAIL] {$label} (no exception thrown)\n";
    } catch (ValidationException $ve) {
        if ($ve->statusCode === $expectedCode) {
            $passed++;
            echo "[PASS] {$label}\n";
        } else {
            $failed++;
            echo "[FAIL] {$label} (expected HTTP {$expectedCode}, got {$ve->statusCode})\n";
        }
    }
}

// 1. Security & sanitization tests
assert_true(normalize_email('  Alex.One@Example.COM ') === 'alex.one@example.com', 'Normalizes email');
assert_true(mask_email('priya@example.com') === 'pr***@example.com', 'Masks email hint');
assert_true(
    hash_secret_value('a@b.com', 'secret') === hash_secret_value('a@b.com', 'secret'),
    'Deterministic HMAC email hash'
);
assert_true(sanitize_display_name("  Priya\n   Sharma ") === 'Priya Sharma', 'Sanitizes display name');

// 2. Magic-byte & upload size tests
assert_true(detect_magic_mime("\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01") === 'image/jpeg', 'Detects JPEG magic bytes');
assert_true(detect_magic_mime("\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR") === 'image/png', 'Detects PNG magic bytes');
assert_true(detect_magic_mime('<svg><script>alert(1)</script></svg>') === null, 'Rejects SVG magic bytes');

assert_throws(
    static fn () => validate_and_sanitize_image(
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        'image/svg+xml',
        'evil.svg',
        5 * 1024 * 1024,
        6000,
        2560,
        ['image/jpeg', 'image/png', 'image/webp']
    ),
    415,
    'Blocks SVG upload with HTTP 415'
);

assert_throws(
    static fn () => validate_and_sanitize_image(
        "\xFF\xD8\xFF" . str_repeat('0', 2048),
        'image/jpeg',
        'big.jpg',
        1024,
        6000,
        2560,
        ['image/jpeg', 'image/png', 'image/webp']
    ),
    413,
    'Blocks oversized file with HTTP 413'
);

// 3. Pure-PHP metadata stripping tests (works even without GD extension)
$fakeExifSeg = "\xFF\xE1\x00\x10Exif\x00\x00GPSDATA123";
$fakeJpegWithExif = "\xFF\xD8" . $fakeExifSeg . "\xFF\xDA\x00\x08\x01\x02\x03\xFF\xD9";
$strippedJpeg = strip_jpeg_metadata($fakeJpegWithExif);
assert_true(!str_contains($strippedJpeg, 'GPSDATA123'), 'Pure-PHP strips JPEG APP1/EXIF GPS segment');

// 4. GD image re-encoding & EXIF stripping (if GD is enabled)
if (function_exists('imagecreatetruecolor')) {
    $im = imagecreatetruecolor(120, 90);
    ob_start();
    imagejpeg($im, null, 90);
    $rawJpeg = (string)ob_get_clean();
    imagedestroy($im);

    $sanitized = validate_and_sanitize_image(
        $rawJpeg,
        'image/jpeg',
        'camera.jpg',
        5 * 1024 * 1024,
        6000,
        2560,
        ['image/jpeg', 'image/png', 'image/webp']
    );
    assert_true($sanitized['width'] === 120 && $sanitized['height'] === 90, 'GD re-encodes valid JPEG dimensions');
}

// 4. Fair-share interleaving test
$slides = [
    ['photo_id' => 'a1', 'visitor_id' => 'vA'],
    ['photo_id' => 'a2', 'visitor_id' => 'vA'],
    ['photo_id' => 'a3', 'visitor_id' => 'vA'],
    ['photo_id' => 'b1', 'visitor_id' => 'vB'],
    ['photo_id' => 'b2', 'visitor_id' => 'vB'],
];
$ordered = array_column(interleave_slides_by_visitor($slides), 'photo_id');
assert_true($ordered === ['a1', 'b1', 'a2', 'b2', 'a3'], 'Interleaves concurrent visitor slides round-robin');

// 5. Optional Live MySQL DB integration test
if (in_array('--with-db', $argv ?? [], true)) {
    $config = require $baseDir . '/config/config.php';
    require_once $baseDir . '/config/database.php';
    require_once $baseDir . '/includes/repository.php';

    $pdo = get_pdo($config);
    $repo = new SlideRepository($pdo, $config);

    $testEmail = 'test_' . bin2hex(random_bytes(4)) . '@example.com';
    $first = $repo->recordVisitAndPhotos(
        'Test Visitor',
        $testEmail,
        null,
        null,
        [[
            'stored_filename' => bin2hex(random_bytes(16)) . '.jpg',
            'original_filename' => 'first.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 200,
            'height' => 150,
        ]],
        '127.0.0.1',
        'PHPTest/1.0'
    );
    assert_true($first['visit_number'] === 1 && $first['is_returning'] === false, 'DB: Creates first visitor');

    $second = $repo->recordVisitAndPhotos(
        'Test Visitor',
        $testEmail,
        null,
        null,
        [[
            'stored_filename' => bin2hex(random_bytes(16)) . '.jpg',
            'original_filename' => 'second.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 200,
            'height' => 150,
        ]],
        '127.0.0.1',
        'PHPTest/1.0'
    );
    assert_true(
        $second['visit_number'] === 2 &&
        $second['is_returning'] === true &&
        count($second['previous_photos_queued']) === 1,
        'DB: Recognizes returning visitor and queues previous photo'
    );

    $removed = $repo->revokeVisitorConsent($second['visitor_token'], '127.0.0.1', 'PHPTest/1.0');
    assert_true(count($removed) === 2, 'DB: Revokes consent and deletes all visitor photos');

    // Clean up test visitor row
    $pdo->prepare('DELETE FROM visitors WHERE id = ?')->execute([$second['visitor_id']]);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
