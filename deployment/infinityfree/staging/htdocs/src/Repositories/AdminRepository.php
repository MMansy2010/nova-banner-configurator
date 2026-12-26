<?php
/**
 * NOVA Banner Configurator - Admin User Repository
 *
 * PDO data access for administrator authentication.
 */

declare(strict_types=1);

class AdminRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Finds an active admin user by username or email.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByIdentifier(string $identifier): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, password_hash, is_active, last_login_at
             FROM admin_users
             WHERE (username = :username OR email = :email) AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([
            ':username' => $identifier,
            ':email'    => $identifier,
        ]);

        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateLastLogin(int $adminId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE admin_users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $stmt->execute([':id' => $adminId]);
    }

    public function isActiveById(int $adminId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM admin_users WHERE id = :id AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([':id' => $adminId]);

        return (bool) $stmt->fetchColumn();
    }
}
