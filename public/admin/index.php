<?php
/**
 * NOVA Banner Configurator - Admin Dashboard (Stage 5 Step 2)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';
require_once SRC_PATH . '/Repositories/DashboardRepository.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';

$admin = Auth::requireLogin('./login.php');
$csrfToken = Csrf::getToken();

$stats = [
    'total_orders'       => 0,
    'pending_orders'     => 0,
    'in_progress_orders' => 0,
    'completed_orders'   => 0,
    'total_revenue'      => 0.0,
];
$recentOrders = [];
$currencySymbol = '$';
$loadError = '';

try {
    $pdo = Database::getConnection();
    $dashboardRepo = new DashboardRepository($pdo);
    $settingsRepo = new SettingsRepository($pdo);

    $config = $settingsRepo->getPublicConfig();
    $currencySymbol = (string) ($config['currency_symbol'] ?? '$');
    $stats = $dashboardRepo->getSummaryStats();
    $recentOrders = $dashboardRepo->getRecentOrders(10);
} catch (Throwable $e) {
    error_log('Admin dashboard error: ' . $e->getMessage());
    $loadError = 'Unable to load dashboard metrics right now.';
}

function formatStatusLabel(string $status): string
{
    return match ($status) {
        'in_production' => 'In Production',
        default         => ucfirst($status),
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard &mdash; <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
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
                    <a href="./index.php" class="nav-item is-active" aria-current="page">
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
                        <h1>Dashboard</h1>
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
                <?php if ($loadError !== ''): ?>
                    <div class="alert alert-error" role="alert">
                        <?= htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <!-- KPI Summary Cards -->
                <section class="kpi-grid" aria-label="Order statistics">
                    <article class="kpi-card">
                        <span class="kpi-label">Total Orders</span>
                        <strong class="kpi-value"><?= (int) $stats['total_orders'] ?></strong>
                    </article>

                    <article class="kpi-card">
                        <span class="kpi-label">Pending Orders</span>
                        <strong class="kpi-value"><?= (int) $stats['pending_orders'] ?></strong>
                    </article>

                    <article class="kpi-card">
                        <span class="kpi-label">In Progress</span>
                        <strong class="kpi-value"><?= (int) $stats['in_progress_orders'] ?></strong>
                    </article>

                    <article class="kpi-card">
                        <span class="kpi-label">Completed</span>
                        <strong class="kpi-value"><?= (int) $stats['completed_orders'] ?></strong>
                    </article>

                    <article class="kpi-card is-accent">
                        <span class="kpi-label">Total Revenue</span>
                        <strong class="kpi-value">
                            <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format((float) $stats['total_revenue'], 2) ?>
                        </strong>
                    </article>
                </section>

                <!-- Recent Orders Table -->
                <section class="admin-card" aria-labelledby="recentOrdersHeading">
                    <div class="card-title-row">
                        <h2 id="recentOrdersHeading">Recent Orders</h2>
                        <span class="card-subtitle">Latest 10 banner orders</span>
                    </div>

                    <?php if ($recentOrders === []): ?>
                        <div class="empty-state">
                            <strong>No orders yet</strong>
                            <span>Submitted customer banner orders will appear here automatically.</span>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Order #</th>
                                        <th>Customer</th>
                                        <th>Material</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentOrders as $order): ?>
                                        <tr>
                                            <td class="order-ref-cell"><?= htmlspecialchars($order['order_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($order['material_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="amount-cell">
                                                <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') . number_format((float) $order['total_price'], 2) ?>
                                            </td>
                                            <td>
                                                <span class="status-badge status-<?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars(formatStatusLabel($order['status']), ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                            </td>
                                            <td><?= htmlspecialchars(date('M j, Y g:i A', strtotime($order['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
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
