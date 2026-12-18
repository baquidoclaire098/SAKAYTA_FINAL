
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');


// ==========================================
// JSON RESPONSE
// ==========================================

function reportResponse(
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
// VALIDATE DATE
// ==========================================

function validReportDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $date !== false &&
        $date->format('Y-m-d') === $value;
}


try {

    // ======================================
    // AUTHENTICATION
    // ======================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {
        reportResponse(401, 'Please log in first.');
    }

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = ?
          AND role = 'admin'
          AND account_status = 'active'
        LIMIT 1
    ");

    $stmt->execute([$user['user_id']]);

    if (!$stmt->fetch()) {
        reportResponse(
            403,
            'Administrator access required.'
        );
    }


    // ======================================
    // ALLOWED METHOD
    // ======================================

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

        header('Allow: GET');

        reportResponse(
            405,
            'Method not allowed.'
        );
    }


    // ======================================
    // GET REPORT FILTERS
    // ======================================

    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    $typeId = $_GET['type_id'] ?? '';

    if (
        !is_string($startDate) ||
        !is_string($endDate) ||
        !is_string($typeId)
    ) {
        reportResponse(
            422,
            'Invalid report filters.'
        );
    }


    // ======================================
    // VALIDATE DATE RANGE
    // ======================================

    if (
        $startDate !== '' &&
        !validReportDate($startDate)
    ) {
        reportResponse(422, 'Invalid start date.');
    }

    if (
        $endDate !== '' &&
        !validReportDate($endDate)
    ) {
        reportResponse(422, 'Invalid end date.');
    }

    if (
        $startDate !== '' &&
        $endDate !== '' &&
        $startDate > $endDate
    ) {
        reportResponse(
            422,
            'Start date must not be after end date.'
        );
    }


    // ======================================
    // VALIDATE VEHICLE TYPE
    // ======================================

    $typeName = 'All Vehicles';

    if ($typeId !== '') {

        $validatedType = filter_var(
            $typeId,
            FILTER_VALIDATE_INT
        );

        if (
            $validatedType === false ||
            $validatedType < 1
        ) {
            reportResponse(
                422,
                'Invalid vehicle type.'
            );
        }

        $stmt = $pdo->prepare("
            SELECT type_name
            FROM vehicle_types
            WHERE type_id = ?
        ");

        $stmt->execute([$validatedType]);

        $typeName = $stmt->fetchColumn();

        if (!$typeName) {
            reportResponse(
                404,
                'Vehicle type not found.'
            );
        }

        $typeId = $validatedType;
    }


    // ======================================
    // BUILD REPORT CONDITIONS
    // ======================================

    $conditions = [];
    $params = [];

    if ($startDate !== '') {
        $conditions[] = 't.departure_date >= ?';
        $params[] = $startDate;
    }

    if ($endDate !== '') {
        $conditions[] = 't.departure_date <= ?';
        $params[] = $endDate;
    }

    if ($typeId !== '') {
        $conditions[] = 'v.type_id = ?';
        $params[] = $typeId;
    }

    $where = count($conditions) > 0
        ? ' WHERE ' . implode(' AND ', $conditions)
        : '';


    // ======================================
    // RETRIEVE REPORT RECORDS
    // ======================================

    $sql = "

        SELECT

            t.trip_id,
            t.departure_date,
            t.departure_time,
            t.estimated_arrival,
            t.trip_status,
            t.total_seats,
            t.fare,

            COALESCE(t.walk_in_passengers, 0)
                AS walk_in_passengers,

            r.route_name,

            ds.destination_id,
            ds.destination_name,

            v.vehicle_name,
            v.plate_number,

            vt.type_name,

            u.full_name AS driver_name,

            COALESCE(pr.total_requests, 0)
                AS total_requests,

            COALESCE(pr.completed_requests, 0)
                AS completed_requests,

            COALESCE(pr.completed_seats, 0)
                AS completed_seats,

            CASE

                WHEN t.trip_status = 'completed'

                THEN (

                    COALESCE(pr.completed_seats, 0)
                    +
                    COALESCE(t.walk_in_passengers, 0)

                ) * COALESCE(t.fare, 0)

                ELSE 0

            END AS estimated_fare

        FROM trips t

        JOIN routes r
            ON r.route_id = t.route_id

        JOIN destinations ds
            ON ds.destination_id = r.destination_id

        JOIN vehicles v
            ON v.vehicle_id = t.vehicle_id

        JOIN vehicle_types vt
            ON vt.type_id = v.type_id

        JOIN drivers d
            ON d.driver_id = t.driver_id

        JOIN users u
            ON u.user_id = d.user_id

        LEFT JOIN (

            SELECT

                trip_id,

                COUNT(*) AS total_requests,

                SUM(

                    CASE

                        WHEN request_status = 'completed'
                        THEN 1

                        ELSE 0

                    END

                ) AS completed_requests,

                SUM(

                    CASE

                        WHEN request_status = 'completed'
                        THEN number_of_seats

                        ELSE 0

                    END

                ) AS completed_seats

            FROM pickup_requests

            GROUP BY trip_id

        ) pr

            ON pr.trip_id = t.trip_id

    " . $where . "

        ORDER BY

            t.departure_date DESC,
            t.departure_time DESC

    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $trips = $stmt->fetchAll();


    // ======================================
    // INITIALIZE REPORT SUMMARY
    // ======================================

    $summary = [

        'total_trips' => count($trips),

        'completed_trips' => 0,

        'cancelled_trips' => 0,

        'total_requests' => 0,

        'completed_requests' => 0,

        'completed_seats' => 0,

        'walk_in_passengers' => 0,

        'estimated_fare' => 0

    ];


    // ======================================
    // TRIP STATUS COUNTS
    // ======================================

    $statusCounts = [

        'scheduled' => 0,
        'boarding' => 0,
        'departed' => 0,
        'completed' => 0,
        'cancelled' => 0

    ];


    // ======================================
    // VEHICLE PERFORMANCE
    // ======================================

    $vehiclePerformance = [];

    $types = $pdo->query("
        SELECT type_name
        FROM vehicle_types
        ORDER BY type_name
    ")->fetchAll();

    foreach ($types as $type) {

        if (
            $typeId !== '' &&
            $type['type_name'] !== $typeName
        ) {
            continue;
        }

        $vehiclePerformance[$type['type_name']] = [

            'type_name' => $type['type_name'],

            'total_trips' => 0,

            'completed_trips' => 0,

            'completed_seats' => 0,

            'walk_in_passengers' => 0,

            'estimated_fare' => 0

        ];
    }


    // ======================================
    // DESTINATION PERFORMANCE
    // ======================================

    $destinationPerformance = [];


    // ======================================
    // PROCESS REPORT DATA
    // ======================================

    foreach ($trips as $trip) {

        $status = $trip['trip_status'];

        $vehicleType = $trip['type_name'];

        $destinationId = (int) $trip['destination_id'];

        $completedSeats = (int) $trip['completed_seats'];

        $walkInPassengers = (int) $trip['walk_in_passengers'];

        $estimatedFare = (float) $trip['estimated_fare'];


        // ==================================
        // SUMMARY
        // ==================================

        if (isset($statusCounts[$status])) {
            $statusCounts[$status]++;
        }

        if ($status === 'completed') {

            $summary['completed_trips']++;

            $summary['walk_in_passengers'] +=
                $walkInPassengers;
        }

        if ($status === 'cancelled') {
            $summary['cancelled_trips']++;
        }

        $summary['total_requests'] +=
            (int) $trip['total_requests'];

        $summary['completed_requests'] +=
            (int) $trip['completed_requests'];

        $summary['completed_seats'] +=
            $completedSeats;

        $summary['estimated_fare'] +=
            $estimatedFare;


        // ==================================
        // VEHICLE SUMMARY
        // ==================================

        if (isset($vehiclePerformance[$vehicleType])) {

            $vehiclePerformance[$vehicleType]
                ['total_trips']++;

            if ($status === 'completed') {

                $vehiclePerformance[$vehicleType]
                    ['completed_trips']++;

                $vehiclePerformance[$vehicleType]
                    ['walk_in_passengers'] +=
                        $walkInPassengers;
            }

            $vehiclePerformance[$vehicleType]
                ['completed_seats'] += $completedSeats;

            $vehiclePerformance[$vehicleType]
                ['estimated_fare'] += $estimatedFare;
        }


        // ==================================
        // DESTINATION SUMMARY
        // ==================================

        if (
            !isset(
                $destinationPerformance[$destinationId]
            )
        ) {

            $destinationPerformance[$destinationId] = [

                'destination_name' =>
                    $trip['destination_name'],

                'total_trips' => 0,

                'completed_trips' => 0,

                'completed_seats' => 0

            ];
        }

        $destinationPerformance[$destinationId]
            ['total_trips']++;

        if ($status === 'completed') {

            $destinationPerformance[$destinationId]
                ['completed_trips']++;
        }

        $destinationPerformance[$destinationId]
            ['completed_seats'] += $completedSeats;
    }


    // ======================================
    // ROUND ESTIMATED FARE
    // ======================================

    $summary['estimated_fare'] = round(
        $summary['estimated_fare'],
        2
    );

    foreach ($vehiclePerformance as &$vehicle) {

        $vehicle['estimated_fare'] = round(
            $vehicle['estimated_fare'],
            2
        );
    }

    unset($vehicle);


    // ======================================
    // SORT DESTINATIONS
    // ======================================

    $destinationPerformance = array_values(
        $destinationPerformance
    );

    usort(
        $destinationPerformance,
        function ($a, $b) {

            return $b['total_trips']
                <=> $a['total_trips'];

        }
    );


    // ======================================
    // RETURN REPORT
    // ======================================

    reportResponse(
        200,
        'Report generated successfully.',
        [

            'generated_at' => date('Y-m-d H:i:s'),

            'filters' => [

                'start_date' => $startDate,

                'end_date' => $endDate,

                'type_id' => $typeId,

                'type_name' => $typeName

            ],

            'summary' => $summary,

            'trip_statuses' => $statusCounts,

            'vehicle_performance' => array_values(
                $vehiclePerformance
            ),

            'destination_performance' =>
                $destinationPerformance,

            'trips' => $trips

        ]
    );

} catch (Throwable $exception) {

    error_log(
        'Reports API: ' .
        $exception->getMessage()
    );

    reportResponse(
        500,
        'Unable to generate the report.'
    );
}
