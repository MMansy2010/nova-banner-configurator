<?php
/**
 * NOVA Banner Configurator - Order Repository
 *
 * Persists orders, finishing option snapshots, and uploaded file metadata
 * inside an atomic database transaction.
 */

declare(strict_types=1);

class OrderRepository
{
    public const ALLOWED_STATUSES = [
        'pending',
        'confirmed',
        'in_production',
        'completed',
        'cancelled',
    ];

    /** @var array<string, array<int, string>> */
    public const ALLOWED_TRANSITIONS = [
        'pending'       => ['confirmed', 'in_production', 'cancelled'],
        'confirmed'     => ['in_production', 'cancelled'],
        'in_production' => ['completed', 'cancelled'],
        'completed'     => [],
        'cancelled'     => [],
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Executes a callback inside a database transaction if one is not already active.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function runInTransaction(callable $callback): mixed
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $result = $callback();
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reconstructs a sanitized order confirmation payload by order ID (for idempotent replays).
     *
     * @return array<string, mixed>|null
     */
    public function findConfirmationById(int $orderId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, order_number, status, customer_name,
                    width_inches, height_inches, width_meters, height_meters, area_sqm, perimeter_m,
                    quantity, material_id, material_name_snapshot, material_rate_sqm_snapshot,
                    unit_material_price, unit_finishing_price, unit_price, total_price, currency_code
             FROM orders
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }

        $finStmt = $this->pdo->prepare(
            'SELECT finishing_option_id AS id, option_name_snapshot AS name,
                    pricing_type_snapshot AS pricing_type, price_value_snapshot AS price_value,
                    unit_calculated_fee, total_calculated_fee
             FROM order_finishing_options
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $finStmt->execute([':order_id' => $orderId]);
        $finishings = array_map(static function (array $row): array {
            return [
                'id'                   => (int) $row['id'],
                'name'                 => (string) $row['name'],
                'pricing_type'         => (string) $row['pricing_type'],
                'price_value'          => (float) $row['price_value'],
                'unit_calculated_fee'  => (float) $row['unit_calculated_fee'],
                'total_calculated_fee' => (float) $row['total_calculated_fee'],
            ];
        }, $finStmt->fetchAll());

        $fileStmt = $this->pdo->prepare(
            'SELECT original_name, file_size
             FROM order_files
             WHERE order_id = :order_id
             LIMIT 1'
        );
        $fileStmt->execute([':order_id' => $orderId]);
        $file = $fileStmt->fetch();

        return [
            'order_id'      => (int) $order['id'],
            'order_number'  => (string) $order['order_number'],
            'status'        => (string) $order['status'],
            'customer_name' => (string) $order['customer_name'],
            'dimensions'    => [
                'width_inches'  => (float) $order['width_inches'],
                'height_inches' => (float) $order['height_inches'],
                'width_meters'  => (float) $order['width_meters'],
                'height_meters' => (float) $order['height_meters'],
                'area_sqm'      => (float) $order['area_sqm'],
                'perimeter_m'   => (float) $order['perimeter_m'],
            ],
            'material' => [
                'id'            => (int) $order['material_id'],
                'name'          => (string) $order['material_name_snapshot'],
                'price_per_sqm' => (float) $order['material_rate_sqm_snapshot'],
            ],
            'finishing_options' => $finishings,
            'pricing'           => [
                'unit_material_price'  => (float) $order['unit_material_price'],
                'unit_finishing_price' => (float) $order['unit_finishing_price'],
                'unit_price'           => (float) $order['unit_price'],
                'quantity'             => (int) $order['quantity'],
                'total_price'          => (float) $order['total_price'],
                'currency_code'        => (string) $order['currency_code'],
            ],
            'artwork' => $file ? [
                'original_name' => (string) $file['original_name'],
                'file_size'     => (int) $file['file_size'],
            ] : null,
        ];
    }

    /**
     * Inserts an order, its finishing options, and optional artwork file metadata atomically.
     *
     * @param array<string, mixed>      $customer
     * @param array<string, mixed>      $quote
     * @param array<string, mixed>|null $fileMeta
     * @return array<string, mixed>     Sanitized order confirmation payload
     */
    public function createOrder(array $customer, array $quote, ?array $fileMeta = null): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $orderNumber = $this->generateUniqueOrderNumber();

            $dims = $quote['dimensions'];
            $mat = $quote['material'];
            $pricing = $quote['pricing'];

            $orderStmt = $this->pdo->prepare(
                'INSERT INTO orders (
                    order_number,
                    customer_name,
                    customer_email,
                    customer_phone,
                    width_inches,
                    height_inches,
                    width_meters,
                    height_meters,
                    area_sqm,
                    perimeter_m,
                    quantity,
                    material_id,
                    material_name_snapshot,
                    material_rate_sqm_snapshot,
                    unit_material_price,
                    unit_finishing_price,
                    unit_price,
                    total_price,
                    currency_code,
                    notes,
                    status
                ) VALUES (
                    :order_number,
                    :customer_name,
                    :customer_email,
                    :customer_phone,
                    :width_inches,
                    :height_inches,
                    :width_meters,
                    :height_meters,
                    :area_sqm,
                    :perimeter_m,
                    :quantity,
                    :material_id,
                    :material_name_snapshot,
                    :material_rate_sqm_snapshot,
                    :unit_material_price,
                    :unit_finishing_price,
                    :unit_price,
                    :total_price,
                    :currency_code,
                    :notes,
                    :status
                )'
            );

