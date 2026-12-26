<?php
/**
 * NOVA Banner Configurator - Admin Finishing Options Management (Stage 5 Step 3B)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';
require_once SRC_PATH . '/Repositories/FinishingRepository.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';

$admin = Auth::requireLogin('./login.php');
$csrfToken = Csrf::getToken();

$pdo = Database::getConnection();
$finishingRepo = new FinishingRepository($pdo);
$settingsRepo = new SettingsRepository($pdo);
$config = $settingsRepo->getPublicConfig();
$currencySymbol = (string) ($config['currency_symbol'] ?? '$');

const ALLOWED_PRICING_TYPES = ['flat', 'per_linear_m', 'per_sqm'];

$errors = [];
$flashSuccess = '';
$flashError = '';

if (isset($_GET['saved'])) {
    $flashSuccess = match ((string) $_GET['saved']) {
        'created' => 'Finishing option created successfully.',
        'updated' => 'Finishing option updated successfully.',
        'status'  => 'Finishing option status updated.',
        default   => '',
    };
}

$editingOption = null;
if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($editId !== false && $editId > 0) {
        $editingOption = $finishingRepo->findById($editId);
        if ($editingOption === null) {
            $flashError = 'Requested finishing option was not found.';
        }
    }
}

$formValues = [
    'id'           => $editingOption ? (string) $editingOption['id'] : '',
    'name'         => $editingOption ? (string) $editingOption['name'] : '',
    'code'         => $editingOption ? (string) $editingOption['code'] : '',
    'description'  => $editingOption ? (string) $editingOption['description'] : '',
    'pricing_type' => $editingOption ? (string) $editingOption['pricing_type'] : 'flat',
    'price_value'  => $editingOption ? number_format((float) $editingOption['price_value'], 2, '.', '') : '',
    'sort_order'   => $editingOption ? (string) $editingOption['sort_order'] : '0',
    'is_active'    => $editingOption ? (bool) $editingOption['is_active'] : true,
];

function slugifyFinishingCode(string $text): string
{
    $code = strtolower(trim($text));
    $code = (string) preg_replace('/[^a-z0-9]+/', '_', $code);
    return trim($code, '_');
}

function formatFinishingTypeLabel(string $type): string
{
    return match ($type) {
        'flat'         => 'Flat Fee',
        'per_linear_m' => 'Per Linear Meter',
        'per_sqm'      => 'Per Square Meter',
        default        => $type,
    };
}

/**
 * @return array<string, string>
 */
