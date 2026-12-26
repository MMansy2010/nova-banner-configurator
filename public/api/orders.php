<?php
/**
 * NOVA Banner Configurator - Order Submission API
 *
 * POST /api/orders.php
 * Accepts multipart/form-data (with optional artwork file) or JSON.
 * Enforces post_max_size detection, CSRF validation, durable DB-backed
 * idempotency with SHA-256 payload binding, and atomic order persistence.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once SRC_PATH . '/JsonResponse.php';
require_once SRC_PATH . '/Csrf.php';
require_once SRC_PATH . '/OrderService.php';
require_once SRC_PATH . '/Repositories/IdempotencyRepository.php';

/**
 * Converts PHP ini size strings (e.g. 8M, 25M, 1G) to bytes.
 */
function parseIniSizeToBytes(string $size): int
{
    $trimmed = trim($size);
    if ($trimmed === '' || $trimmed === '0') {
        return 0;
    }

    $unit = strtolower(substr($trimmed, -1));
    $value = (int) $trimmed;

    return match ($unit) {
        'g'     => $value * 1024 * 1024 * 1024,
        'm'     => $value * 1024 * 1024,
        'k'     => $value * 1024,
        default => $value,
    };
}

/**
 * Builds a deterministic SHA-256 hash of the normalized order payload.
 *
 * @param array<string, mixed>      $input
 * @param array<string, mixed>|null $artworkFile
 */
function computeOrderPayloadHash(array $input, ?array $artworkFile): string
{
    $finishingIds = is_array($input['finishing_ids'] ?? null)
        ? array_values(array_map('intval', $input['finishing_ids']))
        : [];
    sort($finishingIds);

    $normalized = [
        'width_inches'   => (string) ($input['width_inches'] ?? ''),
        'height_inches'  => (string) ($input['height_inches'] ?? ''),
        'quantity'       => (string) ($input['quantity'] ?? ''),
        'material_id'    => (string) ($input['material_id'] ?? ''),
        'finishing_ids'  => $finishingIds,
        'customer_name'  => trim((string) ($input['customer_name'] ?? '')),
        'customer_email' => strtolower(trim((string) ($input['customer_email'] ?? ''))),
        'customer_phone' => trim((string) ($input['customer_phone'] ?? '')),
        'notes'          => trim((string) ($input['notes'] ?? '')),
        'artwork_name'   => ($artworkFile !== null && (int) ($artworkFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
            ? basename((string) ($artworkFile['name'] ?? ''))
            : '',
        'artwork_size'   => ($artworkFile !== null && (int) ($artworkFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
            ? (int) ($artworkFile['size'] ?? 0)
            : 0,
    ];

    return hash('sha256', (string) json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

JsonResponse::requireMethod('POST');

// 1. Detect PHP post_max_size overflow BEFORE CSRF/idempotency checks
$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
$postMaxBytes = parseIniSizeToBytes((string) ini_get('post_max_size'));
if ($postMaxBytes > 0 && $contentLength > $postMaxBytes && empty($_POST) && empty($_FILES)) {
    JsonResponse::error(
        'The uploaded request exceeds the server maximum allowed size (' . ini_get('post_max_size') . ').',
        413
    );
}

Csrf::ensureSession();

// Support both multipart/form-data and application/json
$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
    $input = JsonResponse::readJsonBody();
} else {
    $input = $_POST;
    if (isset($input['finishing_ids']) && is_string($input['finishing_ids'])) {
        $decodedFinishings = json_decode($input['finishing_ids'], true);
        $input['finishing_ids'] = is_array($decodedFinishings) ? $decodedFinishings : [];
    } elseif (!isset($input['finishing_ids'])) {
        $input['finishing_ids'] = [];
    }
}

// 2. CSRF Verification
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? null);
if (!Csrf::validateToken(is_string($csrfToken) ? $csrfToken : null)) {
    JsonResponse::error('Invalid or missing security token. Please refresh the page and try again.', 403);
}

// 3. Idempotency Key Validation
$idempotencyKey = trim((string) ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? ($input['idempotency_key'] ?? '')));
if ($idempotencyKey === '' || strlen($idempotencyKey) > 128 || !preg_match('/^[a-zA-Z0-9_-]{12,128}$/', $idempotencyKey)) {
    JsonResponse::error('Missing or invalid idempotency key.', 400);
}

$artworkFile = isset($_FILES['artwork']) && is_array($_FILES['artwork']) ? $_FILES['artwork'] : null;
$payloadHash = computeOrderPayloadHash($input, $artworkFile);

$lockAcquired = false;

try {
    $pdo = Database::getConnection();
    $idemRepo = new IdempotencyRepository($pdo);
    $orderRepo = new OrderRepository($pdo);

    $lock = $idemRepo->acquire($idempotencyKey, $payloadHash);
    if (!$lock['acquired']) {
        if (($lock['reason'] ?? '') === 'mismatch') {
            JsonResponse::error('Idempotency key has already been used with a different order payload.', 409);
        }
        if (($lock['reason'] ?? '') === 'completed' && !empty($lock['order_id'])) {
            $existingOrder = $orderRepo->findConfirmationById((int) $lock['order_id']);
            if ($existingOrder !== null) {
                JsonResponse::send([
                    'success'    => true,
                    'idempotent' => true,
                    'data'       => $existingOrder,
                ], 200);
            }
        }
        JsonResponse::error('This order is already being processed. Please wait.', 409);
    }

    $lockAcquired = true;

    $settingsRepo = new SettingsRepository($pdo);
    $materialRepo = new MaterialRepository($pdo);
    $finishingRepo = new FinishingRepository($pdo);

    $pricingEngine = new PricingEngine($settingsRepo, $materialRepo, $finishingRepo);
    $fileUploader = new FileUploader($settingsRepo);
    $orderService = new OrderService($pricingEngine, $fileUploader, $orderRepo);

    $orderConfirmation = $orderService->submitOrder($input, $artworkFile);
    $idemRepo->markCompleted($idempotencyKey, (int) $orderConfirmation['order_id']);

    JsonResponse::send([
        'success' => true,
        'data'    => $orderConfirmation,
    ], 201);
} catch (ValidationException $e) {
    if ($lockAcquired && isset($idemRepo)) {
        $idemRepo->release($idempotencyKey);
    }
    JsonResponse::error($e->getMessage(), 422, $e->getErrors());
} catch (Throwable $e) {
    if ($lockAcquired && isset($idemRepo)) {
        $idemRepo->release($idempotencyKey);
    }
    error_log('Order submission error: ' . $e->getMessage());
    JsonResponse::error('Unable to submit your order at this time. Please try again.', 500);
}
