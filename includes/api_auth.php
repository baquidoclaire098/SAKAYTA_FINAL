<?php

require_once __DIR__ . '/functions.php';

function apiAuthResponse(
    int $status,
    string $message
): never {

    http_response_code($status);

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    echo json_encode([
        'success' => false,
        'message' => $message
    ]);

    exit;
}

function getRequestApiKey(): string
{
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

    return is_string($apiKey)
        ? trim($apiKey)
        : '';
}

function requireApiKey(
    array $allowedRoles = ['admin']
): array {

    $apiKey = getRequestApiKey();

    if ($apiKey === '') {

        apiAuthResponse(
            401,
            'API key is required.'
        );

    }

    if (!preg_match(
        '/^sakayta_[a-f0-9]{64}$/D',
        $apiKey
    )) {

        apiAuthResponse(
            401,
            'Invalid API key.'
        );

    }

    $keyHash = hash('sha256', $apiKey);


    try {

        $pdo = db();

        $stmt = $pdo->prepare("
            SELECT
                ak.api_key_id,
                ak.user_id,
                ak.key_name,
                ak.key_hash,
                ak.expires_at,
                u.full_name,
                u.email,
                u.role,
                u.account_status
            FROM api_keys ak
            INNER JOIN users u
                ON ak.user_id = u.user_id
            WHERE ak.key_hash = ?
              AND ak.is_active = 1
              AND (
                  ak.expires_at IS NULL
                  OR ak.expires_at > NOW()
              )
            LIMIT 1
        ");

        $stmt->execute([$keyHash]);

        $account = $stmt->fetch();

        if (
            !$account ||
            !hash_equals(
                $account['key_hash'],
                $keyHash
            )
        ) {

            apiAuthResponse(
                401,
                'Invalid, expired or revoked API key.'
            );

        }

        if ($account['account_status'] !== 'active') {

            apiAuthResponse(
                403,
                'Account is not active.'
            );

        }


        if (!in_array(
            $account['role'],
            $allowedRoles,
            true
        )) {

            apiAuthResponse(
                403,
                'You do not have permission to access this API.'
            );

        }

        if (
            $account['role'] === 'driver' &&
            !is_driver_verified(
                (int) $account['user_id']
            )
        ) {

            apiAuthResponse(
                403,
                'Driver account is not verified.'
            );

        }

        $stmt = $pdo->prepare("
            UPDATE api_keys
            SET last_used_at = NOW()
            WHERE api_key_id = ?
        ");

        $stmt->execute([
            $account['api_key_id']
        ]);

        return [

            'api_key_id' =>
                (int) $account['api_key_id'],

            'user_id' =>
                (int) $account['user_id'],

            'key_name' =>
                $account['key_name'],

            'full_name' =>
                $account['full_name'],

            'email' =>
                $account['email'],

            'role' =>
                $account['role']

        ];

    } catch (Throwable $e) {

        error_log(
            'API Authentication Error: ' .
            $e->getMessage()
        );

        apiAuthResponse(
            500,
            'API authentication failed.'
        );

    }

}
