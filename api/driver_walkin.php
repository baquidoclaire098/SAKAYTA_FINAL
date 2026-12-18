
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function walkInResponse(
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

function walkInFail(
    PDO $pdo,
    int $status,
    string $message
): void {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    walkInResponse($status, $message);
}

$pdo = null;

try {

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {
        walkInResponse(401, 'Please log in first.');
    }

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT
            d.driver_id,
            d.availability_status,
            u.account_status
        FROM drivers d
        JOIN users u ON u.user_id = d.user_id
        WHERE u.user_id = ?
          AND u.role = 'driver'
        LIMIT 1
    ");

    $stmt->execute([
        $user['user_id']
    ]);

    $driver = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$driver ||
        $driver['account_status'] !== 'active'
    ) {
        walkInResponse(
            403,
            'Active driver access required.'
        );
    }

    $driverId = (int) $driver['driver_id'];

    if (
        !is_driver_verified(
            (int) $user['user_id']
        )
    ) {
        walkInResponse(
            403,
            'Verified driver access required.'
        );
    }

    // ==========================================
    // METHOD
    // ==========================================

    if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {

        header('Allow: PATCH');

        walkInResponse(
            405,
            'Method not allowed.'
        );
    }

    // ==========================================
    // REQUEST BODY
    // ==========================================

    $input = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($input)) {
        walkInResponse(
            400,
            'Invalid request body.'
        );
    }

    // ==========================================
    // CSRF
    // ==========================================

    $csrf = $input['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !verify_csrf($csrf)
    ) {
        walkInResponse(
            403,
            'Invalid security token.'
        );
    }

    // ==========================================
    // VALIDATE TRIP ID
    // ==========================================

    $tripId = filter_var(
        $input['trip_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $tripId === false ||
        $tripId < 1
    ) {
        walkInResponse(
            422,
            'Invalid trip ID.'
        );
    }

    // ==========================================
    // VALIDATE GROUPS
    // ==========================================

    $groups = $input['groups'] ?? null;

    if (!is_array($groups)) {
        walkInResponse(
            422,
            'Invalid walk-in passenger groups.'
        );
    }

    if (count($groups) > 50) {
        walkInResponse(
            422,
            'A maximum of 50 walk-in groups is allowed.'
        );
    }

    $validatedGroups = [];

    foreach ($groups as $index => $group) {

        if (!is_array($group)) {
            walkInResponse(
                422,
                'Invalid walk-in group at row ' . ($index + 1) . '.'
            );
        }

        $passengerCount = filter_var(
            $group['number_of_seats'] ?? null,
            FILTER_VALIDATE_INT
        );

        $boardingStopId = filter_var(
            $group['boarding_stop_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $dropoffStopId = filter_var(
            $group['dropoff_stop_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $passengerCount === false ||
            $passengerCount < 1 ||
            $passengerCount > 100
        ) {
            walkInResponse(
                422,
                'Invalid passenger count in group ' . ($index + 1) . '.'
            );
        }

        if (
            $boardingStopId === false ||
            $boardingStopId < 1 ||
            $dropoffStopId === false ||
            $dropoffStopId < 1
        ) {
            walkInResponse(
                422,
                'Invalid boarding or drop-off stop in group ' . ($index + 1) . '.'
            );
        }

        if ($boardingStopId === $dropoffStopId) {
            walkInResponse(
                422,
                'Boarding and drop-off stops must be different.'
            );
        }

        $passengerDetails =
            $group['passenger_details'] ?? '';

        $groupNotes =
            $group['notes'] ?? '';

        if (
            !is_string($passengerDetails) ||
            !is_string($groupNotes)
        ) {
            walkInResponse(
                422,
                'Invalid passenger details or notes.'
            );
        }

        $passengerDetails = trim($passengerDetails);
        $groupNotes = trim($groupNotes);

        if (strlen($passengerDetails) > 255) {
            walkInResponse(
                422,
                'Passenger details must not exceed 255 bytes.'
            );
        }

        if (strlen($groupNotes) > 5000) {
            walkInResponse(
                422,
                'Group notes must not exceed 5000 bytes.'
            );
        }

        $validatedGroups[] = [
            'number_of_seats' => $passengerCount,
            'boarding_stop_id' => $boardingStopId,
            'dropoff_stop_id' => $dropoffStopId,
            'passenger_details' => $passengerDetails,
            'notes' => $groupNotes
        ];
    }

    // ==========================================
    // START TRANSACTION
    // ==========================================

    $pdo->beginTransaction();

    // ==========================================
    // LOCK DRIVER
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            d.driver_id,
            d.availability_status,
            u.account_status
        FROM drivers d
        JOIN users u ON u.user_id = d.user_id
        WHERE d.driver_id = ?
          AND u.user_id = ?
          AND u.role = 'driver'
        FOR UPDATE
    ");

    $stmt->execute([
        $driverId,
        $user['user_id']
    ]);

    $lockedDriver = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$lockedDriver ||
        $lockedDriver['account_status'] !== 'active'
    ) {
        walkInFail(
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

    $trip = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$trip) {
        walkInFail(
            $pdo,
            404,
            'Assigned trip not found.'
        );
    }

    if ($trip['trip_status'] !== 'boarding') {
        walkInFail(
            $pdo,
            409,
            'Walk-in passengers can only be updated while the trip is boarding.'
        );
    }

    if (
        !is_driver_authorized_for_vehicle(
            $driverId,
            (int) $trip['vehicle_id']
        )
    ) {
        walkInFail(
            $pdo,
            403,
            'You are not authorized to operate this vehicle.'
        );
    }

    // ==========================================
    // GET ROUTE STOPS
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            stop_id,
            stop_name,
            stop_order
        FROM route_stops
        WHERE route_id = ?
        ORDER BY stop_order ASC
        FOR UPDATE
    ");

    $stmt->execute([
        $trip['route_id']
    ]);

    $routeStops = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($routeStops) < 2) {
        walkInFail(
            $pdo,
            409,
            'This trip does not have enough route stops.'
        );
    }

    $stopMap = [];

    foreach ($routeStops as $stop) {

        $stopMap[(int) $stop['stop_id']] = [
            'name' => $stop['stop_name'],
            'order' => (int) $stop['stop_order']
        ];
    }

    // ==========================================
    // VALIDATE GROUP ROUTE SEGMENTS
    // ==========================================

    foreach ($validatedGroups as $index => &$group) {

        $boardingId = $group['boarding_stop_id'];
        $dropoffId = $group['dropoff_stop_id'];

        if (
            !isset($stopMap[$boardingId]) ||
            !isset($stopMap[$dropoffId])
        ) {
            walkInFail(
                $pdo,
                422,
                'A selected stop does not belong to this trip route.'
            );
        }

        $boardingOrder = $stopMap[$boardingId]['order'];
        $dropoffOrder = $stopMap[$dropoffId]['order'];

        if ($boardingOrder >= $dropoffOrder) {
            walkInFail(
                $pdo,
                422,
                'Drop-off stop must come after the boarding stop.'
            );
        }

        $group['boarding_order'] = $boardingOrder;
        $group['dropoff_order'] = $dropoffOrder;
    }

    unset($group);

    // ==========================================
    // GET EXISTING RESERVED REQUESTS
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            pr.number_of_seats,
            boarding.stop_order AS boarding_order,
            dropoff.stop_order AS dropoff_order
        FROM pickup_requests pr
        JOIN route_stops boarding
            ON boarding.stop_id = pr.pickup_stop_id
        JOIN route_stops dropoff
            ON dropoff.stop_id = pr.dropoff_stop_id
        WHERE pr.trip_id = ?
          AND pr.request_status IN (
              'confirmed',
              'picked_up'
          )
        FOR UPDATE
    ");

    $stmt->execute([$tripId]);

    $reservedGroups = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ==========================================
    // CHECK SEATS PER ROUTE SEGMENT
    // ==========================================

    $totalSeats = (int) $trip['total_seats'];

    if ($totalSeats < 1) {
        walkInFail(
            $pdo,
            409,
            'Invalid vehicle seat capacity.'
        );
    }

    $segmentAvailability = [];

    for (
        $i = 0;
        $i < count($routeStops) - 1;
        $i++
    ) {

        $segmentStart = (int) $routeStops[$i]['stop_order'];
        $segmentEnd = (int) $routeStops[$i + 1]['stop_order'];

        $reservedSeats = 0;

        foreach ($reservedGroups as $reserved) {

            $reservationStart = (int) $reserved['boarding_order'];
            $reservationEnd = (int) $reserved['dropoff_order'];

            $overlaps =
                $reservationStart < $segmentEnd &&
                $reservationEnd > $segmentStart;

            if ($overlaps) {
                $reservedSeats +=
                    (int) $reserved['number_of_seats'];
            }
        }

        $walkInSeats = 0;

        foreach ($validatedGroups as $group) {

            $overlaps =
                $group['boarding_order'] < $segmentEnd &&
                $group['dropoff_order'] > $segmentStart;

            if ($overlaps) {
                $walkInSeats +=
                    (int) $group['number_of_seats'];
            }
        }

        $occupiedSeats = $reservedSeats + $walkInSeats;

        if ($occupiedSeats > $totalSeats) {

            walkInFail(
                $pdo,
                409,
                'Not enough available seats between ' .
                $routeStops[$i]['stop_name'] .
                ' and ' .
                $routeStops[$i + 1]['stop_name'] .
                '. Reserved seats: ' .
                $reservedSeats .
                ', walk-in seats: ' .
                $walkInSeats .
                ', total capacity: ' .
                $totalSeats .
                '.'
            );
        }

        $segmentAvailability[] = [
            'from' => $routeStops[$i]['stop_name'],
            'to' => $routeStops[$i + 1]['stop_name'],
            'reserved_seats' => $reservedSeats,
            'walk_in_seats' => $walkInSeats,
            'available_seats' => max(
                0,
                $totalSeats - $occupiedSeats
            )
        ];
    }

    // ==========================================
    // CALCULATE TOTAL WALK-IN PASSENGERS
    // ==========================================

    $totalWalkInPassengers = 0;

    foreach ($validatedGroups as $group) {
        $totalWalkInPassengers +=
            (int) $group['number_of_seats'];
    }

    // ==========================================
    // REPLACE WALK-IN MANIFEST
    // ==========================================

    $stmt = $pdo->prepare("
        DELETE FROM walk_in_manifest
        WHERE trip_id = ?
    ");

    $stmt->execute([$tripId]);

    if (!empty($validatedGroups)) {

        $insertStmt = $pdo->prepare("
            INSERT INTO walk_in_manifest (
                trip_id,
                boarding_stop_id,
                dropoff_stop_id,
                number_of_seats,
                passenger_details,
                notes,
                recorded_by,
                created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, NOW()
            )
        ");

        foreach ($validatedGroups as $group) {

            $insertStmt->execute([
                $tripId,
                $group['boarding_stop_id'],
                $group['dropoff_stop_id'],
                $group['number_of_seats'],
                $group['passenger_details'],
                $group['notes'],
                $user['user_id']
            ]);
        }
    }

    // ==========================================
    // UPDATE TRIP AGGREGATE COUNT
    // ==========================================

    $stmt = $pdo->prepare("
        UPDATE trips
        SET walk_in_passengers = ?
        WHERE trip_id = ?
          AND driver_id = ?
          AND trip_status = 'boarding'
    ");

    $stmt->execute([
        $totalWalkInPassengers,
        $tripId,
        $driverId
    ]);

    // No rowCount() check here.
    // MySQL may return zero affected rows when
    // the stored value is already the same.

    // ==========================================
    // ACTIVITY LOG
    // ==========================================

    log_activity(
        (int) $user['user_id'],
        'driver_walkin_updated',
        'Updated walk-in passenger groups for trip #' .
        $tripId .
        '. Total groups: ' .
        count($validatedGroups) .
        '. Total passengers: ' .
        $totalWalkInPassengers .
        '.'
    );

    // ==========================================
    // COMMIT
    // ==========================================

    $pdo->commit();

    walkInResponse(
        200,
        'Walk-in passenger groups updated successfully.',
        [
            'trip_id' => $tripId,
            'total_groups' => count($validatedGroups),
            'total_walk_in_passengers' => $totalWalkInPassengers,
            'total_seats' => $totalSeats,
            'segments' => $segmentAvailability
        ]
    );

} catch (Throwable $exception) {

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    error_log(
        'Driver Walk-in API: ' .
        $exception->getMessage()
    );

    walkInResponse(
        500,
        'Unable to update walk-in passenger groups. Please try again.'
    );
}
