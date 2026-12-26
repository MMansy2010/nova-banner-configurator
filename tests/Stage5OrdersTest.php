<?php
/**
 * NOVA Banner Configurator - Stage 5 Step 3D: Order Management Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/Stage5OrdersTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once SRC_PATH . '/Repositories/OrderRepository.php';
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

$testUsername = 'ord_admin_' . bin2hex(random_bytes(4));
$testEmail = $testUsername . '@example.com';
$testPassword = 'OrdTestPassword!99';
$pdo->prepare('INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 1)')
    ->execute([':u' => $testUsername, ':e' => $testEmail, ':h' => password_hash($testPassword, PASSWORD_DEFAULT)]);
$testAdminId = (int) $pdo->lastInsertId();

$nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8098 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$cookieJar = tempnam(sys_get_temp_dir(), 'nova_ord_cookie_');
$createdOrderIds = [];
$createdFiles = [];

function ordHttp(string $url, string $method = 'GET', ?array $form = null, ?string $cookieFile = null): array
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

    return ['status' => $status, 'headers' => $headers, 'body' => $body, 'location' => $location];
}

function getOrdCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

try {
    // 1. Unauthenticated access -> 302 redirect
    $rUnauthOrders = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'GET', null, $cookieJar);
    $rUnauthDl = ordHttp('http://127.0.0.1:8098/admin/download-file.php?id=1', 'GET', null, $cookieJar);
    check(
        $rUnauthOrders['status'] === 302 && str_contains($rUnauthOrders['location'], 'login.php')
        && $rUnauthDl['status'] === 302 && str_contains($rUnauthDl['location'], 'login.php'),
        '1. Unauthenticated access to /admin/orders.php and /admin/download-file.php redirects (302) to login.php'
    );

    // Log in
    $rLoginGet = ordHttp('http://127.0.0.1:8098/admin/login.php', 'GET', null, $cookieJar);
    $loginCsrf = getOrdCsrf($rLoginGet['body']);
    ordHttp('http://127.0.0.1:8098/admin/login.php', 'POST', [
        'csrf_token' => $loginCsrf,
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);

    // Insert 17 test orders (for pagination, search, status filter, transitions, XSS, and file download)
    $ins = $pdo->prepare(
        'INSERT INTO orders (
            order_number, customer_name, customer_email, customer_phone,
            width_inches, height_inches, width_meters, height_meters, area_sqm, perimeter_m,
            quantity, material_id, material_name_snapshot, material_rate_sqm_snapshot,
            unit_material_price, unit_finishing_price, unit_price, total_price, currency_code, notes, status
        ) VALUES (
            :num, :name, :email, "555-0188",
            72.00, 36.00, 1.8288, 0.9144, 1.6723, 5.4864,
            2, 1, "13oz Frontlit Vinyl", 22.00,
            36.79, 8.00, 44.79, 89.58, "USD", :notes, :status
        )'
    );

    $primaryNum = 'NV-ORDTEST1';
    $ins->execute([
        ':num'    => $primaryNum,
        ':name'   => 'Primary Search Buyer',
        ':email'  => 'primary@example.com',
        ':notes'  => 'Leave at front desk',
        ':status' => 'pending',
    ]);
    $primaryOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $primaryOrderId;

    $pdo->prepare(
        'INSERT INTO order_finishing_options (
            order_id, finishing_option_id, option_name_snapshot, pricing_type_snapshot,
            price_value_snapshot, unit_calculated_fee, total_calculated_fee
        ) VALUES (:oid, 3, "Brass Grommets", "flat", 8.00, 8.00, 16.00)'
    )->execute([':oid' => $primaryOrderId]);

    // Store a real PNG in UPLOAD_PATH and a traversal-path file row
    if (!is_dir(UPLOAD_PATH)) {
        mkdir(UPLOAD_PATH, 0750, true);
    }
    $validPngBytes = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
    );
    $storedPngName = bin2hex(random_bytes(8)) . '.png';
    $storedPngPath = realpath(UPLOAD_PATH) . DIRECTORY_SEPARATOR . $storedPngName;
    file_put_contents($storedPngPath, $validPngBytes);
    $createdFiles[] = $storedPngPath;

    $pdo->prepare(
        'INSERT INTO order_files (order_id, original_name, stored_name, mime_type, file_size, storage_path)
         VALUES (:oid, "my-artwork.png", :sn, "image/png", :sz, :sp)'
    )->execute([
        ':oid' => $primaryOrderId,
        ':sn'  => $storedPngName,
        ':sz'  => strlen($validPngBytes),
        ':sp'  => $storedPngPath,
    ]);
    $validFileId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO order_files (order_id, original_name, stored_name, mime_type, file_size, storage_path)
         VALUES (:oid, "etc_passwd", "bad", "image/png", 10, :sp)'
    )->execute([
        ':oid' => $primaryOrderId,
        ':sp'  => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php',
    ]);
    $traversalFileId = (int) $pdo->lastInsertId();

    // Cancelled order + XSS order + 14 filler orders (total 17)
    $ins->execute([
        ':num'    => 'NV-CANCEL1',
        ':name'   => 'Cancelled Buyer',
        ':email'  => 'cancel@example.com',
        ':notes'  => null,
        ':status' => 'cancelled',
    ]);
    $cancelledOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $cancelledOrderId;

    $ins->execute([
        ':num'    => 'NV-XSSTEST',
        ':name'   => '<script>alert("xss_name")</script>',
        ':email'  => 'xss@example.com',
        ':notes'  => '<img src=x onerror=alert(1)>',
        ':status' => 'in_production',
    ]);
    $xssOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $xssOrderId;

    for ($i = 1; $i <= 14; $i++) {
        $ins->execute([
            ':num'    => 'NV-PAGE' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            ':name'   => "Pagination Buyer {$i}",
            ':email'  => "p{$i}@example.com",
            ':notes'  => null,
            ':status' => 'pending',
        ]);
        $createdOrderIds[] = (int) $pdo->lastInsertId();
    }

    // 2. Pagination check (Page 1 & Page 2)
    $rPage1 = ordHttp('http://127.0.0.1:8098/admin/orders.php?page=1', 'GET', null, $cookieJar);
    $rPage2 = ordHttp('http://127.0.0.1:8098/admin/orders.php?page=2', 'GET', null, $cookieJar);
    $csrf = getOrdCsrf($rPage1['body']);
    check(
        $rPage1['status'] === 200
        && str_contains($rPage1['body'], 'Page 1 of')
        && $rPage2['status'] === 200
        && str_contains($rPage2['body'], 'Page 2 of'),
        '2. Pagination renders Page 1 and Page 2 across >= 17 orders'
    );

    // 3. Search by order_number & customer_name
    $rSearchNum = ordHttp('http://127.0.0.1:8098/admin/orders.php?q=' . urlencode($primaryNum), 'GET', null, $cookieJar);
    $rSearchName = ordHttp('http://127.0.0.1:8098/admin/orders.php?q=' . urlencode('Primary Search Buyer'), 'GET', null, $cookieJar);
    check(
        str_contains($rSearchNum['body'], $primaryNum)
        && !str_contains($rSearchNum['body'], 'NV-CANCEL1')
        && str_contains($rSearchName['body'], $primaryNum),
        '3. Search filters accurately by order_number and customer_name'
    );

    // 4. Status filtering
    $rStatusFilter = ordHttp('http://127.0.0.1:8098/admin/orders.php?status=cancelled', 'GET', null, $cookieJar);
    check(
        str_contains($rStatusFilter['body'], 'NV-CANCEL1')
        && !str_contains($rStatusFilter['body'], $primaryNum),
        '4. Status filter displays matching cancelled orders only'
    );

    // 5. XSS escaping in list & detail view
    $rXssDetail = ordHttp("http://127.0.0.1:8098/admin/orders.php?view={$xssOrderId}", 'GET', null, $cookieJar);
    check(
        !str_contains($rXssDetail['body'], '<script>alert("xss_name")</script>')
        && str_contains($rXssDetail['body'], '&lt;script&gt;alert(&quot;xss_name&quot;)&lt;/script&gt;')
        && !str_contains($rXssDetail['body'], '<img src=x onerror=alert(1)>')
        && str_contains($rXssDetail['body'], '&lt;img src=x onerror=alert(1)&gt;'),
        '5. XSS payloads in customer_name and notes are HTML-escaped'
    );

    // 6. Order detail view + CSRF check + preserved filter query params on Back link
    $rDetail = ordHttp("http://127.0.0.1:8098/admin/orders.php?view={$primaryOrderId}&q=Primary&status=pending&page=1", 'GET', null, $cookieJar);
    $detailCsrf = getOrdCsrf($rDetail['body']);
    check(
        $rDetail['status'] === 200
        && str_contains($rDetail['body'], 'primary@example.com')
        && str_contains($rDetail['body'], 'Brass Grommets')
        && str_contains($rDetail['body'], 'Leave at front desk')
        && str_contains($rDetail['body'], 'my-artwork.png')
        && str_contains($rDetail['body'], './orders.php?q=Primary&amp;status=pending'),
        '6. Order detail view displays contact info, snapshots, artwork link, and preserves filter params on Back link'
    );

    $rBadCsrf = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'POST', [
        'csrf_token' => 'bad_csrf',
        'action'     => 'update_status',
        'order_id'   => (string) $primaryOrderId,
        'new_status' => 'confirmed',
    ], $cookieJar);
    check($rBadCsrf['status'] === 403, '7. Invalid CSRF on status update rejected with HTTP 403');

    // 8. Valid status transitions (pending -> confirmed -> in_production -> completed)
    $rT1 = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'POST', [
        'csrf_token' => $detailCsrf,
        'action'     => 'update_status',
        'order_id'   => (string) $primaryOrderId,
        'new_status' => 'confirmed',
    ], $cookieJar);
    $rT2 = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'POST', [
        'csrf_token' => $detailCsrf,
        'action'     => 'update_status',
        'order_id'   => (string) $primaryOrderId,
        'new_status' => 'in_production',
    ], $cookieJar);
    $rT3 = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'POST', [
        'csrf_token' => $detailCsrf,
        'action'     => 'update_status',
        'order_id'   => (string) $primaryOrderId,
        'new_status' => 'completed',
    ], $cookieJar);
    $finalStatus = $pdo->query("SELECT status FROM orders WHERE id = {$primaryOrderId}")->fetchColumn();
    check(
        $rT1['status'] === 302 && $rT2['status'] === 302 && $rT3['status'] === 302 && $finalStatus === 'completed',
        '8. Valid status transitions (pending -> confirmed -> in_production -> completed) succeed via PRG'
    );

    // 9. Invalid status transitions (completed -> pending, cancelled -> confirmed) -> 422
    $rInvalidT1 = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'POST', [
        'csrf_token' => $detailCsrf,
        'action'     => 'update_status',
        'order_id'   => (string) $primaryOrderId,
        'new_status' => 'pending',
    ], $cookieJar);
    $rInvalidT2 = ordHttp('http://127.0.0.1:8098/admin/orders.php', 'POST', [
        'csrf_token' => $detailCsrf,
        'action'     => 'update_status',
        'order_id'   => (string) $cancelledOrderId,
        'new_status' => 'confirmed',
    ], $cookieJar);
    $afterInvalidStatus = $pdo->query("SELECT status FROM orders WHERE id = {$primaryOrderId}")->fetchColumn();
    check(
        $rInvalidT1['status'] === 422 && $rInvalidT2['status'] === 422 && $afterInvalidStatus === 'completed',
        '9. Invalid status transitions return HTTP 422 and leave DB status unchanged'
    );

    // 10. Secure file download & path-containment check
    $rDlValid = ordHttp("http://127.0.0.1:8098/admin/download-file.php?id={$validFileId}", 'GET', null, $cookieJar);
    $rDlTraversal = ordHttp("http://127.0.0.1:8098/admin/download-file.php?id={$traversalFileId}", 'GET', null, $cookieJar);
    check(
        $rDlValid['status'] === 200
        && str_contains($rDlValid['headers'], 'Content-Disposition: attachment; filename="my-artwork.png"')
        && str_contains($rDlValid['headers'], 'X-Content-Type-Options: nosniff')
        && $rDlValid['body'] === $validPngBytes
        && $rDlTraversal['status'] === 404,
        '10. Secure file download streams valid file with attachment headers and blocks outside-UPLOAD_PATH files (404)'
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
    foreach ($createdFiles as $fp) {
        @unlink($fp);
    }
    $pdo->prepare('DELETE FROM admin_users WHERE id = :id')->execute([':id' => $testAdminId]);
    (new LoginRateLimiter())->clear(LoginRateLimiter::buildKey('127.0.0.1', $testUsername));
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
