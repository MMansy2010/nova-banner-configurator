<?php
/**
 * NOVA Banner Configurator - Core Configuration
 *
 * Central application settings, filesystem paths, and environment defaults.
 * Sensitive overrides (such as production DB credentials) can be placed in
 * config/config.local.php, which is loaded automatically if present.
 */

declare(strict_types=1);

define('APP_NAME', 'NOVA Banner Configurator');
define('APP_ENV', 'local');

// Filesystem paths
define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'config');
define('SRC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'src');
define('PUBLIC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'public');
define('STORAGE_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'storage');
define('UPLOAD_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'uploads');

// Base URL for XAMPP local development
define('BASE_URL', '/NOVA-BANNER-CONFIGURATOR/public');

// Measurement conversion constant (1 inch = 0.0254 meters)
define('INCHES_TO_METERS', 0.0254);

// Allowed upload MIME types mapped to safe extensions
define('ALLOWED_UPLOAD_MIMES', [
    'application/pdf' => 'pdf',
    'image/png'       => 'png',
    'image/jpeg'      => 'jpg',
]);

// Database configuration (XAMPP defaults)
$dbConfig = [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'dbname'   => 'nova_banner_configurator',
    'username' => 'root',
    'password' => '',
    'charset'  => 'utf8mb4',
];

// Optional local override file (not committed to version control)
$localConfigFile = CONFIG_PATH . DIRECTORY_SEPARATOR . 'config.local.php';
if (is_file($localConfigFile)) {
    $localOverrides = require $localConfigFile;
    if (is_array($localOverrides) && isset($localOverrides['db']) && is_array($localOverrides['db'])) {
        $dbConfig = array_merge($dbConfig, $localOverrides['db']);
    }
}

define('DB_CONFIG', $dbConfig);
unset($dbConfig, $localConfigFile, $localOverrides);
