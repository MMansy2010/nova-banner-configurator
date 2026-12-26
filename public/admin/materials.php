<?php
/**
 * NOVA Banner Configurator - Admin Materials Management (Stage 5 Step 3A)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';
require_once SRC_PATH . '/Repositories/MaterialRepository.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';

$admin = Auth::requireLogin('./login.php');
$csrfToken = Csrf::getToken();

$pdo = Database::getConnection();
$materialRepo = new MaterialRepository($pdo);
$settingsRepo = new SettingsRepository($pdo);
$config = $settingsRepo->getPublicConfig();
$currencySymbol = (string) ($config['currency_symbol'] ?? '$');

$errors = [];
$flashSuccess = '';
$flashError = '';

if (isset($_GET['saved'])) {
    $flashSuccess = match ((string) $_GET['saved']) {
        'created' => 'Material created successfully.',
        'updated' => 'Material updated successfully.',
        'status'  => 'Material status updated.',
        default   => '',
    };
}

$editingMaterial = null;
if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($editId !== false && $editId > 0) {
        $editingMaterial = $materialRepo->findById($editId);
        if ($editingMaterial === null) {
            $flashError = 'Requested material was not found.';
        }
    }
}

$formValues = [
    'id'            => $editingMaterial ? (string) $editingMaterial['id'] : '',
    'name'          => $editingMaterial ? (string) $editingMaterial['name'] : '',
    'slug'          => $editingMaterial ? (string) $editingMaterial['slug'] : '',
    'description'   => $editingMaterial ? (string) $editingMaterial['description'] : '',
    'price_per_sqm' => $editingMaterial ? number_format((float) $editingMaterial['price_per_sqm'], 2, '.', '') : '',
    'min_price'     => $editingMaterial ? number_format((float) $editingMaterial['min_price'], 2, '.', '') : '0.00',
    'sort_order'    => $editingMaterial ? (string) $editingMaterial['sort_order'] : '0',
    'is_active'     => $editingMaterial ? (bool) $editingMaterial['is_active'] : true,
];

function slugifyMaterialName(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-');
}

/**
 * @return array<string, string>
 */
function validateMaterialInput(array $post, MaterialRepository $repo, ?int $excludeId = null): array
{
    $errs = [];

    $name = trim((string) ($post['name'] ?? ''));
    if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errs['name'] = 'Material name must be between 2 and 120 characters.';
    }

    $rawSlug = trim((string) ($post['slug'] ?? ''));
    $slug = $rawSlug !== '' ? slugifyMaterialName($rawSlug) : slugifyMaterialName($name);
    if ($slug === '' || strlen($slug) < 2 || strlen($slug) > 120 || !preg_match('/^[a-z0-9-]+$/', $slug)) {
        $errs['slug'] = 'Slug must be 2–120 lowercase letters, numbers, or hyphens.';
    } elseif ($repo->slugExists($slug, $excludeId)) {
        $errs['slug'] = 'This slug is already in use by another material.';
    }

    $description = trim((string) ($post['description'] ?? ''));
    if (mb_strlen($description) > 1000) {
        $errs['description'] = 'Description must not exceed 1000 characters.';
    }

    $rateRaw = trim((string) ($post['price_per_sqm'] ?? ''));
    if ($rateRaw === '' || !is_numeric($rateRaw) || !is_finite((float) $rateRaw) || (float) $rateRaw <= 0 || (float) $rateRaw > 100000) {
        $errs['price_per_sqm'] = 'Price per m² must be a positive number up to 100,000.';
    }

    $minRaw = trim((string) ($post['min_price'] ?? '0'));
    if ($minRaw === '') {
        $minRaw = '0';
    }
    if (!is_numeric($minRaw) || !is_finite((float) $minRaw) || (float) $minRaw < 0 || (float) $minRaw > 100000) {
        $errs['min_price'] = 'Minimum price must be 0 or greater (up to 100,000).';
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
            $id = filter_var($_POST['material_id'] ?? null, FILTER_VALIDATE_INT);
            $targetActive = ((string) ($_POST['target_active'] ?? '0')) === '1';

            if ($id === false || $id <= 0 || $materialRepo->findById($id) === null) {
                http_response_code(404);
                $flashError = 'Material not found.';
            } else {
                $materialRepo->setActive($id, $targetActive);
                header('Location: ./materials.php?saved=status', true, 302);
                exit;
            }
        } elseif ($action === 'create' || $action === 'update') {
            $id = null;
            if ($action === 'update') {
                $idValid = filter_var($_POST['material_id'] ?? null, FILTER_VALIDATE_INT);
                $id = ($idValid !== false && $idValid > 0) ? $idValid : null;
                if ($id === null || $materialRepo->findById($id) === null) {
                    http_response_code(404);
                    $flashError = 'Material to update was not found.';
                }
            }

            if ($flashError === '') {
                $formValues = [
                    'id'            => $id !== null ? (string) $id : '',
                    'name'          => trim((string) ($_POST['name'] ?? '')),
                    'slug'          => trim((string) ($_POST['slug'] ?? '')),
                    'description'   => trim((string) ($_POST['description'] ?? '')),
                    'price_per_sqm' => trim((string) ($_POST['price_per_sqm'] ?? '')),
                    'min_price'     => trim((string) ($_POST['min_price'] ?? '0')),
                    'sort_order'    => trim((string) ($_POST['sort_order'] ?? '0')),
                    'is_active'     => isset($_POST['is_active']),
                ];

                $errors = validateMaterialInput($_POST, $materialRepo, $id);
                if ($errors !== []) {
                    http_response_code(422);
                    if ($id !== null) {
                        $editingMaterial = ['id' => $id];
                    }
                } else {
                    $resolvedSlug = $formValues['slug'] !== ''
                        ? slugifyMaterialName($formValues['slug'])
                        : slugifyMaterialName($formValues['name']);

                    $payload = [
                        'name'          => $formValues['name'],
                        'slug'          => $resolvedSlug,
                        'description'   => $formValues['description'],
                        'price_per_sqm' => (float) $formValues['price_per_sqm'],
                        'min_price'     => (float) ($formValues['min_price'] !== '' ? $formValues['min_price'] : 0),
                        'sort_order'    => (int) ($formValues['sort_order'] !== '' ? $formValues['sort_order'] : 0),
                        'is_active'     => $formValues['is_active'] ? 1 : 0,
                    ];

                    if ($action === 'create') {
                        $materialRepo->create($payload);
                        header('Location: ./materials.php?saved=created', true, 302);
                        exit;
                    }

                    $materialRepo->update((int) $id, $payload);
                    header('Location: ./materials.php?saved=updated', true, 302);
                    exit;
                }
            }
        }
    }
}

