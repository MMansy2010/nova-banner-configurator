<?php
/**
 * NOVA Banner Configurator - Server-Side Pricing Engine
 *
 * Validates dimensions, quantity, material, and finishing options against
 * database configuration and calculates authoritative banner pricing.
 */

declare(strict_types=1);

require_once __DIR__ . '/ValidationException.php';
require_once __DIR__ . '/Repositories/SettingsRepository.php';
require_once __DIR__ . '/Repositories/MaterialRepository.php';
require_once __DIR__ . '/Repositories/FinishingRepository.php';

class PricingEngine
{
    private SettingsRepository $settingsRepo;
    private MaterialRepository $materialRepo;
    private FinishingRepository $finishingRepo;

    public function __construct(
        SettingsRepository $settingsRepo,
        MaterialRepository $materialRepo,
        FinishingRepository $finishingRepo
    ) {
        $this->settingsRepo = $settingsRepo;
        $this->materialRepo = $materialRepo;
        $this->finishingRepo = $finishingRepo;
    }

    /**
     * Validates raw input and calculates an authoritative quote.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function calculate(array $input): array
    {
        $config = $this->settingsRepo->getPublicConfig();
        $errors = [];

        $widthInches = $this->validateDimension(
            $input['width_inches'] ?? null,
            (float) $config['min_width_inches'],
            (float) $config['max_width_inches'],
            'width_inches',
            'Width',
            $errors
        );

        $heightInches = $this->validateDimension(
            $input['height_inches'] ?? null,
            (float) $config['min_height_inches'],
            (float) $config['max_height_inches'],
            'height_inches',
            'Height',
            $errors
        );

        $quantity = $this->validateQuantity(
            $input['quantity'] ?? null,
            (int) $config['min_quantity'],
            (int) $config['max_quantity'],
            $errors
        );

        $materialId = $this->validatePositiveInt($input['material_id'] ?? null);
        $material = null;
        if ($materialId === null) {
            $errors['material_id'] = 'Please select a valid banner material.';
        } else {
            $material = $this->materialRepo->findActiveById($materialId);
            if ($material === null) {
                $errors['material_id'] = 'Selected material is invalid or no longer available.';
            }
        }

        $rawFinishingIds = $input['finishing_ids'] ?? [];
        $finishingIds = $this->validateFinishingIds($rawFinishingIds, $errors);
        $selectedFinishings = [];
        if (!isset($errors['finishing_ids']) && $finishingIds !== []) {
            $selectedFinishings = $this->finishingRepo->findActiveByIds($finishingIds);
            if (count($selectedFinishings) !== count($finishingIds)) {
                $errors['finishing_ids'] = 'One or more selected finishing options are invalid or inactive.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException('Validation failed.', $errors);
        }

        /** @var array<string, mixed> $material */
        $conversion = (float) ($config['inches_to_meters'] ?? INCHES_TO_METERS);
        $widthMetersExact = $widthInches * $conversion;
        $heightMetersExact = $heightInches * $conversion;
        $areaSqmExact = $widthMetersExact * $heightMetersExact;
        $perimeterMExact = 2.0 * ($widthMetersExact + $heightMetersExact);

        $rawMaterialPrice = $areaSqmExact * (float) $material['price_per_sqm'];
        $minMaterialPrice = (float) ($material['min_price'] ?? 0.0);
        $unitMaterialPrice = round(max($rawMaterialPrice, $minMaterialPrice), 2);

        $finishingBreakdown = [];
        $unitFinishingPrice = 0.0;

        foreach ($selectedFinishings as $option) {
            $rate = (float) $option['price_value'];
            $unitFee = match ($option['pricing_type']) {
                'flat'         => round($rate, 2),
                'per_linear_m' => round($perimeterMExact * $rate, 2),
                'per_sqm'      => round($areaSqmExact * $rate, 2),
                default        => throw new RuntimeException('Unsupported finishing pricing type: ' . $option['pricing_type']),
            };

            $unitFinishingPrice += $unitFee;
            $finishingBreakdown[] = [
                'id'                   => $option['id'],
                'name'                 => $option['name'],
                'code'                 => $option['code'],
                'pricing_type'         => $option['pricing_type'],
                'price_value'          => $rate,
                'unit_calculated_fee'  => $unitFee,
                'total_calculated_fee' => round($unitFee * $quantity, 2),
            ];
        }

