<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');


// ==========================================
// RESPONSE HELPERS
// ==========================================

function respond(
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

function failTransaction(
    PDO $pdo,
    int $status,
    string $message
): void {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    respond($status, $message);

}

function field(array $input, string $key): string {

    return is_string($input[$key] ?? null)
        ? trim($input[$key])
        : '';

}


try {

    // ======================================
    // ADMIN AUTHENTICATION
    // ======================================

    restore_remembered_login();

    $admin = current_user();

    if (!$admin) {

        respond(401, 'Please log in first.');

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

    $stmt->execute([$admin['user_id']]);

    if (!$stmt->fetch()) {

        respond(403, 'Administrator access required.');

    }

    $adminId = (int) $admin['user_id'];

    $method = $_SERVER['REQUEST_METHOD'];


    // ======================================
    // GET - RETRIEVE ROUTES
    // ======================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                r.*,
                o.destination_name AS origin_name,
                d.destination_name AS destination_name,
                o.is_active AS origin_active,
                d.is_active AS destination_active

            FROM routes r

            INNER JOIN destinations o
                ON r.origin_id = o.destination_id

            INNER JOIN destinations d
                ON r.destination_id = d.destination_id
        ";


        // GET SPECIFIC ROUTE

        if (isset($_GET['id'])) {

            $id = filter_var(
                $_GET['id'],
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {

                respond(400, 'Invalid route ID.');

            }

            $stmt = $pdo->prepare(
                $sql . ' WHERE r.route_id = ?'
            );

            $stmt->execute([$id]);

            $route = $stmt->fetch();

            if (!$route) {

                respond(404, 'Route not found.');

            }


            // GET ROUTE STOPS

            $stmt = $pdo->prepare("
                SELECT
                    stop_id,
                    stop_name,
                    latitude,
                    longitude,
                    stop_order

                FROM route_stops

                WHERE route_id = ?

                ORDER BY stop_order, stop_id
            ");

            $stmt->execute([$id]);

            $stops = $stmt->fetchAll();


            // COUNT ASSOCIATED TRIPS

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM trips
                WHERE route_id = ?
            ");

            $stmt->execute([$id]);

            $tripCount = (int) $stmt->fetchColumn();

            respond(
                200,
                'Route retrieved successfully.',
                [
                    'route' => $route,
                    'stops' => $stops,
                    'trip_count' => $tripCount
                ]
            );

        }


        // GET ALL ROUTES

        $routes = $pdo->query(
            $sql . ' ORDER BY r.route_id DESC'
        )->fetchAll();

        respond(
            200,
            'Routes retrieved successfully.',
            ['routes' => $routes]
        );

    }


    // ======================================
    // VALIDATE METHOD
    // ======================================

    if (!in_array(
        $method,
        ['POST', 'PATCH', 'DELETE'],
        true
    )) {

        header('Allow: GET, POST, PATCH, DELETE');

        respond(405, 'Method not allowed.');

    }


    // ======================================
    // READ JSON
    // ======================================

    $input = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($input)) {

        respond(400, 'Invalid JSON request.');

    }


    // ======================================
    // CSRF PROTECTION
    // ======================================

    if (
        !is_string($input['csrf_token'] ?? null) ||
        !verify_csrf($input['csrf_token'])
    ) {

        respond(403, 'Invalid security token.');

    }


    // ======================================
    // VALIDATE ROUTE ID
    // ======================================

    $id = $method === 'POST'
        ? 0
        : filter_var(
            $input['route_id'] ?? null,
            FILTER_VALIDATE_INT
        );

    if ($method !== 'POST' && (!$id || $id < 1)) {

        respond(400, 'Invalid route ID.');

    }


    // ======================================
    // VALIDATE ROUTE INFORMATION
    // ======================================

    $stops = [];

    if ($method !== 'DELETE') {

        $name = field($input, 'route_name');

        $origin = filter_var(
            $input['origin_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $destination = filter_var(
            $input['destination_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $distance = filter_var(
            $input['distance_km'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $duration = filter_var(
            $input['estimated_duration_minutes'] ?? null,
            FILTER_VALIDATE_INT
        );

        $status = field($input, 'route_status');

        if (
            $name === '' ||
            strlen($name) > 150 ||

            !$origin ||
            $origin < 1 ||

            !$destination ||
            $destination < 1 ||

            $distance === false ||
            !is_finite((float) $distance) ||
            $distance < 0.01 ||
            $distance > 9999.99 ||

            !$duration ||
            $duration < 1 ||
            $duration > 1440 ||

            !in_array(
                $status,
                ['active', 'inactive'],
                true
            )
        ) {

            respond(422, 'Provide valid route information.');

        }

        if ($origin === $destination) {

            respond(
                422,
                'Origin and destination must be different.'
            );

        }

        $distance = round((float) $distance, 2);


        // ==================================
        // VALIDATE ROUTE STOPS
        // ==================================

        $rawStops = $input['stops'] ?? [];

        if (
            !is_array($rawStops) ||
            array_values($rawStops) !== $rawStops ||
            count($rawStops) > 30
        ) {

            respond(
                422,
                'A route can contain up to 30 stops.'
            );

        }

        foreach ($rawStops as $index => $stop) {

            if (!is_array($stop)) {

                respond(422, 'Invalid route stop.');

            }

            $stopName = field($stop, 'stop_name');

            $latitude = filter_var(
                $stop['latitude'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            $longitude = filter_var(
                $stop['longitude'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            if (
                $stopName === '' ||
                strlen($stopName) > 100 ||

                $latitude === false ||
                !is_finite((float) $latitude) ||
                $latitude < -90 ||
                $latitude > 90 ||

                $longitude === false ||
                !is_finite((float) $longitude) ||
                $longitude < -180 ||
                $longitude > 180
            ) {

                respond(
                    422,
                    'Invalid information for stop #' .
                    ($index + 1)
                );

            }

            $stops[] = [
                'stop_name' => $stopName,
                'latitude' => round((float) $latitude, 6),
                'longitude' => round((float) $longitude, 6),
                'stop_order' => $index + 1
            ];

        }

    }


    // ======================================
    // START TRANSACTION
    // ======================================

    $pdo->beginTransaction();


    // LOCK DESTINATIONS BEFORE ROUTES
    // Serialize route management changes.

    $destinationRows = $pdo->query("
        SELECT destination_id, is_active
        FROM destinations
        ORDER BY destination_id
        FOR UPDATE
    ")->fetchAll();

    $destinationMap = [];

    foreach ($destinationRows as $row) {

        $destinationMap[(int) $row['destination_id']] =
            (int) $row['is_active'];

    }

    $old = null;

    $tripCount = 0;

    $activeTrip = false;


    // ======================================
    // LOCK EXISTING ROUTE
    // ======================================

    if ($method !== 'POST') {

        $stmt = $pdo->prepare("
            SELECT *
            FROM routes
            WHERE route_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $old = $stmt->fetch();

        if (!$old) {

            failTransaction(
                $pdo,
                404,
                'Route not found.'
            );

        }


        // CHECK ASSOCIATED TRIPS

        $stmt = $pdo->prepare("
            SELECT trip_id, trip_status
            FROM trips
            WHERE route_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $trips = $stmt->fetchAll();

        $tripCount = count($trips);

        foreach ($trips as $trip) {

            if (in_array(
                $trip['trip_status'],
                ['scheduled', 'boarding', 'departed'],
                true
            )) {

                $activeTrip = true;

                break;

            }

        }

    }


    // ======================================
    // DELETE - UNUSED ROUTES ONLY
    // ======================================

    if ($method === 'DELETE') {

        if ($tripCount > 0) {

            failTransaction(
                $pdo,
                409,
                'This route has trip records. ' .
                'Set it to inactive instead.'
            );

        }

        $stmt = $pdo->prepare("
            DELETE FROM route_stops
            WHERE route_id = ?
        ");

        $stmt->execute([$id]);

        $stmt = $pdo->prepare("
            DELETE FROM routes
            WHERE route_id = ?
        ");

        $stmt->execute([$id]);

        log_activity(
            $adminId,
            'route_deleted',
            'Deleted route #' . $id
        );

        $pdo->commit();

        respond(200, 'Route deleted successfully.');

    }


    // ======================================
    // VALIDATE DESTINATIONS
    // ======================================

    if (
        !array_key_exists($origin, $destinationMap) ||
        !array_key_exists($destination, $destinationMap)
    ) {

        failTransaction(
            $pdo,
            422,
            'Selected origin or destination does not exist.'
        );

    }

    if (
        $status === 'active' &&
        (
            $destinationMap[$origin] !== 1 ||
            $destinationMap[$destination] !== 1
        )
    ) {

        failTransaction(
            $pdo,
            409,
            'An active route requires active destinations.'
        );

    }


    // ======================================
    // CHECK DUPLICATE ROUTE
    // ======================================

    $stmt = $pdo->prepare("
        SELECT route_id

        FROM routes

        WHERE (
            LOWER(TRIM(route_name)) = LOWER(?)

            OR (
                origin_id = ?
                AND destination_id = ?
            )
        )

        AND route_id <> ?

        LIMIT 1
    ");

    $stmt->execute([
        $name,
        $origin,
        $destination,
        $id
    ]);

    if ($stmt->fetch()) {

        failTransaction(
            $pdo,
            409,
            'Route name or origin-destination pair already exists.'
        );

    }


    // ======================================
    // PATCH - UPDATE ROUTE
    // ======================================

    if ($old) {

        $identityChanged =

            $name !== $old['route_name'] ||

            $origin !== (int) $old['origin_id'] ||

            $destination !== (int) $old['destination_id'] ||

            abs(
                $distance - (float) $old['distance_km']
            ) > 0.00001 ||

            $duration !==
                (int) $old['estimated_duration_minutes'];


        // CHECK EXISTING ROUTE STOPS

        $stmt = $pdo->prepare("
            SELECT
                stop_name,
                latitude,
                longitude,
                stop_order

            FROM route_stops

            WHERE route_id = ?

            ORDER BY stop_order, stop_id

            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $oldStops = $stmt->fetchAll();

        $stopsChanged =
            count($oldStops) !== count($stops);

        if (!$stopsChanged) {

            foreach ($stops as $index => $stop) {

                $previous = $oldStops[$index];

                if (
                    $stop['stop_name'] !==
                        $previous['stop_name'] ||

                    abs(
                        $stop['latitude'] -
                        (float) $previous['latitude']
                    ) > 0.0000005 ||

                    abs(
                        $stop['longitude'] -
                        (float) $previous['longitude']
                    ) > 0.0000005 ||

                    $stop['stop_order'] !==
                        (int) $previous['stop_order']
                ) {

                    $stopsChanged = true;

                    break;

                }

            }

        }


        // PROTECT HISTORICAL TRIPS

        if (
            $tripCount > 0 &&
            ($identityChanged || $stopsChanged)
        ) {

            failTransaction(
                $pdo,
                409,
                'Route details and stops cannot be changed ' .
                'after trip records exist.'
            );

        }


        // PROTECT ACTIVE TRIPS

        if (
            $activeTrip &&
            $status !== $old['route_status']
        ) {

            failTransaction(
                $pdo,
                409,
                'Resolve active trips before changing route status.'
            );

        }


        // UPDATE ROUTE

        $stmt = $pdo->prepare("
            UPDATE routes

            SET
                route_name = ?,
                origin_id = ?,
                destination_id = ?,
                distance_km = ?,
                estimated_duration_minutes = ?,
                route_status = ?

            WHERE route_id = ?
        ");

        $stmt->execute([
            $name,
            $origin,
            $destination,
            $distance,
            $duration,
            $status,
            $id
        ]);

        if ($stopsChanged) {

            $stmt = $pdo->prepare("
                DELETE FROM route_stops
                WHERE route_id = ?
            ");

            $stmt->execute([$id]);

        }

    }


    // ======================================
    // POST - CREATE ROUTE
    // ======================================

    else {

        $stmt = $pdo->prepare("
            INSERT INTO routes (
                route_name,
                origin_id,
                destination_id,
                distance_km,
                estimated_duration_minutes,
                route_status
            )

            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $name,
            $origin,
            $destination,
            $distance,
            $duration,
            $status
        ]);

        $id = (int) $pdo->lastInsertId();

        $stopsChanged = true;

    }


    // ======================================
    // SAVE ROUTE STOPS
    // ======================================

    if ($stopsChanged) {

        $stmt = $pdo->prepare("
            INSERT INTO route_stops (
                route_id,
                stop_name,
                latitude,
                longitude,
                stop_order
            )

            VALUES (?, ?, ?, ?, ?)
        ");

        foreach ($stops as $stop) {

            $stmt->execute([
                $id,
                $stop['stop_name'],
                $stop['latitude'],
                $stop['longitude'],
                $stop['stop_order']
            ]);

        }

    }


    // ======================================
    // ACTIVITY LOG
    // ======================================

    log_activity(
        $adminId,
        $old ? 'route_updated' : 'route_created',
        'Route #' . $id . ': ' . $name
    );


    // COMMIT TRANSACTION

    $pdo->commit();

    respond(
        $old ? 200 : 201,
        $old
            ? 'Route updated successfully.'
            : 'Route created successfully.',
        ['route_id' => $id]
    );

} catch (Throwable $exception) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    error_log(
        'Route Management API: ' .
        $exception->getMessage()
    );

    if (
        $exception instanceof PDOException &&
        in_array(
            (int) ($exception->errorInfo[1] ?? 0),
            [1205, 1213],
            true
        )
    ) {

        respond(
            409,
            'Another operation is updating related records. ' .
            'Refresh and try again.'
        );

    }

    respond(
        500,
        'Unable to process the route management request.'
    );

}