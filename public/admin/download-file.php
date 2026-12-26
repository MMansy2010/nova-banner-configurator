<?php
/**
 * NOVA Banner Configurator - Authenticated Artwork File Download (Stage 5 Step 3D)
 *
 * Serves uploaded artwork files strictly to authenticated admins,
 * enforcing path containment inside UPLOAD_PATH and forced attachment headers.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/Auth.php';
require_once SRC_PATH . '/Repositories/OrderRepository.php';

Auth::requireLogin('./login.php');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Method Not Allowed');
}

$fileId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($fileId === false || $fileId <= 0) {
    http_response_code(400);
    exit('Invalid file ID.');
}

try {
    $pdo = Database::getConnection();
    $orderRepo = new OrderRepository($pdo);
    $file = $orderRepo->findOrderFileById($fileId);

    if ($file === null) {
        http_response_code(404);
        exit('File not found.');
    }

    $uploadRoot = realpath(UPLOAD_PATH);
    $resolvedPath = realpath((string) $file['storage_path']);

    if (
        $uploadRoot === false
        || $resolvedPath === false
        || !str_starts_with($resolvedPath, $uploadRoot . DIRECTORY_SEPARATOR)
        || !is_file($resolvedPath)
    ) {
        http_response_code(404);
        exit('Stored file is unavailable.');
    }

    $safeOriginalName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $file['original_name']));
    if ($safeOriginalName === '' || $safeOriginalName === null) {
        $safeOriginalName = 'artwork';
    }

    $mimeType = (string) ($file['mime_type'] ?? 'application/octet-stream');
    if (!isset(ALLOWED_UPLOAD_MIMES[$mimeType])) {
        $mimeType = 'application/octet-stream';
    }

    header('Content-Type: ' . $mimeType);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $safeOriginalName . '"');
    header('Content-Length: ' . (string) filesize($resolvedPath));
    header('Cache-Control: private, no-store');

    readfile($resolvedPath);
    exit;
} catch (Throwable $e) {
    error_log('Admin file download error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to download file.');
}
