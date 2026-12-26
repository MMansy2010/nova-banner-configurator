<?php
/**
 * NOVA Banner Configurator - Finishing Options Repository
 *
 * Customer-facing read operations for active finishing options.
 */

declare(strict_types=1);

class FinishingRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Returns all active finishing options ordered by sort_order, then id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActive(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, code, description, pricing_type, price_value, sort_order
             FROM finishing_options
             WHERE is_active = 1
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute();

        return array_map([$this, 'formatRow'], $stmt->fetchAll());
    }

    /**
     * Fetches active finishing options matching the given list of IDs.
     *
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function findActiveByIds(array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $sql = sprintf(
            'SELECT id, name, code, description, pricing_type, price_value, sort_order
             FROM finishing_options
             WHERE is_active = 1 AND id IN (%s)
             ORDER BY sort_order ASC, id ASC',
            $placeholders
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($cleanIds);

        return array_map([$this, 'formatRow'], $stmt->fetchAll());
    }

    /**
     * Returns all finishing options (active and inactive) for the admin panel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAll(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, code, description, pricing_type, price_value, is_active, sort_order, created_at, updated_at
             FROM finishing_options
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute();

        return array_map([$this, 'formatAdminRow'], $stmt->fetchAll());
    }

    /**
     * Finds any finishing option by ID (active or inactive) for admin editing.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, code, description, pricing_type, price_value, is_active, sort_order, created_at, updated_at
             FROM finishing_options
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch();
        return $row ? $this->formatAdminRow($row) : null;
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT id FROM finishing_options WHERE code = :code AND id <> :exclude_id LIMIT 1'
            );
            $stmt->execute([':code' => $code, ':exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT id FROM finishing_options WHERE code = :code LIMIT 1'
            );
            $stmt->execute([':code' => $code]);
        }

        return (bool) $stmt->fetch();
    }

    /**
     * @param array{name: string, code: string, description: string, pricing_type: string, price_value: float, is_active: int, sort_order: int} $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO finishing_options (name, code, description, pricing_type, price_value, is_active, sort_order)
             VALUES (:name, :code, :description, :pricing_type, :price_value, :is_active, :sort_order)'
        );
        $stmt->execute([
            ':name'         => $data['name'],
            ':code'         => $data['code'],
            ':description'  => $data['description'],
            ':pricing_type' => $data['pricing_type'],
            ':price_value'  => round($data['price_value'], 2),
            ':is_active'    => $data['is_active'],
            ':sort_order'   => $data['sort_order'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array{name: string, code: string, description: string, pricing_type: string, price_value: float, is_active: int, sort_order: int} $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE finishing_options
             SET name = :name,
                 code = :code,
                 description = :description,
                 pricing_type = :pricing_type,
                 price_value = :price_value,
                 is_active = :is_active,
                 sort_order = :sort_order
             WHERE id = :id'
        );

        return $stmt->execute([
            ':name'         => $data['name'],
            ':code'         => $data['code'],
            ':description'  => $data['description'],
            ':pricing_type' => $data['pricing_type'],
            ':price_value'  => round($data['price_value'], 2),
            ':is_active'    => $data['is_active'],
            ':sort_order'   => $data['sort_order'],
            ':id'           => $id,
        ]);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE finishing_options SET is_active = :is_active WHERE id = :id'
        );

        return $stmt->execute([
            ':is_active' => $isActive ? 1 : 0,
            ':id'        => $id,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'name'         => (string) $row['name'],
            'code'         => (string) $row['code'],
            'description'  => (string) ($row['description'] ?? ''),
            'pricing_type' => (string) $row['pricing_type'],
            'price_value'  => round((float) $row['price_value'], 2),
            'sort_order'   => (int) $row['sort_order'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatAdminRow(array $row): array
    {
        $base = $this->formatRow($row);
        $base['is_active'] = ((int) $row['is_active']) === 1;
        $base['created_at'] = (string) ($row['created_at'] ?? '');
        $base['updated_at'] = (string) ($row['updated_at'] ?? '');
        return $base;
    }
}
