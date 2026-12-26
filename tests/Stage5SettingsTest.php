<?php
/**
 * NOVA Banner Configurator - Stage 5 Step 3C: Settings Management Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/Stage5SettingsTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';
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
$settingsRepo = new SettingsRepository($pdo);
$originalSettings = $settingsRepo->getAllWithMetadata();

$testUsername = 'set_admin_' . bin2hex(random_bytes(4));
$testEmail = $testUsername . '@example.com';
$testPassword = 'SetTestPassword!99';
$pdo->prepare('INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:u, :e, :h, 1)')
    ->execute([':u' => $testUsername, ':e' => $testEmail, ':h' => password_hash($testPassword, PASSWORD_DEFAULT)]);
$testAdminId = (int) $pdo->lastInsertId();

$nullSink = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullSink, 'w'], 2 => ['file', $nullSink, 'w']];
$proc = proc_open('C:\xampp\php\php.exe -S 127.0.0.1:8097 -t public', $descriptors, $pipes, dirname(__DIR__));
usleep(700000);

$cookieJar = tempnam(sys_get_temp_dir(), 'nova_set_cookie_');

function setHttp(string $url, string $method = 'GET', ?array $form = null, ?string $cookieFile = null): array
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

function getSetCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

try {
    // 1. Unauthenticated access -> 302 redirect
    $rUnauth = setHttp('http://127.0.0.1:8097/admin/settings.php', 'GET', null, $cookieJar);
    check(
        $rUnauth['status'] === 302 && str_contains($rUnauth['location'], 'login.php'),
        '1. Unauthenticated GET /admin/settings.php redirects (302) to login.php'
    );

    // Log in
    $rLoginGet = setHttp('http://127.0.0.1:8097/admin/login.php', 'GET', null, $cookieJar);
    $loginCsrf = getSetCsrf($rLoginGet['body']);
    setHttp('http://127.0.0.1:8097/admin/login.php', 'POST', [
        'csrf_token' => $loginCsrf,
        'username'   => $testUsername,
        'password'   => $testPassword,
    ], $cookieJar);

    $rPage = setHttp('http://127.0.0.1:8097/admin/settings.php', 'GET', null, $cookieJar);
    $csrf = getSetCsrf($rPage['body']);
    check($rPage['status'] === 200 && $csrf !== '', '2. Authenticated GET /admin/settings.php loads with CSRF token');

    // 3. Invalid CSRF -> 403
    $rBadCsrf = setHttp('http://127.0.0.1:8097/admin/settings.php', 'POST', [
        'csrf_token'        => 'bad_csrf',
        'min_width_inches'  => '12',
        'max_width_inches'  => '600',
        'min_height_inches' => '12',
        'max_height_inches' => '240',
        'min_quantity'      => '1',
        'max_quantity'      => '500',
        'currency_code'     => 'USD',
        'currency_symbol'   => '$',
    ], $cookieJar);
    check($rBadCsrf['status'] === 403, '3. Invalid CSRF on POST /admin/settings.php rejected with HTTP 403');

    // 4. Invalid values (min > max, invalid currency_code, zero quantity) -> 422
    $rInvalid = setHttp('http://127.0.0.1:8097/admin/settings.php', 'POST', [
        'csrf_token'        => $csrf,
        'min_width_inches'  => '700',
        'max_width_inches'  => '600',
        'min_height_inches' => '-5',
        'max_height_inches' => '240',
        'min_quantity'      => '0',
        'max_quantity'      => '500',
        'currency_code'     => 'us1',
        'currency_symbol'   => '',
    ], $cookieJar);
    check(
        $rInvalid['status'] === 422
        && str_contains($rInvalid['body'], 'Minimum width cannot exceed maximum width')
        && str_contains($rInvalid['body'], 'Minimum height must be a positive number')
        && str_contains($rInvalid['body'], 'Minimum quantity must be a whole number')
        && str_contains($rInvalid['body'], 'Currency code must be a 3-letter ISO code'),
        '4. Validation rejects min > max, negative height, zero quantity, and invalid currency with HTTP 422'
    );

    // 5. Valid update + attempt to tamper security-sensitive settings (allowed_upload_extensions, max_upload_mb)
    $rSave = setHttp('http://127.0.0.1:8097/admin/settings.php', 'POST', [
        'csrf_token'                => $csrf,
        'min_width_inches'          => '18',
        'max_width_inches'          => '480',
        'min_height_inches'         => '18',
        'max_height_inches'         => '180',
        'min_quantity'              => '2',
        'max_quantity'              => '250',
        'currency_code'             => 'EUR',
        'currency_symbol'           => '€',
        'allowed_upload_extensions' => 'php,exe',
        'max_upload_mb'             => '999',
    ], $cookieJar);
    check(
        $rSave['status'] === 302 && str_contains($rSave['location'], 'saved=1'),
        '5. Valid settings update redirects (302) with saved=1'
    );

    $rConfig = setHttp('http://127.0.0.1:8097/api/config.php', 'GET');
    $cfgJson = json_decode($rConfig['body'], true)['data']['settings'] ?? [];
    check(
        (float) ($cfgJson['min_width_inches'] ?? 0) === 18.0
        && (float) ($cfgJson['max_width_inches'] ?? 0) === 480.0
        && (int) ($cfgJson['min_quantity'] ?? 0) === 2
        && ($cfgJson['currency_code'] ?? '') === 'EUR'
        && ($cfgJson['currency_symbol'] ?? '') === '€'
        && (int) ($cfgJson['max_upload_mb'] ?? 0) === (int) $originalSettings['max_upload_mb']['setting_value']
        && implode(',', $cfgJson['allowed_upload_extensions'] ?? []) === $originalSettings['allowed_upload_extensions']['setting_value'],
        '6. Updated settings persist in MySQL & /api/config.php while security-sensitive upload settings remain locked'
    );
} finally {
    // Restore original settings
    $restore = [];
    foreach (['min_width_inches', 'max_width_inches', 'min_height_inches', 'max_height_inches', 'min_quantity', 'max_quantity', 'currency_code', 'currency_symbol'] as $k) {
        if (isset($originalSettings[$k])) {
            $restore[$k] = $originalSettings[$k]['setting_value'];
        }
    }
    if ($restore !== []) {
        $settingsRepo->updateEditableSettings($restore);
    }

    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($cookieJar);
    $pdo->prepare('DELETE FROM admin_users WHERE id = :id')->execute([':id' => $testAdminId]);
    (new LoginRateLimiter())->clear(LoginRateLimiter::buildKey('127.0.0.1', $testUsername));
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