function validateFinishingInput(array $post, FinishingRepository $repo, ?int $excludeId = null): array
{
    $errs = [];

    $name = trim((string) ($post['name'] ?? ''));
    if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errs['name'] = 'Option name must be between 2 and 120 characters.';
    }

    $rawCode = trim((string) ($post['code'] ?? ''));
    $code = $rawCode !== '' ? slugifyFinishingCode($rawCode) : slugifyFinishingCode($name);
    if ($code === '' || strlen($code) < 2 || strlen($code) > 80 || !preg_match('/^[a-z0-9_]+$/', $code)) {
        $errs['code'] = 'Code must be 2–80 lowercase letters, numbers, or underscores.';
    } elseif ($repo->codeExists($code, $excludeId)) {
        $errs['code'] = 'This code is already in use by another finishing option.';
    }

    $pricingType = (string) ($post['pricing_type'] ?? '');
    if (!in_array($pricingType, ALLOWED_PRICING_TYPES, true)) {
        $errs['pricing_type'] = 'Pricing type must be flat, per linear meter, or per square meter.';
    }

    $priceRaw = trim((string) ($post['price_value'] ?? ''));
    if ($priceRaw === '' || !is_numeric($priceRaw) || !is_finite((float) $priceRaw) || (float) $priceRaw < 0 || (float) $priceRaw > 100000) {
        $errs['price_value'] = 'Price value must be 0 or greater (up to 100,000).';
    }

    $description = trim((string) ($post['description'] ?? ''));
    if (mb_strlen($description) > 1000) {
        $errs['description'] = 'Description must not exceed 1000 characters.';
    }

    $sortRaw = trim((string) ($post['sort_order'] ?? '0'));
    $sortVal = filter_var($sortRaw === '' ? '0' : $sortRaw, FILTER_VALIDATE_INT);
    if ($sortVal === false || $sortVal < -9999 || $sortVal > 9999) {
        $errs['sort_order'] = 'Sort order must be a whole number between -9999 and 9999.';
    }

    return $errs;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!Csrf::validateToken($token)) {
        http_response_code(403);
        $flashError = 'Invalid or expired security token. Please try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'toggle_active') {
            $id = filter_var($_POST['finishing_id'] ?? null, FILTER_VALIDATE_INT);
            $targetActive = ((string) ($_POST['target_active'] ?? '0')) === '1';

            if ($id === false || $id <= 0 || $finishingRepo->findById($id) === null) {
                http_response_code(404);
                $flashError = 'Finishing option not found.';
            } else {
                $finishingRepo->setActive($id, $targetActive);
                header('Location: ./finishings.php?saved=status', true, 302);
                exit;
            }
        } elseif ($action === 'create' || $action === 'update') {
            $id = null;
            if ($action === 'update') {
                $idValid = filter_var($_POST['finishing_id'] ?? null, FILTER_VALIDATE_INT);
                $id = ($idValid !== false && $idValid > 0) ? $idValid : null;
                if ($id === null || $finishingRepo->findById($id) === null) {
                    http_response_code(404);
                    $flashError = 'Finishing option to update was not found.';
                }
            }

            if ($flashError === '') {
                $formValues = [
                    'id'           => $id !== null ? (string) $id : '',
                    'name'         => trim((string) ($_POST['name'] ?? '')),
                    'code'         => trim((string) ($_POST['code'] ?? '')),
                    'description'  => trim((string) ($_POST['description'] ?? '')),
                    'pricing_type' => (string) ($_POST['pricing_type'] ?? 'flat'),
                    'price_value'  => trim((string) ($_POST['price_value'] ?? '')),
                    'sort_order'   => trim((string) ($_POST['sort_order'] ?? '0')),
                    'is_active'    => isset($_POST['is_active']),
                ];

                $errors = validateFinishingInput($_POST, $finishingRepo, $id);
                if ($errors !== []) {
                    http_response_code(422);
                    if ($id !== null) {
                        $editingOption = ['id' => $id];
                    }
                } else {
                    $resolvedCode = $formValues['code'] !== ''
                        ? slugifyFinishingCode($formValues['code'])
                        : slugifyFinishingCode($formValues['name']);

                    $payload = [
                        'name'         => $formValues['name'],
                        'code'         => $resolvedCode,
                        'description'  => $formValues['description'],
                        'pricing_type' => $formValues['pricing_type'],
                        'price_value'  => (float) $formValues['price_value'],
                        'sort_order'   => (int) ($formValues['sort_order'] !== '' ? $formValues['sort_order'] : 0),
                        'is_active'    => $formValues['is_active'] ? 1 : 0,
                    ];

                    if ($action === 'create') {
                        $finishingRepo->create($payload);
                        header('Location: ./finishings.php?saved=created', true, 302);
                        exit;
                    }

                    $finishingRepo->update((int) $id, $payload);
                    header('Location: ./finishings.php?saved=updated', true, 302);
                    exit;
                }
            }
        }
    }
}

