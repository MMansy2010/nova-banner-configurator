<?php
/**
 * NOVA Banner Configurator - Secure First-Admin Setup Script (CLI Only)
 *
 * Usage:
 *   php database/create_admin.php
 *   php database/create_admin.php --username=admin --email=admin@example.com
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be executed from the command line.');
}

require_once dirname(__DIR__) . '/config/database.php';

$options = getopt('', ['username:', 'email:']);

echo "=== NOVA Banner Configurator: Create Admin User ===\n\n";

$username = isset($options['username']) ? trim((string) $options['username']) : '';
if ($username === '') {
    echo "Username: ";
    $username = trim((string) fgets(STDIN));
}

$email = isset($options['email']) ? trim((string) $options['email']) : '';
if ($email === '') {
    echo "Email: ";
    $email = trim((string) fgets(STDIN));
}

if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{3,80}$/', $username)) {
    fwrite(STDERR, "Error: Username must be 3-80 characters (letters, numbers, _, ., -).\n");
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Error: Please provide a valid email address.\n");
    exit(1);
}

echo "Password (min 10 characters): ";
$password = trim((string) fgets(STDIN));

if (strlen($password) < 10) {
    fwrite(STDERR, "Error: Password must be at least 10 characters long.\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    $pdo = Database::getConnection();

    $stmt = $pdo->prepare('SELECT id FROM admin_users WHERE username = :username OR email = :email LIMIT 1');
    $stmt->execute([
        ':username' => $username,
        ':email'    => $email,
    ]);

    if ($stmt->fetch()) {
        fwrite(STDERR, "Error: An admin user with that username or email already exists.\n");
        exit(1);
    }

    $insert = $pdo->prepare(
        'INSERT INTO admin_users (username, email, password_hash, is_active) VALUES (:username, :email, :password_hash, 1)'
    );
    $insert->execute([
        ':username'      => $username,
        ':email'         => $email,
        ':password_hash' => $passwordHash,
    ]);

    echo "\nSuccess: Admin user '{$username}' created (ID: " . $pdo->lastInsertId() . ").\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Database error: " . $e->getMessage() . "\n");
    exit(1);
}
