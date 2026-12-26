<?php
/**
 * NOVA Banner Configurator - Admin Logout (POST + CSRF Only)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once SRC_PATH . '/Auth.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

$token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
if (!Csrf::validateToken($token)) {
    http_response_code(403);
    exit('Invalid security token.');
}

Auth::logout();
header('Location: ./login.php?logged_out=1', true, 302);
exit;
