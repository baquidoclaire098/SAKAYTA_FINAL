<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');


// ==========================================
// RESPONSE HELPERS
// ==========================================

function respond(int $status, string $message, array $data = []): void
{
    http_response_code($status);

    echo json_encode([
        'success' => $status < 400,
        'message' => $message,
        'data' => $data
    ], JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}

function failTransaction(PDO $pdo, int $status, string $message): void
{
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    respond($status, $message);
}

function positiveInteger($value): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);

    return $number !== false && $number > 0
        ? $number
        : 0;
}


// ==========================================
// MAIN API
// ==========================================

try {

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

    $timezone = new DateTimeZone('Asia/Manila');


// ==========================================
// GET - RETRIEVE TRIPS
// ==========================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                t.*,

                r.route_name,
                r.distance_km,
                r.estimated_duration_minutes,

                o.destination_name AS origin_name,

                COALESCE(
                    destination_ds.destination_name,
                    route_ds.destination_name
                ) AS destination_name,

                tm.terminal_name,
                tm.terminal_address,
                tm.terminal_type,
                tm.latitude AS terminal_latitude,
                tm.longitude AS terminal_longitude,
                tm.is_active AS terminal_active,

                destination_tm.terminal_name
                    AS destination_terminal_name,

                destination_tm.terminal_address
                    AS destination_terminal_address,

                v.vehicle_name,
                v.plate_number,
                vt.type_name,

                u.full_name AS driver_name,

                COALESCE(s.reserved_seats, 0)
                    AS reserved_seats,

                COALESCE(
                    s.available_seats,
                    GREATEST(
                        CAST(t.total_seats AS SIGNED) -
                        CAST(t.walk_in_passengers AS SIGNED),
                        0
                    )
                ) AS available_seats

            FROM trips t

            JOIN routes r
                ON r.route_id = t.route_id

            JOIN destinations o
                ON o.destination_id = r.origin_id

            JOIN destinations route_ds
                ON route_ds.destination_id = r.destination_id

            LEFT JOIN terminals tm
                ON tm.terminal_id = t.departure_terminal_id

            LEFT JOIN terminals destination_tm
                ON destination_tm.terminal_id =
                   t.destination_terminal_id

            LEFT JOIN destinations destination_ds
                ON destination_ds.destination_id =
                   destination_tm.destination_id

            JOIN vehicles v
                ON v.vehicle_id = t.vehicle_id

            JOIN vehicle_types vt
                ON vt.type_id = v.type_id

            JOIN drivers d
                ON d.driver_id = t.driver_id

            JOIN users u
                ON u.user_id = d.user_id

            LEFT JOIN trip_seat_availability s
                ON s.trip_id = t.trip_id
        ";

        if (isset($_GET['id'])) {

            $id = positiveInteger($_GET['id']);

            if (!$id) {
                respond(400, 'Invalid trip ID.');
            }

            $stmt = $pdo->prepare(
                $sql . ' WHERE t.trip_id = ?'
            );

            $stmt->execute([$id]);

            $trip = $stmt->fetch();

            if (!$trip) {
                respond(404, 'Trip not found.');
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM pickup_requests
                WHERE trip_id = ?
            ");

            $stmt->execute([$id]);

            respond(200, 'Trip retrieved successfully.', [
                'trip' => $trip,
                'request_count' => (int) $stmt->fetchColumn()
            ]);
        }

        $trips = $pdo->query(
            $sql . "
                ORDER BY
                    t.departure_date DESC,
                    t.departure_time DESC
            "
        )->fetchAll();

        respond(200, 'Trips retrieved successfully.', [
            'trips' => $trips
        ]);
    }


// ==========================================
// VALIDATE METHOD
// ==========================================

    if (!in_array($method, ['POST', 'PATCH', 'DELETE'], true)) {

        header('Allow: GET, POST, PATCH, DELETE');

        respond(405, 'Method not allowed.');
    }


// ==========================================
// READ JSON
// ==========================================

    $input = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($input)) {
        respond(400, 'Invalid JSON request.');
    }


