
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');


// ==========================================
// JSON RESPONSE
// ==========================================

function terminalResponse(
    int $status,
    string $message,
    array $data = []
): void {

    http_response_code($status);

    echo json_encode([
        'success' => $status < 400,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE);

    exit;

}


// ==========================================
// ROLLBACK AND RESPONSE
// ==========================================

function terminalError(
    PDO $pdo,
    int $status,
    string $message
): void {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    terminalResponse($status, $message);

}


// ==========================================
// AUTHENTICATION
// ==========================================

restore_remembered_login();

$user = current_user();

if (!$user) {

    terminalResponse(
        401,
        'Authentication required.'
    );

}

$pdo = db();

try {

    $stmt = $pdo->prepare("
        SELECT user_id, role, account_status
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        (int) $user['user_id']
    ]);

    $admin = $stmt->fetch();

    if (
        !$admin ||
        $admin['role'] !== 'admin' ||
        $admin['account_status'] !== 'active'
    ) {

        terminalResponse(
            403,
            'Administrator access required.'
        );

    }

    $adminId = (int) $admin['user_id'];

    $method = $_SERVER['REQUEST_METHOD'];

    $allowedMethods = [
        'GET',
        'POST',
        'PATCH',
        'DELETE'
    ];

    if (!in_array($method, $allowedMethods, true)) {

        header('Allow: GET, POST, PATCH, DELETE');

        terminalResponse(
            405,
            'Method not allowed.'
        );

    }


    // ==========================================
    // GET: RETRIEVE TERMINALS
    // ==========================================

    if ($method === 'GET') {

        $stmt = $pdo->query("
            SELECT
                t.terminal_id,
                t.destination_id,
                t.terminal_name,
                t.terminal_address,
                t.latitude,
                t.longitude,
                t.terminal_type,
                t.terminal_description,
                t.is_active,
                t.created_at,
                t.updated_at,
                d.destination_name,
                d.municipality
            FROM terminals t
            INNER JOIN destinations d
                ON d.destination_id = t.destination_id
            ORDER BY
                t.is_active DESC,
                t.terminal_name ASC
        ");

        $terminals = $stmt->fetchAll();

        terminalResponse(
            200,
            'Terminals retrieved successfully.',
            [
                'terminals' => $terminals
            ]
        );

    }


    // ==========================================
    // READ JSON REQUEST
    // ==========================================

    $rawInput = file_get_contents('php://input');

    $data = json_decode($rawInput, true);

    if (!is_array($data)) {

        terminalResponse(
            400,
            'Invalid JSON request.'
        );

    }


    // ==========================================
    // CSRF VALIDATION
    // ==========================================

    $submittedToken = $data['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        $submittedToken === '' ||
        !hash_equals(
            (string) csrf_token(),
            $submittedToken
        )
    ) {

        terminalResponse(
            403,
            'Invalid security token. Please refresh the page.'
        );

    }


    // ==========================================
    // VALIDATE TERMINAL ID
    // ==========================================

    $terminalId = null;

    if (in_array($method, ['PATCH', 'DELETE'], true)) {

        $terminalId = filter_var(
            $data['terminal_id'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        if ($terminalId === false) {

            terminalResponse(
                422,
                'Invalid terminal ID.'
            );

        }

    }


    // ==========================================
    // VALIDATE TERMINAL INFORMATION
    // ==========================================

    if (in_array($method, ['POST', 'PATCH'], true)) {

        $textFields = [
            'terminal_name',
            'terminal_address',
            'terminal_type',
            'terminal_description'
        ];

        foreach ($textFields as $field) {

            if (
                isset($data[$field]) &&
                !is_string($data[$field])
            ) {

                terminalResponse(
                    422,
                    'Invalid terminal information.'
                );

            }

        }

        $terminalName = trim(
            $data['terminal_name'] ?? ''
        );

        $terminalAddress = trim(
            $data['terminal_address'] ?? ''
        );

        $terminalType = trim(
            $data['terminal_type'] ?? ''
        );

        $terminalDescription = trim(
            $data['terminal_description'] ?? ''
        );

        $destinationId = filter_var(
            $data['destination_id'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        $latitude = filter_var(
            $data['latitude'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $longitude = filter_var(
            $data['longitude'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $isActive = filter_var(
            $data['is_active'] ?? null,
            FILTER_VALIDATE_INT
        );


        // TERMINAL NAME

        if (
            $terminalName === '' ||
            mb_strlen($terminalName, 'UTF-8') > 150
        ) {

            terminalResponse(
                422,
                'Terminal name is required and must not exceed 150 characters.'
            );

        }


        // DESTINATION

        if ($destinationId === false) {

            terminalResponse(
                422,
                'Please select a valid destination.'
            );

        }


        // TERMINAL ADDRESS

        if (
            $terminalAddress === '' ||
            mb_strlen($terminalAddress, 'UTF-8') > 255
        ) {

            terminalResponse(
                422,
                'Terminal address is required and must not exceed 255 characters.'
            );

        }


        // TERMINAL TYPE

        if (!in_array(
            $terminalType,
            ['bus', 'van', 'both'],
            true
        )) {

            terminalResponse(
                422,
                'Please select a valid terminal type.'
            );

        }


        // LATITUDE AND LONGITUDE

        if (
            $latitude === false ||
            $longitude === false ||
            !is_finite($latitude) ||
            !is_finite($longitude) ||
            $latitude < -90 ||
            $latitude > 90 ||
            $longitude < -180 ||
            $longitude > 180
        ) {

            terminalResponse(
                422,
                'Please provide valid terminal coordinates.'
            );

        }

        $latitude = round($latitude, 7);

        $longitude = round($longitude, 7);


        // DESCRIPTION

        if (
            mb_strlen(
                $terminalDescription,
                'UTF-8'
            ) > 1000
        ) {

            terminalResponse(
                422,
                'Terminal description must not exceed 1000 characters.'
            );

        }

        if ($terminalDescription === '') {

            $terminalDescription = null;

        }


        // STATUS

        if (!in_array($isActive, [0, 1], true)) {

            terminalResponse(
                422,
                'Invalid terminal status.'
            );

        }

    }


    // ==========================================
    // START DATABASE TRANSACTION
    // ==========================================

    $pdo->beginTransaction();


    // RECHECK ADMIN ACCOUNT

    $stmt = $pdo->prepare("
        SELECT user_id, role, account_status
        FROM users
        WHERE user_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$adminId]);

    $lockedAdmin = $stmt->fetch();

    if (
        !$lockedAdmin ||
        $lockedAdmin['role'] !== 'admin' ||
        $lockedAdmin['account_status'] !== 'active'
    ) {

        terminalError(
            $pdo,
            403,
            'Administrator access required.'
        );

    }


    // ==========================================
    // VALIDATE DESTINATION
    // ==========================================

    if (in_array($method, ['POST', 'PATCH'], true)) {

        $stmt = $pdo->prepare("
            SELECT
                destination_id,
                destination_name,
                is_active
            FROM destinations
            WHERE destination_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$destinationId]);

        $destination = $stmt->fetch();

        if (!$destination) {

            terminalError(
                $pdo,
                404,
                'Selected destination does not exist.'
            );

        }

        if ((int) $destination['is_active'] !== 1) {

            terminalError(
                $pdo,
                409,
                'Selected destination is inactive.'
            );

        }

    }


    // ==========================================
    // POST: CREATE TERMINAL
    // ==========================================

    if ($method === 'POST') {

        // CHECK DUPLICATE TERMINAL

        $stmt = $pdo->prepare("
            SELECT terminal_id
            FROM terminals
            WHERE destination_id = ?
              AND terminal_name = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([
            $destinationId,
            $terminalName
        ]);

        if ($stmt->fetch()) {

            terminalError(
                $pdo,
                409,
                'A terminal with this name already exists in the selected destination.'
            );

        }


        // INSERT TERMINAL

        $stmt = $pdo->prepare("
            INSERT INTO terminals (
                destination_id,
                terminal_name,
                terminal_address,
                latitude,
                longitude,
                terminal_type,
                terminal_description,
                is_active
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $destinationId,
            $terminalName,
            $terminalAddress,
            $latitude,
            $longitude,
            $terminalType,
            $terminalDescription,
            $isActive
        ]);

        $newTerminalId = (int) $pdo->lastInsertId();


        // ACTIVITY LOG

        log_activity(
            $adminId,
            'terminal_created',
            'Created terminal: ' . $terminalName
        );

        $pdo->commit();

        terminalResponse(
            201,
            'Terminal registered successfully.',
            [
                'terminal_id' => $newTerminalId
            ]
        );

    }


    // ==========================================
    // LOCK EXISTING TERMINAL
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT *
        FROM terminals
        WHERE terminal_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$terminalId]);

    $terminal = $stmt->fetch();

    if (!$terminal) {

        terminalError(
            $pdo,
            404,
            'Terminal not found.'
        );

    }


    // ==========================================
    // CHECK ASSOCIATED TRIPS
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            trip_id,
            trip_status
        FROM trips
        WHERE departure_terminal_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$terminalId]);

    $associatedTrips = $stmt->fetchAll();

    $hasTripHistory = count($associatedTrips) > 0;

    $hasActiveTrips = false;

    foreach ($associatedTrips as $trip) {

        if (in_array(
            $trip['trip_status'],
            ['scheduled', 'boarding', 'departed'],
            true
        )) {

            $hasActiveTrips = true;

            break;

        }

    }


    // ==========================================
    // PATCH: UPDATE TERMINAL
    // ==========================================

    if ($method === 'PATCH') {

        // PROTECT TERMINAL IDENTITY AND HISTORY

        $identityChanged =

            (int) $terminal['destination_id']
                !== $destinationId ||

            $terminal['terminal_name']
                !== $terminalName ||

            $terminal['terminal_address']
                !== $terminalAddress ||

            round((float) $terminal['latitude'], 7)
                !== $latitude ||

            round((float) $terminal['longitude'], 7)
                !== $longitude ||

            $terminal['terminal_type']
                !== $terminalType;


        if ($hasTripHistory && $identityChanged) {

            terminalError(
                $pdo,
                409,
                'Terminal identity, address, coordinates, and type cannot be changed because this terminal has associated trip records.'
            );

        }


        // PREVENT DEACTIVATION WITH ACTIVE TRIPS

        if ($hasActiveTrips && $isActive === 0) {

            terminalError(
                $pdo,
                409,
                'This terminal cannot be deactivated while it has scheduled, boarding, or departed trips.'
            );

        }


        // CHECK DUPLICATE TERMINAL NAME

        $stmt = $pdo->prepare("
            SELECT terminal_id
            FROM terminals
            WHERE destination_id = ?
              AND terminal_name = ?
              AND terminal_id <> ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([
            $destinationId,
            $terminalName,
            $terminalId
        ]);

        if ($stmt->fetch()) {

            terminalError(
                $pdo,
                409,
                'Another terminal with this name already exists in the selected destination.'
            );

        }


        // UPDATE TERMINAL

        $stmt = $pdo->prepare("
            UPDATE terminals
            SET
                destination_id = ?,
                terminal_name = ?,
                terminal_address = ?,
                latitude = ?,
                longitude = ?,
                terminal_type = ?,
                terminal_description = ?,
                is_active = ?
            WHERE terminal_id = ?
        ");

        $stmt->execute([
            $destinationId,
            $terminalName,
            $terminalAddress,
            $latitude,
            $longitude,
            $terminalType,
            $terminalDescription,
            $isActive,
            $terminalId
        ]);


        // ACTIVITY LOG

        log_activity(
            $adminId,
            'terminal_updated',
            'Updated terminal: ' . $terminalName
        );

        $pdo->commit();

        terminalResponse(
            200,
            'Terminal updated successfully.',
            [
                'terminal_id' => $terminalId
            ]
        );

    }


    // ==========================================
    // DELETE: REMOVE TERMINAL
    // ==========================================

    if ($method === 'DELETE') {

        // PROTECT HISTORICAL RECORDS

        if ($hasTripHistory) {

            terminalError(
                $pdo,
                409,
                'This terminal cannot be deleted because it has associated trip records. Deactivate it instead when there are no active trips.'
            );

        }


        // DELETE TERMINAL

        $stmt = $pdo->prepare("
            DELETE FROM terminals
            WHERE terminal_id = ?
        ");

        $stmt->execute([$terminalId]);


        // ACTIVITY LOG

        log_activity(
            $adminId,
            'terminal_deleted',
            'Deleted terminal: ' .
            $terminal['terminal_name']
        );

        $pdo->commit();

        terminalResponse(
            200,
            'Terminal deleted successfully.'
        );

    }

    terminalError(
        $pdo,
        405,
        'Method not allowed.'
    );


// ==========================================
// DATABASE ERROR HANDLING
// ==========================================

} catch (PDOException $exception) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(
        'Terminal Management API: ' .
        $exception->getMessage()
    );

    if ((string) $exception->getCode() === '23000') {

        terminalResponse(
            409,
            'The operation conflicts with an existing database record.'
        );

    }

    terminalResponse(
        500,
        'A database error occurred. Please try again.'
    );


// ==========================================
// GENERAL ERROR HANDLING
// ==========================================

} catch (Throwable $exception) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(
        'Terminal Management API: ' .
        $exception->getMessage()
    );

    terminalResponse(
        500,
        'An unexpected error occurred. Please try again.'
    );

}
