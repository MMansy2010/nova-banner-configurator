<?php
/**
 * NOVA Banner Configurator - Material Repository
 *
 * Customer-facing read operations for active banner materials.
 */

declare(strict_types=1);

class MaterialRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Returns all active materials ordered by sort_order, then id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActive(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, slug, description, price_per_sqm, min_price, sort_order
             FROM materials
             WHERE is_active = 1
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute();

        return array_map([$this, 'formatRow'], $stmt->fetchAll());
    }

    /**
     * Finds a single active material by ID, or returns null if not found/inactive.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, slug, description, price_per_sqm, min_price, sort_order
             FROM materials
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch();
        return $row ? $this->formatRow($row) : null;
    }

    /**
     * Returns all materials (active and inactive) for the admin panel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAll(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, slug, description, price_per_sqm, min_price, is_active, sort_order, created_at, updated_at
             FROM materials
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute();

        return array_map([$this, 'formatAdminRow'], $stmt->fetchAll());
    }

    /**
     * Finds any material by ID (active or inactive) for admin editing.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, slug, description, price_per_sqm, min_price, is_active, sort_order, created_at, updated_at
             FROM materials
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch();
        return $row ? $this->formatAdminRow($row) : null;
    }

    public function slugExists(string $slug, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT id FROM materials WHERE slug = :slug AND id <> :exclude_id LIMIT 1'
            );
            $stmt->execute([':slug' => $slug, ':exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT id FROM materials WHERE slug = :slug LIMIT 1'
            );
            $stmt->execute([':slug' => $slug]);
        }

        return (bool) $stmt->fetch();
    }

    /**
     * @param array{name: string, slug: string, description: string, price_per_sqm: float, min_price: float, is_active: int, sort_order: int} $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO materials (name, slug, description, price_per_sqm, min_price, is_active, sort_order)
             VALUES (:name, :slug, :description, :price_per_sqm, :min_price, :is_active, :sort_order)'
        );
        $stmt->execute([
            ':name'          => $data['name'],
            ':slug'          => $data['slug'],
            ':description'   => $data['description'],
            ':price_per_sqm' => round($data['price_per_sqm'], 2),
            ':min_price'     => round($data['min_price'], 2),
            ':is_active'     => $data['is_active'],
            ':sort_order'    => $data['sort_order'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array{name: string, slug: string, description: string, price_per_sqm: float, min_price: float, is_active: int, sort_order: int} $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE materials
             SET name = :name,
                 slug = :slug,
                 description = :description,
                 price_per_sqm = :price_per_sqm,
                 min_price = :min_price,
                 is_active = :is_active,
                 sort_order = :sort_order
             WHERE id = :id'
        );

        return $stmt->execute([
            ':name'          => $data['name'],
            ':slug'          => $data['slug'],
            ':description'   => $data['description'],
            ':price_per_sqm' => round($data['price_per_sqm'], 2),
            ':min_price'     => round($data['min_price'], 2),
            ':is_active'     => $data['is_active'],
            ':sort_order'    => $data['sort_order'],
            ':id'            => $id,
        ]);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE materials SET is_active = :is_active WHERE id = :id'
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
            'id'            => (int) $row['id'],
            'name'          => (string) $row['name'],
            'slug'          => (string) $row['slug'],
            'description'   => (string) ($row['description'] ?? ''),
            'price_per_sqm' => round((float) $row['price_per_sqm'], 2),
            'min_price'     => round((float) $row['min_price'], 2),
            'sort_order'    => (int) $row['sort_order'],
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
