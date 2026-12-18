<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function historyResponse(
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
        historyResponse(401, 'Please log in first.');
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

    $stmt->execute([$user['user_id']]);

    $driverId = (int) $stmt->fetchColumn();

    if (
        !$driverId ||
        !is_driver_verified((int) $user['user_id'])
    ) {
        historyResponse(
            403,
            'Verified driver access required.'
        );
    }

    // GET METHOD ONLY

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

        header('Allow: GET');

        historyResponse(405, 'Method not allowed.');
    }

    // BASE TRIP HISTORY QUERY

    $sql = "
        SELECT
            t.trip_id,
            t.departure_date,
            t.departure_time,
            t.estimated_arrival,
            t.fare,
            t.total_seats,
            t.trip_status,
            t.walk_in_passengers,

            r.route_name,
            r.distance_km,
            r.estimated_duration_minutes,

            o.destination_name AS origin_name,
            ds.destination_name AS destination_name,

            v.vehicle_name,
            v.plate_number,
            vt.type_name,

            tm.terminal_name,
            tm.terminal_address,

            COALESCE(pr.total_requests, 0)
                AS total_requests,

            CASE
                WHEN t.trip_status = 'completed'
                THEN COALESCE(pr.completed_pickup_seats, 0)
                ELSE 0
            END AS completed_pickup_seats,

            CASE
                WHEN t.trip_status = 'completed'
                THEN t.walk_in_passengers
                ELSE 0
            END AS completed_walk_in_seats,

            CASE
                WHEN t.trip_status = 'completed'
                THEN (
                    COALESCE(pr.completed_pickup_seats, 0)
                    + t.walk_in_passengers
                )
                ELSE 0
            END AS passengers_served,

            CASE
                WHEN t.trip_status = 'completed'
                THEN (
                    COALESCE(pr.completed_pickup_seats, 0)
                    + t.walk_in_passengers
                ) * t.fare
                ELSE 0
            END AS estimated_total_fare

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

        LEFT JOIN terminals tm
            ON tm.terminal_id = t.departure_terminal_id

        LEFT JOIN (

            SELECT
                trip_id,

                COUNT(*) AS total_requests,

                SUM(
                    CASE
                        WHEN request_status = 'completed'
                        THEN number_of_seats
                        ELSE 0
                    END
                ) AS completed_pickup_seats

            FROM pickup_requests

            GROUP BY trip_id

        ) pr ON pr.trip_id = t.trip_id

        WHERE t.driver_id = ?

          AND t.trip_status IN (
              'completed',
              'cancelled'
          )
    ";

    $params = [$driverId];

    // SPECIFIC TRIP DETAILS

    if (isset($_GET['trip_id'])) {

        $tripId = filter_var(
            $_GET['trip_id'],
            FILTER_VALIDATE_INT
        );

        if ($tripId === false || $tripId < 1) {

            historyResponse(422, 'Invalid trip ID.');
        }

        $sql .= ' AND t.trip_id = ? LIMIT 1';

        $params[] = $tripId;

        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

        $trip = $stmt->fetch();

        if (!$trip) {

            historyResponse(
                404,
                'Trip history record not found.'
            );
        }

        // PASSENGER PICKUP RECORDS

        $stmt = $pdo->prepare("
            SELECT
                pr.request_id,
                u.full_name AS passenger_name,
                pr.number_of_seats,
                pr.request_status,
                pr.requested_at,
                pr.confirmed_at,
                pr.picked_up_at,
                pr.driver_notes,

                CASE
                    WHEN pr.request_status = 'completed'
                     AND t.trip_status = 'completed'
                    THEN pr.number_of_seats * t.fare
                    ELSE 0
                END AS estimated_fare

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
                  'completed',
                  'cancelled'
              )

            ORDER BY pr.requested_at ASC
        ");

        $stmt->execute([
            $tripId,
            $driverId
        ]);

        $passengers = $stmt->fetchAll();

        historyResponse(
            200,
            'Trip details retrieved successfully.',
            [
                'trip' => $trip,
                'passengers' => $passengers
            ]
        );
    }

    // RETRIEVE ALL TRIP HISTORY

    $sql .= "
        ORDER BY
            t.departure_date DESC,
            t.departure_time DESC,
            t.trip_id DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $trips = $stmt->fetchAll();

    // CALCULATE STATISTICS

    $statistics = [
        'completed_trips' => 0,
        'cancelled_trips' => 0,
        'completed_pickup_seats' => 0,
        'completed_walk_in_seats' => 0,
        'passengers_served' => 0,
        'estimated_total_fare' => 0
    ];

    foreach ($trips as $trip) {

        if ($trip['trip_status'] === 'completed') {

            $statistics['completed_trips']++;

            $statistics['completed_pickup_seats'] +=
                (int) $trip['completed_pickup_seats'];

            $statistics['completed_walk_in_seats'] +=
                (int) $trip['completed_walk_in_seats'];

            $statistics['passengers_served'] +=
                (int) $trip['passengers_served'];

            $statistics['estimated_total_fare'] +=
                (float) $trip['estimated_total_fare'];

        } elseif ($trip['trip_status'] === 'cancelled') {

            $statistics['cancelled_trips']++;

        }
    }

    $statistics['estimated_total_fare'] = round(
        $statistics['estimated_total_fare'],
        2
    );

    historyResponse(
        200,
        'Trip history retrieved successfully.',
        [
            'trips' => $trips,
            'statistics' => $statistics
        ]
    );

} catch (Throwable $exception) {

    error_log(
        'Driver Trip History API: ' .
        $exception->getMessage()
    );

    historyResponse(
        500,
        'Unable to retrieve trip history.'
    );
}