        $unitFinishingPrice = round($unitFinishingPrice, 2);
        $unitPrice = round($unitMaterialPrice + $unitFinishingPrice, 2);
        $totalPrice = round($unitPrice * $quantity, 2);

        return [
            'dimensions' => [
                'width_inches'  => round($widthInches, 2),
                'height_inches' => round($heightInches, 2),
                'width_meters'  => round($widthMetersExact, 4),
                'height_meters' => round($heightMetersExact, 4),
                'area_sqm'      => round($areaSqmExact, 4),
                'perimeter_m'   => round($perimeterMExact, 4),
            ],
            'material' => [
                'id'            => $material['id'],
                'name'          => $material['name'],
                'slug'          => $material['slug'],
                'price_per_sqm' => (float) $material['price_per_sqm'],
                'min_price'     => $minMaterialPrice,
            ],
            'finishing_options' => $finishingBreakdown,
            'pricing' => [
                'unit_material_price'  => $unitMaterialPrice,
                'unit_finishing_price' => $unitFinishingPrice,
                'unit_price'           => $unitPrice,
                'quantity'             => $quantity,
                'total_price'          => $totalPrice,
                'currency_code'        => $config['currency_code'],
                'currency_symbol'      => $config['currency_symbol'],
            ],
        ];
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateDimension(
        mixed $rawValue,
        float $min,
        float $max,
        string $fieldKey,
        string $label,
        array &$errors
    ): float {
        if (is_bool($rawValue) || is_array($rawValue) || is_object($rawValue) || $rawValue === null || $rawValue === '') {
            $errors[$fieldKey] = "{$label} is required and must be a number.";
            return 0.0;
        }

        if (!is_numeric($rawValue)) {
            $errors[$fieldKey] = "{$label} must be a valid number.";
            return 0.0;
        }

        $value = (float) $rawValue;
        if (!is_finite($value) || $value <= 0) {
            $errors[$fieldKey] = "{$label} must be greater than zero.";
            return 0.0;
        }

        if ($value < $min || $value > $max) {
            $errors[$fieldKey] = sprintf(
                '%s must be between %s and %s inches.',
                $label,
                rtrim(rtrim(number_format($min, 2, '.', ''), '0'), '.'),
                rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.')
            );
            return 0.0;
        }

        return $value;
    }

    /**
     * @param array<string, string> $errors
     */
    private function validateQuantity(mixed $rawValue, int $min, int $max, array &$errors): int
    {
        if (is_bool($rawValue) || is_array($rawValue) || is_object($rawValue) || $rawValue === null || $rawValue === '') {
            $errors['quantity'] = 'Quantity is required.';
            return 0;
        }

        $filtered = filter_var($rawValue, FILTER_VALIDATE_INT);
        if ($filtered === false) {
            $errors['quantity'] = 'Quantity must be a whole number.';
            return 0;
        }

        if ($filtered < $min || $filtered > $max) {
            $errors['quantity'] = "Quantity must be between {$min} and {$max}.";
            return 0;
        }

        return $filtered;
    }

    private function validatePositiveInt(mixed $rawValue): ?int
    {
        if (is_bool($rawValue) || is_array($rawValue) || is_object($rawValue) || $rawValue === null || $rawValue === '') {
            return null;
        }

        $filtered = filter_var($rawValue, FILTER_VALIDATE_INT);
        if ($filtered === false || $filtered <= 0) {
            return null;
        }

        return $filtered;
    }

    /**
     * @param array<string, string> $errors
     * @return array<int, int>
     */
    private function validateFinishingIds(mixed $rawValue, array &$errors): array
    {
        if (!is_array($rawValue)) {
            $errors['finishing_ids'] = 'Finishing options must be provided as a list.';
            return [];
        }

        $ids = [];
        foreach ($rawValue as $item) {
            $id = $this->validatePositiveInt($item);
            if ($id === null) {
                $errors['finishing_ids'] = 'Invalid finishing option ID provided.';
                return [];
            }
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }
}
