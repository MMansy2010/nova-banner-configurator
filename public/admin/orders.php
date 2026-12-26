<?php
/**
 * NOVA Banner Configurator - Admin Order Management (Stage 5 Step 3D)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';
require_once SRC_PATH . '/Repositories/OrderRepository.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';

$admin = Auth::requireLogin('./login.php');
$csrfToken = Csrf::getToken();

$pdo = Database::getConnection();
$orderRepo = new OrderRepository($pdo);
$settingsRepo = new SettingsRepository($pdo);
$config = $settingsRepo->getPublicConfig();
$currencySymbol = (string) ($config['currency_symbol'] ?? '$');

$flashSuccess = '';
$flashError = '';

if (isset($_GET['saved']) && $_GET['saved'] === 'status') {
    $flashSuccess = 'Order status updated successfully.';
}

$searchQuery = trim((string) ($_REQUEST['q'] ?? ''));
$statusFilter = trim((string) ($_REQUEST['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, OrderRepository::ALLOWED_STATUSES, true)) {
    $statusFilter = '';
}
$page = filter_var($_REQUEST['page'] ?? 1, FILTER_VALIDATE_INT);
$page = ($page !== false && $page > 0) ? $page : 1;

function buildOrdersQueryParams(string $q, string $status, int $page, ?int $viewId = null): array
{
    $params = [];
    if ($viewId !== null) {
        $params['view'] = $viewId;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($status !== '') {
        $params['status'] = $status;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return $params;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!Csrf::validateToken($token)) {
        http_response_code(403);
        $flashError = 'Invalid or expired security token. Please try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'update_status') {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
            $newStatus = trim((string) ($_POST['new_status'] ?? ''));

            if ($orderId === false || $orderId <= 0) {
                http_response_code(400);
                $flashError = 'Invalid order ID.';
            } else {
                $result = $orderRepo->updateOrderStatus($orderId, $newStatus);
                if ($result['ok']) {
                    $redirectParams = buildOrdersQueryParams($searchQuery, $statusFilter, $page, $orderId);
                    $redirectParams['saved'] = 'status';
                    header('Location: ./orders.php?' . http_build_query($redirectParams), true, 302);
                    exit;
                }

                if ($result['reason'] === 'not_found') {
                    http_response_code(404);
                    $flashError = 'Order not found.';
                } else {
                    http_response_code(422);
                    $flashError = 'Invalid status transition requested.';
                    $_GET['view'] = (string) $orderId;
                }
            }
        }
    }
}

$viewOrder = null;
if (isset($_GET['view'])) {
    $viewId = filter_var($_GET['view'], FILTER_VALIDATE_INT);
    if ($viewId !== false && $viewId > 0) {
        $viewOrder = $orderRepo->findOrderDetailById($viewId);
        if ($viewOrder === null) {
            http_response_code(404);
            $flashError = 'Requested order was not found.';
        }
    }
}

$ordersPage = $viewOrder === null
    ? $orderRepo->getPaginatedOrders($searchQuery, $statusFilter, $page, 15)
    : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 15, 'total_pages' => 1];

function formatOrderStatusLabel(string $status): string
{
    return match ($status) {
        'in_production' => 'In Production',
        default         => ucfirst($status),
    };
}

function formatFinishingPricingType(string $type): string
{
    return match ($type) {
        'flat'         => 'Flat Fee',
        'per_linear_m' => 'Per Linear m',
        'per_sqm'      => 'Per m²',
        default        => $type,
    };
}

function buildOrdersPageUrl(int $targetPage, string $q, string $status): string
{
    $params = ['page' => $targetPage];
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($status !== '') {
        $params['status'] = $status;
    }
    return './orders.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders &mdash; <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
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
                    <a href="./orders.php" class="nav-item is-active" aria-current="page">
                        <span>Orders</span>
                    </a>
                    <a href="./materials.php" class="nav-item">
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
                        <h1><?= $viewOrder !== null ? 'Order ' . htmlspecialchars($viewOrder['order_number'], ENT_QUOTES, 'UTF-8') : 'Order Management' ?></h1>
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

                <?php if ($viewOrder !== null): ?>
                    <?php
                    $backParams = buildOrdersQueryParams($searchQuery, $statusFilter, $page);
                    $backUrl = './orders.php' . ($backParams !== [] ? '?' . http_build_query($backParams) : '');
                    ?>
                    <!-- Order Detail View -->
                    <div class="detail-top-bar">
                        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-sm btn-outline">&larr; Back to All Orders</a>
                        <span class="status-badge status-<?= htmlspecialchars($viewOrder['status'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars(formatOrderStatusLabel($viewOrder['status']), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>

                    <div class="detail-grid">
                        <section class="admin-card">
                            <div class="card-title-row">
                                <h2>Customer &amp; Specifications</h2>
                                <span class="card-subtitle"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($viewOrder['created_at'])), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>

                            <dl class="detail-dl">
                                <div><dt>Order Number</dt><dd><?= htmlspecialchars($viewOrder['order_number'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Customer Name</dt><dd><?= htmlspecialchars($viewOrder['customer_name'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Email</dt><dd><?= htmlspecialchars($viewOrder['customer_email'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Phone</dt><dd><?= htmlspecialchars($viewOrder['customer_phone'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                                <div><dt>Dimensions (in)</dt><dd><?= number_format($viewOrder['width_inches'], 2) ?>&Prime; &times; <?= number_format($viewOrder['height_inches'], 2) ?>&Prime;</dd></div>
                                <div><dt>Metric Size</dt><dd><?= number_format($viewOrder['width_meters'], 4) ?> m &times; <?= number_format($viewOrder['height_meters'], 4) ?> m (<?= number_format($viewOrder['area_sqm'], 4) ?> m&sup2;)</dd></div>
                                <div><dt>Quantity</dt><dd><?= (int) $viewOrder['quantity'] ?></dd></div>
                                <div><dt>Material (Snapshot)</dt><dd><?= htmlspecialchars($viewOrder['material_name_snapshot'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($viewOrder['material_rate_sqm_snapshot'], 2) ?>/m&sup2;)</dd></div>
                            </dl>

                            <?php if ($viewOrder['notes'] !== null && $viewOrder['notes'] !== ''): ?>
                                <div class="detail-notes">
                                    <strong>Customer Notes</strong>
                                    <p><?= nl2br(htmlspecialchars($viewOrder['notes'], ENT_QUOTES, 'UTF-8')) ?></p>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="admin-card">
                            <div class="card-title-row">
                                <h2>Pricing &amp; Status</h2>
                                <span class="card-subtitle"><?= htmlspecialchars($viewOrder['currency_code'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>

                            <dl class="detail-dl">
                                <div><dt>Unit Material Cost</dt><dd><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($viewOrder['unit_material_price'], 2) ?></dd></div>
                                <div><dt>Unit Finishing Cost</dt><dd><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($viewOrder['unit_finishing_price'], 2) ?></dd></div>
                                <div><dt>Unit Price</dt><dd><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($viewOrder['unit_price'], 2) ?></dd></div>
                                <div><dt>Order Total (<?= (int) $viewOrder['quantity'] ?>&times;)</dt><dd class="amount-cell"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($viewOrder['total_price'], 2) ?></dd></div>
                            </dl>

                            <?php $allowedNext = OrderRepository::getAllowedNextStatuses($viewOrder['status']); ?>
                            <div class="status-update-box">
                                <strong>Update Status</strong>
                                <?php if ($allowedNext === []): ?>
                                    <p class="card-subtitle">This order is in a terminal state (<?= htmlspecialchars(formatOrderStatusLabel($viewOrder['status']), ENT_QUOTES, 'UTF-8') ?>) and cannot transition further.</p>
                                <?php else: ?>
                                    <form method="POST" action="./orders.php" class="status-form">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="order_id" value="<?= (int) $viewOrder['id'] ?>">
                                        <input type="hidden" name="q" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="page" value="<?= (int) $page ?>">

                                        <select name="new_status" class="form-input" aria-label="New order status" required>
                                            <?php foreach ($allowedNext as $next): ?>
                                                <option value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars(formatOrderStatusLabel($next), ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button type="submit" class="btn-primary btn-primary-inline">Update</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </section>
                    </div>

                    <!-- Finishing Snapshots & Artwork Files -->
                    <div class="detail-grid">
                        <section class="admin-card">
                            <div class="card-title-row">
                                <h2>Selected Finishing Options</h2>
                                <span class="card-subtitle"><?= count($viewOrder['finishing_options']) ?> selected</span>
                            </div>
                            <?php if ($viewOrder['finishing_options'] === []): ?>
                                <p class="card-subtitle">No finishing options were selected for this order.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Option</th>
                                                <th>Pricing Type</th>
                                                <th>Rate</th>
                                                <th>Unit Fee</th>
                                                <th>Total Fee</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($viewOrder['finishing_options'] as $fin): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($fin['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><?= htmlspecialchars(formatFinishingPricingType($fin['pricing_type']), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($fin['price_value'], 2) ?></td>
                                                    <td><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($fin['unit_calculated_fee'], 2) ?></td>
                                                    <td class="amount-cell"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($fin['total_calculated_fee'], 2) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="admin-card">
                            <div class="card-title-row">
                                <h2>Uploaded Artwork Files</h2>
                                <span class="card-subtitle"><?= count($viewOrder['files']) ?> file(s)</span>
                            </div>
                            <?php if ($viewOrder['files'] === []): ?>
                                <p class="card-subtitle">No artwork file was attached to this order.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Filename</th>
                                                <th>Type</th>
                                                <th>Size</th>
                                                <th>Download</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($viewOrder['files'] as $file): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($file['original_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><?= htmlspecialchars($file['mime_type'], ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><?= number_format($file['file_size'] / 1024, 1) ?> KB</td>
                                                    <td>
                                                        <a href="./download-file.php?id=<?= (int) $file['id'] ?>" class="btn-sm btn-outline">Download</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </section>
                    </div>

                <?php else: ?>
                    <!-- Orders List View -->
                    <section class="admin-card">
                        <form method="GET" action="./orders.php" class="filter-bar">
                            <input
                                type="search"
                                name="q"
                                class="form-input"
                                value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Search by order # or customer name..."
                                aria-label="Search orders"
                            >

                            <select name="status" class="form-input" aria-label="Filter by status">
                                <option value="">All Statuses</option>
                                <?php foreach (OrderRepository::ALLOWED_STATUSES as $st): ?>
                                    <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(formatOrderStatusLabel($st), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="btn-primary btn-primary-inline">Filter</button>
                            <?php if ($searchQuery !== '' || $statusFilter !== ''): ?>
                                <a href="./orders.php" class="btn-sm btn-outline">Reset</a>
                            <?php endif; ?>
                        </form>

                        <div class="card-title-row" style="margin-top:18px;">
                            <h2>Orders</h2>
                            <span class="card-subtitle"><?= (int) $ordersPage['total'] ?> matching order(s)</span>
                        </div>

                        <?php if ($ordersPage['items'] === []): ?>
                            <div class="empty-state">
                                <strong>No matching orders found</strong>
                                <span>Try clearing your search or status filter.</span>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Order #</th>
                                            <th>Customer</th>
                                            <th>Material</th>
                                            <th>Dimensions</th>
                                            <th>Qty</th>
                                            <th>Total</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ordersPage['items'] as $ord): ?>
                                            <tr>
                                                <td class="order-ref-cell"><?= htmlspecialchars($ord['order_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars($ord['customer_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars($ord['material_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= number_format($ord['width_inches'], 1) ?>&Prime; &times; <?= number_format($ord['height_inches'], 1) ?>&Prime;</td>
                                                <td><?= (int) $ord['quantity'] ?></td>
                                                <td class="amount-cell">
                                                    <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format($ord['total_price'], 2) ?>
                                                    <small><?= htmlspecialchars($ord['currency_code'], ENT_QUOTES, 'UTF-8') ?></small>
                                                </td>
                                                <td>
                                                    <span class="status-badge status-<?= htmlspecialchars($ord['status'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars(formatOrderStatusLabel($ord['status']), ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars(date('M j, Y', strtotime($ord['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                                                <td>
                                                    <?php $viewUrl = './orders.php?' . http_build_query(buildOrdersQueryParams($searchQuery, $statusFilter, $page, (int) $ord['id'])); ?>
                                                    <a href="<?= htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-sm btn-outline">View</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if ($ordersPage['total_pages'] > 1): ?>
                                <nav class="pagination-bar" aria-label="Orders pagination">
                                    <?php if ($ordersPage['page'] > 1): ?>
                                        <a href="<?= htmlspecialchars(buildOrdersPageUrl($ordersPage['page'] - 1, $searchQuery, $statusFilter), ENT_QUOTES, 'UTF-8') ?>" class="btn-sm btn-outline">&larr; Previous</a>
                                    <?php endif; ?>
                                    <span class="card-subtitle">Page <?= (int) $ordersPage['page'] ?> of <?= (int) $ordersPage['total_pages'] ?></span>
                                    <?php if ($ordersPage['page'] < $ordersPage['total_pages']): ?>
                                        <a href="<?= htmlspecialchars(buildOrdersPageUrl($ordersPage['page'] + 1, $searchQuery, $statusFilter), ENT_QUOTES, 'UTF-8') ?>" class="btn-sm btn-outline">Next &rarr;</a>
                                    <?php endif; ?>
                                </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>
        </div>
    </div>
</body>
</html>
