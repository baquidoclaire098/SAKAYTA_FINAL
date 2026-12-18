
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');


// ==========================================
// JSON RESPONSE
// ==========================================

function respond(
    int $code,
    string $message,
    array $data = []
): void {

    http_response_code($code);

    echo json_encode([
        'success' => $code < 400,
        'message' => $message,
        'data' => $data
    ], JSON_INVALID_UTF8_SUBSTITUTE);

    exit;

}


// ==========================================
// TRANSACTION ERROR
// ==========================================

function failTx(
    PDO $pdo,
    int $code,
    string $message
): void {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    respond($code, $message);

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

    $user = current_user();

    if (!$user) {

        respond(401, 'Please log in.');

    }

    $pdo = db();

    $stmt = $pdo->prepare("
        SELECT user_id

        FROM users

        WHERE user_id = ?
          AND role = 'admin'
          AND account_status = 'active'
    ");

    $stmt->execute([$user['user_id']]);

    if (!$stmt->fetch()) {

        respond(403, 'Administrator access required.');

    }

    $method = $_SERVER['REQUEST_METHOD'];


    // ======================================
    // GET - RETRIEVE VEHICLES
    // ======================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                v.*,
                vt.type_name

            FROM vehicles v

            INNER JOIN vehicle_types vt
                ON v.type_id = vt.type_id
        ";


        // GET SPECIFIC VEHICLE

        if (isset($_GET['id'])) {

            $id = filter_var(
                $_GET['id'],
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {

                respond(400, 'Invalid vehicle ID.');

            }

            $stmt = $pdo->prepare(
                $sql . ' WHERE v.vehicle_id = ?'
            );

            $stmt->execute([$id]);

            $vehicle = $stmt->fetch();

            if (!$vehicle) {

                respond(404, 'Vehicle not found.');

            }


            // GET AUTHORIZED DRIVERS

            $stmt = $pdo->prepare("
                SELECT DISTINCT
                    d.driver_id,
                    u.full_name,
                    u.account_status,
                    d.license_expiry

                FROM driver_vehicle_verifications dv

                INNER JOIN drivers d
                    ON d.driver_id = dv.driver_id

                INNER JOIN users u
                    ON u.user_id = d.user_id

                WHERE dv.vehicle_id = ?
                  AND dv.verification_status = 'approved'
            ");

            $stmt->execute([$id]);

            respond(
                200,
                'Vehicle retrieved.',
                [
                    'vehicle' => $vehicle,
                    'drivers' => $stmt->fetchAll()
                ]
            );

        }


        // GET ALL VEHICLES

        $vehicles = $pdo->query(
            $sql . ' ORDER BY v.vehicle_id DESC'
        )->fetchAll();

        respond(
            200,
            'Vehicles retrieved.',
            ['vehicles' => $vehicles]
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

        respond(400, 'Invalid JSON.');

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
    // VALIDATE VEHICLE ID
    // ======================================

    $id = $method === 'POST'
        ? 0
        : filter_var(
            $input['vehicle_id'] ?? null,
            FILTER_VALIDATE_INT
        );

    if ($method !== 'POST' && (!$id || $id < 1)) {

        respond(400, 'Invalid vehicle ID.');

    }


    // ======================================
    // START TRANSACTION
    // ======================================

    $pdo->beginTransaction();

    $pdo->query("
        SELECT type_id
        FROM vehicle_types
        ORDER BY type_id
        FOR UPDATE
    ")->fetchAll();

    $old = null;


    // ======================================
    // LOCK EXISTING VEHICLE
    // ======================================

    if ($method !== 'POST') {

        $stmt = $pdo->prepare("
            SELECT *

            FROM vehicles

            WHERE vehicle_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $old = $stmt->fetch();

        if (!$old) {

            failTx($pdo, 404, 'Vehicle not found.');

        }

    }


    // ======================================
    // CHECK RELATED RECORDS
    // ======================================

    if ($old) {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)

            FROM driver_vehicle_verifications

            WHERE vehicle_id = ?
        ");

        $stmt->execute([$id]);

        $verificationCount =
            (int) $stmt->fetchColumn();


        $stmt = $pdo->prepare("
            SELECT COUNT(*)

            FROM trips

            WHERE vehicle_id = ?
        ");

        $stmt->execute([$id]);

        $tripCount =
            (int) $stmt->fetchColumn();


        $stmt = $pdo->prepare("
            SELECT trip_id

            FROM trips

            WHERE vehicle_id = ?
              AND trip_status IN (
                  'scheduled',
                  'boarding',
                  'departed'
              )

            LIMIT 1

            FOR UPDATE
        ");

        $stmt->execute([$id]);

        $activeTrip = (bool) $stmt->fetch();

    }


    // ======================================
    // DELETE - REMOVE UNUSED VEHICLE
    // ======================================

    if ($method === 'DELETE') {

        if ($verificationCount || $tripCount) {

            failTx(
                $pdo,
                409,
                'Vehicle has verification or trip records. ' .
                'Set it to unavailable instead.'
            );

        }

        $stmt = $pdo->prepare("
            DELETE FROM vehicles

            WHERE vehicle_id = ?
        ");

        $stmt->execute([$id]);

        log_activity(
            (int) $user['user_id'],
            'vehicle_deleted',
            'Deleted vehicle #' . $id
        );

        $pdo->commit();

        respond(200, 'Vehicle deleted.');

    }


    // ======================================
    // VALIDATE VEHICLE INFORMATION
    // ======================================

    $name = field($input, 'vehicle_name');

    $plate = strtoupper(
        field($input, 'plate_number')
    );

    $unit = field($input, 'unit_number');

    $operator = field($input, 'operator_name');

    $status = field($input, 'vehicle_status');

    $type = filter_var(
        $input['type_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $seats = filter_var(
        $input['seating_capacity'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $name === '' ||
        strlen($name) > 100 ||

        !preg_match(
            '/^[A-Z0-9][A-Z0-9 -]{0,29}$/D',
            $plate
        ) ||

        strlen($unit) > 50 ||

        $operator === '' ||
        strlen($operator) > 150 ||

        !$type ||
        !$seats ||
        $seats < 1 ||
        $seats > 200 ||

        !in_array(
            $status,
            ['available', 'unavailable', 'maintenance'],
            true
        )
    ) {

        failTx(
            $pdo,
            422,
            'Check all required vehicle fields and ' .
            'seating capacity (1–200).'
        );

    }


    // ======================================
    // VALIDATE VEHICLE TYPE
    // ======================================

    $stmt = $pdo->prepare("
        SELECT type_id

        FROM vehicle_types

        WHERE type_id = ?
    ");

    $stmt->execute([$type]);

    if (!$stmt->fetch()) {

        failTx($pdo, 422, 'Invalid vehicle type.');

    }


    // ======================================
    // CHECK DUPLICATE PLATE NUMBER
    // ======================================

    $normalized = str_replace(
        [' ', '-'],
        '',
        $plate
    );

    $stmt = $pdo->prepare("
        SELECT vehicle_id

        FROM vehicles

        WHERE REPLACE(
            REPLACE(UPPER(plate_number), ' ', ''),
            '-',
            ''
        ) = ?

        AND vehicle_id <> ?

        LIMIT 1
    ");

    $stmt->execute([
        $normalized,
        $id
    ]);

    if ($stmt->fetch()) {

        failTx(
            $pdo,
            409,
            'Plate number already registered.'
        );

    }


    // ======================================
    // PATCH - UPDATE VEHICLE
    // ======================================

    if ($old) {

        $identityChanged =

            (int) $old['type_id'] !== $type ||

            $old['plate_number'] !== $plate ||

            ($old['unit_number'] ?? '') !== $unit ||

            ($old['operator_name'] ?? '') !== $operator;


        // PROTECT HISTORICAL RECORDS

        if (
            ($verificationCount || $tripCount) &&
            $identityChanged
        ) {

            failTx(
                $pdo,
                409,
                'Vehicle identity cannot be changed after ' .
                'verification or trip records exist.'
            );

        }


        // PROTECT ACTIVE TRIPS

        if (
            $activeTrip &&
            (
                $status !== $old['vehicle_status'] ||
                $seats !== (int) $old['seating_capacity']
            )
        ) {

            failTx(
                $pdo,
                409,
                'Resolve active trips before changing ' .
                'status or capacity.'
            );

        }


        // UPDATE VEHICLE INFORMATION

        $stmt = $pdo->prepare("
            UPDATE vehicles

            SET
                type_id = ?,
                vehicle_name = ?,
                plate_number = ?,
                unit_number = ?,
                operator_name = ?,
                seating_capacity = ?,
                vehicle_status = ?

            WHERE vehicle_id = ?
        ");

        $stmt->execute([
            $type,
            $name,
            $plate,
            $unit !== '' ? $unit : null,
            $operator,
            $seats,
            $status,
            $id
        ]);


        // UPDATE DRIVER AVAILABILITY

        if ($status !== 'available') {

            $stmt = $pdo->prepare("
                UPDATE drivers d

                SET availability_status = 'unavailable'

                WHERE EXISTS (

                    SELECT 1

                    FROM driver_vehicle_verifications dv

                    WHERE dv.driver_id = d.driver_id
                      AND dv.vehicle_id = ?
                      AND dv.verification_status = 'approved'

                )

                AND NOT EXISTS (

                    SELECT 1

                    FROM driver_vehicle_verifications dv

                    INNER JOIN vehicles v
                        ON v.vehicle_id = dv.vehicle_id

                    WHERE dv.driver_id = d.driver_id
                      AND dv.verification_status = 'approved'
                      AND v.vehicle_status = 'available'

                )
            ");

            $stmt->execute([$id]);

        }

    }


    // ======================================
    // POST - REGISTER NEW VEHICLE
    // ======================================

    else {

        $stmt = $pdo->prepare("
            INSERT INTO vehicles (

                type_id,
                vehicle_name,
                plate_number,
                unit_number,
                operator_name,
                seating_capacity,
                vehicle_status

            )

            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $type,
            $name,
            $plate,
            $unit !== '' ? $unit : null,
            $operator,
            $seats,
            $status
        ]);

        $id = (int) $pdo->lastInsertId();

    }


    // ======================================
    // ACTIVITY LOG
    // ======================================

    log_activity(

        (int) $user['user_id'],

        $old
            ? 'vehicle_updated'
            : 'vehicle_created',

        'Vehicle #' . $id

    );


    // ======================================
    // COMMIT TRANSACTION
    // ======================================

    $pdo->commit();

    respond(

        $old ? 200 : 201,

        $old
            ? 'Vehicle updated.'
            : 'Vehicle registered.',

        ['vehicle_id' => $id]

    );

} catch (Throwable $exception) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    error_log(
        'Vehicle API: ' .
        $exception->getMessage()
    );

    respond(
        500,
        'Unable to process vehicle request. ' .
        'Refresh and try again.'
    );

}
