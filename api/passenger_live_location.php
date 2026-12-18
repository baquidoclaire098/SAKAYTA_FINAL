
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');


// ==========================================
// JSON RESPONSE
// ==========================================

function liveLocationResponse(
    int $status,
    string $message,
    array $data = []
): void {

    http_response_code($status);

    echo json_encode([
        'success' => $status >= 200 && $status < 300,
        'message' => $message,
        'data' => $data
    ], JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}


// ==========================================
// METHOD VALIDATION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Allow: POST');

    liveLocationResponse(
        405,
        'Method not allowed.'
    );
}


// ==========================================
// AUTHENTICATION
// ==========================================

restore_remembered_login();

$user = current_user();

if (!$user) {

    liveLocationResponse(
        401,
        'Please log in first.'
    );
}

$pdo = db();


// Verify active passenger account

$userStmt = $pdo->prepare("
    SELECT user_id
    FROM users
    WHERE user_id = ?
      AND role = 'passenger'
      AND account_status = 'active'
    LIMIT 1
");

$userStmt->execute([
    $user['user_id']
]);

$activeUserId = $userStmt->fetchColumn();

if (!$activeUserId) {

    liveLocationResponse(
        403,
        'Active passenger access required.'
    );
}


// Get passenger ID

$passengerStmt = $pdo->prepare("
    SELECT passenger_id
    FROM passengers
    WHERE user_id = ?
    LIMIT 1
");

$passengerStmt->execute([
    $activeUserId
]);

$passengerId = (int) $passengerStmt->fetchColumn();

if (!$passengerId) {

    liveLocationResponse(
        403,
        'Passenger profile not found.'
    );
}


// ==========================================
// READ JSON REQUEST
// ==========================================

$input = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($input)) {

    liveLocationResponse(
        400,
        'Invalid request body.'
    );
}


// ==========================================
// CSRF VALIDATION
// ==========================================

if (!verify_csrf($input['csrf_token'] ?? '')) {

    liveLocationResponse(
        419,
        'Invalid or expired security token.'
    );
}


// ==========================================
// VALIDATE INPUT
// ==========================================

$requestId = filter_var(
    $input['request_id'] ?? null,
    FILTER_VALIDATE_INT
);

$latitude = filter_var(
    $input['latitude'] ?? null,
    FILTER_VALIDATE_FLOAT
);

$longitude = filter_var(
    $input['longitude'] ?? null,
    FILTER_VALIDATE_FLOAT
);

if (
    $requestId === false ||
    $requestId < 1
) {

    liveLocationResponse(
        422,
        'Invalid pickup request ID.'
    );
}

if (
    $latitude === false ||
    $longitude === false ||
    !is_finite((float) $latitude) ||
    !is_finite((float) $longitude) ||
    $latitude < -90 ||
    $latitude > 90 ||
    $longitude < -180 ||
    $longitude > 180
) {

    liveLocationResponse(
        422,
        'Invalid GPS coordinates.'
    );
}

// ==========================================
// VERIFY AND UPDATE ACTIVE PICKUP REQUEST
// ==========================================

try {

    $pdo->beginTransaction();

    $requestStmt = $pdo->prepare("
        SELECT request_id
        FROM pickup_requests
        WHERE request_id = ?
          AND passenger_id = ?
          AND request_status IN ('pending', 'confirmed')
        LIMIT 1
        FOR UPDATE
    ");

    $requestStmt->execute([
        $requestId,
        $passengerId
    ]);

    $pickupRequest = $requestStmt->fetch(PDO::FETCH_ASSOC);

    if (!$pickupRequest) {

        $pdo->rollBack();

        liveLocationResponse(
            409,
            'Live tracking is no longer available for this pickup request.'
        );
    }

    // ==========================================
    // UPDATE CURRENT GPS LOCATION
    // ==========================================

    $updateStmt = $pdo->prepare("
        UPDATE pickup_requests
        SET
            current_latitude = ?,
            current_longitude = ?,
            location_updated_at = NOW()
        WHERE request_id = ?
          AND passenger_id = ?
          AND request_status IN ('pending', 'confirmed')
    ");

    $updateStmt->execute([
        (float) $latitude,
        (float) $longitude,
        $requestId,
        $passengerId
    ]);

    if ($updateStmt->rowCount() !== 1) {

        $pdo->rollBack();

        liveLocationResponse(
            409,
            'Pickup request is no longer active.'
        );
    }

    // Get the actual database update timestamp.
    $timestampStmt = $pdo->prepare("
        SELECT location_updated_at
        FROM pickup_requests
        WHERE request_id = ?
          AND passenger_id = ?
    ");

    $timestampStmt->execute([
        $requestId,
        $passengerId
    ]);

    $updatedAt = $timestampStmt->fetchColumn();

    $pdo->commit();

    // ==========================================
    // SUCCESS RESPONSE
    // ==========================================

    liveLocationResponse(
        200,
        'Passenger live location updated successfully.',
        [
            'request_id' => (int) $requestId,
            'current_latitude' => (float) $latitude,
            'current_longitude' => (float) $longitude,
            'location_updated_at' => $updatedAt
        ]
    );

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Passenger live location update error: ' .
        $error->getMessage()
    );

    liveLocationResponse(
        500,
        'Unable to update passenger live location.'
    );
}
