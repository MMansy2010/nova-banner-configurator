<?php
/**
 * NOVA Banner Configurator - Secure Artwork File Uploader
 *
 * Validates uploaded files using configured extensions, size limits,
 * and server-side Fileinfo MIME inspection. Stores files outside public/
 * with cryptographically random filenames.
 */

declare(strict_types=1);

require_once __DIR__ . '/ValidationException.php';
require_once __DIR__ . '/Repositories/SettingsRepository.php';

class FileUploader
{
    private SettingsRepository $settingsRepo;
    private string $uploadDir;

    /** @var array<string, array<int, string>> */
    private const EXT_TO_ALLOWED_MIMES = [
        'pdf'  => ['application/pdf'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    /** @var array<int, string> */
    private const FORBIDDEN_INNER_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'exe', 'bat', 'cmd', 'sh', 'cgi', 'pl', 'py', 'js', 'svg', 'html', 'htm',
    ];

    public function __construct(SettingsRepository $settingsRepo, ?string $uploadDir = null)
    {
        $this->settingsRepo = $settingsRepo;
        $this->uploadDir = $uploadDir ?? UPLOAD_PATH;
    }

    /**
     * Validates and stores an uploaded file from $_FILES.
     *
     * @param array<string, mixed> $file  Entry from $_FILES
     * @param callable|null        $mover Optional custom file mover for unit tests: fn(string $tmp, string $dest): bool
     * @return array<string, mixed>       Metadata ready for order_files persistence
     * @throws ValidationException
     */
    public function upload(array $file, ?callable $mover = null): array
    {
        $config = $this->settingsRepo->getPublicConfig();
        $allowedExts = $config['allowed_upload_extensions'] ?? ['pdf', 'png', 'jpg', 'jpeg'];
        $maxMb = (int) ($config['max_upload_mb'] ?? 25);
        $maxBytes = $maxMb * 1024 * 1024;

        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => $this->mapUploadError($errorCode, $maxMb),
            ]);
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $originalName = basename((string) ($file['name'] ?? ''));
        $fileSize = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => 'Uploaded file could not be read on the server.',
            ]);
        }

        if ($originalName === '' || str_contains($originalName, "\0")) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => 'Invalid filename provided.',
            ]);
        }

        // Prevent double-extension / executable filename tricks (e.g. shell.php.jpg)
        $parts = explode('.', strtolower($originalName));
        if (count($parts) < 2) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => 'File must have a valid extension.',
            ]);
        }

        $ext = array_pop($parts);
        foreach ($parts as $segment) {
            if (in_array($segment, self::FORBIDDEN_INNER_EXTENSIONS, true)) {
                throw new ValidationException('Artwork upload failed.', [
                    'artwork' => 'Filename contains a disallowed executable extension.',
                ]);
            }
        }

        if (!in_array($ext, $allowedExts, true)) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => 'Unsupported file format. Allowed: ' . strtoupper(implode(', ', $allowedExts)) . '.',
            ]);
        }

        if ($fileSize <= 0 || $fileSize > $maxBytes) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => "File size must be greater than 0 bytes and at most {$maxMb} MB.",
            ]);
        }

        // Inspect actual file contents with Fileinfo (never trust $_FILES['type'])
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpPath);
        if ($detectedMime === false) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => 'Unable to verify file MIME type.',
            ]);
        }

        $expectedMimes = self::EXT_TO_ALLOWED_MIMES[$ext] ?? [];
        if (!isset(ALLOWED_UPLOAD_MIMES[$detectedMime]) || !in_array($detectedMime, $expectedMimes, true)) {
            throw new ValidationException('Artwork upload failed.', [
                'artwork' => 'File contents do not match the declared file extension.',
            ]);
        }

        // Ensure upload directory exists and prevent path traversal
        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0750, true) && !is_dir($this->uploadDir)) {
            throw new RuntimeException('Unable to initialize upload storage directory.');
        }

        $resolvedDir = realpath($this->uploadDir);
        if ($resolvedDir === false) {
            throw new RuntimeException('Unable to resolve upload storage directory.');
        }

        $safeExt = ALLOWED_UPLOAD_MIMES[$detectedMime];
        $storedName = bin2hex(random_bytes(16)) . '.' . $safeExt;
        $destPath = $resolvedDir . DIRECTORY_SEPARATOR . $storedName;

        // Guard against traversal
        if (dirname($destPath) !== $resolvedDir) {
            throw new RuntimeException('Invalid destination storage path.');
        }

        $moved = $mover !== null
            ? (bool) $mover($tmpPath, $destPath)
            : (is_uploaded_file($tmpPath) && move_uploaded_file($tmpPath, $destPath));

        if (!$moved) {
            throw new RuntimeException('Failed to persist uploaded artwork file.');
        }

        @chmod($destPath, 0640);

        return [
            'original_name' => mb_substr($originalName, 0, 255),
            'stored_name'   => $storedName,
            'mime_type'     => $detectedMime,
            'file_size'     => $fileSize,
            'storage_path'  => $destPath,
        ];
    }

    /**
     * Deletes a stored file (used for rollback cleanup if DB persistence fails).
     */
    public function deleteStoredFile(?string $storagePath): void
    {
        if ($storagePath !== null && $storagePath !== '' && is_file($storagePath)) {
            @unlink($storagePath);
        }
    }

    private function mapUploadError(int $code, int $maxMb): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "File exceeds the maximum allowed size of {$maxMb} MB.",
            UPLOAD_ERR_PARTIAL                        => 'File was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE                        => 'No artwork file was uploaded.',
            default                                   => 'An error occurred while uploading the artwork file.',
        };
    }
}
