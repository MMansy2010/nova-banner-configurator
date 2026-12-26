<?php
/**
 * NOVA Banner Configurator - Stage 5 Step 2: Admin Dashboard Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/Stage5DashboardTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once SRC_PATH . '/Repositories/DashboardRepository.php';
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
$dashboardRepo = new DashboardRepository($pdo);

$testUsername = 'dash_admin_' . bin2hex(random_bytes(4));
$testEmail = $testUsername . '@example.com';
$testPassword = 'DashTestPassword!99';
$pdo->prepare('INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 1)')
    ->execute([':u' => $testUsername, ':e' => $testEmail, ':h' => password_hash($testPassword, PASSWORD_DEFAULT)]);
$testAdminId = (int) $pdo->lastInsertId();

$nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8094 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$cookieJar = tempnam(sys_get_temp_dir(), 'nova_dash_cookie_');
$createdOrderIds = [];

function dashHttp(string $url, string $method = 'GET', ?array $form = null, ?string $cookieFile = null): array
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

try {
    // 1. Unauthenticated access -> 302 redirect to login.php
    $rUnauth = dashHttp('http://127.0.0.1:8094/admin/index.php', 'GET', null, $cookieJar);
    check(
        $rUnauth['status'] === 302 && str_contains($rUnauth['location'], 'login.php'),
        '1. Unauthenticated GET /admin/index.php redirects (302) to login.php'
    );

    // Log in
    $rLoginGet = dashHttp('http://127.0.0.1:8094/admin/login.php', 'GET', null, $cookieJar);
    preg_match('/name="csrf_token"\s+value="([^"]+)"/', $rLoginGet['body'], $m);
    $csrf = html_entity_decode($m[1] ?? '', ENT_QUOTES, 'UTF-8');

    $rLoginPost = dashHttp('http://127.0.0.1:8094/admin/login.php', 'POST', [
        'csrf_token' => $csrf,
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);
    check($rLoginPost['status'] === 302, '2. Admin login succeeds');

    // 2. Empty state test (if orders table is currently empty)
    $existingCount = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    if ($existingCount === 0) {
        $rEmpty = dashHttp('http://127.0.0.1:8094/admin/index.php', 'GET', null, $cookieJar);
        check(
            $rEmpty['status'] === 200
            && str_contains($rEmpty['body'], 'No orders yet')
            && str_contains($rEmpty['body'], '$0.00'),
            '3. Dashboard handles empty orders table gracefully'
        );
    } else {
        check(true, '3. Orders table non-empty; skipping empty-table assertion');
    }

    // 3. Insert sample orders across statuses and verify DashboardRepository + HTML against direct SQL
    $sampleOrders = [
        ['NV-DASH001', 'Alice Pending', '13oz Frontlit Vinyl', 50.00, 'pending'],
        ['NV-DASH002', 'Bob InProd', '18oz Heavy-Duty Vinyl', 120.50, 'in_production'],
        ['NV-DASH003', 'Carol Done', '8oz Perforated Mesh Vinyl', 80.25, 'completed'],
        ['NV-DASH004', 'Dave Cancelled', '13oz Frontlit Vinyl', 999.00, 'cancelled'],
    ];

    $ins = $pdo->prepare(
        'INSERT INTO orders (
            order_number, customer_name, customer_email, customer_phone,
            width_inches, height_inches, width_meters, height_meters, area_sqm, perimeter_m,
            quantity, material_id, material_name_snapshot, material_rate_sqm_snapshot,
            unit_material_price, unit_finishing_price, unit_price, total_price, currency_code, status
        ) VALUES (
            :num, :name, :email, :phone,
            72.00, 36.00, 1.8288, 0.9144, 1.6723, 5.4864,
            1, 1, :mat, 22.00,
            :total, 0.00, :total2, :total3, "USD", :status
        )'
    );

    foreach ($sampleOrders as [$num, $name, $mat, $total, $status]) {
        $ins->execute([
            ':num'    => $num,
            ':name'   => $name,
            ':email'  => strtolower(str_replace(' ', '', $name)) . '@example.com',
            ':phone'  => '555-0100',
            ':mat'    => $mat,
            ':total'  => $total,
            ':total2' => $total,
            ':total3' => $total,
            ':status' => $status,
        ]);
        $createdOrderIds[] = (int) $pdo->lastInsertId();
    }

    // Direct SQL verification
    $sqlRow = $pdo->query(
        "SELECT
            COUNT(*) AS total_orders,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_orders,
            SUM(CASE WHEN status IN ('confirmed', 'in_production') THEN 1 ELSE 0 END) AS in_progress_orders,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_orders,
            COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_price ELSE 0 END), 0) AS total_revenue
         FROM orders"
    )->fetch();

    $repoStats = $dashboardRepo->getSummaryStats();
    check(
        $repoStats['total_orders'] === (int) $sqlRow['total_orders']
        && $repoStats['pending_orders'] === (int) $sqlRow['pending_orders']
        && $repoStats['in_progress_orders'] === (int) $sqlRow['in_progress_orders']
        && $repoStats['completed_orders'] === (int) $sqlRow['completed_orders']
        && $repoStats['total_revenue'] === round((float) $sqlRow['total_revenue'], 2),
        '4. DashboardRepository::getSummaryStats() matches direct SQL totals (excluding cancelled from revenue)'
    );

    $expectedRevenueFormatted = '$' . number_format((float) $sqlRow['total_revenue'], 2);
    $rPopulated = dashHttp('http://127.0.0.1:8094/admin/index.php', 'GET', null, $cookieJar);
    check(
        $rPopulated['status'] === 200
        && str_contains($rPopulated['body'], 'NV-DASH001')
        && str_contains($rPopulated['body'], 'Bob InProd')
        && str_contains($rPopulated['body'], $expectedRevenueFormatted)
        && !str_contains($rPopulated['body'], 'alicepending@example.com'),
        "5. Authenticated dashboard renders recent orders, SQL-verified revenue ({$expectedRevenueFormatted}), and omits customer email"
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
    $pdo->prepare('DELETE FROM admin_users WHERE id = :id')->execute([':id' => $testAdminId]);
    (new LoginRateLimiter())->clear(LoginRateLimiter::buildKey('127.0.0.1', $testUsername));
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
