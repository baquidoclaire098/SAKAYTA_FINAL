<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';

define('BASE_URL', '/sakayta/');

function db(): PDO
{
    return Database::getInstance()->getConnection();
}

function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function redirect(string $path): void
{
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']['user_id']);
}

function is_driver_verified(int $userId): bool
{
    $stmt = db()->prepare("
        SELECT 1
        FROM drivers d

        INNER JOIN driver_vehicle_verifications dv
            ON dv.driver_id = d.driver_id

        INNER JOIN vehicles v
            ON v.vehicle_id = dv.vehicle_id

        WHERE d.user_id = ?
          AND dv.verification_status = 'approved'

        LIMIT 1
    ");

    $stmt->execute([$userId]);

    return (bool) $stmt->fetchColumn();
}

function is_driver_authorized_for_vehicle(
    int $driverId,
    int $vehicleId
): bool {

    $stmt = db()->prepare("
        SELECT 1
        FROM driver_vehicle_verifications dv

        INNER JOIN drivers d
            ON d.driver_id = dv.driver_id

        INNER JOIN users u
            ON u.user_id = d.user_id

        INNER JOIN vehicles v
            ON v.vehicle_id = dv.vehicle_id

        WHERE dv.driver_id = ?
          AND dv.vehicle_id = ?
          AND dv.verification_status = 'approved'
          AND d.license_expiry >= CURDATE()
          AND u.role = 'driver'
          AND u.account_status = 'active'
          AND v.vehicle_status = 'available'

        LIMIT 1
    ");

    $stmt->execute([
        $driverId,
        $vehicleId
    ]);

    return (bool) $stmt->fetchColumn();
}

function can_access_account(array $user): bool
{
    if (
        ($user['account_status'] ?? '') !== 'active'
    ) {
        return false;
    }

    if (
        !in_array(
            $user['role'] ?? '',
            ['admin', 'passenger', 'driver'],
            true
        )
    ) {
        return false;
    }

    if ($user['role'] === 'driver') {

        return is_driver_verified(
            (int) $user['user_id']
        );
    }

    return true;
}

function can_login_account(array $user): bool
{
    if (
        ($user['role'] ?? '') === 'driver' &&
        ($user['account_status'] ?? '') === 'pending'
    ) {
        return true;
    }

    return can_access_account($user);
}

function login_user(array $user): void
{
    if (!can_login_account($user)) {

        http_response_code(403);

        exit('Account is not authorized for access.');
    }

    session_regenerate_id(true);

    $_SESSION['user'] = [
        'user_id' => (int) $user['user_id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];
}


function require_login(): void
{
    restore_remembered_login();

    if (!is_logged_in()) {
        redirect('auth/login.php');
    }

    $stmt = db()->prepare("
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $_SESSION['user']['user_id']
    ]);

    $user = $stmt->fetch();

    if (!$user || !can_access_account($user)) {

        clear_remember_cookie();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 3600,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => 'Lax'
                ]
            );
        }

        session_destroy();

        redirect('auth/login.php');
    }

    $_SESSION['user'] = [
        'user_id' => (int) $user['user_id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];
}

function require_role(string $role): void
{
    require_login();

    if ($_SESSION['user']['role'] !== $role) {

        http_response_code(403);

        exit('Access denied. Unauthorized user.');
    }
}

function require_driver_verification_access(): void
{
    if (!is_logged_in()) {
        redirect('auth/login.php');
    }

    $stmt = db()->prepare("
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        (int) $_SESSION['user']['user_id']
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$user ||
        $user['role'] !== 'driver' ||
        !can_login_account($user)
    ) {
        http_response_code(403);
        exit('Access denied. Unauthorized user.');
    }

    $_SESSION['user'] = [
        'user_id' => (int) $user['user_id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];
}

function redirect_dashboard(string $role): void
{
    switch ($role) {

        case 'admin':
            redirect('admin/dashboard.php');
            break;

        case 'passenger':
            redirect('passenger/dashboard.php');
            break;

        case 'driver':
            redirect('driver/dashboard.php');
            break;

        default:
            redirect('auth/login.php');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals(
            $_SESSION['csrf_token'],
            $token
        );
}

function set_flash(
    string $type,
    string $message
): void {

    $_SESSION['flash'][$type] = $message;
}


function get_flash(string $type): ?string
{
    $message = $_SESSION['flash'][$type] ?? null;

    unset($_SESSION['flash'][$type]);

    return $message;
}

function cookie_options(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => BASE_URL,
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ];
}

function create_remember_cookie(int $userId): void
{
    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));

    $tokenHash = hash('sha256', $validator);

    $expires = time() + (30 * 24 * 60 * 60);

    $stmt = db()->prepare("
        INSERT INTO remember_tokens (
            user_id,
            selector,
            token_hash,
            expires_at
        )
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $userId,
        $selector,
        $tokenHash,
        date('Y-m-d H:i:s', $expires)
    ]);

    setcookie(
        'sakayta_remember',
        $selector . ':' . $validator,
        cookie_options($expires)
    );
}

function clear_remember_cookie(): void
{
    $cookie = $_COOKIE['sakayta_remember'] ?? '';

    if (is_string($cookie) && $cookie !== '') {

        $parts = explode(':', $cookie, 2);

        if (
            count($parts) === 2 &&
            preg_match('/^[a-f0-9]{32}$/', $parts[0]) &&
            preg_match('/^[a-f0-9]{64}$/', $parts[1])
        ) {

            [$selector, $validator] = $parts;

            $stmt = db()->prepare("
                DELETE FROM remember_tokens
                WHERE selector = ?
                  AND token_hash = ?
            ");

            $stmt->execute([
                $selector,
                hash('sha256', $validator)
            ]);
        }
    }

    setcookie(
        'sakayta_remember',
        '',
        cookie_options(time() - 3600)
    );

    unset($_COOKIE['sakayta_remember']);
}

function restore_remembered_login(): void
{
    if (is_logged_in()) {
        return;
    }

    $cookie = $_COOKIE['sakayta_remember'] ?? '';

    if (!is_string($cookie) || $cookie === '') {
        return;
    }

    $parts = explode(':', $cookie, 2);

    if (
        count($parts) !== 2 ||
        !preg_match('/^[a-f0-9]{32}$/', $parts[0]) ||
        !preg_match('/^[a-f0-9]{64}$/', $parts[1])
    ) {
        clear_remember_cookie();
        return;
    }

    [$selector, $validator] = $parts;

    $stmt = db()->prepare("
        SELECT
            rt.token_hash,
            u.user_id,
            u.full_name,
            u.email,
            u.role,
            u.account_status
        FROM remember_tokens rt

        INNER JOIN users u
            ON rt.user_id = u.user_id

        WHERE rt.selector = ?
          AND rt.expires_at > NOW()

        LIMIT 1
    ");

    $stmt->execute([$selector]);

    $user = $stmt->fetch();

    if (
        !$user ||
        !hash_equals(
            $user['token_hash'],
            hash('sha256', $validator)
        ) ||
        !can_access_account($user)
    ) {
        clear_remember_cookie();
        return;
    }

    login_user($user);

    clear_remember_cookie();

    create_remember_cookie(
        (int) $user['user_id']
    );
}

function log_activity(
    ?int $userId,
    string $action,
    string $description = ''
): void {

    $stmt = db()->prepare("
        INSERT INTO activity_logs (
            user_id,
            action,
            description,
            ip_address
        )
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $userId,
        $action,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function create_notification(
    int $userId,
    string $title,
    string $message,
    string $type = 'system'
): void {

    $stmt = db()->prepare("
        INSERT INTO notifications (
            user_id,
            title,
            message,
            notification_type
        )
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $userId,
        $title,
        $message,
        $type
    ]);
}

function get_unread_notification_count(
    int $userId
): int {

    $stmt = db()->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ?
          AND is_read = 0
    ");

    $stmt->execute([$userId]);

    return (int) $stmt->fetchColumn();
}

function require_notification_access(string $role): void
{
    restore_remembered_login();

    if (!is_logged_in()) {
        redirect('auth/login.php');
    }

    $stmt = db()->prepare("
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        (int) $_SESSION['user']['user_id']
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['role'] !== $role) {
        http_response_code(403);
        exit('Access denied. Unauthorized user.');
    }

    $status = $user['account_status'] ?? '';

    if ($role === 'driver') {
        $allowed = in_array($status, ['pending', 'active'], true);
    } else {
        $allowed = $status === 'active';
    }

    if (!$allowed) {
        http_response_code(403);
        exit('Your account cannot access notifications.');
    }

    $_SESSION['user'] = [
        'user_id' => (int) $user['user_id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];
}
