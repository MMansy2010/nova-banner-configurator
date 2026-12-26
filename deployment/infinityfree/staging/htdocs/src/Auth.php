<?php
/**
 * NOVA Banner Configurator - Admin Authentication & Route Protection
 */

declare(strict_types=1);

require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/JsonResponse.php';
require_once __DIR__ . '/LoginRateLimiter.php';
require_once __DIR__ . '/Repositories/AdminRepository.php';

class Auth
{
    private const SESSION_ADMIN_KEY = 'nova_admin';

    private AdminRepository $adminRepo;
    private LoginRateLimiter $rateLimiter;

    public function __construct(AdminRepository $adminRepo, ?LoginRateLimiter $rateLimiter = null)
    {
        $this->adminRepo = $adminRepo;
        $this->rateLimiter = $rateLimiter ?? new LoginRateLimiter();
    }

    /**
     * Attempts to authenticate an admin user by username or email.
     *
     * @return array{success: bool, status: int, message: string}
     */
    public function attemptLogin(string $identifier, string $password, string $clientIp = ''): array
    {
        Csrf::ensureSession();

        $identifier = trim($identifier);
        $ip = $clientIp !== '' ? $clientIp : (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $rateKey = LoginRateLimiter::buildKey($ip, $identifier);

        if ($this->rateLimiter->tooManyAttempts($rateKey)) {
            $minutes = (int) ceil($this->rateLimiter->remainingSeconds($rateKey) / 60);
            return [
                'success' => false,
                'status'  => 429,
                'message' => "Too many failed login attempts. Please try again in {$minutes} minute(s).",
            ];
        }

        if ($identifier === '' || $password === '') {
            $this->rateLimiter->hit($rateKey);
            return [
                'success' => false,
                'status'  => 422,
                'message' => 'Username and password are required.',
            ];
        }

        $admin = $this->adminRepo->findActiveByIdentifier($identifier);
        if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
            $this->rateLimiter->hit($rateKey);
            return [
                'success' => false,
                'status'  => 401,
                'message' => 'Invalid username or password.',
            ];
        }

        // Prevent session fixation
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_ADMIN_KEY] = [
            'id'               => (int) $admin['id'],
            'username'         => (string) $admin['username'],
            'email'            => (string) $admin['email'],
            'logged_in_at'     => time(),
            'last_verified_at' => time(),
        ];

        $this->rateLimiter->clear($rateKey);
        $this->adminRepo->updateLastLogin((int) $admin['id']);

        return [
            'success' => true,
            'status'  => 200,
            'message' => 'Authenticated.',
        ];
    }

    public static function isLoggedIn(): bool
    {
        Csrf::ensureSession();

        return isset($_SESSION[self::SESSION_ADMIN_KEY]['id'])
            && is_int($_SESSION[self::SESSION_ADMIN_KEY]['id'])
            && $_SESSION[self::SESSION_ADMIN_KEY]['id'] > 0;
    }

    /**
     * @return array{id: int, username: string, email: string, logged_in_at: int}|null
     */
    public static function currentAdmin(): ?array
    {
        if (!self::isLoggedIn()) {
            return null;
        }

        /** @var array{id: int, username: string, email: string, logged_in_at: int} $admin */
        $admin = $_SESSION[self::SESSION_ADMIN_KEY];
        return $admin;
    }

    /**
     * Revalidates that the signed-in admin is still active at most once every 60 seconds.
     *
     * @return array{id: int, username: string, email: string, logged_in_at: int, last_verified_at?: int}|null
     */
    private static function revalidateSessionAdmin(): ?array
    {
        $admin = self::currentAdmin();
        if ($admin === null) {
            return null;
        }

        $lastVerified = (int) ($admin['last_verified_at'] ?? 0);
        if ((time() - $lastVerified) >= 60 && class_exists('Database', false)) {
            try {
                $repo = new AdminRepository(Database::getConnection());
                if (!$repo->isActiveById((int) $admin['id'])) {
                    self::logout();
                    return null;
                }
                $_SESSION[self::SESSION_ADMIN_KEY]['last_verified_at'] = time();
                $admin['last_verified_at'] = $_SESSION[self::SESSION_ADMIN_KEY]['last_verified_at'];
            } catch (Throwable $e) {
                error_log('Admin session revalidation error: ' . $e->getMessage());
                self::logout();
                return null;
            }
        }

        return $admin;
    }

    /**
     * Protects HTML admin pages. Redirects to login.php if unauthenticated.
     *
     * @return array{id: int, username: string, email: string, logged_in_at: int}
     */
    public static function requireLogin(string $loginUrl = './login.php'): array
    {
        $admin = self::revalidateSessionAdmin();
        if ($admin === null) {
            if (!headers_sent()) {
                header('Location: ' . $loginUrl, true, 302);
            }
            exit;
        }

        return $admin;
    }

    /**
     * Protects JSON admin API endpoints. Returns HTTP 401 JSON if unauthenticated.
     *
     * @return array{id: int, username: string, email: string, logged_in_at: int}
     */
    public static function requireApiLogin(): array
    {
        $admin = self::revalidateSessionAdmin();
        if ($admin === null) {
            JsonResponse::error('Authentication required.', 401);
        }

        return $admin;
    }

    /**
     * Destroys the current authenticated session and clears the session cookie.
     */
    public static function logout(): void
    {
        Csrf::ensureSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies') && PHP_SAPI !== 'cli' && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?? '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
