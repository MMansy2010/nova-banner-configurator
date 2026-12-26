<?php
/**
 * NOVA Banner Configurator - Quote Calculation API
 *
 * POST /api/calculate.php
 * Validates dimensions, quantity, material, and finishing options,
 * and returns an authoritative server-calculated quote.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/JsonResponse.php';
require_once SRC_PATH . '/PricingEngine.php';

JsonResponse::requireMethod('POST');

$input = JsonResponse::readJsonBody();

try {
    $pdo = Database::getConnection();

    $engine = new PricingEngine(
        new SettingsRepository($pdo),
        new MaterialRepository($pdo),
        new FinishingRepository($pdo)
    );

    $quote = $engine->calculate($input);

    JsonResponse::send([
        'success' => true,
        'data'    => $quote,
    ], 200);
} catch (ValidationException $e) {
    JsonResponse::error($e->getMessage(), 422, $e->getErrors());
} catch (Throwable $e) {
    error_log('Calculate API error: ' . $e->getMessage());
    JsonResponse::error('Unable to calculate quote at this time.', 500);
}