// ==========================================
// CSRF PROTECTION
// ==========================================

    if (
        !is_string($input['csrf_token'] ?? null) ||
        !verify_csrf($input['csrf_token'])
    ) {
        respond(403, 'Invalid security token.');
    }


// ==========================================
// ACTION VALIDATION
// ==========================================

    $action = $input['action'] ?? 'save';

    if (
        $method === 'PATCH' &&
        !in_array($action, ['save', 'cancel'], true)
    ) {
        respond(422, 'Invalid trip action.');
    }

    $id = $method === 'POST'
        ? 0
        : positiveInteger($input['trip_id'] ?? null);

    if ($method !== 'POST' && !$id) {
        respond(400, 'Invalid trip ID.');
    }

    $isCancel = (
        $method === 'PATCH' &&
        $action === 'cancel'
    );

    $isSave = (
        $method === 'POST' ||
        ($method === 'PATCH' && !$isCancel)
    );


// ==========================================
// VALIDATE SCHEDULE INPUT
// ==========================================

    if ($isSave) {

        $routeId = positiveInteger(
            $input['route_id'] ?? null
        );

        $terminalId = positiveInteger(
            $input['departure_terminal_id'] ?? null
        );

        $vehicleId = positiveInteger(
            $input['vehicle_id'] ?? null
        );

        $driverId = positiveInteger(
            $input['driver_id'] ?? null
        );

        $seats = positiveInteger(
            $input['total_seats'] ?? null
        );

        $fare = filter_var(
            $input['fare'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $date = $input['departure_date'] ?? '';
        $time = $input['departure_time'] ?? '';

        if (!$terminalId) {
            respond(422, 'Please select a departure terminal.');
        }

        if (
            !$routeId ||
            !$vehicleId ||
            !$driverId ||
            !$seats ||
            $fare === false ||
            !is_finite((float) $fare) ||
            $fare < 0 ||
            $fare > 99999.99 ||
            !is_string($date) ||
            !is_string($time)
        ) {
            respond(422, 'Provide valid trip information.');
        }

        if (
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
            !preg_match('/^\d{2}:\d{2}$/', $time)
        ) {
            respond(422, 'Invalid departure date or time.');
        }

        $departure = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $date . ' ' . $time,
            $timezone
        );

        if (
            !$departure ||
            $departure->format('Y-m-d H:i') !==
                $date . ' ' . $time
        ) {
            respond(422, 'Invalid departure schedule.');
        }

        $now = new DateTimeImmutable('now', $timezone);

        if ($departure <= $now) {
            respond(
                422,
                'Departure schedule must be in the future.'
            );
        }

        $fare = round((float) $fare, 2);
    }


// ==========================================
// START TRANSACTION
// ==========================================

    $pdo->beginTransaction();

    $old = null;
    $destinationTerminal = null;
    $routeStops = [];


// ==========================================
// RECHECK ADMIN ACCOUNT
// ==========================================

    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = ?
          AND role = 'admin'
          AND account_status = 'active'
        FOR UPDATE
    ");

    $stmt->execute([$adminId]);

    if (!$stmt->fetch()) {
        failTransaction(
            $pdo,
            403,
            'Administrator access required.'
        );
    }


// ==========================================
// LOCK AND VALIDATE EXISTING TRIP
// ==========================================

    if ($method !== 'POST') {

        $stmt = $pdo->prepare("
            SELECT *
            FROM trips
            WHERE trip_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $old = $stmt->fetch();

        if (!$old) {
            failTransaction($pdo, 404, 'Trip not found.');
        }
    }


// ==========================================
// DELETE UNUSED TRIP
// ==========================================

    if ($method === 'DELETE') {

        if (!in_array(
            $old['trip_status'],
            ['scheduled', 'cancelled'],
            true
        )) {
            failTransaction(
                $pdo,
                409,
                'Only unused scheduled or cancelled trips can be deleted.'
            );
        }

        if ((int) $old['walk_in_passengers'] > 0) {
            failTransaction(
                $pdo,
                409,
                'Trips with walk-in passengers cannot be deleted.'
            );
        }

        $stmt = $pdo->prepare("
            SELECT request_id
            FROM pickup_requests
            WHERE trip_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        if ($stmt->fetch()) {
            failTransaction(
                $pdo,
                409,
                'Trip has passenger records and cannot be deleted.'
            );
        }

        $stmt = $pdo->prepare("
            DELETE FROM trip_stop_times
            WHERE trip_id = ?
        ");

        $stmt->execute([$id]);

        $stmt = $pdo->prepare("
            DELETE FROM trips
            WHERE trip_id = ?
        ");

        $stmt->execute([$id]);

        log_activity(
            $adminId,
            'trip_deleted',
            'Deleted trip #' . $id
        );

        $pdo->commit();

        respond(200, 'Trip deleted successfully.');
    }


// ==========================================
// CANCEL TRIP
// ==========================================

    if ($isCancel) {

        if (!in_array(
            $old['trip_status'],
            ['scheduled', 'boarding'],
            true
        )) {
            failTransaction(
                $pdo,
                409,
                'This trip cannot be cancelled.'
            );
        }

        if ((int) $old['walk_in_passengers'] > 0) {
            failTransaction(
                $pdo,
                409,
                'Trip has walk-in passengers. Resolve the passenger count before cancelling.'
            );
        }

        $reason = is_string($input['reason'] ?? null)
            ? trim($input['reason'])
            : '';

        if ($reason === '' || strlen($reason) > 500) {
            failTransaction(
                $pdo,
                422,
                'Provide a cancellation reason up to 500 bytes.'
            );
        }

        $stmt = $pdo->prepare("
            SELECT request_id
            FROM pickup_requests
            WHERE trip_id = ?
              AND request_status = 'picked_up'
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        if ($stmt->fetch()) {
            failTransaction(
                $pdo,
                409,
                'Trip cannot be cancelled while passengers are onboard.'
            );
        }

        $stmt = $pdo->prepare("
            SELECT
                pr.request_id,
                p.user_id
            FROM pickup_requests pr
            JOIN passengers p
                ON p.passenger_id = pr.passenger_id
            WHERE pr.trip_id = ?
              AND pr.request_status IN ('pending', 'confirmed')
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $affectedPassengers = $stmt->fetchAll();

        $stmt = $pdo->prepare("
            UPDATE pickup_requests
            SET
                request_status = 'cancelled',
                updated_at = NOW()
            WHERE trip_id = ?
              AND request_status IN ('pending', 'confirmed')
        ");

        $stmt->execute([$id]);

        $stmt = $pdo->prepare("
            UPDATE trips
            SET
                trip_status = 'cancelled',
                updated_at = NOW()
            WHERE trip_id = ?
        ");

        $stmt->execute([$id]);

        foreach ($affectedPassengers as $passenger) {

            create_notification(
                (int) $passenger['user_id'],
                'Trip Cancelled',
                'Trip #' . $id .
                ' has been cancelled. Reason: ' . $reason,
                'trip'
            );
        }

        $stmt = $pdo->prepare("
            SELECT user_id
            FROM drivers
            WHERE driver_id = ?
        ");

        $stmt->execute([$old['driver_id']]);

        $driverUserId = (int) $stmt->fetchColumn();

        if ($driverUserId) {

            create_notification(
                $driverUserId,
                'Trip Cancelled',
                'Your assigned trip #' . $id .
                ' has been cancelled. Reason: ' . $reason,
                'trip'
            );
        }

        log_activity(
            $adminId,
            'trip_cancelled',
            'Cancelled trip #' . $id . '. Reason: ' . $reason
        );

        $pdo->commit();

        respond(200, 'Trip cancelled successfully.', [
            'cancelled_requests' => count($affectedPassengers)
        ]);
    }


// ==========================================
// PROTECT EXISTING TRIP RECORDS
// ==========================================

    if ($old) {

        if ($old['trip_status'] !== 'scheduled') {
            failTransaction(
                $pdo,
                409,
                'Only scheduled trips can be edited.'
            );
        }

        if ((int) $old['walk_in_passengers'] > 0) {
            failTransaction(
                $pdo,
                409,
                'Trip details cannot be changed after walk-in passengers are recorded.'
            );
        }

        $stmt = $pdo->prepare("
            SELECT request_id
            FROM pickup_requests
            WHERE trip_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        if ($stmt->fetch()) {
            failTransaction(
                $pdo,
                409,
                'Trip details cannot be changed after pickup requests exist.'
            );
        }
    }


// ==========================================
// LOCK DESTINATIONS
// ==========================================

    $pdo->query("
        SELECT destination_id
        FROM destinations
        ORDER BY destination_id
        FOR UPDATE
    ")->fetchAll();


// ==========================================
// LOCK ROUTE
// ==========================================

    $stmt = $pdo->prepare("
        SELECT
            r.*,
            o.is_active AS origin_active,
            ds.is_active AS destination_active
        FROM routes r
        JOIN destinations o
            ON o.destination_id = r.origin_id
        JOIN destinations ds
            ON ds.destination_id = r.destination_id
        WHERE r.route_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$routeId]);

    $route = $stmt->fetch();

    if (
        !$route ||
        $route['route_status'] !== 'active' ||
        (int) $route['origin_active'] !== 1 ||
        (int) $route['destination_active'] !== 1
    ) {
        failTransaction(
            $pdo,
            409,
            'Selected route is not available.'
        );
    }


// ==========================================
// LOCK DEPARTURE TERMINAL
// ==========================================

    $stmt = $pdo->prepare("
        SELECT
            terminal_id,
            destination_id,
            terminal_name,
            terminal_address,
            terminal_type,
            latitude,
            longitude,
            is_active
        FROM terminals
        WHERE terminal_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$terminalId]);

    $terminal = $stmt->fetch();

    if (!$terminal) {
        failTransaction(
            $pdo,
            404,
            'Selected departure terminal was not found.'
        );
    }

    if ((int) $terminal['is_active'] !== 1) {
        failTransaction(
            $pdo,
            409,
            'Selected departure terminal is inactive.'
        );
    }

    if (
        (int) $terminal['destination_id'] !==
        (int) $route['origin_id']
    ) {
        failTransaction(
            $pdo,
            422,
            'Departure terminal must belong to the selected route origin.'
        );
    }


// ==========================================
// GET ROUTE STOPS
// ==========================================

    $stmt = $pdo->prepare("
        SELECT
            stop_id,
            route_id,
            terminal_id,
            stop_name,
            stop_order
        FROM route_stops
        WHERE route_id = ?
        ORDER BY stop_order ASC
        FOR UPDATE
    ");

    $stmt->execute([$routeId]);

    $routeStops = $stmt->fetchAll();

    $destinationTerminalId = 0;


// ==========================================
// IDENTIFY DESTINATION TERMINAL
// ==========================================

    if (!empty($routeStops)) {

        $firstStop = $routeStops[0];
        $lastStop = $routeStops[count($routeStops) - 1];

        if (
            (int) $firstStop['terminal_id'] !== $terminalId
        ) {
            failTransaction(
                $pdo,
                422,
                'The selected departure terminal must be the first terminal of the route.'
            );
        }

        $destinationTerminalId =
            (int) $lastStop['terminal_id'];

    } else {

        // FALLBACK WHEN ROUTE HAS NO CONFIGURED STOPS

        $stmt = $pdo->prepare("
            SELECT
                terminal_id,
                destination_id,
                terminal_name,
                terminal_address,
                terminal_type,
                latitude,
                longitude,
                is_active
            FROM terminals
            WHERE destination_id = ?
              AND is_active = 1
            ORDER BY terminal_id ASC
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$route['destination_id']]);

        $fallbackTerminal = $stmt->fetch();

        if (!$fallbackTerminal) {
            failTransaction(
                $pdo,
                422,
                'No active destination terminal is configured for this route.'
            );
        }

        $destinationTerminalId =
            (int) $fallbackTerminal['terminal_id'];
    }


// ==========================================
// VALIDATE DESTINATION TERMINAL
// ==========================================

    $stmt = $pdo->prepare("
        SELECT
            terminal_id,
            destination_id,
            terminal_name,
            terminal_address,
            terminal_type,
            latitude,
            longitude,
            is_active
        FROM terminals
        WHERE terminal_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$destinationTerminalId]);

    $destinationTerminal = $stmt->fetch();

    if (
        !$destinationTerminal ||
        (int) $destinationTerminal['is_active'] !== 1 ||
        (int) $destinationTerminal['destination_id'] !==
            (int) $route['destination_id']
    ) {
        failTransaction(
            $pdo,
            422,
            'The route destination terminal is invalid or inactive.'
        );
    }


// ==========================================
// LOCK DRIVER
// ==========================================

    $stmt = $pdo->prepare("
        SELECT
            d.*,
            u.account_status,
            u.role
        FROM drivers d
        JOIN users u
            ON u.user_id = d.user_id
        WHERE d.driver_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$driverId]);

    $driver = $stmt->fetch();

    if (
        !$driver ||
        $driver['role'] !== 'driver' ||
        $driver['account_status'] !== 'active' ||
        empty($driver['license_expiry']) ||
        $driver['license_expiry'] < $date
    ) {
        failTransaction(
            $pdo,
            409,
            'Selected driver is not eligible for this trip.'
        );
    }


// ==========================================
// CHECK DRIVER-VEHICLE AUTHORIZATION
// ==========================================

    $stmt = $pdo->prepare("
        SELECT verification_id
        FROM driver_vehicle_verifications
        WHERE driver_id = ?
          AND vehicle_id = ?
          AND verification_status = 'approved'
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$driverId, $vehicleId]);

    if (!$stmt->fetch()) {
        failTransaction(
            $pdo,
            403,
            'Driver is not authorized to operate this vehicle.'
        );
    }


// ==========================================
// LOCK VEHICLE
// ==========================================

    $stmt = $pdo->prepare("
        SELECT
            v.*,
            vt.type_name
        FROM vehicles v
        JOIN vehicle_types vt
            ON vt.type_id = v.type_id
        WHERE v.vehicle_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$vehicleId]);

    $vehicle = $stmt->fetch();

    if (
        !$vehicle ||
        $vehicle['vehicle_status'] !== 'available'
    ) {
        failTransaction(
            $pdo,
            409,
            'Selected vehicle is unavailable.'
        );
    }


// ==========================================
// CHECK VEHICLE TYPE
// ==========================================

    $vehicleType = strtolower(
        trim((string) $vehicle['type_name'])
    );

    $terminalType = strtolower(
        trim((string) $terminal['terminal_type'])
    );

    if (!in_array($vehicleType, ['bus', 'van'], true)) {
        failTransaction(
            $pdo,
            422,
            'Selected vehicle has an unsupported vehicle type.'
        );
    }

    if (
        $terminalType !== 'both' &&
        $terminalType !== $vehicleType
    ) {
        failTransaction(
            $pdo,
            422,
            'Selected terminal does not support this vehicle type.'
        );
    }


// ==========================================
// CHECK DESTINATION TERMINAL VEHICLE TYPE
// ==========================================

    $destinationType = strtolower(
        trim((string) $destinationTerminal['terminal_type'])
    );

    if (
        $destinationType !== 'both' &&
        $destinationType !== $vehicleType
    ) {
        failTransaction(
            $pdo,
            422,
            'Destination terminal does not support this vehicle type.'
        );
    }


// ==========================================
// CHECK SEAT CAPACITY
// ==========================================

    if ($seats > (int) $vehicle['seating_capacity']) {
        failTransaction(
            $pdo,
            422,
            'Total seats exceed vehicle seating capacity.'
        );
    }


// ==========================================
// CALCULATE ARRIVAL
// ==========================================

    $duration = (int) $route['estimated_duration_minutes'];

    if ($duration < 1) {
        failTransaction(
            $pdo,
            422,
            'Route has an invalid travel duration.'
        );
    }

    $arrival = $departure->modify(
        '+' . $duration . ' minutes'
    );

    if (
        $driver['license_expiry'] <
        $arrival->format('Y-m-d')
    ) {
        failTransaction(
            $pdo,
            409,
            'Driver license expires before the trip ends.'
        );
    }


// ==========================================
// CHECK DEPARTURE SCHEDULE AGAIN
// ==========================================

    $now = new DateTimeImmutable('now', $timezone);

    if ($departure <= $now) {
        failTransaction(
            $pdo,
            422,
            'Departure schedule must be in the future.'
        );
    }


// ==========================================
// CHECK DRIVER AND VEHICLE CONFLICTS
// ==========================================

    $stmt = $pdo->prepare("
        SELECT trip_id
        FROM trips
        WHERE (
            driver_id = ?
            OR vehicle_id = ?
        )
          AND trip_id <> ?
          AND trip_status IN (
              'scheduled',
              'boarding',
              'departed'
          )
          AND (
              (
                  TIMESTAMP(departure_date, departure_time) < ?
                  AND estimated_arrival > ?
              )
              OR trip_status = 'departed'
              OR (
                  trip_status = 'boarding'
                  AND estimated_arrival <= NOW()
              )
          )
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        $driverId,
        $vehicleId,
        $id,
        $arrival->format('Y-m-d H:i:s'),
        $departure->format('Y-m-d H:i:s')
    ]);

    if ($stmt->fetch()) {
        failTransaction(
            $pdo,
            409,
            'Driver or vehicle has a conflicting or unfinished trip.'
        );
    }


// ==========================================
// UPDATE TRIP
// ==========================================

    if ($old) {

        $stmt = $pdo->prepare("
            UPDATE trips
            SET
                route_id = ?,
                departure_terminal_id = ?,
                destination_terminal_id = ?,
                vehicle_id = ?,
                driver_id = ?,
                departure_date = ?,
                departure_time = ?,
                estimated_arrival = ?,
                fare = ?,
                total_seats = ?,
                updated_at = NOW()
            WHERE trip_id = ?
        ");

        $stmt->execute([
            $routeId,
            $terminalId,
            $destinationTerminalId,
            $vehicleId,
            $driverId,
            $date,
            $departure->format('H:i:s'),
            $arrival->format('Y-m-d H:i:s'),
            $fare,
            $seats,
            $id
        ]);

    } else {


// ==========================================
// CREATE TRIP
// ==========================================

        $stmt = $pdo->prepare("
            INSERT INTO trips (
                route_id,
                departure_terminal_id,
                destination_terminal_id,
                vehicle_id,
                driver_id,
                departure_date,
                departure_time,
                estimated_arrival,
                fare,
                total_seats,
                walk_in_passengers,
                trip_status
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                0,
                'scheduled'
            )
        ");

        $stmt->execute([
            $routeId,
            $terminalId,
            $destinationTerminalId,
            $vehicleId,
            $driverId,
            $date,
            $departure->format('H:i:s'),
            $arrival->format('Y-m-d H:i:s'),
            $fare,
            $seats
        ]);

        $id = (int) $pdo->lastInsertId();
    }


// ==========================================
// GENERATE TRIP STOP TIMES
// ==========================================

    if (!empty($routeStops)) {

        // Remove previous generated schedule.
        $stmt = $pdo->prepare("
            DELETE FROM trip_stop_times
            WHERE trip_id = ?
        ");

        $stmt->execute([$id]);

        $totalStops = count($routeStops);

        foreach ($routeStops as $index => $stop) {

            $fraction = $totalStops > 1
                ? $index / ($totalStops - 1)
                : 0;

            $minutesFromStart = (int) round(
                $duration * $fraction
            );

            $stopArrival = $departure->modify(
                '+' . $minutesFromStart . ' minutes'
            );

            $stopDeparture = $stopArrival;

            // Five-minute estimated stop time,
            // except for the final destination.
            if ($index < $totalStops - 1) {
                $stopDeparture = $stopArrival->modify('+5 minutes');
            }

            $stmt = $pdo->prepare("
                INSERT INTO trip_stop_times (
                    trip_id,
                    stop_id,
                    stop_order,
                    arrival_datetime,
                    departure_datetime
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $id,
                (int) $stop['stop_id'],
                (int) $stop['stop_order'],
                $stopArrival->format('Y-m-d H:i:s'),
                $stopDeparture->format('Y-m-d H:i:s')
            ]);
        }
    }


// ==========================================
// NOTIFY ASSIGNED DRIVER
// ==========================================

    create_notification(
        (int) $driver['user_id'],
        $old
            ? 'Trip Schedule Updated'
            : 'New Trip Assignment',
        $route['route_name'] .
        ' scheduled on ' .
        $departure->format('M d, Y - h:i A') .
        '. Departure: ' .
        $terminal['terminal_name'] .
        '. Destination: ' .
        $destinationTerminal['terminal_name'] . '.',
        'trip'
    );


// ==========================================
// NOTIFY PREVIOUS DRIVER IF REASSIGNED
// ==========================================

    if (
        $old &&
        (int) $old['driver_id'] !== $driverId
    ) {

        $stmt = $pdo->prepare("
            SELECT user_id
            FROM drivers
            WHERE driver_id = ?
        ");

        $stmt->execute([$old['driver_id']]);

        $previousDriver = (int) $stmt->fetchColumn();

        if ($previousDriver) {

            create_notification(
                $previousDriver,
                'Trip Reassigned',
                'Trip #' . $id .
                ' has been assigned to another driver.',
                'trip'
            );
        }
    }


// ==========================================
// ACTIVITY LOG
// ==========================================

    log_activity(
        $adminId,
        $old ? 'trip_updated' : 'trip_created',
        'Trip #' . $id .
        ': ' . $route['route_name'] .
        ' | Departure: ' . $terminal['terminal_name'] .
        ' | Destination: ' . $destinationTerminal['terminal_name']
    );


// ==========================================
// COMMIT
// ==========================================

    $pdo->commit();


// ==========================================
// SUCCESS RESPONSE
// ==========================================

    respond(
        $old ? 200 : 201,
        $old
            ? 'Trip updated successfully.'
            : 'Trip scheduled successfully.',
        [
            'trip_id' => $id,

            'departure_terminal_id' => $terminalId,
            'terminal_name' => $terminal['terminal_name'],

            'destination_terminal_id' => $destinationTerminalId,
            'destination_terminal_name' =>
                $destinationTerminal['terminal_name'],

            'estimated_arrival' =>
                $arrival->format('Y-m-d H:i:s')
        ]
    );


// ==========================================
// ERROR HANDLING
// ==========================================

} catch (Throwable $exception) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    error_log(
        'Trip Management API: ' .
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
            'Related records are being updated. Refresh and try again.'
        );
    }

    respond(
        500,
        'Unable to process the trip request.'
    );
}