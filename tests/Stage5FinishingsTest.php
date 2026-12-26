<?php
/**
 * NOVA Banner Configurator - Stage 5 Step 3B: Finishing Options Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/Stage5FinishingsTest.php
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

$testUsername = 'fin_admin_' . bin2hex(random_bytes(4));
$testEmail = $testUsername . '@example.com';
$testPassword = 'FinTestPassword!99';
$pdo->prepare('INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 1)')
    ->execute([':u' => $testUsername, ':e' => $testEmail, ':h' => password_hash($testPassword, PASSWORD_DEFAULT)]);
$testAdminId = (int) $pdo->lastInsertId();

$nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8096 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$cookieJar = tempnam(sys_get_temp_dir(), 'nova_fin_cookie_');
$createdFinishingIds = [];
$createdOrderIds = [];

function finHttp(string $url, string $method = 'GET', ?array $form = null, ?string $cookieFile = null): array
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

function getFinCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

try {
    // 1. Unauthenticated access -> 302 redirect
    $rUnauth = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'GET', null, $cookieJar);
    check(
        $rUnauth['status'] === 302 && str_contains($rUnauth['location'], 'login.php'),
        '1. Unauthenticated GET /admin/finishings.php redirects (302) to login.php'
    );

    // Log in
    $rLoginGet = finHttp('http://127.0.0.1:8096/admin/login.php', 'GET', null, $cookieJar);
    $loginCsrf = getFinCsrf($rLoginGet['body']);
    finHttp('http://127.0.0.1:8096/admin/login.php', 'POST', [
        'csrf_token' => $loginCsrf,
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);

    $rList = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'GET', null, $cookieJar);
    $csrf = getFinCsrf($rList['body']);
    check($rList['status'] === 200 && $csrf !== '', '2. Authenticated GET /admin/finishings.php loads with CSRF token');

    // 3. Invalid CSRF -> 403
    $rBadCsrf = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'POST', [
        'csrf_token'   => 'bad_csrf',
        'action'       => 'create',
        'name'         => 'Fail Option',
        'pricing_type' => 'flat',
        'price_value'  => '5.00',
    ], $cookieJar);
    check($rBadCsrf['status'] === 403, '3. Invalid CSRF on POST /admin/finishings.php rejected with HTTP 403');

    // 4. Validation errors (422) on invalid pricing_type and negative price
    $rInvalid = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'POST', [
        'csrf_token'   => $csrf,
        'action'       => 'create',
        'name'         => '',
        'pricing_type' => 'percentage_hack',
        'price_value'  => '-5',
    ], $cookieJar);
    check(
        $rInvalid['status'] === 422
        && str_contains($rInvalid['body'], 'Option name must be')
        && str_contains($rInvalid['body'], 'Pricing type must be')
        && str_contains($rInvalid['body'], 'Price value must be 0 or greater'),
        '4. Validation rejects empty name, invalid pricing_type, and negative price with HTTP 422'
    );

    // 5. Create new finishing option
    $testCode = 'wind_slits_' . bin2hex(random_bytes(3));
    $rCreate = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'POST', [
        'csrf_token'   => $csrf,
        'action'       => 'create',
        'name'         => 'Reinforced Wind Slits',
        'code'         => $testCode,
        'description'  => 'Half-moon wind slits for outdoor banners',
        'pricing_type' => 'per_sqm',
        'price_value'  => '5.50',
        'sort_order'   => '12',
        'is_active'    => '1',
    ], $cookieJar);
    check(
        $rCreate['status'] === 302 && str_contains($rCreate['location'], 'saved=created'),
        '5. Creating valid finishing option redirects (302) with saved=created'
    );

    $stmt = $pdo->prepare('SELECT id FROM finishing_options WHERE code = :code LIMIT 1');
    $stmt->execute([':code' => $testCode]);
    $newFinId = (int) $stmt->fetchColumn();
    $createdFinishingIds[] = $newFinId;
    check($newFinId > 0, '5b. Created finishing option persisted in MySQL');

    // Insert order + order_finishing_options snapshot referencing new option
    $pdo->prepare(
        'INSERT INTO orders (
            order_number, customer_name, customer_email, customer_phone,
            width_inches, height_inches, width_meters, height_meters, area_sqm, perimeter_m,
            quantity, material_id, material_name_snapshot, material_rate_sqm_snapshot,
            unit_material_price, unit_finishing_price, unit_price, total_price, currency_code, status
        ) VALUES (
            :num, "Fin Snap", "finsnap@example.com", "555-0199",
            72.00, 36.00, 1.8288, 0.9144, 1.6723, 5.4864,
            1, 1, "13oz Frontlit Vinyl", 22.00,
            36.79, 9.20, 45.99, 45.99, "USD", "pending"
        )'
    )->execute([':num' => 'NV-FIN' . strtoupper(bin2hex(random_bytes(3)))]);
    $snapOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $snapOrderId;

    $pdo->prepare(
        'INSERT INTO order_finishing_options (
            order_id, finishing_option_id, option_name_snapshot, pricing_type_snapshot,
            price_value_snapshot, unit_calculated_fee, total_calculated_fee
        ) VALUES (:oid, :fid, "Reinforced Wind Slits", "per_sqm", 5.50, 9.20, 9.20)'
    )->execute([':oid' => $snapOrderId, ':fid' => $newFinId]);

    // 6. Edit finishing option & verify snapshot preserved
    $rUpdate = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'POST', [
        'csrf_token'   => $csrf,
        'action'       => 'update',
        'finishing_id' => (string) $newFinId,
        'name'         => 'Wind Slits Pro',
        'code'         => $testCode,
        'description'  => 'Updated wind slits',
        'pricing_type' => 'flat',
        'price_value'  => '25.00',
        'sort_order'   => '13',
        'is_active'    => '1',
    ], $cookieJar);
    check(
        $rUpdate['status'] === 302 && str_contains($rUpdate['location'], 'saved=updated'),
        '6. Editing finishing option redirects (302) with saved=updated'
    );

    $snapRow = $pdo->query(
        "SELECT option_name_snapshot, pricing_type_snapshot, price_value_snapshot
         FROM order_finishing_options WHERE order_id = {$snapOrderId} LIMIT 1"
    )->fetch();
    check(
        $snapRow['option_name_snapshot'] === 'Reinforced Wind Slits'
        && $snapRow['pricing_type_snapshot'] === 'per_sqm'
        && (float) $snapRow['price_value_snapshot'] === 5.50,
        '6b. Existing order finishing snapshot remains unchanged after editing option'
    );

    // 7. Deactivate option -> disappears from /api/config.php, visible in /admin/finishings.php
    $rDeactivate = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'POST', [
        'csrf_token'    => $csrf,
        'action'        => 'toggle_active',
        'finishing_id'  => (string) $newFinId,
        'target_active' => '0',
    ], $cookieJar);
    check($rDeactivate['status'] === 302, '7a. Deactivating finishing option succeeds');

    $rConfig = finHttp('http://127.0.0.1:8096/api/config.php', 'GET');
    $configJson = json_decode($rConfig['body'], true);
    $activeCodes = array_column($configJson['data']['finishing_options'] ?? [], 'code');
    $rAdminAfterDeact = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'GET', null, $cookieJar);
    check(
        !in_array($testCode, $activeCodes, true) && str_contains($rAdminAfterDeact['body'], 'Wind Slits Pro'),
        '7b. Inactive finishing option disappears from /api/config.php but stays listed in admin'
    );

    // 8. XSS escaping test
    $xssCode = 'xss_fin_' . bin2hex(random_bytes(3));
    finHttp('http://127.0.0.1:8096/admin/finishings.php', 'POST', [
        'csrf_token'   => $csrf,
        'action'       => 'create',
        'name'         => '<script>alert("xss")</script>',
        'code'         => $xssCode,
        'pricing_type' => 'flat',
        'price_value'  => '10.00',
        'sort_order'   => '99',
        'is_active'    => '1',
    ], $cookieJar);
    $xssStmt = $pdo->prepare('SELECT id FROM finishing_options WHERE code = :code LIMIT 1');
    $xssStmt->execute([':code' => $xssCode]);
    $xssId = (int) $xssStmt->fetchColumn();
    if ($xssId > 0) {
        $createdFinishingIds[] = $xssId;
    }

    $rXssList = finHttp('http://127.0.0.1:8096/admin/finishings.php', 'GET', null, $cookieJar);
    check(
        !str_contains($rXssList['body'], '<script>alert("xss")</script>')
        && str_contains($rXssList['body'], '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;'),
        '8. XSS payloads in finishing option name are HTML-escaped in admin table'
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
    foreach ($createdFinishingIds as $fid) {
        $pdo->prepare('DELETE FROM finishing_options WHERE id = :id')->execute([':id' => $fid]);
    }
    $pdo->prepare('DELETE FROM admin_users WHERE id = :id')->execute([':id' => $testAdminId]);
    (new LoginRateLimiter())->clear(LoginRateLimiter::buildKey('127.0.0.1', $testUsername));
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
