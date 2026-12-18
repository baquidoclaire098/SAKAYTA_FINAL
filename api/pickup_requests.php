<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../patterns/SystemFacade.php';

$facade = new SystemFacade();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');


// =====================================================
// JSON RESPONSE
// =====================================================

function jsonResponse(
    int $status,
    string $message,
    array $data = []
): void {

    http_response_code($status);

    echo json_encode([
        'success' => $status >= 200 && $status < 300,
        'message' => $message,
        'data' => $data
    ]);

    exit;
}


// =====================================================
// DISTANCE CALCULATION
// =====================================================

function haversineDistanceKm(
    float $lat1,
    float $lon1,
    float $lat2,
    float $lon2
): float {

    $earthRadius = 6371;

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a =
        sin($dLat / 2) ** 2
        +
        cos(deg2rad($lat1))
        * cos(deg2rad($lat2))
        * sin($dLon / 2) ** 2;

    return 2 * $earthRadius * atan2(
        sqrt($a),
        sqrt(max(0, 1 - $a))
    );
}


// =====================================================
// LOAD ROUTE STOPS
// =====================================================

function getRouteStops(PDO $pdo, int $routeId): array
{

    $stmt = $pdo->prepare("
        SELECT
            rs.stop_id,
            rs.route_id,
            rs.stop_name,
            rs.stop_order,

            COALESCE(
                rs.latitude,
                tm.latitude
            ) AS latitude,

            COALESCE(
                rs.longitude,
                tm.longitude
            ) AS longitude

        FROM route_stops rs

        LEFT JOIN terminals tm
            ON rs.terminal_id = tm.terminal_id

        WHERE rs.route_id = ?

        ORDER BY rs.stop_order ASC
    ");

    $stmt->execute([$routeId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// =====================================================
// CALCULATE SEGMENT DISTANCE AND FARE
// =====================================================

function calculateSegmentFare(
    array $stops,
    int $pickupStopId,
    int $dropoffStopId,
    float $fullFare
): array {

    $pickupIndex = null;
    $dropoffIndex = null;

    foreach ($stops as $index => $stop) {

        if ((int)$stop['stop_id'] === $pickupStopId) {
            $pickupIndex = $index;
        }

        if ((int)$stop['stop_id'] === $dropoffStopId) {
            $dropoffIndex = $index;
        }
    }

    if (
        $pickupIndex === null
        || $dropoffIndex === null
        || $dropoffIndex <= $pickupIndex
    ) {

        throw new RuntimeException(
            'Invalid pickup or drop-off route stops.'
        );
    }

    $fullDistance = 0;
    $segmentDistance = 0;

    for ($i = 0; $i < count($stops) - 1; $i++) {

        $current = $stops[$i];
        $next = $stops[$i + 1];

        if (
            $current['latitude'] === null
            || $current['longitude'] === null
            || $next['latitude'] === null
            || $next['longitude'] === null
        ) {

            throw new RuntimeException(
                'Some route stops do not have valid coordinates.'
            );
        }

        $distance = haversineDistanceKm(
            (float)$current['latitude'],
            (float)$current['longitude'],
            (float)$next['latitude'],
            (float)$next['longitude']
        );

        $fullDistance += $distance;

        if (
            $i >= $pickupIndex
            && $i < $dropoffIndex
        ) {

            $segmentDistance += $distance;
        }
    }

    if ($fullDistance <= 0 || $segmentDistance <= 0) {

        throw new RuntimeException(
            'Unable to calculate the route distance.'
        );
    }

    $fare = round(
        $fullFare * ($segmentDistance / $fullDistance),
        2
    );

    return [
        'pickup_stop' => $stops[$pickupIndex],
        'dropoff_stop' => $stops[$dropoffIndex],
        'full_distance' => round($fullDistance, 2),
        'segment_distance' => round($segmentDistance, 2),
        'fare_per_passenger' => $fare
    ];
}


// =====================================================
// AUTHENTICATION
// =====================================================

restore_remembered_login();

$user = current_user();

if (!$user) {

    jsonResponse(
        401,
        'Please log in to continue.'
    );
}

$pdo = db();

$userStmt = $pdo->prepare("
    SELECT
        user_id,
        role,
        account_status

    FROM users

    WHERE user_id = ?

    LIMIT 1
");

$userStmt->execute([
    $user['user_id']
]);

$activeUser = $userStmt->fetch(PDO::FETCH_ASSOC);

if (
    !$activeUser
    || $activeUser['role'] !== 'passenger'
    || $activeUser['account_status'] !== 'active'
) {

    jsonResponse(
        403,
        'Only active passenger accounts can perform this action.'
    );
}


// =====================================================
// GET PASSENGER ID
// =====================================================

$passengerStmt = $pdo->prepare("
    SELECT passenger_id

    FROM passengers

    WHERE user_id = ?

    LIMIT 1
");

$passengerStmt->execute([
    $user['user_id']
]);

$passenger = $passengerStmt->fetch(PDO::FETCH_ASSOC);

if (!$passenger) {

    jsonResponse(
        404,
        'Passenger profile not found.'
    );
}

$passengerId = (int)$passenger['passenger_id'];


// =====================================================
// GET REQUESTS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    try {

        $stmt = $pdo->prepare("
            SELECT
                pr.*,

                t.departure_date,
                t.departure_time,
                t.fare AS full_trip_fare,

                r.route_id,
                r.route_name,

                pickup_stop.stop_name AS pickup_stop_name,
                pickup_stop.stop_order AS pickup_stop_order,

                dropoff_stop.stop_name AS dropoff_stop_name,
                dropoff_stop.stop_order AS dropoff_stop_order,

                v.plate_number,

                vt.type_name,

                driver_user.full_name AS driver_name

            FROM pickup_requests pr

            INNER JOIN trips t
                ON pr.trip_id = t.trip_id

            INNER JOIN routes r
                ON t.route_id = r.route_id

            LEFT JOIN route_stops pickup_stop
                ON pr.pickup_stop_id = pickup_stop.stop_id

            LEFT JOIN route_stops dropoff_stop
                ON pr.dropoff_stop_id = dropoff_stop.stop_id

            LEFT JOIN vehicles v
                ON t.vehicle_id = v.vehicle_id

            LEFT JOIN vehicle_types vt
                ON v.type_id = vt.type_id

            LEFT JOIN drivers d
                ON t.driver_id = d.driver_id

            LEFT JOIN users driver_user
                ON d.user_id = driver_user.user_id

            WHERE pr.passenger_id = ?

            ORDER BY pr.requested_at DESC
        ");

        $stmt->execute([$passengerId]);

        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $routeCache = [];

        foreach ($requests as &$request) {

            $request['fare_per_passenger'] = null;
            $request['estimated_total_fare'] = null;
            $request['segment_distance_km'] = null;

            if (
                empty($request['pickup_stop_id'])
                || empty($request['dropoff_stop_id'])
            ) {
                continue;
            }

            $routeId = (int)$request['route_id'];

            if (!isset($routeCache[$routeId])) {

                $routeCache[$routeId] = getRouteStops(
                    $pdo,
                    $routeId
                );
            }

            try {

                $fareDetails = calculateSegmentFare(
                    $routeCache[$routeId],
                    (int)$request['pickup_stop_id'],
                    (int)$request['dropoff_stop_id'],
                    (float)$request['full_trip_fare']
                );

                $request['fare_per_passenger'] =
                    $fareDetails['fare_per_passenger'];

                $request['estimated_total_fare'] = round(
                    $fareDetails['fare_per_passenger']
                    * (int)$request['number_of_seats'],
                    2
                );

                $request['segment_distance_km'] =
                    $fareDetails['segment_distance'];

            } catch (Throwable $e) {

                error_log(
                    'Pickup request fare calculation: '
                    . $e->getMessage()
                );
            }
        }

        unset($request);

        jsonResponse(
            200,
            'Pickup requests retrieved successfully.',
            $requests
        );

    } catch (Throwable $e) {

        error_log(
            'Pickup request GET error: ' . $e->getMessage()
        );

        jsonResponse(
            500,
            'Unable to retrieve pickup requests.'
        );
    }
}


// =====================================================
// POST - CREATE PICKUP REQUEST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $input = $_POST;

    if (
        empty($input)
        && str_contains(
            $_SERVER['CONTENT_TYPE'] ?? '',
            'application/json'
        )
    ) {

        $input = json_decode(
            file_get_contents('php://input'),
            true
        ) ?? [];
    }

    if (!verify_csrf($input['csrf_token'] ?? '')) {

        jsonResponse(
            419,
            'Invalid or expired security token.'
        );
    }

    $tripId = filter_var(
        $input['trip_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $pickupStopId = filter_var(
        $input['pickup_stop_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $dropoffStopId = filter_var(
        $input['dropoff_stop_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $numberOfSeats = filter_var(
        $input['number_of_seats'] ?? null,
        FILTER_VALIDATE_INT
    );

    $pickupLatitude = filter_var(
        $input['pickup_latitude'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    $pickupLongitude = filter_var(
        $input['pickup_longitude'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    $pickupAddress = trim(
        $input['pickup_address'] ?? ''
    );

    $passengerNotes = trim(
        $input['passenger_notes'] ?? ''
    );

    if (
        !$tripId
        || !$pickupStopId
        || !$dropoffStopId
        || !$numberOfSeats
        || $numberOfSeats < 1
        || $pickupLatitude === false
        || $pickupLongitude === false
        || $pickupLatitude < -90
        || $pickupLatitude > 90
        || $pickupLongitude < -180
        || $pickupLongitude > 180
        || $pickupAddress === ''
        || strlen($pickupAddress) > 255
        || strlen($passengerNotes) > 500
    ) {

        jsonResponse(
            422,
            'Please provide valid trip, route stops, pickup location, and seat information.'
        );
    }

    try {

        $pdo->beginTransaction();


        // ---------------------------------------------
        // LOCK PASSENGER ACCOUNT
        // ---------------------------------------------

        $lockUser = $pdo->prepare("
            SELECT user_id

            FROM users

            WHERE user_id = ?
              AND role = 'passenger'
              AND account_status = 'active'

            FOR UPDATE
        ");

        $lockUser->execute([
            $user['user_id']
        ]);

        if (!$lockUser->fetch()) {

            throw new RuntimeException(
                'Your passenger account is not active.'
            );
        }


        // ---------------------------------------------
        // LOCK AND VALIDATE TRIP
        // ---------------------------------------------

        $tripStmt = $pdo->prepare("
            SELECT
                t.*,

                r.route_id,
                r.route_name,
                r.route_status,

                v.vehicle_status,

                d.driver_id,
                d.license_expiry,
                d.availability_status,

                driver_user.user_id AS driver_user_id,
                driver_user.account_status AS driver_account_status,
                driver_user.role AS driver_role

            FROM trips t

            INNER JOIN routes r
                ON t.route_id = r.route_id

            INNER JOIN vehicles v
                ON t.vehicle_id = v.vehicle_id

            INNER JOIN drivers d
                ON t.driver_id = d.driver_id

            INNER JOIN users driver_user
                ON d.user_id = driver_user.user_id

            WHERE t.trip_id = ?

            FOR UPDATE
        ");

        $tripStmt->execute([$tripId]);

        $trip = $tripStmt->fetch(PDO::FETCH_ASSOC);

        if (!$trip) {

            throw new RuntimeException(
                'Trip not found.'
            );
        }

        $departureDateTime =
            $trip['departure_date']
            . ' '
            . $trip['departure_time'];

        if (
            !in_array(
                $trip['trip_status'],
                ['scheduled', 'boarding'],
                true
            )
            || strtotime($departureDateTime) < time()
            || $trip['route_status'] !== 'active'
            || $trip['vehicle_status'] !== 'available'
            || $trip['availability_status'] !== 'available'
            || $trip['license_expiry'] < date('Y-m-d')
            || $trip['driver_account_status'] !== 'active'
            || $trip['driver_role'] !== 'driver'
        ) {

            throw new RuntimeException(
                'This trip is no longer available for pickup requests.'
            );
        }


        // ---------------------------------------------
        // CHECK APPROVED DRIVER-VEHICLE VERIFICATION
        // ---------------------------------------------

        $verificationStmt = $pdo->prepare("
            SELECT verification_id

            FROM driver_vehicle_verifications

            WHERE driver_id = ?
              AND vehicle_id = ?
              AND verification_status = 'approved'

            LIMIT 1
        ");

        $verificationStmt->execute([
            $trip['driver_id'],
            $trip['vehicle_id']
        ]);

        if (!$verificationStmt->fetch()) {

            throw new RuntimeException(
                'The assigned driver and vehicle are not approved.'
            );
        }


        // ---------------------------------------------
        // LOAD ROUTE STOPS
        // ---------------------------------------------

        $routeStops = getRouteStops(
            $pdo,
            (int)$trip['route_id']
        );

        $fareDetails = calculateSegmentFare(
            $routeStops,
            (int)$pickupStopId,
            (int)$dropoffStopId,
            (float)$trip['fare']
        );

        $pickupStop = $fareDetails['pickup_stop'];
        $dropoffStop = $fareDetails['dropoff_stop'];

        $segmentFare =
            $fareDetails['fare_per_passenger'];


        // ---------------------------------------------
        // CHECK DUPLICATE ACTIVE REQUEST
        // ---------------------------------------------

        $duplicateStmt = $pdo->prepare("
            SELECT request_id

            FROM pickup_requests

            WHERE trip_id = ?
              AND passenger_id = ?

              AND request_status IN (
                  'pending',
                  'confirmed',
                  'picked_up'
              )

            LIMIT 1

            FOR UPDATE
        ");

        $duplicateStmt->execute([
            $tripId,
            $passengerId
        ]);

        if ($duplicateStmt->fetch()) {

            throw new RuntimeException(
                'You already have an active pickup request for this trip.'
            );
        }


        // ---------------------------------------------
        // COUNT OVERLAPPING PASSENGER RESERVATIONS
        // ---------------------------------------------

        $reservedStmt = $pdo->prepare("
            SELECT
                COALESCE(
                    SUM(pr.number_of_seats),
                    0
                ) AS reserved_seats

            FROM pickup_requests pr

            INNER JOIN route_stops pickup
                ON pr.pickup_stop_id = pickup.stop_id

            INNER JOIN route_stops dropoff
                ON pr.dropoff_stop_id = dropoff.stop_id

            WHERE pr.trip_id = ?

              AND pr.request_status IN (
                  'confirmed',
                  'picked_up'
              )

              AND pickup.stop_order < ?
              AND dropoff.stop_order > ?
        ");

        $reservedStmt->execute([
            $tripId,
            (int)$dropoffStop['stop_order'],
            (int)$pickupStop['stop_order']
        ]);

        $reservedSeats = (int)$reservedStmt
            ->fetchColumn();


        // ---------------------------------------------
        // COUNT WALK-IN PASSENGERS BY SEGMENT
        // ---------------------------------------------

        $manifestCheck = $pdo->prepare("
            SELECT COUNT(*)

            FROM walk_in_manifest

            WHERE trip_id = ?
        ");

        $manifestCheck->execute([$tripId]);

        $manifestCount = (int)$manifestCheck->fetchColumn();

        if ($manifestCount > 0) {

            $walkInStmt = $pdo->prepare("
                SELECT
                    COALESCE(
                        SUM(w.number_of_seats),
                        0
                    ) AS walk_in_seats

                FROM walk_in_manifest w

                INNER JOIN route_stops boarding
                    ON w.boarding_stop_id = boarding.stop_id

                INNER JOIN route_stops dropoff
                    ON w.dropoff_stop_id = dropoff.stop_id

                WHERE w.trip_id = ?

                  AND boarding.stop_order < ?
                  AND dropoff.stop_order > ?
            ");

            $walkInStmt->execute([
                $tripId,
                (int)$dropoffStop['stop_order'],
                (int)$pickupStop['stop_order']
            ]);

            $walkInSeats = (int)$walkInStmt->fetchColumn();

        } else {

            $walkInSeats = (int)$trip['walk_in_passengers'];
        }


        // ---------------------------------------------
        // AVAILABLE SEATS
        // ---------------------------------------------

        $totalSeats = (int)$trip['total_seats'];

        $availableSeats =
            $totalSeats
            - $reservedSeats
            - $walkInSeats;

        if ($numberOfSeats > $availableSeats) {

            throw new RuntimeException(
                'Not enough available seats for your selected route segment. Available seats: '
                . max(0, $availableSeats)
            );
        }


        
// ---------------------------------------------
// INSERT PICKUP REQUEST
// ---------------------------------------------

// ---------------------------------------------
// INSERT PICKUP REQUEST
// ---------------------------------------------

$insertStmt = $pdo->prepare("
    INSERT INTO pickup_requests (
        trip_id,
        pickup_stop_id,
        dropoff_stop_id,
        passenger_id,
        pickup_address,
        pickup_latitude,
        pickup_longitude,
        number_of_seats,
        passenger_notes,
        request_status,
        requested_at
    ) VALUES (
        ?, ?, ?, ?,
        ?, ?, ?,
        ?, ?,
        'pending',
        NOW()
    )
");

$insertStmt->execute([
    $tripId,
    $pickupStopId,
    $dropoffStopId,
    $passengerId,
    $pickupAddress,
    $pickupLatitude,
    $pickupLongitude,
    $numberOfSeats,
    $passengerNotes
]);

$requestId = (int) $pdo->lastInsertId();

        // ---------------------------------------------
        // FARE SUMMARY
        // ---------------------------------------------

        $estimatedTotalFare = round(
            $segmentFare * $numberOfSeats,
            2
        );


        // ---------------------------------------------
        // NOTIFICATIONS
        // ---------------------------------------------

        $facade->processEvent(
            (int)$user['user_id'],
            'pickup_request_created',
            'Created pickup request #' . $requestId,
            [

                [
                    'user_id' => (int)$trip['driver_user_id'],
                    'title' => 'New Pickup Request',
                    'message' =>
                        'A passenger requested '
                        . $numberOfSeats
                        . ' seat(s) from '
                        . $pickupStop['stop_name']
                        . ' to '
                        . $dropoffStop['stop_name']
                        . '.'
                ],

                [
                    'user_id' => (int)$user['user_id'],
                    'title' => 'Pickup Request Submitted',
                    'message' =>
                        'Your pickup request has been submitted successfully.'
                ]

            ]
        );


        // ---------------------------------------------
        // COMMIT
        // ---------------------------------------------

        $pdo->commit();

        jsonResponse(
            201,
            'Pickup request submitted successfully.',
            [

                'request_id' => $requestId,

                'trip_id' => $tripId,

                'pickup_stop_id' => $pickupStopId,
                'pickup_stop_name' => $pickupStop['stop_name'],

                'dropoff_stop_id' => $dropoffStopId,
                'dropoff_stop_name' => $dropoffStop['stop_name'],

                'pickup_address' => $pickupAddress,

                'number_of_seats' => $numberOfSeats,

                'full_route_distance_km' =>
                    $fareDetails['full_distance'],

                'segment_distance_km' =>
                    $fareDetails['segment_distance'],

                'fare_per_passenger' => $segmentFare,

                'estimated_total_fare' => $estimatedTotalFare,

                'request_status' => 'pending'

            ]
        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Pickup request POST error: ' . $e->getMessage()
        );

        jsonResponse(
            422,
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to submit pickup request.'
        );
    }
}


// =====================================================
// PATCH - CANCEL PICKUP REQUEST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {

    $input = json_decode(
        file_get_contents('php://input'),
        true
    ) ?? [];

    if (!verify_csrf($input['csrf_token'] ?? '')) {

        jsonResponse(
            419,
            'Invalid or expired security token.'
        );
    }

    $requestId = filter_var(
        $input['request_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = $input['action'] ?? '';

    if (!$requestId || $action !== 'cancel') {

        jsonResponse(
            422,
            'Invalid pickup request action.'
        );
    }

    try {

        $pdo->beginTransaction();


        // ---------------------------------------------
        // LOCK PASSENGER
        // ---------------------------------------------

        $lockUser = $pdo->prepare("
            SELECT user_id

            FROM users

            WHERE user_id = ?
              AND role = 'passenger'
              AND account_status = 'active'

            FOR UPDATE
        ");

        $lockUser->execute([
            $user['user_id']
        ]);

        if (!$lockUser->fetch()) {

            throw new RuntimeException(
                'Passenger account is not active.'
            );
        }


        // ---------------------------------------------
        // GET OWNED REQUEST
        // ---------------------------------------------

        $requestStmt = $pdo->prepare("
            SELECT
                pr.*,

                t.trip_status,
                t.departure_date,
                t.departure_time,
                t.driver_id

            FROM pickup_requests pr

            INNER JOIN trips t
                ON pr.trip_id = t.trip_id

            WHERE pr.request_id = ?
              AND pr.passenger_id = ?

            LIMIT 1

            FOR UPDATE
        ");

        $requestStmt->execute([
            $requestId,
            $passengerId
        ]);

        $request = $requestStmt->fetch(PDO::FETCH_ASSOC);

        if (!$request) {

            throw new RuntimeException(
                'Pickup request not found.'
            );
        }


        // ---------------------------------------------
        // VALIDATE CANCELLATION
        // ---------------------------------------------

        if (
            !in_array(
                $request['request_status'],
                ['pending', 'confirmed'],
                true
            )
        ) {

            throw new RuntimeException(
                'This pickup request can no longer be cancelled.'
            );
        }

        if (
            !in_array(
                $request['trip_status'],
                ['scheduled', 'boarding'],
                true
            )
        ) {

            throw new RuntimeException(
                'This trip can no longer accept cancellation.'
            );
        }

        $departureDateTime =
            $request['departure_date']
            . ' '
            . $request['departure_time'];

        if (
            $request['request_status'] === 'confirmed'
            && strtotime($departureDateTime) <= time()
        ) {

            throw new RuntimeException(
                'Confirmed requests cannot be cancelled after departure.'
            );
        }


        // ---------------------------------------------
        // UPDATE REQUEST
        // ---------------------------------------------

        $updateStmt = $pdo->prepare("
            UPDATE pickup_requests

            SET
                request_status = 'cancelled',
                updated_at = NOW()

            WHERE request_id = ?
              AND passenger_id = ?
        ");

        $updateStmt->execute([
            $requestId,
            $passengerId
        ]);


        // ---------------------------------------------
        // GET DRIVER USER
        // ---------------------------------------------

        $driverStmt = $pdo->prepare("
            SELECT user_id

            FROM drivers

            WHERE driver_id = ?

            LIMIT 1
        ");

        $driverStmt->execute([
            $request['driver_id']
        ]);

        $driverUserId = $driverStmt->fetchColumn();


        // ---------------------------------------------
        // NOTIFICATIONS
        // ---------------------------------------------

        $notifications = [

            [
                'user_id' => (int)$user['user_id'],
                'title' => 'Pickup Request Cancelled',
                'message' =>
                    'Your pickup request #'
                    . $requestId
                    . ' has been cancelled.'
            ]

        ];

        if ($driverUserId) {

            $notifications[] = [

                'user_id' => (int)$driverUserId,
                'title' => 'Pickup Request Cancelled',
                'message' =>
                    'Passenger cancelled pickup request #'
                    . $requestId
                    . '.'

            ];
        }

        $facade->processEvent(
            (int)$user['user_id'],
            'pickup_request_cancelled',
            'Cancelled pickup request #' . $requestId,
            $notifications
        );


        // ---------------------------------------------
        // COMMIT
        // ---------------------------------------------

        $pdo->commit();

        jsonResponse(
            200,
            'Pickup request cancelled successfully.',
            [
                'request_id' => $requestId,
                'request_status' => 'cancelled'
            ]
        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Pickup request PATCH error: ' . $e->getMessage()
        );

        jsonResponse(
            422,
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to cancel pickup request.'
        );
    }
}


// =====================================================
// METHOD NOT ALLOWED
// =====================================================

header('Allow: GET, POST, PATCH');

jsonResponse(
    405,
    'Method not allowed.'
);