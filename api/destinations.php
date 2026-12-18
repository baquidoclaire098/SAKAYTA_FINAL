<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');


// ==========================================
// JSON RESPONSE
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


// ==========================================
// TRANSACTION ERROR
// ==========================================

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


// ==========================================
// INPUT HELPER
// ==========================================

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
    // GET - RETRIEVE DESTINATIONS
    // ======================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                destination_id,
                destination_name,
                municipality,
                latitude,
                longitude,
                is_active,
                created_at

            FROM destinations
        ";


        // GET SPECIFIC DESTINATION

        if (isset($_GET['id'])) {

            $id = filter_var(
                $_GET['id'],
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {

                respond(400, 'Invalid destination ID.');

            }

            $stmt = $pdo->prepare(
                $sql . ' WHERE destination_id = ?'
            );

            $stmt->execute([$id]);

            $destination = $stmt->fetch();

            if (!$destination) {

                respond(404, 'Destination not found.');

            }


            // COUNT ASSOCIATED ROUTES

            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM routes

                WHERE origin_id = ?
                   OR destination_id = ?
            ");

            $stmt->execute([$id, $id]);

            $routeCount = (int) $stmt->fetchColumn();

            respond(
                200,
                'Destination retrieved successfully.',
                [
                    'destination' => $destination,
                    'route_count' => $routeCount
                ]
            );

        }


        // GET ALL DESTINATIONS

        $destinations = $pdo->query(
            $sql . ' ORDER BY destination_name ASC'
        )->fetchAll();

        respond(
            200,
            'Destinations retrieved successfully.',
            ['destinations' => $destinations]
        );

    }


    // ======================================
    // VALIDATE HTTP METHOD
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
    // READ JSON INPUT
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
    // VALIDATE DESTINATION ID
    // ======================================

    $id = $method === 'POST'
        ? 0
        : filter_var(
            $input['destination_id'] ?? null,
            FILTER_VALIDATE_INT
        );

    if ($method !== 'POST' && (!$id || $id < 1)) {

        respond(400, 'Invalid destination ID.');

    }


    // ======================================
    // START TRANSACTION
    // ======================================

    $pdo->beginTransaction();

    $old = null;

    $routeCount = 0;

    $activeTrip = false;


    // ======================================
    // LOCK EXISTING DESTINATION
    // ======================================

    if ($method !== 'POST') {

        $stmt = $pdo->prepare("
            SELECT *

            FROM destinations

            WHERE destination_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $old = $stmt->fetch();

        if (!$old) {

            failTransaction(
                $pdo,
                404,
                'Destination not found.'
            );

        }


        // CHECK ASSOCIATED ROUTES

        $stmt = $pdo->prepare("
            SELECT COUNT(*)

            FROM routes

            WHERE origin_id = ?
               OR destination_id = ?
        ");

        $stmt->execute([$id, $id]);

        $routeCount = (int) $stmt->fetchColumn();


        // CHECK ACTIVE TRIPS

        $stmt = $pdo->prepare("
            SELECT t.trip_id

            FROM trips t

            INNER JOIN routes r
                ON r.route_id = t.route_id

            WHERE (
                r.origin_id = ?
                OR r.destination_id = ?
            )

            AND t.trip_status IN (
                'scheduled',
                'boarding',
                'departed'
            )

            LIMIT 1

            FOR UPDATE
        ");

        $stmt->execute([$id, $id]);

        $activeTrip = (bool) $stmt->fetch();

    }


    // ======================================
    // DELETE - REMOVE UNUSED DESTINATION
    // ======================================

    if ($method === 'DELETE') {

        if ($routeCount > 0) {

            failTransaction(
                $pdo,
                409,
                'This destination has associated routes. ' .
                'Set it to inactive instead.'
            );

        }

        $stmt = $pdo->prepare("
            DELETE FROM destinations

            WHERE destination_id = ?
        ");

        $stmt->execute([$id]);

        log_activity(
            $adminId,
            'destination_deleted',
            'Deleted destination #' . $id
        );

        $pdo->commit();

        respond(
            200,
            'Destination deleted successfully.'
        );

    }


    // ======================================
    // VALIDATE DESTINATION INFORMATION
    // ======================================

    $name = field($input, 'destination_name');

    $municipality = field($input, 'municipality');

    $latitude = filter_var(
        $input['latitude'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    $longitude = filter_var(
        $input['longitude'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    $status = $input['is_active'] ?? null;

    if (
        $name === '' ||
        strlen($name) > 100 ||

        $municipality === '' ||
        strlen($municipality) > 100 ||

        $latitude === false ||
        !is_finite((float) $latitude) ||
        $latitude < -90 ||
        $latitude > 90 ||

        $longitude === false ||
        !is_finite((float) $longitude) ||
        $longitude < -180 ||
        $longitude > 180 ||

        !in_array($status, [0, 1, '0', '1'], true)
    ) {

        failTransaction(
            $pdo,
            422,
            'Please provide valid destination information.'
        );

    }

    $status = (int) $status;

    $latitude = round((float) $latitude, 6);

    $longitude = round((float) $longitude, 6);


    // ======================================
    // CHECK DUPLICATE DESTINATION
    // ======================================

    $stmt = $pdo->prepare("
        SELECT destination_id

        FROM destinations

        WHERE LOWER(TRIM(destination_name)) = LOWER(?)

          AND destination_id <> ?

        LIMIT 1
    ");

    $stmt->execute([$name, $id]);

    if ($stmt->fetch()) {

        failTransaction(
            $pdo,
            409,
            'Destination name already exists.'
        );

    }


    // ======================================
    // PATCH - UPDATE DESTINATION
    // ======================================

    if ($old) {

        $identityChanged =

            $name !== $old['destination_name'] ||

            $municipality !== $old['municipality'] ||

            abs(
                $latitude - (float) $old['latitude']
            ) > 0.0000005 ||

            abs(
                $longitude - (float) $old['longitude']
            ) > 0.0000005;


        // PROTECT EXISTING ROUTE RECORDS

        if ($routeCount > 0 && $identityChanged) {

            failTransaction(
                $pdo,
                409,
                'Destination information cannot be changed ' .
                'while associated routes exist.'
            );

        }


        // PROTECT ACTIVE TRIPS

        if (
            $status === 0 &&
            $activeTrip
        ) {

            failTransaction(
                $pdo,
                409,
                'Resolve active trips before deactivating this destination.'
            );

        }


        // UPDATE DESTINATION

        $stmt = $pdo->prepare("
            UPDATE destinations

            SET
                destination_name = ?,
                municipality = ?,
                latitude = ?,
                longitude = ?,
                is_active = ?

            WHERE destination_id = ?
        ");

        $stmt->execute([
            $name,
            $municipality,
            $latitude,
            $longitude,
            $status,
            $id
        ]);

    }


    // ======================================
    // POST - ADD DESTINATION
    // ======================================

    else {

        $stmt = $pdo->prepare("
            INSERT INTO destinations (

                destination_name,
                municipality,
                latitude,
                longitude,
                is_active

            )

            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $name,
            $municipality,
            $latitude,
            $longitude,
            $status
        ]);

        $id = (int) $pdo->lastInsertId();

    }


    // ======================================
    // ACTIVITY LOG
    // ======================================

    log_activity(

        $adminId,

        $old
            ? 'destination_updated'
            : 'destination_created',

        'Destination #' . $id . ': ' . $name

    );


    // ======================================
    // COMMIT TRANSACTION
    // ======================================

    $pdo->commit();

    respond(

        $old ? 200 : 201,

        $old
            ? 'Destination updated successfully.'
            : 'Destination added successfully.',

        ['destination_id' => $id]

    );

} catch (Throwable $exception) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    error_log(
        'Destination API: ' .
        $exception->getMessage()
    );

    if (
        $exception instanceof PDOException &&
        (int) ($exception->errorInfo[1] ?? 0) === 1062
    ) {

        respond(
            409,
            'Destination name already exists.'
        );

    }

    respond(
        500,
        'Unable to process the destination request.'
    );

}