            $orderStmt->execute([
                ':order_number'               => $orderNumber,
                ':customer_name'              => $customer['customer_name'],
                ':customer_email'             => $customer['customer_email'],
                ':customer_phone'             => $customer['customer_phone'],
                ':width_inches'               => $dims['width_inches'],
                ':height_inches'              => $dims['height_inches'],
                ':width_meters'               => $dims['width_meters'],
                ':height_meters'              => $dims['height_meters'],
                ':area_sqm'                   => $dims['area_sqm'],
                ':perimeter_m'                => $dims['perimeter_m'],
                ':quantity'                   => $pricing['quantity'],
                ':material_id'                => $mat['id'],
                ':material_name_snapshot'     => $mat['name'],
                ':material_rate_sqm_snapshot' => $mat['price_per_sqm'],
                ':unit_material_price'        => $pricing['unit_material_price'],
                ':unit_finishing_price'       => $pricing['unit_finishing_price'],
                ':unit_price'                 => $pricing['unit_price'],
                ':total_price'                => $pricing['total_price'],
                ':currency_code'              => $pricing['currency_code'],
                ':notes'                      => $customer['notes'],
                ':status'                     => 'pending',
            ]);

            $orderId = (int) $this->pdo->lastInsertId();

            if (!empty($quote['finishing_options'])) {
                $finStmt = $this->pdo->prepare(
                    'INSERT INTO order_finishing_options (
                        order_id,
                        finishing_option_id,
                        option_name_snapshot,
                        pricing_type_snapshot,
                        price_value_snapshot,
                        unit_calculated_fee,
                        total_calculated_fee
                    ) VALUES (
                        :order_id,
                        :finishing_option_id,
                        :option_name_snapshot,
                        :pricing_type_snapshot,
                        :price_value_snapshot,
                        :unit_calculated_fee,
                        :total_calculated_fee
                    )'
                );

