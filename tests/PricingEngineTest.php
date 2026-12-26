<?php
/**
 * NOVA Banner Configurator - Stage 2 PricingEngine Test Suite
 *
 * Run with: C:\xampp\php\php.exe tests/PricingEngineTest.php
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once SRC_PATH . '/PricingEngine.php';

// ---------------------------------------------------------------------------
// In-memory stub repositories (extend real repositories without needing MySQL)
// ---------------------------------------------------------------------------
final class StubSettingsRepository extends SettingsRepository
{
    public function __construct()
    {
    }

    public function getPublicConfig(): array
    {
        return [
            'min_width_inches'          => 12.0,
            'max_width_inches'          => 600.0,
            'min_height_inches'         => 12.0,
            'max_height_inches'         => 240.0,
            'min_quantity'              => 1,
            'max_quantity'              => 500,
            'max_upload_mb'             => 25,
            'allowed_upload_extensions' => ['pdf', 'png', 'jpg', 'jpeg'],
            'currency_code'             => 'USD',
            'currency_symbol'           => '$',
            'inches_to_meters'          => INCHES_TO_METERS,
        ];
    }
}

final class StubMaterialRepository extends MaterialRepository
{
    /** @var array<int, array<string, mixed>> */
    private array $materials = [
        1 => [
            'id'            => 1,
            'name'          => '13oz Frontlit Vinyl',
            'slug'          => '13oz-frontlit-vinyl',
            'description'   => 'Standard vinyl',
            'price_per_sqm' => 22.00,
            'min_price'     => 15.00,
            'sort_order'    => 1,
        ],
        2 => [
            'id'            => 2,
            'name'          => '18oz Heavy-Duty Vinyl',
            'slug'          => '18oz-heavy-duty-vinyl',
            'description'   => 'Heavy-duty vinyl',
            'price_per_sqm' => 32.00,
            'min_price'     => 20.00,
            'sort_order'    => 2,
        ],
        // ID 99 intentionally omitted to simulate inactive/missing material
    ];

    public function __construct()
    {
    }

    public function getActive(): array
    {
        return array_values($this->materials);
    }

    public function findActiveById(int $id): ?array
    {
        return $this->materials[$id] ?? null;
    }
}

final class StubFinishingRepository extends FinishingRepository
{
    /** @var array<int, array<string, mixed>> */
    private array $options = [
        1 => [
            'id'           => 1,
            'name'         => 'Hemmed Edges',
            'code'         => 'hemmed_edges',
            'description'  => 'Perimeter hem',
            'pricing_type' => 'per_linear_m',
            'price_value'  => 2.50,
            'sort_order'   => 1,
        ],
        3 => [
            'id'           => 3,
            'name'         => 'Brass Grommets',
            'code'         => 'brass_grommets',
            'description'  => 'Brass grommets',
            'pricing_type' => 'flat',
            'price_value'  => 8.00,
            'sort_order'   => 3,
        ],
        4 => [
            'id'           => 4,
            'name'         => 'UV Protective Lamination',
            'code'         => 'uv_lamination',
            'description'  => 'UV laminate',
            'pricing_type' => 'per_sqm',
            'price_value'  => 6.50,
            'sort_order'   => 4,
        ],
    ];

    public function __construct()
    {
    }

    public function getActive(): array
    {
        return array_values($this->options);
    }

    public function findActiveByIds(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->options[$id])) {
                $found[] = $this->options[$id];
            }
        }
        return $found;
    }
}

// ---------------------------------------------------------------------------
// Minimal Test Runner
// ---------------------------------------------------------------------------
$engine = new PricingEngine(
    new StubSettingsRepository(),
    new StubMaterialRepository(),
    new StubFinishingRepository()
);

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
    }
}

function assertThrowsValidation(callable $fn, string $expectedErrorKey, string $label): void
{
    global $passed, $failed;
    try {
        $fn();
        echo "[FAIL] {$label} (expected ValidationException, none thrown)\n";
        $failed++;
    } catch (ValidationException $e) {
        $errors = $e->getErrors();
        if (isset($errors[$expectedErrorKey])) {
            echo "[PASS] {$label}\n";
            $passed++;
        } else {
            echo "[FAIL] {$label} (missing expected error key '{$expectedErrorKey}')\n";
            $failed++;
        }
    }
}