$materials = $materialRepo->getAll();
$isEditing = $formValues['id'] !== '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Materials &mdash; <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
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
                    <a href="./materials.php" class="nav-item is-active" aria-current="page">
                        <span>Materials</span>
                    </a>
                    <a href="./finishings.php" class="nav-item">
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
                        <h1>Materials Management</h1>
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

                <!-- Add / Edit Material Form -->
                <section class="admin-card" aria-labelledby="materialFormHeading">
                    <div class="card-title-row">
                        <h2 id="materialFormHeading"><?= $isEditing ? 'Edit Material' : 'Add New Material' ?></h2>
                        <?php if ($isEditing): ?>
                            <a href="./materials.php" class="btn-sm btn-outline">Cancel Edit</a>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="./materials.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                        <?php if ($isEditing): ?>
                            <input type="hidden" name="material_id" value="<?= htmlspecialchars($formValues['id'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php endif; ?>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="matName">Material Name *</label>
                                <input
                                    type="text"
                                    id="matName"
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
                                <label for="matSlug">Slug (auto-generated if blank)</label>
                                <input
                                    type="text"
                                    id="matSlug"
                                    name="slug"
                                    class="form-input"
                                    maxlength="120"
                                    value="<?= htmlspecialchars($formValues['slug'], ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="e.g. 13oz-frontlit-vinyl"
                                >
                                <?php if (isset($errors['slug'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['slug'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="matRate">Price per m&sup2; (<?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?>) *</label>
                                <input
                                    type="number"
                                    id="matRate"
                                    name="price_per_sqm"
                                    class="form-input"
                                    step="0.01"
                                    min="0.01"
                                    value="<?= htmlspecialchars($formValues['price_per_sqm'], ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                                <?php if (isset($errors['price_per_sqm'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['price_per_sqm'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="matMinPrice">Minimum Price (<?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?>)</label>
                                <input
                                    type="number"
                                    id="matMinPrice"
                                    name="min_price"
                                    class="form-input"
                                    step="0.01"
                                    min="0"
                                    value="<?= htmlspecialchars($formValues['min_price'], ENT_QUOTES, 'UTF-8') ?>"
                                >
                                <?php if (isset($errors['min_price'])): ?>
                                    <span class="field-error-text"><?= htmlspecialchars($errors['min_price'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="matSortOrder">Sort Order</label>
                                <input
                                    type="number"
                                    id="matSortOrder"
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
                                <label for="matDesc">Description</label>
                                <textarea
                                    id="matDesc"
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
                                <?= $isEditing ? 'Save Changes' : 'Add Material' ?>
                            </button>
                        </div>
                    </form>
                </section>

                <!-- All Materials Table -->
                <section class="admin-card" aria-labelledby="materialsListHeading">
                    <div class="card-title-row">
                        <h2 id="materialsListHeading">All Materials</h2>
                        <span class="card-subtitle"><?= count($materials) ?> total</span>
                    </div>

                    <?php if ($materials === []): ?>
                        <div class="empty-state">
                            <strong>No materials configured</strong>
                            <span>Add a banner material above to make it available in the configurator.</span>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Slug</th>
                                        <th>Rate / m&sup2;</th>
                                        <th>Min Price</th>
                                        <th>Order</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($materials as $mat): ?>
                                        <tr>
                                            <td class="order-ref-cell"><?= htmlspecialchars($mat['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($mat['slug'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="amount-cell">
                                                <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format((float) $mat['price_per_sqm'], 2) ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format((float) $mat['min_price'], 2) ?>
                                            </td>
                                            <td><?= (int) $mat['sort_order'] ?></td>
                                            <td>
                                                <span class="status-badge <?= $mat['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                                    <?= $mat['is_active'] ? 'Active' : 'Inactive' ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="./materials.php?edit=<?= (int) $mat['id'] ?>" class="btn-sm btn-outline">Edit</a>

                                                    <form
                                                        method="POST"
                                                        action="./materials.php"
                                                        style="margin:0;"
                                                        onsubmit="return confirm('<?= $mat['is_active'] ? 'Deactivate' : 'Activate' ?> this material?');"
                                                    >
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="action" value="toggle_active">
                                                        <input type="hidden" name="material_id" value="<?= (int) $mat['id'] ?>">
                                                        <input type="hidden" name="target_active" value="<?= $mat['is_active'] ? '0' : '1' ?>">
                                                        <button
                                                            type="submit"
                                                            class="btn-sm <?= $mat['is_active'] ? 'btn-danger-outline' : 'btn-success-outline' ?>"
                                                        >
                                                            <?= $mat['is_active'] ? 'Deactivate' : 'Activate' ?>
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
