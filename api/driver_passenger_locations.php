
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
        'success' => $status < 400,
        'message' => $message,
        'data' => $data
    ], JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}


// ==========================================
// GET ONLY
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    liveLocationResponse(
        405,
        'Method not allowed.'
    );
}


try {

    // ======================================
    // AUTHENTICATION
    // ======================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {
        liveLocationResponse(
            401,
            'Please log in first.'
        );
    }

    $pdo = db();

    // ======================================
    // VERIFY DRIVER ACCOUNT
    // ======================================

    $stmt = $pdo->prepare("
        SELECT d.driver_id
        FROM drivers d
        JOIN users u
            ON u.user_id = d.user_id
        WHERE u.user_id = ?
          AND u.role = 'driver'
          AND u.account_status = 'active'
        LIMIT 1
    ");

    $stmt->execute([
        $user['user_id']
    ]);

    $driverId = (int) $stmt->fetchColumn();

    if (
        !$driverId ||
        !is_driver_verified((int) $user['user_id'])
    ) {
        liveLocationResponse(
            403,
            'Verified driver access required.'
        );
    }

    // ======================================
    // GET ONLY THIS DRIVER'S ACTIVE REQUESTS
    // ======================================

    $sql = "
        SELECT
            pr.request_id,
            pr.trip_id,
            pr.passenger_id,
            pr.request_status,

            pr.pickup_address,

            pr.pickup_latitude,
            pr.pickup_longitude,

            pr.current_latitude,
            pr.current_longitude,

            pr.location_updated_at,

            u.full_name AS passenger_name

        FROM pickup_requests pr

        INNER JOIN trips t
            ON t.trip_id = pr.trip_id

        INNER JOIN passengers p
            ON p.passenger_id = pr.passenger_id

        INNER JOIN users u
            ON u.user_id = p.user_id

        WHERE t.driver_id = ?

          AND pr.request_status IN (
              'pending',
              'confirmed'
          )

        ORDER BY pr.requested_at DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $driverId
    ]);

    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ======================================
    // RETURN GPS LOCATIONS
    // ======================================

    liveLocationResponse(
        200,
        'Passenger live locations retrieved successfully.',
        [
            'locations' => $locations,
            'total' => count($locations)
        ]
    );

} catch (Throwable $exception) {

    error_log(
        'Driver Passenger Live Locations API: ' .
        $exception->getMessage()
    );

    liveLocationResponse(
        500,
        'Unable to retrieve passenger locations.'
    );
}