// 1. Valid quote (72" x 36", qty 2, material 1, no finishing)
$q1 = $engine->calculate([
    'width_inches'  => 72,
    'height_inches' => 36,
    'quantity'      => 2,
    'material_id'   => 1,
    'finishing_ids' => [],
]);
// 72 * 0.0254 = 1.8288 m, 36 * 0.0254 = 0.9144 m, area = 1.67225472 m²
// material = 1.67225472 * 22.00 = 36.79
assertTrue(
    $q1['pricing']['unit_material_price'] === 36.79
    && $q1['pricing']['unit_price'] === 36.79
    && $q1['pricing']['total_price'] === 73.58
    && $q1['dimensions']['area_sqm'] === 1.6723,
    '1. Valid quote calculation (inches -> meters -> m2 * rate * qty)'
);

// 2. Minimum and maximum dimensions
$qMin = $engine->calculate([
    'width_inches'  => 12,
    'height_inches' => 12,
    'quantity'      => 1,
    'material_id'   => 1,
    'finishing_ids' => [],
]);
// 12"x12" = 0.0929 m² * 22 = 2.04 < min_price 15.00 => 15.00
assertTrue(
    $qMin['pricing']['unit_material_price'] === 15.00,
    '2a. Minimum dimensions accepted and material min_price floor enforced'
);

$qMax = $engine->calculate([
    'width_inches'  => 600,
    'height_inches' => 240,
    'quantity'      => 1,
    'material_id'   => 2,
    'finishing_ids' => [],
]);
assertTrue(
    $qMax['dimensions']['width_inches'] === 600.0 && $qMax['dimensions']['height_inches'] === 240.0,
    '2b. Maximum dimensions accepted'
);

// 3. Out-of-range dimensions
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 11.9, 'height_inches' => 36, 'quantity' => 1, 'material_id' => 1]),
    'width_inches',
    '3a. Rejects width below minimum'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 601, 'height_inches' => 36, 'quantity' => 1, 'material_id' => 1]),
    'width_inches',
    '3b. Rejects width above maximum'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 250, 'quantity' => 1, 'material_id' => 1]),
    'height_inches',
    '3c. Rejects height above maximum'
);

// 4. Invalid / inactive material ID
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 1, 'material_id' => 99]),
    'material_id',
    '4a. Rejects inactive/missing material ID'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 1, 'material_id' => 'abc']),
    'material_id',
    '4b. Rejects non-numeric material ID'
);

// 5. Invalid / inactive finishing ID
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 1, 'material_id' => 1, 'finishing_ids' => [1, 999]]),
    'finishing_ids',
    '5a. Rejects inactive/missing finishing ID'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 1, 'material_id' => 1, 'finishing_ids' => 'not-an-array']),
    'finishing_ids',
    '5b. Rejects non-array finishing_ids'
);

// 6. Zero, negative, float, and excessive quantity
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 0, 'material_id' => 1]),
    'quantity',
    '6a. Rejects zero quantity'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => -5, 'material_id' => 1]),
    'quantity',
    '6b. Rejects negative quantity'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 501, 'material_id' => 1]),
    'quantity',
    '6c. Rejects excessive quantity'
);
assertThrowsValidation(
    fn () => $engine->calculate(['width_inches' => 48, 'height_inches' => 24, 'quantity' => 2.5, 'material_id' => 1]),
    'quantity',
    '6d. Rejects fractional quantity'
);

// 7. Multiple finishing options (per_linear_m + flat + per_sqm)
$qMulti = $engine->calculate([
    'width_inches'  => 72,
    'height_inches' => 36,
    'quantity'      => 3,
    'material_id'   => 1,
    'finishing_ids' => [1, 3, 4],
]);
// perimeter = 2 * (1.8288 + 0.9144) = 5.4864 m
// opt 1 (per_linear_m @ 2.50) = 13.72
// opt 3 (flat @ 8.00)         =  8.00
// opt 4 (per_sqm @ 6.50)      = 10.87 (1.67225472 * 6.50 = 10.8696...)
// unit_finishing = 32.59, unit_material = 36.79, unit_price = 69.38, total = 208.14
assertTrue(
    $qMulti['pricing']['unit_finishing_price'] === 32.59
    && $qMulti['pricing']['unit_price'] === 69.38
    && $qMulti['pricing']['total_price'] === 208.14
    && count($qMulti['finishing_options']) === 3,
    '7. Multiple finishing options (flat + per_linear_m + per_sqm) summed accurately'
);

// 8. Client attempting to submit fake prices
$qTampered = $engine->calculate([
    'width_inches'  => 72,
    'height_inches' => 36,
    'quantity'      => 1,
    'material_id'   => 1,
    'finishing_ids' => [3],
    'unit_price'    => 0.01,
    'total_price'   => 0.01,
    'price_per_sqm' => 0.01,
]);
assertTrue(
    $qTampered['pricing']['unit_price'] === 44.79
    && $qTampered['pricing']['total_price'] === 44.79,
    '8. Ignores client-submitted fake prices and uses authoritative DB pricing'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
