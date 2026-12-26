<?php
/**
 * NOVA Banner Configurator - Stage 4 Security & Order Submission Test Suite
 *
 * Tests FileUploader, OrderService, OrderRepository transaction rollback,
 * and live HTTP POST /api/orders.php (CSRF, idempotency, validation, price tampering).
 *
 * Run with: C:\xampp\php\php.exe tests/Stage4OrderTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once SRC_PATH . '/OrderService.php';

$passed = 0;
$failed = 0;
$createdOrderIds = [];
$createdFiles = [];

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
    }
}

$pdo = Database::getConnection();
$settingsRepo = new SettingsRepository($pdo);
$materialRepo = new MaterialRepository($pdo);
$finishingRepo = new FinishingRepository($pdo);
$pricingEngine = new PricingEngine($settingsRepo, $materialRepo, $finishingRepo);
$fileUploader = new FileUploader($settingsRepo);
$orderRepo = new OrderRepository($pdo);
$orderService = new OrderService($pricingEngine, $fileUploader, $orderRepo);

// ---------------------------------------------------------------------------
// A. FileUploader Unit & Security Tests (real temporary files + Fileinfo)
// ---------------------------------------------------------------------------
$tmpDir = sys_get_temp_dir();

// Create a minimal valid 1x1 PNG file
$validPngBytes = base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
);
$validPngPath = tempnam($tmpDir, 'nova_png_');
file_put_contents($validPngPath, $validPngBytes);

$fakePngPath = tempnam($tmpDir, 'nova_fake_');
file_put_contents($fakePngPath, '<?php echo "pwned"; ?>');

// 8. Invalid file extension & double-extension trick
$extRejected = false;
try {
    $fileUploader->upload([
        'name'     => 'shell.php.jpg',
        'type'     => 'image/jpeg',
        'tmp_name' => $validPngPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($validPngBytes),
    ], static fn (string $s, string $d): bool => copy($s, $d));
} catch (ValidationException $e) {
    $extRejected = isset($e->getErrors()['artwork']);
}
check($extRejected, '8a. Rejects double-extension executable filename (shell.php.jpg)');

$phpExtRejected = false;
try {
    $fileUploader->upload([
        'name'     => 'payload.php',
        'type'     => 'application/x-php',
        'tmp_name' => $fakePngPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => 22,
    ], static fn (string $s, string $d): bool => copy($s, $d));
} catch (ValidationException $e) {
    $phpExtRejected = isset($e->getErrors()['artwork']);
}
check($phpExtRejected, '8b. Rejects disallowed .php extension');

// 9. MIME mismatch (PHP content disguised as .png)
$mimeMismatchRejected = false;
try {
    $fileUploader->upload([
        'name'     => 'artwork.png',
        'type'     => 'image/png', // Fake browser MIME
        'tmp_name' => $fakePngPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => 22,
    ], static fn (string $s, string $d): bool => copy($s, $d));
} catch (ValidationException $e) {
    $mimeMismatchRejected = isset($e->getErrors()['artwork']);
}
check($mimeMismatchRejected, '9. Rejects MIME mismatch via Fileinfo inspection');

// 10. Oversized file
$oversizedRejected = false;
try {
    $fileUploader->upload([
        'name'     => 'huge.png',
        'type'     => 'image/png',
        'tmp_name' => $validPngPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => 30 * 1024 * 1024, // 30 MB > 25 MB limit
    ], static fn (string $s, string $d): bool => copy($s, $d));
} catch (ValidationException $e) {
    $oversizedRejected = isset($e->getErrors()['artwork']);
}
check($oversizedRejected, '10. Rejects oversized file (> 25 MB)');

// 2. Valid order with artwork (via OrderService + real DB)
$orderWithArt = $orderService->submitOrder(
    [
        'width_inches'   => 72,
        'height_inches'  => 36,
        'quantity'       => 1,
        'material_id'    => 1,
        'finishing_ids'  => [1, 3],
        'customer_name'  => 'Test Artwork Buyer',
        'customer_email' => 'artwork@example.com',
        'customer_phone' => '+1 555-010-2000',
        'notes'          => 'Stage 4 test with artwork',
    ],
    [
        'name'     => 'banner-art.png',
        'type'     => 'image/png',
        'tmp_name' => $validPngPath,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($validPngBytes),
    ],
    static fn (string $s, string $d): bool => copy($s, $d)
);
$createdOrderIds[] = $orderWithArt['order_id'];

$fileRowStmt = $pdo->prepare('SELECT stored_name, storage_path, mime_type FROM order_files WHERE order_id = :oid');
$fileRowStmt->execute([':oid' => $orderWithArt['order_id']]);
$fileRow = $fileRowStmt->fetch();
if ($fileRow) {
    $createdFiles[] = $fileRow['storage_path'];
}
check(
    $fileRow !== false
    && $fileRow['stored_name'] !== 'banner-art.png'
    && str_ends_with($fileRow['stored_name'], '.png')
    && is_file($fileRow['storage_path'])
    && !str_contains($fileRow['storage_path'], DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR),
    '2. Valid order with artwork stores cryptographic filename outside public/ and saves order_files row'
);

// 12. Database failure and transaction rollback (simulate FK failure inside transaction + file cleanup)
$countBefore = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$rollbackTriggered = false;
$orphanCleaned = false;
$badQuote = $pricingEngine->calculate([
    'width_inches'  => 48,
    'height_inches' => 24,
    'quantity'      => 1,
    'material_id'   => 1,
    'finishing_ids' => [],
]);
// Inject an invalid finishing_option_id to force FK constraint failure after orders INSERT
$badQuote['finishing_options'][] = [
    'id'                   => 999999,
    'name'                 => 'Nonexistent',
    'pricing_type'         => 'flat',
    'price_value'          => 5.00,
    'unit_calculated_fee'  => 5.00,
    'total_calculated_fee' => 5.00,
];
$uploadedTempMeta = $fileUploader->upload([
    'name'     => 'rollback-test.png',
    'type'     => 'image/png',
    'tmp_name' => $validPngPath,
    'error'    => UPLOAD_ERR_OK,
    'size'     => strlen($validPngBytes),
], static fn (string $s, string $d): bool => copy($s, $d));

try {
    $orderRepo->createOrder([
        'customer_name'  => 'Rollback User',
        'customer_email' => 'rollback@example.com',
        'customer_phone' => '555-0199',
        'notes'          => null,
    ], $badQuote, $uploadedTempMeta);
} catch (Throwable $e) {
    $rollbackTriggered = true;
    $fileUploader->deleteStoredFile($uploadedTempMeta['storage_path']);
    $orphanCleaned = !is_file($uploadedTempMeta['storage_path']);
}
$countAfter = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
check(
    $rollbackTriggered && $countBefore === $countAfter && $orphanCleaned,
    '12. Database failure rolls back transaction (no partial order) and cleans up uploaded file'
);

@unlink($validPngPath);
@unlink($fakePngPath);

// ---------------------------------------------------------------------------
// B. Live HTTP Endpoint Tests (POST /api/orders.php via temporary PHP server)
// ---------------------------------------------------------------------------
$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8091 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$cookieJar = tempnam($tmpDir, 'nova_cookie_');

function httpRequest(string $url, string $method = 'GET', ?string $jsonBody = null, array $headers = [], ?string $cookieFile = null): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if ($jsonBody !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        $headers[] = 'Content-Type: application/json';
    }
    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => json_decode((string) $body, true)];
}

function httpMultipartRequest(string $url, array $fields, ?string $filePath, string $fileMime, string $fileName, array $headers = [], ?string $cookieFile = null): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if ($filePath !== null) {
        $fields['artwork'] = new CURLFile($filePath, $fileMime, $fileName);
    }
    curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => json_decode((string) $body, true)];
}

try {
    // Fetch CSRF token + session cookie
    $cfgResp = httpRequest('http://127.0.0.1:8091/api/config.php', 'GET', null, [], $cookieJar);
    $csrf = (string) ($cfgResp['body']['data']['csrf_token'] ?? '');
    check($cfgResp['status'] === 200 && $csrf !== '', 'HTTP Setup: GET /api/config.php returns CSRF token');

    // 1. Valid order without artwork
    $idem1 = 'test_idem_' . bin2hex(random_bytes(8));
    $validPayload = json_encode([
        'width_inches'   => 72,
        'height_inches'  => 36,
        'quantity'       => 2,
        'material_id'    => 1,
        'finishing_ids'  => [1, 3],
        'customer_name'  => 'Jordan Taylor',
        'customer_email' => 'jordan@example.com',
        'customer_phone' => '+1 (555) 234-5678',
        'notes'          => 'Deliver to loading dock',
    ]);
    $r1 = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', $validPayload, [
        "X-CSRF-Token: {$csrf}",
        "X-Idempotency-Key: {$idem1}",
    ], $cookieJar);
    if (isset($r1['body']['data']['order_id'])) {
        $createdOrderIds[] = (int) $r1['body']['data']['order_id'];
    }
    check(
        $r1['status'] === 201
        && ($r1['body']['success'] ?? false) === true
        && str_starts_with((string) ($r1['body']['data']['order_number'] ?? ''), 'NV-')
        && (float) ($r1['body']['data']['pricing']['total_price'] ?? 0) === 117.02,
        '1. HTTP Valid order without artwork returns 201 and authoritative total ($117.02)'
    );

    // 11. Duplicate submission with same idempotency key
    $rDup = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', $validPayload, [
        "X-CSRF-Token: {$csrf}",
        "X-Idempotency-Key: {$idem1}",
    ], $cookieJar);
    check(
        $rDup['status'] === 200
        && ($rDup['body']['idempotent'] ?? false) === true
        && ($rDup['body']['data']['order_number'] ?? '') === ($r1['body']['data']['order_number'] ?? 'mismatch'),
        '11. Duplicate submission returns cached 200 idempotent response without creating duplicate order'
    );

    // 3. Invalid email
    $rEmail = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', json_encode([
        'width_inches'   => 72,
        'height_inches'  => 36,
        'quantity'       => 1,
        'material_id'    => 1,
        'finishing_ids'  => [],
        'customer_name'  => 'Jordan',
        'customer_email' => 'not-an-email',
        'customer_phone' => '555-123-4567',
    ]), ["X-CSRF-Token: {$csrf}", 'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8))], $cookieJar);
    check($rEmail['status'] === 422 && isset($rEmail['body']['errors']['customer_email']), '3. Invalid email returns HTTP 422');

    // 4. Missing required customer fields
    $rMissing = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', json_encode([
        'width_inches'  => 72,
        'height_inches' => 36,
        'quantity'      => 1,
        'material_id'   => 1,
        'finishing_ids' => [],
    ]), ["X-CSRF-Token: {$csrf}", 'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8))], $cookieJar);
    check(
        $rMissing['status'] === 422
        && isset($rMissing['body']['errors']['customer_name'])
        && isset($rMissing['body']['errors']['customer_email'])
        && isset($rMissing['body']['errors']['customer_phone']),
        '4. Missing required customer fields returns HTTP 422'
    );

    // 5. Invalid material ID
    $rMat = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', json_encode([
        'width_inches'   => 72,
        'height_inches'  => 36,
        'quantity'       => 1,
        'material_id'    => 9999,
        'finishing_ids'  => [],
        'customer_name'  => 'Jordan',
        'customer_email' => 'jordan@example.com',
        'customer_phone' => '555-123-4567',
    ]), ["X-CSRF-Token: {$csrf}", 'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8))], $cookieJar);
    check($rMat['status'] === 422 && isset($rMat['body']['errors']['material_id']), '5. Invalid material ID returns HTTP 422');

    // 6. Invalid finishing ID
    $rFin = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', json_encode([
        'width_inches'   => 72,
        'height_inches'  => 36,
        'quantity'       => 1,
        'material_id'    => 1,
        'finishing_ids'  => [1, 9999],
        'customer_name'  => 'Jordan',
        'customer_email' => 'jordan@example.com',
        'customer_phone' => '555-123-4567',
    ]), ["X-CSRF-Token: {$csrf}", 'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8))], $cookieJar);
    check($rFin['status'] === 422 && isset($rFin['body']['errors']['finishing_ids']), '6. Invalid finishing ID returns HTTP 422');

    // 7. Invalid dimensions
    $rDim = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', json_encode([
        'width_inches'   => 2,
        'height_inches'  => 500,
        'quantity'       => 1,
        'material_id'    => 1,
        'finishing_ids'  => [],
        'customer_name'  => 'Jordan',
        'customer_email' => 'jordan@example.com',
        'customer_phone' => '555-123-4567',
    ]), ["X-CSRF-Token: {$csrf}", 'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8))], $cookieJar);
    check(
        $rDim['status'] === 422
        && isset($rDim['body']['errors']['width_inches'])
        && isset($rDim['body']['errors']['height_inches']),
        '7. Invalid dimensions return HTTP 422'
    );

    // 13. Price tampering from the browser
    $rTamper = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', json_encode([
        'width_inches'   => 72,
        'height_inches'  => 36,
        'quantity'       => 1,
        'material_id'    => 1,
        'finishing_ids'  => [3],
        'customer_name'  => 'Tamper Test',
        'customer_email' => 'tamper@example.com',
        'customer_phone' => '555-123-4567',
        'unit_price'     => 0.01,
        'total_price'    => 0.01,
    ]), ["X-CSRF-Token: {$csrf}", 'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8))], $cookieJar);
    if (isset($rTamper['body']['data']['order_id'])) {
        $createdOrderIds[] = (int) $rTamper['body']['data']['order_id'];
    }
    check(
        $rTamper['status'] === 201
        && (float) ($rTamper['body']['data']['pricing']['total_price'] ?? 0) === 44.79,
        '13. Price tampering ignored; server saves authoritative total ($44.79)'
    );

    // CSRF rejection check
    $rCsrf = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', $validPayload, [
        'X-CSRF-Token: invalid_token',
        'X-Idempotency-Key: test_idem_' . bin2hex(random_bytes(8)),
    ], $cookieJar);
    check($rCsrf['status'] === 403, 'CSRF protection rejects invalid token with HTTP 403');

    // Stage 4.1: Cross-session idempotent replay (new session cookie jar, same idempotency key + same payload)
    $cookieJar2 = tempnam($tmpDir, 'nova_cookie2_');
    $cfgResp2 = httpRequest('http://127.0.0.1:8091/api/config.php', 'GET', null, [], $cookieJar2);
    $csrf2 = (string) ($cfgResp2['body']['data']['csrf_token'] ?? '');
    $rCrossSession = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', $validPayload, [
        "X-CSRF-Token: {$csrf2}",
        "X-Idempotency-Key: {$idem1}",
    ], $cookieJar2);
    check(
        $rCrossSession['status'] === 200
        && ($rCrossSession['body']['idempotent'] ?? false) === true
        && ($rCrossSession['body']['data']['order_number'] ?? '') === ($r1['body']['data']['order_number'] ?? 'mismatch'),
        '14. Durable DB idempotency works across different sessions (HTTP 200)'
    );

    // Stage 4.1: Idempotency key reused with DIFFERENT payload -> HTTP 409 Conflict
    $differentPayload = json_encode([
        'width_inches'   => 96,
        'height_inches'  => 48,
        'quantity'       => 1,
        'material_id'    => 1,
        'finishing_ids'  => [],
        'customer_name'  => 'Jordan Taylor',
        'customer_email' => 'jordan@example.com',
        'customer_phone' => '+1 (555) 234-5678',
    ]);
    $rMismatch = httpRequest('http://127.0.0.1:8091/api/orders.php', 'POST', $differentPayload, [
        "X-CSRF-Token: {$csrf2}",
        "X-Idempotency-Key: {$idem1}",
    ], $cookieJar2);
    check($rMismatch['status'] === 409, '15. Reusing idempotency key with different payload returns HTTP 409 Conflict');
    @unlink($cookieJar2);

    // Stage 4.1: Real HTTP multipart/form-data upload (exercises real is_uploaded_file + move_uploaded_file)
    $realPngFile = tempnam($tmpDir, 'nova_real_png_') . '.png';
    file_put_contents($realPngFile, $validPngBytes);
    $idemMultipart = 'test_mp_' . bin2hex(random_bytes(8));
    $rMultipart = httpMultipartRequest(
        'http://127.0.0.1:8091/api/orders.php',
        [
            'csrf_token'      => $csrf,
            'idempotency_key' => $idemMultipart,
            'width_inches'    => '48',
            'height_inches'   => '24',
            'quantity'        => '1',
            'material_id'     => '1',
            'finishing_ids'   => '[3]',
            'customer_name'   => 'Multipart Buyer',
            'customer_email'  => 'multipart@example.com',
            'customer_phone'  => '+1 555-333-4444',
        ],
        $realPngFile,
        'image/png',
        'real-banner.png',
        [],
        $cookieJar
    );
    $mpOrderId = (int) ($rMultipart['body']['data']['order_id'] ?? 0);
    if ($mpOrderId > 0) {
        $createdOrderIds[] = $mpOrderId;
        $mpFileStmt = $pdo->prepare('SELECT stored_name, storage_path FROM order_files WHERE order_id = :oid');
        $mpFileStmt->execute([':oid' => $mpOrderId]);
        $mpFileRow = $mpFileStmt->fetch();
        if ($mpFileRow) {
            $createdFiles[] = $mpFileRow['storage_path'];
        }
    } else {
        $mpFileRow = false;
    }
    check(
        $rMultipart['status'] === 201
        && $mpFileRow !== false
        && is_file($mpFileRow['storage_path'])
        && !str_contains($mpFileRow['storage_path'], DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR),
        '16. Real HTTP multipart/form-data upload exercises move_uploaded_file() and stores file outside public/'
    );
    @unlink($realPngFile);

    // Stage 4.1: Real HTTP multipart/form-data MIME mismatch -> HTTP 422
    $fakeHttpPng = tempnam($tmpDir, 'nova_fake_http_') . '.png';
    file_put_contents($fakeHttpPng, '<?php echo "evil"; ?>');
    $rMpBadMime = httpMultipartRequest(
        'http://127.0.0.1:8091/api/orders.php',
        [
            'csrf_token'      => $csrf,
            'idempotency_key' => 'test_mp_bad_' . bin2hex(random_bytes(8)),
            'width_inches'    => '48',
            'height_inches'   => '24',
            'quantity'        => '1',
            'material_id'     => '1',
            'finishing_ids'   => '[]',
            'customer_name'   => 'Bad Mime',
            'customer_email'  => 'badmime@example.com',
            'customer_phone'  => '+1 555-333-4444',
        ],
        $fakeHttpPng,
        'image/png',
        'evil.png',
        [],
        $cookieJar
    );
    check(
        $rMpBadMime['status'] === 422 && isset($rMpBadMime['body']['errors']['artwork']),
        '17. Real HTTP multipart/form-data rejects MIME mismatch with HTTP 422'
    );
    @unlink($fakeHttpPng);

    // Stage 4.1: PHP post_max_size overflow -> HTTP 413 Payload Too Large
    $nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $descriptors413 = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
    $proc413 = proc_open('C:\xampp\php\php.exe -d post_max_size=2K -d display_errors=0 -S 127.0.0.1:8092 -t public', $descriptors413, $pipes413, dirname(__DIR__));
    usleep(700000);
    $r413 = httpRequest('http://127.0.0.1:8092/api/orders.php', 'POST', str_repeat('A', 4096));
    if (is_resource($proc413)) {
        proc_terminate($proc413);
        proc_close($proc413);
    }
    check(
        $r413['status'] === 413 && ($r413['body']['success'] ?? true) === false,
        '18. Request exceeding PHP post_max_size returns HTTP 413 Payload Too Large'
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($cookieJar);

    // Clean up test orders and test uploaded files so DB stays clean
    foreach ($createdOrderIds as $oid) {
        $del = $pdo->prepare('DELETE FROM orders WHERE id = :id');
        $del->execute([':id' => $oid]);
    }
    foreach ($createdFiles as $path) {
        @unlink($path);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
