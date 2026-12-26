<?php
/**
 * NOVA Banner Configurator - Public Configuration API
 *
 * GET /api/config.php
 * Returns active materials, active finishing options, and dimension/quantity/upload limits.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/JsonResponse.php';
require_once SRC_PATH . '/Csrf.php';
require_once SRC_PATH . '/Repositories/SettingsRepository.php';
require_once SRC_PATH . '/Repositories/MaterialRepository.php';
require_once SRC_PATH . '/Repositories/FinishingRepository.php';

JsonResponse::requireMethod('GET');

try {
    $pdo = Database::getConnection();

    $settingsRepo = new SettingsRepository($pdo);
    $materialRepo = new MaterialRepository($pdo);
    $finishingRepo = new FinishingRepository($pdo);

    JsonResponse::send([
        'success' => true,
        'data'    => [
            'csrf_token'        => Csrf::getToken(),
            'settings'          => $settingsRepo->getPublicConfig(),
            'materials'         => $materialRepo->getActive(),
            'finishing_options' => $finishingRepo->getActive(),
        ],
    ], 200);
} catch (Throwable $e) {
    error_log('Config API error: ' . $e->getMessage());
    JsonResponse::error('Unable to load configurator settings.', 500);
}