$options = $finishingRepo->getAll();
$isEditing = $formValues['id'] !== '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finishing Options &mdash; <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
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
                    <a href="./finishings.php" class="nav-item is-active" aria-current="page">
                        <span>Finishing</span>
                    </a>
                    <a href="./settings.php" class="nav-item">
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
                        <h1>Finishing Options</h1>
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

                <!-- Add / Edit Finishing Option Form -->
                <section class="admin-card" aria-labelledby="finishingFormHeading">
                    <div class="card-title-row">
                        <h2 id="finishingFormHeading"><?= $isEditing ? 'Edit Finishing Option' : 'Add Finishing Option' ?></h2>
                        <?php if ($isEditing): ?>
                            <a href="./finishings.php" class="btn-sm btn-outline">Cancel Edit</a>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="./finishings.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                        <?php if ($isEditing): ?>
                            <input type="hidden" name="finishing_id" value="<?= htmlspecialchars($formValues['id'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php endif; ?>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="finName">Option Name *</label>
                                <input
                                    type="text"
                                    id="finName"
                                    name="name"
                                    class="form-input"
                                    maxlength="120"
                                    value="<?= htmlspecialchars($formValues['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                                <?php if (isset($errors['name'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="finCode">Code (auto-generated if blank)</label>
                                <input
                                    type="text"
                                    id="finCode"
                                    name="code"
                                    class="form-input"
                                    maxlength="80"
                                    value="<?= htmlspecialchars($formValues['code'], ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="e.g. hemmed_edges"
                                >
                                <?php if (isset($errors['code'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['code'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="finType">Pricing Type *</label>
                                <select id="finType" name="pricing_type" class="form-input" required>
                                    <?php foreach (ALLOWED_PRICING_TYPES as $pt): ?>
                                        <option value="<?= htmlspecialchars($pt, ENT_QUOTES, 'UTF-8') ?>" <?= $formValues['pricing_type'] === $pt ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(formatFinishingTypeLabel($pt), ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['pricing_type'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['pricing_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="finPrice">Rate / Fee (<?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?>) *</label>
                                <input
                                    type="number"
                                    id="finPrice"
                                    name="price_value"
                                    class="form-input"
                                    step="0.01"
                                    min="0"
                                    value="<?= htmlspecialchars($formValues['price_value'], ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                                <?php if (isset($errors['price_value'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['price_value'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="finSortOrder">Sort Order</label>
                                <input
                                    type="number"
                                    id="finSortOrder"
                                    name="sort_order"
                                    class="form-input"
                                    step="1"
                                    value="<?= htmlspecialchars($formValues['sort_order'], ENT_QUOTES, 'UTF-8') ?>"
                                >
                                <?php if (isset($errors['sort_order'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['sort_order'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group" style="display:flex;align-items:flex-end;padding-bottom:10px;">
                                <label class="form-checkbox-row" style="margin:0;">
                                    <input
                                        type="checkbox"
                                        name="is_active"
                                        value="1"
                                        <?= $formValues['is_active'] ? 'checked' : '' ?>
                                    >
                                    <span>Active (visible in customer configurator)</span>
                                </label>
                            </div>

                            <div class="form-group form-span-full">
                                <label for="finDesc">Description</label>
                                <textarea
                                    id="finDesc"
                                    name="description"
                                    class="form-input form-textarea"
                                    maxlength="1000"
                                ><?= htmlspecialchars($formValues['description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                                <?php if (isset($errors['description'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['description'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn-primary btn-primary-inline">
                                <?= $isEditing ? 'Save Changes' : 'Add Finishing Option' ?>
                            </button>
                        </div>
                    </form>
                </section>

                <!-- All Finishing Options Table -->
                <section class="admin-card" aria-labelledby="finishingListHeading">
                    <div class="card-title-row">
                        <h2 id="finishingListHeading">All Finishing Options</h2>
                        <span class="card-subtitle"><?= count($options) ?> total</span>
                    </div>

                    <?php if ($options === []): ?>
                        <div class="empty-state">
                            <strong>No finishing options configured</strong>
                            <span>Add a finishing option above to offer it in the configurator.</span>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Code</th>
                                        <th>Pricing Type</th>
                                        <th>Rate / Fee</th>
                                        <th>Order</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($options as $opt): ?>
                                        <tr>
                                            <td class="order-ref-cell"><?= htmlspecialchars($opt['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($opt['code'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars(formatFinishingTypeLabel($opt['pricing_type']), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="amount-cell">
                                                <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format((float) $opt['price_value'], 2) ?>
                                            </td>
                                            <td><?= (int) $opt['sort_order'] ?></td>
                                            <td>
                                                <span class="status-badge <?= $opt['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                                    <?= $opt['is_active'] ? 'Active' : 'Inactive' ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="./finishings.php?edit=<?= (int) $opt['id'] ?>" class="btn-sm btn-outline">Edit</a>

                                                    <form
                                                        method="POST"
                                                        action="./finishings.php"
                                                        style="margin:0;"
                                                        onsubmit="return confirm('<?= $opt['is_active'] ? 'Deactivate' : 'Activate' ?> this finishing option?');"
                                                    >
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="action" value="toggle_active">
                                                        <input type="hidden" name="finishing_id" value="<?= (int) $opt['id'] ?>">
                                                        <input type="hidden" name="target_active" value="<?= $opt['is_active'] ? '0' : '1' ?>">
                                                        <button
                                                            type="submit"
                                                            class="btn-sm <?= $opt['is_active'] ? 'btn-danger-outline' : 'btn-success-outline' ?>"
                                                        >
                                                            <?= $opt['is_active'] ? 'Deactivate' : 'Activate' ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
