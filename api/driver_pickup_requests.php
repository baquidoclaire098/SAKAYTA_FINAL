
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function pickupResponse(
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

function pickupFail(
    PDO $pdo,
    int $status,
    string $message
): void {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    pickupResponse($status, $message);
}

$pdo = null;

try {

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {
        pickupResponse(401, 'Please log in first.');
    }

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT d.driver_id
        FROM drivers d
        JOIN users u ON u.user_id = d.user_id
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
        pickupResponse(
            403,
            'Verified driver access required.'
        );
    }

    $method = $_SERVER['REQUEST_METHOD'];

    // ==========================================
    // GET PICKUP REQUESTS
    // ==========================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                pr.*,
                u.full_name AS passenger_name,

                CASE
                    WHEN pr.request_status IN (
                        'confirmed',
                        'picked_up'
                    )
                    THEN u.phone_number
                    ELSE NULL
                END AS phone_number,

                t.trip_status,
                t.departure_date,
                t.departure_time,
                t.fare,

                o.destination_name AS origin_name,
                ds.destination_name AS destination_name,

                v.vehicle_name,
                vt.type_name,

                COALESCE(
                    sa.available_seats,
                    t.total_seats
                ) AS available_seats

            FROM pickup_requests pr

            JOIN passengers p
                ON p.passenger_id = pr.passenger_id

            JOIN users u
                ON u.user_id = p.user_id

            JOIN trips t
                ON t.trip_id = pr.trip_id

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
                pickupResponse(422, 'Invalid trip ID.');
            }

            $sql .= ' AND pr.trip_id = ?';

            $params[] = $tripId;
        }

        if (isset($_GET['status'])) {

            $status = $_GET['status'];

            $allowed = [
                'pending',
                'confirmed',
                'rejected',
                'picked_up',
                'completed',
                'cancelled'
            ];

            if (
                !is_string($status) ||
                !in_array($status, $allowed, true)
            ) {
                pickupResponse(
                    422,
                    'Invalid request status.'
                );
            }

            $sql .= ' AND pr.request_status = ?';

            $params[] = $status;
        }

        $sql .= ' ORDER BY pr.requested_at DESC';

        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

        pickupResponse(
            200,
            'Pickup requests retrieved successfully.',
            [
                'requests' => $stmt->fetchAll(PDO::FETCH_ASSOC)
            ]
        );
    }

    // ==========================================
    // PATCH REQUEST STATUS
    // ==========================================

    if ($method !== 'PATCH') {

        header('Allow: GET, PATCH');

        pickupResponse(405, 'Method not allowed.');
    }

    $input = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($input)) {
        pickupResponse(400, 'Invalid request body.');
    }

    // ==========================================
    // CSRF
    // ==========================================

    $csrf = $input['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !verify_csrf($csrf)
    ) {
        pickupResponse(403, 'Invalid security token.');
    }

    // ==========================================
    // VALIDATE INPUT
    // ==========================================

    $requestId = filter_var(
        $input['request_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = $input['action'] ?? '';

    $notes = $input['driver_notes'] ?? '';

    if ($requestId === false || $requestId < 1) {
        pickupResponse(422, 'Invalid request ID.');
    }

    if (
        !is_string($action) ||
        !in_array(
            $action,
            ['confirm', 'reject', 'pickup', 'no_show'],
            true
        )
    ) {
        pickupResponse(422, 'Invalid request action.');
    }

    if (!is_string($notes)) {
        pickupResponse(422, 'Invalid driver notes.');
    }

    $notes = trim($notes);

    if (strlen($notes) > 500) {
        pickupResponse(
            422,
            'Driver notes must not exceed 500 bytes.'
        );
    }

    if (
        in_array($action, ['reject', 'no_show'], true) &&
        $notes === ''
    ) {
        pickupResponse(
            422,
            'Please provide a reason for this action.'
        );
    }

    // ==========================================
    // START TRANSACTION
    // ==========================================

    $pdo->beginTransaction();

    // ==========================================
    // LOCK DRIVER ACCOUNT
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

    $driver = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$driver ||
        $driver['account_status'] !== 'active'
    ) {
        pickupFail(
            $pdo,
            403,
            'Driver account is not active.'
        );
    }

    // ==========================================
    // IDENTIFY ASSIGNED TRIP
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT pr.trip_id
        FROM pickup_requests pr
        JOIN trips t
            ON t.trip_id = pr.trip_id
        WHERE pr.request_id = ?
          AND t.driver_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $requestId,
        $driverId
    ]);

    $tripId = (int) $stmt->fetchColumn();

    if (!$tripId) {
        pickupFail(
            $pdo,
            404,
            'Pickup request not found.'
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
        pickupFail(
            $pdo,
            404,
            'Assigned trip not found.'
        );
    }

    // ==========================================
    // LOCK PICKUP REQUEST
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            pr.*,
            p.user_id AS passenger_user_id,
            u.account_status AS passenger_status

        FROM pickup_requests pr

        JOIN passengers p
            ON p.passenger_id = pr.passenger_id

        JOIN users u
            ON u.user_id = p.user_id

        WHERE pr.request_id = ?
          AND pr.trip_id = ?

        FOR UPDATE
    ");

    $stmt->execute([
        $requestId,
        $tripId
    ]);

    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request) {
        pickupFail(
            $pdo,
            404,
            'Pickup request not found.'
        );
    }

    $currentStatus = $request['request_status'];

    $tripStatus = $trip['trip_status'];

    $newStatus = '';

    // ==========================================
    // CONFIRM REQUEST
    // ==========================================

    if ($action === 'confirm') {

        if (
            $currentStatus !== 'pending' ||
            !in_array(
                $tripStatus,
                ['scheduled', 'boarding'],
                true
            )
        ) {
            pickupFail(
                $pdo,
                409,
                'This request can no longer be confirmed.'
            );
        }

        if ($request['passenger_status'] !== 'active') {
            pickupFail(
                $pdo,
                409,
                'Passenger account is not active.'
            );
        }

        if (
            !is_driver_authorized_for_vehicle(
                $driverId,
                (int) $trip['vehicle_id']
            )
        ) {
            pickupFail(
                $pdo,
                403,
                'You are not authorized to operate this vehicle.'
            );
        }

        if ($driver['availability_status'] !== 'available') {
            pickupFail(
                $pdo,
                409,
                'Set your availability to Available first.'
            );
        }

        $departure = new DateTimeImmutable(
            $trip['departure_date'] . ' ' .
            $trip['departure_time']
        );

        if (
            $tripStatus === 'scheduled' &&
            new DateTimeImmutable('now') > $departure
        ) {
            pickupFail(
                $pdo,
                409,
                'The scheduled departure time has passed.'
            );
        }

        // ======================================
        // VALIDATE REQUESTED ROUTE STOPS
        // ======================================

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
            pickupFail(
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

        $pickupStopId = (int) $request['pickup_stop_id'];
        $dropoffStopId = (int) $request['dropoff_stop_id'];

        if (
            !isset($stopMap[$pickupStopId]) ||
            !isset($stopMap[$dropoffStopId])
        ) {
            pickupFail(
                $pdo,
                422,
                'The requested pickup or drop-off stop does not belong to this trip route.'
            );
        }

        $requestedStart =
            $stopMap[$pickupStopId]['order'];

        $requestedEnd =
            $stopMap[$dropoffStopId]['order'];

        if ($requestedStart >= $requestedEnd) {
            pickupFail(
                $pdo,
                422,
                'The drop-off stop must come after the pickup stop.'
            );
        }

        $requestedSeats =
            (int) $request['number_of_seats'];

        if ($requestedSeats < 1) {
            pickupFail(
                $pdo,
                422,
                'Invalid requested seat count.'
            );
        }

        // ======================================
        // GET EXISTING RESERVED REQUESTS
        // ======================================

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

        // ======================================
        // GET WALK-IN MANIFEST GROUPS
        // ======================================

        $stmt = $pdo->prepare("
            SELECT
                w.number_of_seats,
                boarding.stop_order AS boarding_order,
                dropoff.stop_order AS dropoff_order

            FROM walk_in_manifest w

            JOIN route_stops boarding
                ON boarding.stop_id = w.boarding_stop_id

            JOIN route_stops dropoff
                ON dropoff.stop_id = w.dropoff_stop_id

            WHERE w.trip_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$tripId]);

        $walkInGroups = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // ======================================
        // LEGACY WALK-IN FALLBACK
        // ======================================

        // Older trips may have an aggregate count
        // without individual manifest records.
        // Treat those passengers as occupying the
        // full route to avoid undercounting.

        $legacyWalkInPassengers = 0;

        if (empty($walkInGroups)) {

            $legacyWalkInPassengers =
                max(0, (int) $trip['walk_in_passengers']);
        }

        // ======================================
        // CHECK CAPACITY PER REQUESTED SEGMENT
        // ======================================

        $totalSeats = (int) $trip['total_seats'];

        if ($totalSeats < 1) {
            pickupFail(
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

            $segmentStart =
                (int) $routeStops[$i]['stop_order'];

            $segmentEnd =
                (int) $routeStops[$i + 1]['stop_order'];

            // Skip segments outside the passenger's
            // requested boarding-to-drop-off range.

            if (
                $segmentStart < $requestedStart ||
                $segmentEnd > $requestedEnd
            ) {
                continue;
            }

            // ----------------------------------
            // RESERVED PASSENGERS
            // ----------------------------------

            $reservedSeats = 0;

            foreach ($reservedGroups as $reserved) {

                $reservationStart =
                    (int) $reserved['boarding_order'];

                $reservationEnd =
                    (int) $reserved['dropoff_order'];

                $overlaps =
                    $reservationStart < $segmentEnd &&
                    $reservationEnd > $segmentStart;

                if ($overlaps) {
                    $reservedSeats +=
                        (int) $reserved['number_of_seats'];
                }
            }

            // ----------------------------------
            // WALK-IN PASSENGERS
            // ----------------------------------

            $walkInSeats = $legacyWalkInPassengers;

            foreach ($walkInGroups as $group) {

                $groupStart =
                    (int) $group['boarding_order'];

                $groupEnd =
                    (int) $group['dropoff_order'];

                $overlaps =
                    $groupStart < $segmentEnd &&
                    $groupEnd > $segmentStart;

                if ($overlaps) {
                    $walkInSeats +=
                        (int) $group['number_of_seats'];
                }
            }

            // ----------------------------------
            // ADD REQUESTED PASSENGERS
            // ----------------------------------

            $occupiedSeats =
                $reservedSeats +
                $walkInSeats +
                $requestedSeats;

            $availableBeforeRequest =
                $totalSeats -
                $reservedSeats -
                $walkInSeats;

            if ($occupiedSeats > $totalSeats) {

                pickupFail(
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
                    ', requested seats: ' .
                    $requestedSeats .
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
                'requested_seats' => $requestedSeats,
                'available_before_confirmation' =>
                    max(0, $availableBeforeRequest),
                'available_after_confirmation' =>
                    max(0, $totalSeats - $occupiedSeats)
            ];
        }

        if (empty($segmentAvailability)) {
            pickupFail(
                $pdo,
                409,
                'Unable to calculate availability for the requested route segment.'
            );
        }

        $newStatus = 'confirmed';
    }

    // ==========================================
    // REJECT REQUEST
    // ==========================================

    if ($action === 'reject') {

        if (
            $currentStatus !== 'pending' ||
            !in_array(
                $tripStatus,
                ['scheduled', 'boarding'],
                true
            )
        ) {
            pickupFail(
                $pdo,
                409,
                'This request can no longer be rejected.'
            );
        }

        $newStatus = 'rejected';
    }

    // ==========================================
    // MARK AS PICKED UP
    // ==========================================

    if ($action === 'pickup') {

        if (
            $currentStatus !== 'confirmed' ||
            !in_array(
                $tripStatus,
                ['boarding', 'departed'],
                true
            )
        ) {
            pickupFail(
                $pdo,
                409,
                'Only confirmed passengers on active trips can be marked as picked up.'
            );
        }

        if (
            !is_driver_authorized_for_vehicle(
                $driverId,
                (int) $trip['vehicle_id']
            )
        ) {
            pickupFail(
                $pdo,
                403,
                'Vehicle authorization is required.'
            );
        }

        $newStatus = 'picked_up';
    }

    // ==========================================
    // MARK AS NO-SHOW
    // ==========================================

    if ($action === 'no_show') {

        if (
            $currentStatus !== 'confirmed' ||
            !in_array(
                $tripStatus,
                ['boarding', 'departed'],
                true
            )
        ) {
            pickupFail(
                $pdo,
                409,
                'This request cannot be marked as no-show.'
            );
        }

        $newStatus = 'cancelled';

        $notes = 'No-show: ' . $notes;

        if (strlen($notes) > 500) {
            pickupFail(
                $pdo,
                422,
                'Please shorten the no-show reason.'
            );
        }
    }

    // ==========================================
    // PRESERVE EXISTING NOTES
    // ==========================================

    if ($notes === '') {
        $notes = $request['driver_notes'];
    }

    // ==========================================
    // UPDATE REQUEST
    // ==========================================

    $sql = "
        UPDATE pickup_requests
        SET request_status = ?,
            driver_notes = ?
    ";

    if ($newStatus === 'confirmed') {
        $sql .= ', confirmed_at = NOW()';
    }

    if ($newStatus === 'picked_up') {
        $sql .= ', picked_up_at = NOW()';
    }

    $sql .= "
        WHERE request_id = ?
          AND request_status = ?
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $newStatus,
        $notes,
        $requestId,
        $currentStatus
    ]);

    if ($stmt->rowCount() !== 1) {
        pickupFail(
            $pdo,
            409,
            'The request status has already changed.'
        );
    }

    // ==========================================
    // PASSENGER NOTIFICATION
    // ==========================================

    $messages = [
        'confirm' => [
            'Pickup Request Confirmed',
            'Your pickup request has been confirmed. Your requested seats are now reserved.'
        ],

        'reject' => [
            'Pickup Request Rejected',
            'Your pickup request has been rejected.'
        ],

        'pickup' => [
            'Passenger Picked Up',
            'The driver has marked you as picked up.'
        ],

        'no_show' => [
            'Pickup Request Cancelled',
            'The driver has marked your pickup request as no-show.'
        ]
    ];

    $notificationMessage = $messages[$action][1];

    if (!empty($notes)) {
        $notificationMessage .= ' Driver notes: ' . $notes;
    }

    create_notification(
        (int) $request['passenger_user_id'],
        $messages[$action][0],
        $notificationMessage,
        'pickup'
    );

    // ==========================================
    // ACTIVITY LOG
    // ==========================================

    log_activity(
        (int) $user['user_id'],
        'pickup_request_' . $action,
        'Updated pickup request #' .
        $requestId .
        ' from ' .
        $currentStatus .
        ' to ' .
        $newStatus .
        '.'
    );

    // ==========================================
    // COMMIT TRANSACTION
    // ==========================================

    $pdo->commit();

    $responseData = [
        'request_id' => $requestId,
        'previous_status' => $currentStatus,
        'request_status' => $newStatus
    ];

    if ($action === 'confirm') {
        $responseData['segments'] = $segmentAvailability;
    }

    pickupResponse(
        200,
        'Pickup request updated successfully.',
        $responseData
    );

} catch (Throwable $exception) {

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    error_log(
        'Driver Pickup Requests API: ' .
        $exception->getMessage()
    );

    pickupResponse(
        500,
        'Unable to process the pickup request. Please try again.'
    );
}
