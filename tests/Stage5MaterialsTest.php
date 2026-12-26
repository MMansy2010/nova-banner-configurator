<?php
/**
 * NOVA Banner Configurator - Stage 5 Step 3A: Materials Management Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/Stage5MaterialsTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once SRC_PATH . '/LoginRateLimiter.php';

$passed = 0;
$failed = 0;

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

$testUsername = 'mat_admin_' . bin2hex(random_bytes(4));
$testEmail = $testUsername . '@example.com';
$testPassword = 'MatTestPassword!99';
$pdo->prepare('INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 1)')
    ->execute([':u' => $testUsername, ':e' => $testEmail, ':h' => password_hash($testPassword, PASSWORD_DEFAULT)]);
$testAdminId = (int) $pdo->lastInsertId();

$nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8095 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$cookieJar = tempnam(sys_get_temp_dir(), 'nova_mat_cookie_');
$createdMaterialIds = [];
$createdOrderIds = [];

function matHttp(string $url, string $method = 'GET', ?array $form = null, ?string $cookieFile = null): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if ($form !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $location = '';
    if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
        $location = trim($m[1]);
    }

    return ['status' => $status, 'body' => $body, 'location' => $location];
}

function getCsrfFromHtml(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

try {
    // 1. Unauthenticated access -> 302 redirect to login.php
    $rUnauth = matHttp('http://127.0.0.1:8095/admin/materials.php', 'GET', null, $cookieJar);
    check(
        $rUnauth['status'] === 302 && str_contains($rUnauth['location'], 'login.php'),
        '1. Unauthenticated GET /admin/materials.php redirects (302) to login.php'
    );

    // Log in
    $rLoginGet = matHttp('http://127.0.0.1:8095/admin/login.php', 'GET', null, $cookieJar);
    $loginCsrf = getCsrfFromHtml($rLoginGet['body']);
    matHttp('http://127.0.0.1:8095/admin/login.php', 'POST', [
        'csrf_token' => $loginCsrf,
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);

    $rList = matHttp('http://127.0.0.1:8095/admin/materials.php', 'GET', null, $cookieJar);
    $csrf = getCsrfFromHtml($rList['body']);
    check($rList['status'] === 200 && $csrf !== '', '2. Authenticated GET /admin/materials.php loads with CSRF token');

    // 3. Invalid CSRF rejected with 403
    $rBadCsrf = matHttp('http://127.0.0.1:8095/admin/materials.php', 'POST', [
        'csrf_token'    => 'invalid_token',
        'action'        => 'create',
        'name'          => 'Should Fail',
        'price_per_sqm' => '25.00',
    ], $cookieJar);
    check($rBadCsrf['status'] === 403, '3. Invalid CSRF on POST /admin/materials.php rejected with HTTP 403');

    // 4. Validation errors (422) on invalid input
    $rInvalid = matHttp('http://127.0.0.1:8095/admin/materials.php', 'POST', [
        'csrf_token'    => $csrf,
        'action'        => 'create',
        'name'          => '',
        'price_per_sqm' => '-10',
        'min_price'     => '-1',
    ], $cookieJar);
    check(
        $rInvalid['status'] === 422
        && str_contains($rInvalid['body'], 'Material name must be')
        && str_contains($rInvalid['body'], 'Price per m² must be a positive number'),
        '4. Validation rejects empty name and negative price with HTTP 422'
    );

    // 5. Create new material
    $testSlug = 'test-backlit-' . bin2hex(random_bytes(3));
    $rCreate = matHttp('http://127.0.0.1:8095/admin/materials.php', 'POST', [
        'csrf_token'    => $csrf,
        'action'        => 'create',
        'name'          => 'Test Backlit Film',
        'slug'          => $testSlug,
        'description'   => 'Translucent backlit film',
        'price_per_sqm' => '45.00',
        'min_price'     => '25.00',
        'sort_order'    => '10',
        'is_active'     => '1',
    ], $cookieJar);
    check(
        $rCreate['status'] === 302 && str_contains($rCreate['location'], 'saved=created'),
        '5. Creating valid material redirects (302) with saved=created'
    );

    $stmt = $pdo->prepare('SELECT id FROM materials WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $testSlug]);
    $newMatId = (int) $stmt->fetchColumn();
    $createdMaterialIds[] = $newMatId;
    check($newMatId > 0, '5b. Created material persisted in MySQL');

    // Insert an order referencing the new material to verify snapshot preservation
    $pdo->prepare(
        'INSERT INTO orders (
            order_number, customer_name, customer_email, customer_phone,
            width_inches, height_inches, width_meters, height_meters, area_sqm, perimeter_m,
            quantity, material_id, material_name_snapshot, material_rate_sqm_snapshot,
            unit_material_price, unit_finishing_price, unit_price, total_price, currency_code, status
        ) VALUES (
            :num, "Snapshot Test", "snap@example.com", "555-0199",
            72.00, 36.00, 1.8288, 0.9144, 1.6723, 5.4864,
            1, :mat_id, "Test Backlit Film", 45.00,
            75.25, 0.00, 75.25, 75.25, "USD", "pending"
        )'
    )->execute([
        ':num'    => 'NV-SNAP' . strtoupper(bin2hex(random_bytes(3))),
        ':mat_id' => $newMatId,
    ]);
    $snapOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $snapOrderId;

    // 6. Edit material name & rate, then verify order snapshot is untouched
    $rUpdate = matHttp('http://127.0.0.1:8095/admin/materials.php', 'POST', [
        'csrf_token'    => $csrf,
        'action'        => 'update',
        'material_id'   => (string) $newMatId,
        'name'          => 'Updated Backlit Pro',
        'slug'          => $testSlug,
        'description'   => 'Updated description',
        'price_per_sqm' => '99.00',
        'min_price'     => '30.00',
        'sort_order'    => '11',
        'is_active'     => '1',
    ], $cookieJar);
    check(
        $rUpdate['status'] === 302 && str_contains($rUpdate['location'], 'saved=updated'),
        '6. Editing material redirects (302) with saved=updated'
    );

    $snapRow = $pdo->query("SELECT material_name_snapshot, material_rate_sqm_snapshot, total_price FROM orders WHERE id = {$snapOrderId}")->fetch();
    check(
        $snapRow['material_name_snapshot'] === 'Test Backlit Film'
        && (float) $snapRow['material_rate_sqm_snapshot'] === 45.00
        && (float) $snapRow['total_price'] === 75.25,
        '6b. Existing order historical snapshots remain unchanged after editing material'
    );

    // 7. Deactivate material -> disappears from /api/config.php, still visible in /admin/materials.php
    $rDeactivate = matHttp('http://127.0.0.1:8095/admin/materials.php', 'POST', [
        'csrf_token'    => $csrf,
        'action'        => 'toggle_active',
        'material_id'   => (string) $newMatId,
        'target_active' => '0',
    ], $cookieJar);
    check($rDeactivate['status'] === 302, '7a. Deactivating material succeeds');

    $rConfig = matHttp('http://127.0.0.1:8095/api/config.php', 'GET');
    $configJson = json_decode($rConfig['body'], true);
    $activeSlugs = array_column($configJson['data']['materials'] ?? [], 'slug');
    $rAdminAfterDeact = matHttp('http://127.0.0.1:8095/admin/materials.php', 'GET', null, $cookieJar);
    check(
        !in_array($testSlug, $activeSlugs, true) && str_contains($rAdminAfterDeact['body'], 'Updated Backlit Pro'),
        '7b. Inactive material disappears from customer /api/config.php but stays listed in admin'
    );

    // 8. XSS escaping test
    $xssSlug = 'xss-mat-' . bin2hex(random_bytes(3));
    matHttp('http://127.0.0.1:8095/admin/materials.php', 'POST', [
        'csrf_token'    => $csrf,
        'action'        => 'create',
        'name'          => '<script>alert(1)</script>',
        'slug'          => $xssSlug,
        'description'   => '<img src=x onerror=alert(2)>',
        'price_per_sqm' => '19.50',
        'min_price'     => '0',
        'sort_order'    => '99',
        'is_active'     => '1',
    ], $cookieJar);
    $xssStmt = $pdo->prepare('SELECT id FROM materials WHERE slug = :slug LIMIT 1');
    $xssStmt->execute([':slug' => $xssSlug]);
    $xssId = (int) $xssStmt->fetchColumn();
    if ($xssId > 0) {
        $createdMaterialIds[] = $xssId;
    }

    $rXssList = matHttp('http://127.0.0.1:8095/admin/materials.php', 'GET', null, $cookieJar);
    check(
        !str_contains($rXssList['body'], '<script>alert(1)</script>')
        && str_contains($rXssList['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'),
        '8. XSS payloads in material name are HTML-escaped in admin table'
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($cookieJar);
    foreach ($createdOrderIds as $oid) {
        $pdo->prepare('DELETE FROM orders WHERE id = :id')->execute([':id' => $oid]);
    }
    foreach ($createdMaterialIds as $mid) {
        $pdo->prepare('DELETE FROM materials WHERE id = :id')->execute([':id' => $mid]);
    }
    $pdo->prepare('DELETE FROM admin_users WHERE id = :id')->execute([':id' => $testAdminId]);
    (new LoginRateLimiter())->clear(LoginRateLimiter::buildKey('127.0.0.1', $testUsername));
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
