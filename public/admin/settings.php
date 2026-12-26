<?php
/**
 * NOVA Banner Configurator - Admin Settings Management (Stage 5 Step 3C)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';

$admin = Auth::requireLogin('./login.php');
$csrfToken = Csrf::getToken();

$pdo = Database::getConnection();
$settingsRepo = new SettingsRepository($pdo);
$rawSettings = $settingsRepo->getAllWithMetadata();

$errors = [];
$flashSuccess = '';
$flashError = '';

if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $flashSuccess = 'Configurator settings updated successfully.';
}

$formValues = [
    'min_width_inches'  => $rawSettings['min_width_inches']['setting_value'] ?? '12',
    'max_width_inches'  => $rawSettings['max_width_inches']['setting_value'] ?? '600',
    'min_height_inches' => $rawSettings['min_height_inches']['setting_value'] ?? '12',
    'max_height_inches' => $rawSettings['max_height_inches']['setting_value'] ?? '240',
    'min_quantity'      => $rawSettings['min_quantity']['setting_value'] ?? '1',
    'max_quantity'      => $rawSettings['max_quantity']['setting_value'] ?? '500',
    'currency_code'     => $rawSettings['currency_code']['setting_value'] ?? 'USD',
    'currency_symbol'   => $rawSettings['currency_symbol']['setting_value'] ?? '$',
];

/**
 * @param array<string, mixed> $post
 * @return array{errors: array<string, string>, normalized: array<string, string>}
 */
