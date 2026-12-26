<?php
/**
 * NOVA Banner Configurator - Settings Repository
 *
 * Reads and type-casts configurator settings from the database.
 */

declare(strict_types=1);

class SettingsRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Returns all settings keyed by setting_key with values cast to their configured type.
     *
     * @return array<string, mixed>
     */
    public function getAll(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT setting_key, setting_value, setting_type FROM settings'
        );
        $stmt->execute();

        $settings = [];
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = $this->castValue(
                (string) $row['setting_value'],
                (string) $row['setting_type']
            );
        }

        return $settings;
    }

    /**
     * Returns the public configurator settings needed by the customer UI and pricing engine.
     *
     * @return array<string, mixed>
     */
    public function getPublicConfig(): array
    {
        $all = $this->getAll();

        $extensionsRaw = (string) ($all['allowed_upload_extensions'] ?? 'pdf,png,jpg,jpeg');
        $allowedExtensions = array_values(array_filter(array_map(
            static fn (string $ext): string => strtolower(trim($ext)),
            explode(',', $extensionsRaw)
        )));

        return [
            'min_width_inches'          => (float) ($all['min_width_inches'] ?? 12.0),
            'max_width_inches'          => (float) ($all['max_width_inches'] ?? 600.0),
            'min_height_inches'         => (float) ($all['min_height_inches'] ?? 12.0),
            'max_height_inches'         => (float) ($all['max_height_inches'] ?? 240.0),
            'min_quantity'              => (int) ($all['min_quantity'] ?? 1),
            'max_quantity'              => (int) ($all['max_quantity'] ?? 500),
            'max_upload_mb'             => (int) ($all['max_upload_mb'] ?? 25),
            'allowed_upload_extensions' => $allowedExtensions,
            'currency_code'             => (string) ($all['currency_code'] ?? 'USD'),
            'currency_symbol'           => (string) ($all['currency_symbol'] ?? '$'),
            'inches_to_meters'          => INCHES_TO_METERS,
        ];
    }

    /**
     * Returns raw settings rows with metadata for the admin settings page.
     *
     * @return array<string, array{setting_key: string, setting_value: string, setting_type: string, description: string, updated_at: string}>
     */
    public function getAllWithMetadata(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT setting_key, setting_value, setting_type, description, updated_at
             FROM settings
             ORDER BY id ASC'
        );
        $stmt->execute();

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) $row['setting_key'];
            $result[$key] = [
                'setting_key'   => $key,
                'setting_value' => (string) $row['setting_value'],
                'setting_type'  => (string) $row['setting_type'],
                'description'   => (string) ($row['description'] ?? ''),
                'updated_at'    => (string) ($row['updated_at'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * Updates allowed editable settings atomically inside a transaction.
     * Security-sensitive settings (e.g. allowed_upload_extensions, max_upload_mb)
     * are intentionally excluded from this allowlist.
     *
     * @param array<string, string> $values
     */
    public function updateEditableSettings(array $values): void
    {
        $editableKeys = [
            'min_width_inches',
            'max_width_inches',
            'min_height_inches',
            'max_height_inches',
            'min_quantity',
            'max_quantity',
            'currency_code',
            'currency_symbol',
        ];

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE settings SET setting_value = :value WHERE setting_key = :key'
            );

            foreach ($editableKeys as $key) {
                if (array_key_exists($key, $values)) {
                    $stmt->execute([
                        ':value' => $values[$key],
                        ':key'   => $key,
                    ]);
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function castValue(string $value, string $type): mixed
    {
        return match ($type) {
            'int'   => (int) $value,
            'float' => (float) $value,
            'bool'  => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'json'  => json_decode($value, true),
            default => $value,
        };
    }
}
