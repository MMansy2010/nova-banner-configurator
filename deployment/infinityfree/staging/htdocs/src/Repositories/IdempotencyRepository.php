<?php
/**
 * NOVA Banner Configurator - Idempotency Repository
 *
 * Provides durable, database-backed idempotency locking with a UNIQUE
 * constraint and SHA-256 payload binding. Stores no sensitive PII.
 */

declare(strict_types=1);

class IdempotencyRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Attempts to acquire an idempotency lock for the given key and payload hash.
     *
     * @return array{acquired: bool, reason?: string, order_id?: int|null}
     */
    public function acquire(string $key, string $payloadHash): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO order_idempotency (idempotency_key, payload_hash, status)
                 VALUES (:key, :hash, :status)'
            );
            $stmt->execute([
                ':key'    => $key,
                ':hash'   => $payloadHash,
                ':status' => 'processing',
            ]);

            return ['acquired' => true];
        } catch (PDOException $e) {
            // SQLSTATE 23000 = integrity constraint violation (duplicate idempotency_key)
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }

        $existing = $this->findByKey($key);
        if ($existing === null) {
            return ['acquired' => false, 'reason' => 'processing', 'order_id' => null];
        }

        if (!hash_equals((string) $existing['payload_hash'], $payloadHash)) {
            return ['acquired' => false, 'reason' => 'mismatch', 'order_id' => null];
        }

        if ($existing['status'] === 'completed' && $existing['order_id'] !== null) {
            return [
                'acquired' => false,
                'reason'   => 'completed',
                'order_id' => (int) $existing['order_id'],
            ];
        }

        return ['acquired' => false, 'reason' => 'processing', 'order_id' => null];
    }

    public function markCompleted(string $key, int $orderId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE order_idempotency
             SET status = :status, order_id = :order_id
             WHERE idempotency_key = :key'
        );
        $stmt->execute([
            ':status'   => 'completed',
            ':order_id' => $orderId,
            ':key'      => $key,
        ]);
    }

    public function release(string $key): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM order_idempotency
             WHERE idempotency_key = :key AND status = :status'
        );
        $stmt->execute([
            ':key'    => $key,
            ':status' => 'processing',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByKey(string $key): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, idempotency_key, payload_hash, order_id, status
             FROM order_idempotency
             WHERE idempotency_key = :key
             LIMIT 1'
        );
        $stmt->execute([':key' => $key]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