function validateSettingsInput(array $post): array
{
    $errs = [];
    $norm = [];

    $floatFields = [
        'min_width_inches'  => 'Minimum width',
        'max_width_inches'  => 'Maximum width',
        'min_height_inches' => 'Minimum height',
        'max_height_inches' => 'Maximum height',
    ];

    foreach ($floatFields as $key => $label) {
        $raw = trim((string) ($post[$key] ?? ''));
        if ($raw === '' || !is_numeric($raw) || !is_finite((float) $raw) || (float) $raw <= 0 || (float) $raw > 10000) {
            $errs[$key] = "{$label} must be a positive number up to 10,000 inches.";
        } else {
            $val = (float) $raw;
            $norm[$key] = rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
        }
    }

    if (!isset($errs['min_width_inches'], $errs['max_width_inches']) && (float) $norm['min_width_inches'] > (float) $norm['max_width_inches']) {
        $errs['min_width_inches'] = 'Minimum width cannot exceed maximum width.';
    }

    if (!isset($errs['min_height_inches'], $errs['max_height_inches']) && (float) $norm['min_height_inches'] > (float) $norm['max_height_inches']) {
        $errs['min_height_inches'] = 'Minimum height cannot exceed maximum height.';
    }

    $minQtyRaw = trim((string) ($post['min_quantity'] ?? ''));
    $maxQtyRaw = trim((string) ($post['max_quantity'] ?? ''));

    $minQty = filter_var($minQtyRaw, FILTER_VALIDATE_INT);
    if ($minQty === false || $minQty < 1 || $minQty > 100000) {
        $errs['min_quantity'] = 'Minimum quantity must be a whole number between 1 and 100,000.';
    } else {
        $norm['min_quantity'] = (string) $minQty;
    }

    $maxQty = filter_var($maxQtyRaw, FILTER_VALIDATE_INT);
    if ($maxQty === false || $maxQty < 1 || $maxQty > 100000) {
        $errs['max_quantity'] = 'Maximum quantity must be a whole number between 1 and 100,000.';
    } else {
        $norm['max_quantity'] = (string) $maxQty;
    }

    if (!isset($errs['min_quantity'], $errs['max_quantity']) && $minQty > $maxQty) {
        $errs['min_quantity'] = 'Minimum quantity cannot exceed maximum quantity.';
    }

    $currencyCode = strtoupper(trim((string) ($post['currency_code'] ?? '')));
    if (!preg_match('/^[A-Z]{3}$/', $currencyCode)) {
        $errs['currency_code'] = 'Currency code must be a 3-letter ISO code (e.g. USD, EUR, GBP).';
    } else {
        $norm['currency_code'] = $currencyCode;
    }

    $currencySymbol = trim((string) ($post['currency_symbol'] ?? ''));
    if ($currencySymbol === '' || mb_strlen($currencySymbol) > 5) {
        $errs['currency_symbol'] = 'Currency symbol must be 1 to 5 characters.';
    } else {
        $norm['currency_symbol'] = $currencySymbol;
    }

    return ['errors' => $errs, 'normalized' => $norm];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!Csrf::validateToken($token)) {
        http_response_code(403);
        $flashError = 'Invalid or expired security token. Please try again.';
    } else {
        foreach (array_keys($formValues) as $k) {
            $formValues[$k] = trim((string) ($_POST[$k] ?? ''));
        }

        $validation = validateSettingsInput($_POST);
        $errors = $validation['errors'];

        if ($errors !== []) {
            http_response_code(422);
        } else {
            try {
                $settingsRepo->updateEditableSettings($validation['normalized']);
                header('Location: ./settings.php?saved=1', true, 302);
                exit;
            } catch (Throwable $e) {
                error_log('Admin settings update error: ' . $e->getMessage());
                http_response_code(500);
                $flashError = 'Unable to save settings right now. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings &mdash; <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
    <?php require __DIR__ . '/_theme_head.php'; ?>
</head>
<body>
    <div class="admin-shell">
        <aside class="admin-sidebar" aria-label="Admin navigation">
            <div>
                <div class="brand-lockup" style="margin-bottom:0;">
                    <span class="brand-mark" aria-hidden="true">N</span>
                    <div>
                        <span class="brand-name">NOVA</span>
                        <span class="brand-sub">Admin Panel</span>
                    </div>
                </div>

                <nav class="sidebar-nav">
                    <a href="./index.php" class="nav-item">
                        <span>Dashboard</span>
                    </a>
                    <a href="./orders.php" class="nav-item">
                        <span>Orders</span>
                    </a>
                    <a href="./materials.php" class="nav-item">
                        <span>Materials</span>
                    </a>
                    <a href="./finishings.php" class="nav-item">
                        <span>Finishing</span>
                    </a>
                    <a href="./settings.php" class="nav-item is-active" aria-current="page">
                        <span>Settings</span>
                    </a>
                </nav>
            </div>

            <div class="sidebar-footer">
                <a href="../index.php" class="nav-item">&larr; Storefront</a>
            </div>
        </aside>

        <div class="admin-workspace">
            <header class="admin-header">
                <div class="admin-header-inner">
                    <div class="page-title-group">
                        <h1>Configurator Settings</h1>
                    </div>

                    <div class="admin-user-bar">
                        <button type="button" class="theme-toggle-btn" data-theme-toggle aria-label="Switch to Dark Mode"></button>
                        <span>Signed in as <strong><?= htmlspecialchars($admin['username'], ENT_QUOTES, 'UTF-8') ?></strong></span>
                        <form method="POST" action="./logout.php" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="btn-outline">Sign Out</button>
                        </form>
                    </div>
                </div>
            </header>

            <main class="admin-main">
                <?php if ($flashSuccess !== ''): ?>
                    <div class="alert alert-success" role="status">
                        <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <?php if ($flashError !== ''): ?>
                    <div class="alert alert-error" role="alert">
                        <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <!-- Editable Configurator Settings -->
                <section class="admin-card" aria-labelledby="settingsFormHeading">
                    <div class="card-title-row">
                        <h2 id="settingsFormHeading">Dimensions, Quantity &amp; Currency</h2>
                        <span class="card-subtitle">Changes apply immediately to new customer quotes</span>
                    </div>

                    <form method="POST" action="./settings.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="minWidth">Minimum Width (inches) *</label>
                                <input type="number" id="minWidth" name="min_width_inches" class="form-input" step="0.5" min="0.5" value="<?= htmlspecialchars($formValues['min_width_inches'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['min_width_inches'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['min_width_inches'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="maxWidth">Maximum Width (inches) *</label>
                                <input type="number" id="maxWidth" name="max_width_inches" class="form-input" step="0.5" min="0.5" value="<?= htmlspecialchars($formValues['max_width_inches'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['max_width_inches'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['max_width_inches'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="minHeight">Minimum Height (inches) *</label>
                                <input type="number" id="minHeight" name="min_height_inches" class="form-input" step="0.5" min="0.5" value="<?= htmlspecialchars($formValues['min_height_inches'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['min_height_inches'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['min_height_inches'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="maxHeight">Maximum Height (inches) *</label>
                                <input type="number" id="maxHeight" name="max_height_inches" class="form-input" step="0.5" min="0.5" value="<?= htmlspecialchars($formValues['max_height_inches'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['max_height_inches'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['max_height_inches'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="minQty">Minimum Quantity *</label>
                                <input type="number" id="minQty" name="min_quantity" class="form-input" step="1" min="1" value="<?= htmlspecialchars($formValues['min_quantity'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['min_quantity'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['min_quantity'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="maxQty">Maximum Quantity *</label>
                                <input type="number" id="maxQty" name="max_quantity" class="form-input" step="1" min="1" value="<?= htmlspecialchars($formValues['max_quantity'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['max_quantity'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['max_quantity'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="currencyCode">Currency Code (ISO 3-letter) *</label>
                                <input type="text" id="currencyCode" name="currency_code" class="form-input" maxlength="3" value="<?= htmlspecialchars($formValues['currency_code'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['currency_code'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['currency_code'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="currencySymbol">Currency Symbol *</label>
                                <input type="text" id="currencySymbol" name="currency_symbol" class="form-input" maxlength="5" value="<?= htmlspecialchars($formValues['currency_symbol'], ENT_QUOTES, 'UTF-8') ?>" required>
                                <?php if (isset($errors['currency_symbol'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['currency_symbol'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn-primary btn-primary-inline">Save Settings</button>
                        </div>
                    </form>
                </section>

                <!-- Security-Controlled Settings (Read-Only) -->
                <section class="admin-card" aria-labelledby="securitySettingsHeading">
                    <div class="card-title-row">
                        <h2 id="securitySettingsHeading">Upload Security Settings (Read-Only)</h2>
                        <span class="card-subtitle">Locked to match server PHP &amp; Fileinfo policies</span>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Setting Key</th>
                                    <th>Current Value</th>
                                    <th>Description</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="order-ref-cell">max_upload_mb</td>
                                    <td><?= htmlspecialchars($rawSettings['max_upload_mb']['setting_value'] ?? '25', ENT_QUOTES, 'UTF-8') ?> MB</td>
                                    <td><?= htmlspecialchars($rawSettings['max_upload_mb']['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                                <tr>
                                    <td class="order-ref-cell">allowed_upload_extensions</td>
                                    <td><?= htmlspecialchars($rawSettings['allowed_upload_extensions']['setting_value'] ?? 'pdf,png,jpg,jpeg', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($rawSettings['allowed_upload_extensions']['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
