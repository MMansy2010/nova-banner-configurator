<?php
/**
 * NOVA Banner Configurator - File-Backed Login Rate Limiter
 *
 * Tracks failed login attempts per IP/identifier key inside storage/rate_limits/
 * to mitigate brute-force login attempts without requiring extra DB tables.
 */

declare(strict_types=1);

class LoginRateLimiter
{
    private string $storageDir;
    private int $maxAttempts;
    private int $windowSeconds;

    public function __construct(
        ?string $storageDir = null,
        int $maxAttempts = 5,
        int $windowSeconds = 900
    ) {
        $this->storageDir = $storageDir ?? (STORAGE_PATH . DIRECTORY_SEPARATOR . 'rate_limits');
        $this->maxAttempts = $maxAttempts;
        $this->windowSeconds = $windowSeconds;
    }

    public static function buildKey(string $ip, string $identifier): string
    {
        return hash('sha256', strtolower(trim($ip)) . '|' . strtolower(trim($identifier)));
    }

    public function tooManyAttempts(string $key): bool
    {
        $data = $this->readBucket($key);
        if ($data === null) {
            return false;
        }

        if ((time() - $data['first_attempt']) >= $this->windowSeconds) {
            $this->clear($key);
            return false;
        }

        return $data['attempts'] >= $this->maxAttempts;
    }

    public function remainingSeconds(string $key): int
    {
        $data = $this->readBucket($key);
        if ($data === null) {
            return 0;
        }

        $remaining = $this->windowSeconds - (time() - $data['first_attempt']);
        return max(0, $remaining);
    }

    public function hit(string $key): void
    {
        $this->ensureDirectory();
        $path = $this->filePath($key);
        $now = time();

        $fp = @fopen($path, 'c+');
        if ($fp === false) {
            return;
        }

        try {
            if (flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

                if (!is_array($data) || !isset($data['first_attempt'], $data['attempts']) || ($now - (int) $data['first_attempt']) >= $this->windowSeconds) {
                    $data = [
                        'first_attempt' => $now,
                        'attempts'      => 1,
                    ];
                } else {
                    $data['attempts'] = (int) $data['attempts'] + 1;
                }

                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($data));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
        }
    }

    public function clear(string $key): void
    {
        $path = $this->filePath($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array{first_attempt: int, attempts: int}|null
     */
    private function readBucket(string $key): ?array
    {
        $path = $this->filePath($key);
        if (!is_file($path)) {
            return null;
        }

        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return null;
        }

        try {
            if (!flock($fp, LOCK_SH)) {
                return null;
            }
            $raw = stream_get_contents($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['first_attempt'], $decoded['attempts'])) {
            return null;
        }

        return [
            'first_attempt' => (int) $decoded['first_attempt'],
            'attempts'      => (int) $decoded['attempts'],
        ];
    }

    private function filePath(string $key): string
    {
        return $this->storageDir . DIRECTORY_SEPARATOR . preg_replace('/[^a-f0-9]/', '', $key) . '.json';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0750, true);
        }
    }
}