                foreach ($quote['finishing_options'] as $opt) {
                    $finStmt->execute([
                        ':order_id'              => $orderId,
                        ':finishing_option_id'   => $opt['id'],
                        ':option_name_snapshot'  => $opt['name'],
                        ':pricing_type_snapshot' => $opt['pricing_type'],
                        ':price_value_snapshot'  => $opt['price_value'],
                        ':unit_calculated_fee'   => $opt['unit_calculated_fee'],
                        ':total_calculated_fee'  => $opt['total_calculated_fee'],
                    ]);
                }
            }

            if ($fileMeta !== null) {
                $fileStmt = $this->pdo->prepare(
                    'INSERT INTO order_files (
                        order_id,
                        original_name,
                        stored_name,
                        mime_type,
                        file_size,
                        storage_path
                    ) VALUES (
                        :order_id,
                        :original_name,
                        :stored_name,
                        :mime_type,
                        :file_size,
                        :storage_path
                    )'
                );

                $fileStmt->execute([
                    ':order_id'      => $orderId,
                    ':original_name' => $fileMeta['original_name'],
                    ':stored_name'   => $fileMeta['stored_name'],
                    ':mime_type'     => $fileMeta['mime_type'],
                    ':file_size'     => $fileMeta['file_size'],
                    ':storage_path'  => $fileMeta['storage_path'],
                ]);
            }

            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            return [
                'order_id'          => $orderId,
                'order_number'      => $orderNumber,
                'status'            => 'pending',
                'customer_name'     => $customer['customer_name'],
                'dimensions'        => $dims,
                'material'          => $mat,
                'finishing_options' => $quote['finishing_options'],
                'pricing'           => $pricing,
                'artwork'           => $fileMeta !== null ? [
                    'original_name' => $fileMeta['original_name'],
                    'file_size'     => $fileMeta['file_size'],
                ] : null,
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function generateUniqueOrderNumber(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $candidate = 'NV-' . strtoupper(bin2hex(random_bytes(5)));
            $stmt = $this->pdo->prepare('SELECT id FROM orders WHERE order_number = :num LIMIT 1');
            $stmt->execute([':num' => $candidate]);
            if (!$stmt->fetch()) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to generate a unique order reference.');
    }

    /**
     * Returns allowed next statuses for a given current status.
     *
     * @return array<int, string>
     */
    public static function getAllowedNextStatuses(string $currentStatus): array
    {
        return self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
    }

    /**
     * Returns paginated orders filtered by optional search query and status.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function getPaginatedOrders(?string $search = null, ?string $status = null, int $page = 1, int $perPage = 15): array
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, min(50, $perPage));

        $where = [];
        $params = [];

        $cleanSearch = trim((string) $search);
        if ($cleanSearch !== '') {
            $where[] = '(order_number LIKE ? OR customer_name LIKE ?)';
            $like = '%' . $cleanSearch . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $cleanStatus = trim((string) $status);
        if ($cleanStatus !== '' && in_array($cleanStatus, self::ALLOWED_STATUSES, true)) {
            $where[] = 'status = ?';
            $params[] = $cleanStatus;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM orders {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $safePerPage));
        $safePage = min($safePage, $totalPages);
        $offset = ($safePage - 1) * $safePerPage;

        $listSql = "SELECT id, order_number, customer_name, material_name_snapshot,
                           width_inches, height_inches, quantity, total_price, currency_code,
                           status, created_at
                    FROM orders
                    {$whereSql}
                    ORDER BY created_at DESC, id DESC
                    LIMIT ? OFFSET ?";

        $listStmt = $this->pdo->prepare($listSql);
        $idx = 1;
        foreach ($params as $p) {
            $listStmt->bindValue($idx++, $p, PDO::PARAM_STR);
        }
        $listStmt->bindValue($idx++, $safePerPage, PDO::PARAM_INT);
        $listStmt->bindValue($idx, $offset, PDO::PARAM_INT);
        $listStmt->execute();

        $items = array_map(static function (array $row): array {
            return [
                'id'            => (int) $row['id'],
                'order_number'  => (string) $row['order_number'],
                'customer_name' => (string) $row['customer_name'],
                'material_name' => (string) $row['material_name_snapshot'],
                'width_inches'  => (float) $row['width_inches'],
                'height_inches' => (float) $row['height_inches'],
                'quantity'      => (int) $row['quantity'],
                'total_price'   => round((float) $row['total_price'], 2),
                'currency_code' => (string) $row['currency_code'],
                'status'        => (string) $row['status'],
                'created_at'    => (string) $row['created_at'],
            ];
        }, $listStmt->fetchAll());

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $safePage,
            'per_page'    => $safePerPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Fetches full order details including customer contact, snapshots, finishing options, and artwork metadata.
     *
     * @return array<string, mixed>|null
     */
    public function findOrderDetailById(int $orderId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, order_number, customer_name, customer_email, customer_phone,
                    width_inches, height_inches, width_meters, height_meters, area_sqm, perimeter_m,
                    quantity, material_id, material_name_snapshot, material_rate_sqm_snapshot,
                    unit_material_price, unit_finishing_price, unit_price, total_price,
                    currency_code, notes, status, created_at, updated_at
             FROM orders
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }

        $finStmt = $this->pdo->prepare(
            'SELECT option_name_snapshot, pricing_type_snapshot, price_value_snapshot,
                    unit_calculated_fee, total_calculated_fee
             FROM order_finishing_options
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $finStmt->execute([':order_id' => $orderId]);
        $finishings = array_map(static function (array $row): array {
            return [
                'name'                 => (string) $row['option_name_snapshot'],
                'pricing_type'         => (string) $row['pricing_type_snapshot'],
                'price_value'          => round((float) $row['price_value_snapshot'], 2),
                'unit_calculated_fee'  => round((float) $row['unit_calculated_fee'], 2),
                'total_calculated_fee' => round((float) $row['total_calculated_fee'], 2),
            ];
        }, $finStmt->fetchAll());

        $fileStmt = $this->pdo->prepare(
            'SELECT id, original_name, mime_type, file_size, created_at
             FROM order_files
             WHERE order_id = :order_id
             ORDER BY id ASC'
        );
        $fileStmt->execute([':order_id' => $orderId]);
        $files = array_map(static function (array $row): array {
            return [
                'id'            => (int) $row['id'],
                'original_name' => (string) $row['original_name'],
                'mime_type'     => (string) $row['mime_type'],
                'file_size'     => (int) $row['file_size'],
                'created_at'    => (string) $row['created_at'],
            ];
        }, $fileStmt->fetchAll());

        return [
            'id'                         => (int) $order['id'],
            'order_number'               => (string) $order['order_number'],
            'customer_name'              => (string) $order['customer_name'],
            'customer_email'             => (string) $order['customer_email'],
            'customer_phone'             => (string) $order['customer_phone'],
            'width_inches'               => (float) $order['width_inches'],
            'height_inches'              => (float) $order['height_inches'],
            'width_meters'               => (float) $order['width_meters'],
            'height_meters'              => (float) $order['height_meters'],
            'area_sqm'                   => (float) $order['area_sqm'],
            'perimeter_m'                => (float) $order['perimeter_m'],
            'quantity'                   => (int) $order['quantity'],
            'material_name_snapshot'     => (string) $order['material_name_snapshot'],
            'material_rate_sqm_snapshot' => round((float) $order['material_rate_sqm_snapshot'], 2),
            'unit_material_price'        => round((float) $order['unit_material_price'], 2),
            'unit_finishing_price'       => round((float) $order['unit_finishing_price'], 2),
            'unit_price'                 => round((float) $order['unit_price'], 2),
            'total_price'                => round((float) $order['total_price'], 2),
            'currency_code'              => (string) $order['currency_code'],
            'notes'                      => $order['notes'] !== null ? (string) $order['notes'] : null,
            'status'                     => (string) $order['status'],
            'created_at'                 => (string) $order['created_at'],
            'updated_at'                 => (string) $order['updated_at'],
            'finishing_options'          => $finishings,
            'files'                      => $files,
        ];
    }

    /**
     * Fetches file metadata for authenticated download.
     *
     * @return array<string, mixed>|null
     */
    public function findOrderFileById(int $fileId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, order_id, original_name, stored_name, mime_type, file_size, storage_path
             FROM order_files
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $fileId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Atomically validates and updates an order's status using row locking.
     *
     * @return array{ok: bool, reason: string}
     */
    public function updateOrderStatus(int $orderId, string $newStatus): array
    {
        if (!in_array($newStatus, self::ALLOWED_STATUSES, true)) {
            return ['ok' => false, 'reason' => 'invalid_status'];
        }

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare('SELECT status FROM orders WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute([':id' => $orderId]);
            $row = $stmt->fetch();

            if (!$row) {
                $this->pdo->rollBack();
                return ['ok' => false, 'reason' => 'not_found'];
            }

            $currentStatus = (string) $row['status'];
            $allowedNext = self::getAllowedNextStatuses($currentStatus);

            if (!in_array($newStatus, $allowedNext, true)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'reason' => 'invalid_transition'];
            }

            $upd = $this->pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
            $upd->execute([':status' => $newStatus, ':id' => $orderId]);

            $this->pdo->commit();
            return ['ok' => true, 'reason' => 'updated'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
