<?php
/**
 * NOVA Banner Configurator - Admin Login
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';

Csrf::ensureSession();

if (Auth::isLoggedIn()) {
    header('Location: ./index.php', true, 302);
    exit;
}

$error = '';
$notice = '';
$usernameValue = '';

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $notice = 'You have been signed out securely.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $usernameValue = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!Csrf::validateToken($token)) {
        http_response_code(403);
        $error = 'Invalid or expired security token. Please try again.';
    } else {
        try {
            $pdo = Database::getConnection();
            $auth = new Auth(new AdminRepository($pdo));
            $result = $auth->attemptLogin($usernameValue, $password);

            if ($result['success']) {
                header('Location: ./index.php', true, 302);
                exit;
            }

            http_response_code($result['status']);
            $error = $result['message'];
        } catch (Throwable $e) {
            error_log('Admin login error: ' . $e->getMessage());
            http_response_code(500);
            $error = 'Unable to process login right now. Please try again.';
        }
    }
}

$csrfToken = Csrf::getToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Sign In &mdash; <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
    <?php require __DIR__ . '/_theme_head.php'; ?>
</head>
<body class="login-page">
    <main class="login-card">
        <div class="login-top-row">
            <div class="brand-lockup">
                <span class="brand-mark" aria-hidden="true">N</span>
                <div>
                    <span class="brand-name">NOVA</span>
                    <span class="brand-sub">Admin Control Panel</span>
                </div>
            </div>
            <button type="button" class="theme-toggle-btn" data-theme-toggle aria-label="Switch to Dark Mode"></button>
        </div>

        <h1>Sign in</h1>
        <p class="login-lead">Access materials, finishing rates, dimension limits, and orders.</p>

        <?php if ($notice !== ''): ?>
            <div class="alert alert-success" role="status">
                <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="./login.php" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-group">
                <label for="usernameInput">Username or Email</label>
                <input
                    type="text"
                    id="usernameInput"
                    name="username"
                    class="form-input"
                    value="<?= htmlspecialchars($usernameValue, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label for="passwordInput">Password</label>
                <input
                    type="password"
                    id="passwordInput"
                    name="password"
                    class="form-input"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" class="btn-primary">Sign In</button>
        </form>

        <div class="login-footer">
            <a href="../index.php">&larr; Return to Banner Configurator</a>
        </div>
    </main>
</body>
</html>
