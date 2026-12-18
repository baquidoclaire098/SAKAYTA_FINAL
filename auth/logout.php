
<?php

require_once __DIR__ . '/../includes/functions.php';


// ==========================================
// ONLY ALLOW POST REQUESTS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}


// ==========================================
// VALIDATE CSRF TOKEN
// ==========================================

if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Invalid logout request. Please refresh the page and try again.');
}


// ==========================================
// GET CURRENT USER
// ==========================================

$user = current_user();


// ==========================================
// RECORD LOGOUT ACTIVITY
// Do not block logout if logging fails.
// ==========================================

if ($user) {
    try {
        log_activity(
            (int) $user['user_id'],
            'logout',
            'User successfully logged out.'
        );
    } catch (Throwable $e) {
        error_log('Logout activity error: ' . $e->getMessage());
    }
}


// ==========================================
// REMOVE REMEMBER TOKEN
// Best effort only.
// ==========================================

$rememberCookie = $_COOKIE['sakayta_remember'] ?? '';

if (is_string($rememberCookie) && $rememberCookie !== '') {

    $parts = explode(':', $rememberCookie, 2);

    if (
        count($parts) === 2 &&
        preg_match('/^[a-f0-9]{32}$/', $parts[0]) &&
        preg_match('/^[a-f0-9]{64}$/', $parts[1])
    ) {
        try {
            $stmt = db()->prepare("
                DELETE FROM remember_tokens
                WHERE selector = ?
                  AND token_hash = ?
            ");

            $stmt->execute([
                $parts[0],
                hash('sha256', $parts[1])
            ]);

        } catch (Throwable $e) {
            error_log('Remember token cleanup error: ' . $e->getMessage());
        }
    }
}


// ==========================================
// CLEAR REMEMBER COOKIE
// ==========================================

setcookie(
    'sakayta_remember',
    '',
    [
        'expires' => time() - 3600,
        'path' => BASE_URL,
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]
);


// ==========================================
// CLEAR SESSION DATA
// ==========================================

$_SESSION = [];


// ==========================================
// REMOVE SESSION COOKIE
// ==========================================

if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]
    );
}


// ==========================================
// DESTROY SESSION
// ==========================================

session_destroy();


// ==========================================
// REDIRECT TO LOGIN
// ==========================================

header('Location: ' . BASE_URL . 'auth/login.php');
exit;
