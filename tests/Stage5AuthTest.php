<?php
/**
 * NOVA Banner Configurator - Stage 5 Step 1: Admin Authentication Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/Stage5AuthTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';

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
$testUsername = 'stage5_test_' . bin2hex(random_bytes(4));
$testEmail = $testUsername . '@example.com';
$testPassword = 'StrongTestPassword!99';
$testHash = password_hash($testPassword, PASSWORD_DEFAULT);

$insert = $pdo->prepare(
    'INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 1)'
);
$insert->execute([':u' => $testUsername, ':e' => $testEmail, ':h' => $testHash]);
$testAdminId = (int) $pdo->lastInsertId();

$nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8093 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$tmpDir = sys_get_temp_dir();
$cookieJar = tempnam($tmpDir, 'nova_auth_cookie_');

/**
 * @return array{status: int, headers: string, body: string, location: string}
 */
function httpCall(string $url, string $method = 'GET', ?array $form = null, ?string $cookieFile = null): array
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

function extractCsrfToken(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

function extractSessionIdFromCookieFile(string $cookieFile): string
{
    if (!is_file($cookieFile)) {
        return '';
    }
    $content = (string) file_get_contents($cookieFile);
    if (preg_match('/PHPSESSID\s+([^\s]+)/', $content, $m)) {
        return trim($m[1]);
    }
    return '';
}

try {
    // 1. Accessing protected admin page without auth -> 302 redirect to login.php
    $rUnauth = httpCall('http://127.0.0.1:8093/admin/index.php', 'GET', null, $cookieJar);
    check(
        $rUnauth['status'] === 302 && str_contains($rUnauth['location'], 'login.php'),
        '1. Unauthenticated access to /admin/index.php redirects (302) to login.php'
    );

    // Load login page to get CSRF token & pre-login session ID
    $rLoginGet = httpCall('http://127.0.0.1:8093/admin/login.php', 'GET', null, $cookieJar);
    $csrf = extractCsrfToken($rLoginGet['body']);
    $preLoginSessId = extractSessionIdFromCookieFile($cookieJar);
    check($rLoginGet['status'] === 200 && $csrf !== '' && $preLoginSessId !== '', '2. Login page loads with CSRF token and session cookie');

    // 2. CSRF validation on login POST
    $rBadCsrf = httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
        'csrf_token' => 'invalid_csrf',
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);
    check($rBadCsrf['status'] === 403, '3. Login rejects invalid CSRF token with HTTP 403');

    // 3. Unknown username -> 401 generic error
    $rUnknown = httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
        'csrf_token' => $csrf,
        'username'   => 'nonexistent_admin_xyz',
        'password'   => 'wrongpass',
    ], $cookieJar);
    check(
        $rUnknown['status'] === 401 && str_contains($rUnknown['body'], 'Invalid username or password.'),
        '4. Unknown username returns HTTP 401 with generic error'
    );

    // 4. Incorrect password -> 401 generic error
    $rBadPass = httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
        'csrf_token' => $csrf,
        'username'   => $testUsername,
        'password'   => 'WrongPassword123',
    ], $cookieJar);
    check(
        $rBadPass['status'] === 401 && str_contains($rBadPass['body'], 'Invalid username or password.'),
        '5. Incorrect password returns HTTP 401 with generic error'
    );

    // 5. Correct login -> 302 to index.php + session ID regenerated
    $rSuccess = httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
        'csrf_token' => $csrf,
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);
    $postLoginSessId = extractSessionIdFromCookieFile($cookieJar);
    check(
        $rSuccess['status'] === 302
        && str_contains($rSuccess['location'], 'index.php')
        && $postLoginSessId !== ''
        && $postLoginSessId !== $preLoginSessId,
        '6. Correct login redirects (302) to index.php and regenerates PHPSESSID'
    );

    // 6. Access protected page while authenticated
    $rAdminPage = httpCall('http://127.0.0.1:8093/admin/index.php', 'GET', null, $cookieJar);
    $adminCsrf = extractCsrfToken($rAdminPage['body']);
    check(
        $rAdminPage['status'] === 200 && str_contains($rAdminPage['body'], $testUsername) && $adminCsrf !== '',
        '7. Authenticated access to /admin/index.php returns HTTP 200 with signed-in username'
    );

    // 7. Logout GET rejected (405) & bad CSRF rejected (403)
    $rLogoutGet = httpCall('http://127.0.0.1:8093/admin/logout.php', 'GET', null, $cookieJar);
    check($rLogoutGet['status'] === 405, '8a. GET /admin/logout.php rejected with HTTP 405');

    $rLogoutBadCsrf = httpCall('http://127.0.0.1:8093/admin/logout.php', 'POST', ['csrf_token' => 'bad'], $cookieJar);
    check($rLogoutBadCsrf['status'] === 403, '8b. POST /admin/logout.php rejects invalid CSRF with HTTP 403');

    // 8. Valid POST logout & verify protected page redirects afterward
    $rLogout = httpCall('http://127.0.0.1:8093/admin/logout.php', 'POST', ['csrf_token' => $adminCsrf], $cookieJar);
    $rAfterLogout = httpCall('http://127.0.0.1:8093/admin/index.php', 'GET', null, $cookieJar);
    check(
        $rLogout['status'] === 302
        && str_contains($rLogout['location'], 'login.php')
        && $rAfterLogout['status'] === 302
        && str_contains($rAfterLogout['location'], 'login.php'),
        '9. Valid POST logout clears session and subsequent /admin/index.php access redirects to login.php'
    );

    // 9. Login rate limiting (5 failures -> 6th attempt returns 429)
    $rateTargetUser = 'ratelimit_user_' . bin2hex(random_bytes(3));
    $rLoginPage2 = httpCall('http://127.0.0.1:8093/admin/login.php', 'GET', null, $cookieJar);
    $csrf2 = extractCsrfToken($rLoginPage2['body']);

    for ($i = 0; $i < 5; $i++) {
        httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
            'csrf_token' => $csrf2,
            'username'   => $rateTargetUser,
            'password'   => 'wrong',
        ], $cookieJar);
    }
    $rRateLimited = httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
        'csrf_token' => $csrf2,
        'username'   => $rateTargetUser,
        'password'   => 'wrong',
    ], $cookieJar);
    check(
        $rRateLimited['status'] === 429 && str_contains($rRateLimited['body'], 'Too many failed login attempts'),
        '10. Rate limiter blocks 6th failed login attempt with HTTP 429'
    );

    // Clean up rate limit files created during test
    $limiter = new LoginRateLimiter();
    $limiter->clear(LoginRateLimiter::buildKey('127.0.0.1', $testUsername));
    $limiter->clear(LoginRateLimiter::buildKey('127.0.0.1', 'nonexistent_admin_xyz'));
    $limiter->clear(LoginRateLimiter::buildKey('127.0.0.1', $rateTargetUser));

    // 11. Inactive admin account rejected on login (401)
    $inactiveUser = 'inactive_admin_' . bin2hex(random_bytes(3));
    $pdo->prepare('INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 0)')
        ->execute([':u' => $inactiveUser, ':e' => $inactiveUser . '@example.com', ':h' => password_hash($testPassword, PASSWORD_DEFAULT)]);
    $inactiveId = (int) $pdo->lastInsertId();
    $rInactive = httpCall('http://127.0.0.1:8093/admin/login.php', 'POST', [
        'csrf_token' => $csrf2,
        'username'   => $inactiveUser,
        'password'   => $testPassword,
    ], $cookieJar);
    $pdo->prepare('DELETE FROM admin_users WHERE id = :id')->execute([':id' => $inactiveId]);
    $limiter->clear(LoginRateLimiter::buildKey('127.0.0.1', $inactiveUser));
    check(
        $rInactive['status'] === 401 && str_contains($rInactive['body'], 'Invalid username or password.'),
        '11. Inactive admin account (is_active=0) is rejected with HTTP 401'
    );

    // 12. Auth::requireApiLogin() returns HTTP 401 JSON when unauthenticated
    $apiTestDir = $tmpDir . DIRECTORY_SEPARATOR . 'nova_api_auth_test_' . bin2hex(random_bytes(3));
    mkdir($apiTestDir, 0750, true);
    $apiTestScript = $apiTestDir . DIRECTORY_SEPARATOR . 'guard.php';
    $authPath = str_replace('\\', '\\\\', SRC_PATH . DIRECTORY_SEPARATOR . 'Auth.php');
    $cfgPath = str_replace('\\', '\\\\', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php');
    file_put_contents(
        $apiTestScript,
        "<?php\nrequire_once '{$cfgPath}';\nrequire_once '{$authPath}';\nAuth::requireApiLogin();\n"
    );
    $procApi = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8099 -t ' . escapeshellarg($apiTestDir), $descriptors, $pipesApi);
    usleep(600000);
    $rApiUnauth = httpCall('http://127.0.0.1:8099/guard.php', 'GET');
    if (is_resource($procApi)) {
        proc_terminate($procApi);
        proc_close($procApi);
    }
    @unlink($apiTestScript);
    @rmdir($apiTestDir);
    $apiJson = json_decode($rApiUnauth['body'], true);
    check(
        $rApiUnauth['status'] === 401
        && ($apiJson['success'] ?? true) === false
        && ($apiJson['message'] ?? '') === 'Authentication required.',
        '12. Auth::requireApiLogin() returns HTTP 401 JSON when unauthenticated'
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($cookieJar);
    $del = $pdo->prepare('DELETE FROM admin_users WHERE id = :id');
    $del->execute([':id' => $testAdminId]);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
