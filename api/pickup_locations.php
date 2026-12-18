<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function locationResponse(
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

try {

    // AUTHENTICATION

    restore_remembered_login();

    $user = current_user();

    if (!$user) {
        locationResponse(
            401,
            'Please log in first.'
        );
    }

    $pdo = db();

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

    $stmt->execute([$user['user_id']]);

    $driverId = (int) $stmt->fetchColumn();

    if (
        !$driverId ||
        !is_driver_verified((int) $user['user_id'])
    ) {
        locationResponse(
            403,
            'Verified driver access required.'
        );
    }

    // ALLOW GET REQUESTS ONLY

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

        header('Allow: GET');

        locationResponse(
            405,
            'Method not allowed.'
        );
    }

    // VALIDATE TRIP ID

    $tripId = filter_var(
        $_GET['trip_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($tripId === false || $tripId < 1) {

        locationResponse(
            422,
            'Please select a valid assigned trip.'
        );
    }

    // RETRIEVE TRIP INFORMATION

    $stmt = $pdo->prepare("
        SELECT
            t.trip_id,
            t.driver_id,
            t.route_id,
            t.departure_date,
            t.departure_time,
            t.estimated_arrival,
            t.trip_status,
            r.route_name,
            o.destination_name AS origin_name,
            o.latitude AS origin_latitude,
            o.longitude AS origin_longitude,
            ds.destination_name AS destination_name,
            ds.latitude AS destination_latitude,
            ds.longitude AS destination_longitude,
            v.vehicle_name,
            v.plate_number,
            vt.type_name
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
        WHERE t.trip_id = ?
          AND t.driver_id = ?
          AND t.trip_status IN (
              'scheduled',
              'boarding',
              'departed'
          )
        LIMIT 1
    ");

    $stmt->execute([
        $tripId,
        $driverId
    ]);

    $trip = $stmt->fetch();

    if (!$trip) {

        locationResponse(
            404,
            'Active assigned trip not found.'
        );
    }

    // RETRIEVE ROUTE STOPS

    $stmt = $pdo->prepare("
        SELECT
            stop_id,
            stop_name,
            latitude,
            longitude,
            stop_order
        FROM route_stops
        WHERE route_id = ?
        ORDER BY stop_order ASC
    ");

    $stmt->execute([$trip['route_id']]);

    $routeStops = $stmt->fetchAll();

    // RETRIEVE CONFIRMED AND PICKED-UP PASSENGERS

    $stmt = $pdo->prepare("
        SELECT
            pr.request_id,
            pr.pickup_address,
            pr.pickup_latitude,
            pr.pickup_longitude,
            pr.number_of_seats,
            pr.passenger_notes,
            pr.driver_notes,
            pr.request_status,
            pr.confirmed_at,
            pr.picked_up_at,
            u.full_name AS passenger_name,
            u.phone_number
        FROM pickup_requests pr
        JOIN passengers p
            ON p.passenger_id = pr.passenger_id
        JOIN users u
            ON u.user_id = p.user_id
        JOIN trips t
            ON t.trip_id = pr.trip_id
        WHERE pr.trip_id = ?
          AND t.driver_id = ?
          AND t.trip_status IN (
              'scheduled',
              'boarding',
              'departed'
          )
          AND pr.request_status IN (
              'confirmed',
              'picked_up'
          )
        ORDER BY
            CASE pr.request_status
                WHEN 'confirmed' THEN 1
                ELSE 2
            END,
            pr.confirmed_at ASC,
            pr.request_id ASC
    ");

    $stmt->execute([
        $tripId,
        $driverId
    ]);

    $requests = $stmt->fetchAll();

    // CALCULATE PASSENGER STATISTICS

    $waitingPassengers = 0;
    $pickedUpPassengers = 0;

    foreach ($requests as $request) {

        $seats = (int) $request['number_of_seats'];

        if ($request['request_status'] === 'confirmed') {

            $waitingPassengers += $seats;

        } elseif ($request['request_status'] === 'picked_up') {

            $pickedUpPassengers += $seats;
        }
    }

    // RETURN JSON RESPONSE

    locationResponse(
        200,
        'Pickup locations retrieved successfully.',
        [
            'trip' => $trip,

            'route_stops' => $routeStops,

            'requests' => $requests,

            'statistics' => [
                'total_locations' => count($requests),

                'waiting_passengers' =>
                    $waitingPassengers,

                'picked_up_passengers' =>
                    $pickedUpPassengers
            ]
        ]
    );

} catch (Throwable $exception) {

    error_log(
        'Pickup Locations API: ' .
        $exception->getMessage()
    );

    locationResponse(
        500,
        'Unable to retrieve pickup locations.'
    );
}