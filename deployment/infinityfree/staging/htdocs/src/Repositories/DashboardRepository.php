<?php
/**
 * NOVA Banner Configurator - Admin Dashboard Repository
 *
 * Computes real-time order KPIs and recent orders from the orders table
 * using PDO prepared statements.
 */

declare(strict_types=1);

class DashboardRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Returns aggregate order counts and total non-cancelled revenue.
     *
     * @return array{
     *     total_orders: int,
     *     pending_orders: int,
     *     in_progress_orders: int,
     *     completed_orders: int,
     *     total_revenue: float
     * }
     */
    public function getSummaryStats(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_orders,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'in_production') THEN 1 ELSE 0 END), 0) AS in_progress_orders,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_orders,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_price ELSE 0 END), 0) AS total_revenue
             FROM orders"
        );
        $stmt->execute();

        $row = $stmt->fetch();
        if (!$row) {
            return [
                'total_orders'       => 0,
                'pending_orders'     => 0,
                'in_progress_orders' => 0,
                'completed_orders'   => 0,
                'total_revenue'      => 0.0,
            ];
        }

        return [
            'total_orders'       => (int) $row['total_orders'],
            'pending_orders'     => (int) $row['pending_orders'],
            'in_progress_orders' => (int) $row['in_progress_orders'],
            'completed_orders'   => (int) $row['completed_orders'],
            'total_revenue'      => round((float) $row['total_revenue'], 2),
        ];
    }

    /**
     * Returns the most recent orders without exposing sensitive contact fields.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRecentOrders(int $limit = 10): array
    {
        $safeLimit = max(1, min(50, $limit));

        $stmt = $this->pdo->prepare(
            'SELECT order_number, customer_name, material_name_snapshot,
                    total_price, currency_code, status, created_at
             FROM orders
             ORDER BY created_at DESC, id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static function (array $row): array {
            return [
                'order_number'  => (string) $row['order_number'],
                'customer_name' => (string) $row['customer_name'],
                'material_name' => (string) $row['material_name_snapshot'],
                'total_price'   => round((float) $row['total_price'], 2),
                'currency_code' => (string) $row['currency_code'],
                'status'        => (string) $row['status'],
                'created_at'    => (string) $row['created_at'],
            ];
        }, $stmt->fetchAll());
    }
}
