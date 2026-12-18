<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function driverTripResponse(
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

function driverTripFail(
    PDO $pdo,
    int $status,
    string $message
): void {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    driverTripResponse($status, $message);
}

$pdo = null;

try {

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {
        driverTripResponse(
            401,
            'Please log in first.'
        );
    }

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT
            d.driver_id,
            d.license_expiry,
            d.availability_status,
            u.user_id
        FROM drivers d
        JOIN users u
            ON u.user_id = d.user_id
        WHERE u.user_id = ?
          AND u.role = 'driver'
          AND u.account_status = 'active'
        LIMIT 1
    ");

    $stmt->execute([$user['user_id']]);

    $driver = $stmt->fetch();

    if (
        !$driver ||
        !is_driver_verified((int) $user['user_id'])
    ) {
        driverTripResponse(
            403,
            'Verified driver access required.'
        );
    }

    $driverId = (int) $driver['driver_id'];

    $method = $_SERVER['REQUEST_METHOD'];

    // ==========================================
    // GET ASSIGNED TRIPS
    // ==========================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                t.*,
                r.route_name,
                r.distance_km,
                r.estimated_duration_minutes,
                o.destination_name AS origin_name,
                ds.destination_name AS destination_name,
                v.vehicle_name,
                v.plate_number,
                v.unit_number,
                vt.type_name,
                COALESCE(sa.reserved_seats, 0)
                    AS reserved_seats,
                COALESCE(sa.available_seats, t.total_seats)
                    AS available_seats

            FROM trips t

            JOIN routes r
                ON r.route_id = t.route_id

            JOIN destinations o
                ON o.destination_id = r.origin_id

            JOIN destinations ds
                ON ds.destination_id = r.destination_id

            JOIN vehicles v
                ON v.vehicle_id = t.vehicle_id

            JOIN vehicle_types vt
                ON vt.type_id = v.type_id

            LEFT JOIN trip_seat_availability sa
                ON sa.trip_id = t.trip_id

            WHERE t.driver_id = ?
        ";

        $params = [$driverId];

        if (isset($_GET['trip_id'])) {

            $tripId = filter_var(
                $_GET['trip_id'],
                FILTER_VALIDATE_INT
            );

            if ($tripId === false || $tripId < 1) {
                driverTripResponse(
                    422,
                    'Invalid trip ID.'
                );
            }

            $sql .= ' AND t.trip_id = ?';

            $params[] = $tripId;
        }

        if (isset($_GET['status'])) {

            $status = $_GET['status'];

            $allowedStatuses = [
                'scheduled',
                'boarding',
                'departed',
                'completed',
                'cancelled'
            ];

            if (
                !is_string($status) ||
                !in_array(
                    $status,
                    $allowedStatuses,
                    true
                )
            ) {
                driverTripResponse(
                    422,
                    'Invalid trip status.'
                );
            }

            $sql .= ' AND t.trip_status = ?';

            $params[] = $status;
        }

        $sql .= "
            ORDER BY
                t.departure_date DESC,
                t.departure_time DESC
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

        $trips = $stmt->fetchAll();

        if (isset($_GET['trip_id']) && !$trips) {
            driverTripResponse(
                404,
                'Assigned trip not found.'
            );
        }

        driverTripResponse(
            200,
            'Assigned trips retrieved successfully.',
            ['trips' => $trips]
        );
    }

    // ==========================================
    // PATCH TRIP STATUS
    // ==========================================

    if ($method !== 'PATCH') {

        header('Allow: GET, PATCH');

        driverTripResponse(
            405,
            'Method not allowed.'
        );
    }

    $input = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($input)) {
        driverTripResponse(
            400,
            'Invalid request body.'
        );
    }

    $csrf = $input['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !verify_csrf($csrf)
    ) {
        driverTripResponse(
            403,
            'Invalid security token.'
        );
    }

    $tripId = filter_var(
        $input['trip_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $newStatus = $input['trip_status'] ?? '';

    if ($tripId === false || $tripId < 1) {
        driverTripResponse(
            422,
            'Invalid trip ID.'
        );
    }

    if (
        !is_string($newStatus) ||
        !in_array(
            $newStatus,
            ['boarding', 'departed', 'completed'],
            true
        )
    ) {
        driverTripResponse(
            422,
            'Invalid trip status.'
        );
    }

    $pdo->beginTransaction();

    // ==========================================
    // LOCK DRIVER RECORD
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            d.driver_id,
            d.license_expiry,
            d.availability_status,
            u.account_status
        FROM drivers d
        JOIN users u
            ON u.user_id = d.user_id
        WHERE d.driver_id = ?
          AND u.user_id = ?
          AND u.role = 'driver'
        FOR UPDATE
    ");

    $stmt->execute([
        $driverId,
        $user['user_id']
    ]);

    $lockedDriver = $stmt->fetch();

    if (
        !$lockedDriver ||
        $lockedDriver['account_status'] !== 'active'
    ) {
        driverTripFail(
            $pdo,
            403,
            'Driver account is not active.'
        );
    }

    // ==========================================
    // LOCK ASSIGNED TRIP
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT *
        FROM trips
        WHERE trip_id = ?
          AND driver_id = ?
        FOR UPDATE
    ");

    $stmt->execute([
        $tripId,
        $driverId
    ]);

    $trip = $stmt->fetch();

    if (!$trip) {
        driverTripFail(
            $pdo,
            404,
            'Assigned trip not found.'
        );
    }

    // ==========================================
    // VALIDATE STATUS TRANSITION
    // ==========================================

    $transitions = [
        'scheduled' => 'boarding',
        'boarding' => 'departed',
        'departed' => 'completed'
    ];

    $currentStatus = $trip['trip_status'];

    if (
        !isset($transitions[$currentStatus]) ||
        $transitions[$currentStatus] !== $newStatus
    ) {
        driverTripFail(
            $pdo,
            409,
            'This trip status transition is not allowed.'
        );
    }

    // ==========================================
    // VALIDATE DRIVER AND VEHICLE
    // ==========================================

    if (
        $newStatus === 'boarding' ||
        $newStatus === 'departed'
    ) {

        if (
            !is_driver_authorized_for_vehicle(
                $driverId,
                (int) $trip['vehicle_id']
            )
        ) {
            driverTripFail(
                $pdo,
                403,
                'You are not authorized to operate this vehicle.'
            );
        }

        if (
            $lockedDriver['availability_status']
                !== 'available'
        ) {
            driverTripFail(
                $pdo,
                409,
                'Set your driver availability to Available first.'
            );
        }

        $stmt = $pdo->prepare("
            SELECT trip_id
            FROM trips
            WHERE trip_id <> ?
              AND trip_status IN ('boarding', 'departed')
              AND (
                    driver_id = ?
                    OR vehicle_id = ?
              )
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([
            $tripId,
            $driverId,
            $trip['vehicle_id']
        ]);

        if ($stmt->fetch()) {
            driverTripFail(
                $pdo,
                409,
                'The driver or vehicle already has an active trip.'
            );
        }
    }

    // ==========================================
    // VALIDATE DEPARTURE SCHEDULE
    // ==========================================

    $departure = new DateTimeImmutable(
        $trip['departure_date'] . ' ' .
        $trip['departure_time']
    );

    $now = new DateTimeImmutable('now');

    if (
        $newStatus === 'boarding' &&
        $departure->format('Y-m-d') !== $now->format('Y-m-d')
    ) {
        driverTripFail(
            $pdo,
            409,
            'Boarding is only allowed on the scheduled departure date.'
        );
    }

    if (
        $newStatus === 'departed' &&
        $now < $departure
    ) {
        driverTripFail(
            $pdo,
            409,
            'The scheduled departure time has not been reached.'
        );
    }

    // ==========================================
    // CHECK PENDING PICKUP REQUESTS
    // ==========================================

    if ($newStatus === 'departed') {

        $stmt = $pdo->prepare("
            SELECT request_id
            FROM pickup_requests
            WHERE trip_id = ?
              AND request_status = 'pending'
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$tripId]);

        if ($stmt->fetch()) {
            driverTripFail(
                $pdo,
                409,
                'Please process all pending pickup requests before departing.'
            );
        }
    }

    // ==========================================
    // CHECK UNRESOLVED PASSENGERS
    // ==========================================

    if ($newStatus === 'completed') {

        $stmt = $pdo->prepare("
            SELECT request_id
            FROM pickup_requests
            WHERE trip_id = ?
              AND request_status IN (
                  'pending',
                  'confirmed'
              )
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$tripId]);

        if ($stmt->fetch()) {
            driverTripFail(
                $pdo,
                409,
                'Resolve all pending and uncollected passenger requests before completing this trip.'
            );
        }
    }

    // ==========================================
    // UPDATE TRIP STATUS
    // ==========================================

    $stmt = $pdo->prepare("
        UPDATE trips
        SET trip_status = ?
        WHERE trip_id = ?
          AND driver_id = ?
          AND trip_status = ?
    ");

    $stmt->execute([
        $newStatus,
        $tripId,
        $driverId,
        $currentStatus
    ]);

    if ($stmt->rowCount() !== 1) {
        driverTripFail(
            $pdo,
            409,
            'The trip status has already changed.'
        );
    }

    // ==========================================
    // COMPLETE PICKED-UP PASSENGER REQUESTS
    // ==========================================

    if ($newStatus === 'completed') {

        $stmt = $pdo->prepare("
            UPDATE pickup_requests
            SET request_status = 'completed'
            WHERE trip_id = ?
              AND request_status = 'picked_up'
        ");

        $stmt->execute([$tripId]);
    }

    // ==========================================
    // NOTIFY PASSENGERS
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT DISTINCT p.user_id
        FROM pickup_requests pr
        JOIN passengers p
            ON p.passenger_id = pr.passenger_id
        WHERE pr.trip_id = ?
          AND pr.request_status IN (
              'confirmed',
              'picked_up',
              'completed'
          )
    ");

    $stmt->execute([$tripId]);

    $passengers = $stmt->fetchAll();

    $tripMessages = [
        'boarding' =>
            'Your assigned trip is now boarding. Please prepare for your pickup.',

        'departed' =>
            'Your assigned vehicle has started its journey.',

        'completed' =>
            'Your trip has been marked as completed. Thank you for using SAKAYTA.'
    ];

    foreach ($passengers as $passenger) {

        create_notification(
            (int) $passenger['user_id'],
            'Trip ' . ucfirst($newStatus),
            $tripMessages[$newStatus],
            'trip'
        );
    }

    // ==========================================
    // NOTIFY ADMINISTRATORS
    // ==========================================

    $admins = $pdo->query("
        SELECT user_id
        FROM users
        WHERE role = 'admin'
          AND account_status = 'active'
    ")->fetchAll();

    foreach ($admins as $admin) {

        create_notification(
            (int) $admin['user_id'],
            'Trip Status Updated',
            'Trip #TRP-' .
                str_pad(
                    (string) $tripId,
                    5,
                    '0',
                    STR_PAD_LEFT
                ) .
                ' is now ' . $newStatus . '.',
            'trip'
        );
    }

    // ==========================================
    // ACTIVITY LOG
    // ==========================================

    log_activity(
        (int) $user['user_id'],
        'trip_status_update',
        'Updated trip #' . $tripId .
        ' from ' . $currentStatus .
        ' to ' . $newStatus . '.'
    );

    $pdo->commit();

    driverTripResponse(
        200,
        'Trip status updated successfully.',
        [
            'trip_id' => $tripId,
            'previous_status' => $currentStatus,
            'trip_status' => $newStatus
        ]
    );

} catch (Throwable $exception) {

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Driver Trips API: ' .
        $exception->getMessage()
    );

    driverTripResponse(
        500,
        'Unable to process the trip. Please try again.'
    );
}