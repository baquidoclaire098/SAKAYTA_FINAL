
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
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


try {

    // ======================================
    // AUTHENTICATION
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

    $stmt->execute([
        $admin['user_id']
    ]);

    if (!$stmt->fetch()) {
        respond(403, 'Administrator access required.');
    }

    $adminId = (int) $admin['user_id'];

    $method = $_SERVER['REQUEST_METHOD'];


    // ======================================
    // GET - RETRIEVE USERS
    // ======================================

    if ($method === 'GET') {

        $sql = "
            SELECT
                user_id,
                full_name,
                email,
                phone_number,
                role,
                account_status,
                created_at,
                updated_at

            FROM users

            WHERE role IN ('passenger', 'driver')
        ";


        // RETRIEVE SPECIFIC USER

        if (isset($_GET['id'])) {

            $userId = filter_var(
                $_GET['id'],
                FILTER_VALIDATE_INT
            );

            if (!$userId || $userId < 1) {
                respond(400, 'Invalid user ID.');
            }

            $stmt = $pdo->prepare(
                $sql . ' AND user_id = ? LIMIT 1'
            );

            $stmt->execute([$userId]);

            $user = $stmt->fetch();

            if (!$user) {
                respond(404, 'User not found.');
            }

            $data = [
                'user' => $user,
                'passenger' => null,
                'driver' => null,
                'authorizations' => []
            ];


            // PASSENGER INFORMATION

            if ($user['role'] === 'passenger') {

                $stmt = $pdo->prepare("
                    SELECT
                        passenger_id,
                        address

                    FROM passengers

                    WHERE user_id = ?

                    LIMIT 1
                ");

                $stmt->execute([$userId]);

                $data['passenger'] =
                    $stmt->fetch() ?: null;

            }


            // DRIVER INFORMATION

            if ($user['role'] === 'driver') {

                $stmt = $pdo->prepare("
                    SELECT
                        driver_id,
                        license_number,
                        license_expiry,
                        availability_status

                    FROM drivers

                    WHERE user_id = ?

                    LIMIT 1
                ");

                $stmt->execute([$userId]);

                $driver = $stmt->fetch();

                $data['driver'] = $driver ?: null;

                if ($driver) {

                    $stmt = $pdo->prepare("
                        SELECT
                            dv.verification_id,
                            dv.submitted_vehicle_type,
                            dv.submitted_plate_number,
                            dv.submitted_operator,
                            dv.verification_status,
                            dv.submitted_at,
                            dv.reviewed_at,

                            v.vehicle_name

                        FROM driver_vehicle_verifications dv

                        LEFT JOIN vehicles v
                            ON dv.vehicle_id = v.vehicle_id

                        WHERE dv.driver_id = ?

                        ORDER BY dv.submitted_at DESC
                    ");

                    $stmt->execute([
                        $driver['driver_id']
                    ]);

                    $data['authorizations'] =
                        $stmt->fetchAll();

                }

            }

            respond(
                200,
                'User retrieved successfully.',
                $data
            );

        }


        // RETRIEVE ALL USERS

        $users = $pdo->query(
            $sql . ' ORDER BY created_at DESC, user_id DESC'
        )->fetchAll();

        respond(
            200,
            'Users retrieved successfully.',
            ['users' => $users]
        );

    }


    // ======================================
    // PATCH - UPDATE ACCOUNT STATUS
    // ======================================

    if ($method === 'PATCH') {

        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($input)) {
            respond(400, 'Invalid JSON request.');
        }


        // CSRF PROTECTION

        if (
            !is_string($input['csrf_token'] ?? null) ||
            !verify_csrf($input['csrf_token'])
        ) {
            respond(403, 'Invalid security token.');
        }


        // VALIDATE INPUT

        $userId = filter_var(
            $input['user_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $status = $input['account_status'] ?? '';

        $reason = $input['reason'] ?? '';

        if (!$userId || $userId < 1) {
            respond(400, 'Invalid user ID.');
        }

        if (
            !is_string($status) ||
            !in_array(
                $status,
                ['active', 'inactive'],
                true
            )
        ) {
            respond(422, 'Invalid account status.');
        }

        if (!is_string($reason)) {
            respond(422, 'Invalid reason.');
        }

        $reason = trim($reason);

        if (
            $reason === '' ||
            strlen($reason) > 500
        ) {
            respond(
                422,
                'Provide a reason of up to 500 bytes.'
            );
        }


        // START TRANSACTION

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT
                user_id,
                full_name,
                role,
                account_status

            FROM users

            WHERE user_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$userId]);

        $user = $stmt->fetch();

        if (!$user) {
            failTransaction(
                $pdo,
                404,
                'User not found.'
            );
        }


        // PROTECT ADMIN ACCOUNTS

        if (
            $userId === $adminId ||
            $user['role'] === 'admin'
        ) {
            failTransaction(
                $pdo,
                403,
                'Administrator accounts cannot be modified here.'
            );
        }


        // NO STATUS CHANGE

        if ($user['account_status'] === $status) {

            $pdo->commit();

            respond(
                200,
                'Account already has this status.'
            );

        }


        // PENDING DRIVER RULE

        if (
            $user['role'] === 'driver' &&
            $user['account_status'] === 'pending'
        ) {
            failTransaction(
                $pdo,
                409,
                'Manage pending drivers through Driver Verification.'
            );
        }


        // DRIVER ACCOUNT RULES

        if ($user['role'] === 'driver') {

            $stmt = $pdo->prepare("
                SELECT
                    driver_id,
                    license_expiry

                FROM drivers

                WHERE user_id = ?

                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $driver = $stmt->fetch();

            if (!$driver) {
                failTransaction(
                    $pdo,
                    404,
                    'Driver profile not found.'
                );
            }


            // ACTIVATION REQUIREMENTS

            if ($status === 'active') {

                if (
                    empty($driver['license_expiry']) ||
                    $driver['license_expiry'] < date('Y-m-d')
                ) {
                    failTransaction(
                        $pdo,
                        422,
                        'Driver license is expired or invalid.'
                    );
                }

                if (!is_driver_verified($userId)) {
                    failTransaction(
                        $pdo,
                        409,
                        'Driver has no approved vehicle authorization.'
                    );
                }

            }


            // DEACTIVATION REQUIREMENTS

            if ($status === 'inactive') {

                $stmt = $pdo->prepare("
                    SELECT trip_id

                    FROM trips

                    WHERE driver_id = ?
                      AND trip_status IN (
                          'scheduled',
                          'boarding',
                          'departed'
                      )

                    LIMIT 1

                    FOR UPDATE
                ");

                $stmt->execute([
                    $driver['driver_id']
                ]);

                if ($stmt->fetch()) {
                    failTransaction(
                        $pdo,
                        409,
                        'Resolve assigned active trips before deactivating this driver.'
                    );
                }

            }


            // RESET DRIVER AVAILABILITY

            $stmt = $pdo->prepare("
                UPDATE drivers

                SET availability_status = 'unavailable'

                WHERE driver_id = ?
            ");

            $stmt->execute([
                $driver['driver_id']
            ]);

        }


        // PASSENGER ACCOUNT RULES

        if (
            $user['role'] === 'passenger' &&
            $status === 'inactive'
        ) {

            $stmt = $pdo->prepare("
                SELECT passenger_id

                FROM passengers

                WHERE user_id = ?

                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $passenger = $stmt->fetch();

            if (!$passenger) {
                failTransaction(
                    $pdo,
                    404,
                    'Passenger profile not found.'
                );
            }

            $stmt = $pdo->prepare("
                SELECT request_id

                FROM pickup_requests

                WHERE passenger_id = ?
                  AND request_status IN (
                      'pending',
                      'confirmed',
                      'picked_up'
                  )

                LIMIT 1

                FOR UPDATE
            ");

            $stmt->execute([
                $passenger['passenger_id']
            ]);

            if ($stmt->fetch()) {
                failTransaction(
                    $pdo,
                    409,
                    'Resolve active pickup requests before deactivating this passenger.'
                );
            }

        }


        // UPDATE ACCOUNT STATUS

        $stmt = $pdo->prepare("
            UPDATE users

            SET
                account_status = ?,
                updated_at = NOW()

            WHERE user_id = ?
        ");

        $stmt->execute([
            $status,
            $userId
        ]);


        // REVOKE REMEMBER TOKENS

        if ($status === 'inactive') {

            $stmt = $pdo->prepare("
                DELETE FROM remember_tokens

                WHERE user_id = ?
            ");

            $stmt->execute([$userId]);

        }


        // NOTIFICATION

        $statusLabel = $status === 'active'
            ? 'activated'
            : 'deactivated';

        create_notification(
            $userId,
            'Account Status Updated',
            'Your account has been ' .
            $statusLabel .
            '. Reason: ' .
            $reason,
            'account'
        );


        // ACTIVITY LOG

        log_activity(
            $adminId,
            'user_status_updated',
            'User #' .
            $userId .
            ' changed to ' .
            $status .
            '. Reason: ' .
            $reason
        );


        $pdo->commit();

        respond(
            200,
            'User account ' .
            $statusLabel .
            ' successfully.',
            [
                'user_id' => $userId,
                'account_status' => $status
            ]
        );

    }


    // ======================================
    // DELETE - PERMANENTLY DELETE USER
    // ======================================

    if ($method === 'DELETE') {

        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($input)) {
            respond(400, 'Invalid JSON request.');
        }


        // CSRF PROTECTION

        if (
            !is_string($input['csrf_token'] ?? null) ||
            !verify_csrf($input['csrf_token'])
        ) {
            respond(403, 'Invalid security token.');
        }


        // VALIDATE USER ID

        $userId = filter_var(
            $input['user_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$userId || $userId < 1) {
            respond(400, 'Invalid user ID.');
        }


        // VALIDATE DELETION REASON

        $reason = $input['reason'] ?? '';

        if (!is_string($reason)) {
            respond(422, 'Invalid deletion reason.');
        }

        $reason = trim($reason);

        if (
            $reason === '' ||
            strlen($reason) > 500
        ) {
            respond(
                422,
                'Provide a deletion reason of up to 500 bytes.'
            );
        }


        // PREVENT SELF-DELETION

        if ($userId === $adminId) {
            respond(
                403,
                'You cannot delete your own administrator account.'
            );
        }


        // START TRANSACTION

        $pdo->beginTransaction();


        // LOCK TARGET USER

        $stmt = $pdo->prepare("
            SELECT
                user_id,
                full_name,
                email,
                role

            FROM users

            WHERE user_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$userId]);

        $user = $stmt->fetch();

        if (!$user) {
            failTransaction(
                $pdo,
                404,
                'User not found.'
            );
        }


        // PROTECT ADMIN ACCOUNTS

        if ($user['role'] === 'admin') {
            failTransaction(
                $pdo,
                403,
                'Administrator accounts cannot be deleted.'
            );
        }


        // ==================================
        // DRIVER DELETION CHECKS
        // ==================================

        if ($user['role'] === 'driver') {

            $stmt = $pdo->prepare("
                SELECT driver_id

                FROM drivers

                WHERE user_id = ?

                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $driver = $stmt->fetch();

            if (!$driver) {
                failTransaction(
                    $pdo,
                    404,
                    'Driver profile not found.'
                );
            }

            $driverId = (int) $driver['driver_id'];


            // PRESERVE ALL DRIVER TRIP HISTORY

            $stmt = $pdo->prepare("
                SELECT trip_id

                FROM trips

                WHERE driver_id = ?

                LIMIT 1

                FOR UPDATE
            ");

            $stmt->execute([$driverId]);

            if ($stmt->fetch()) {
                failTransaction(
                    $pdo,
                    409,
                    'This driver cannot be deleted because trip records are linked to this account. Preserve the trip history and deactivate the account instead.'
                );
            }


            // DELETE DRIVER VERIFICATION RECORDS
            // Required because driver_id has no
            // ON DELETE CASCADE constraint.

            $stmt = $pdo->prepare("
                DELETE FROM driver_vehicle_verifications

                WHERE driver_id = ?
            ");

            $stmt->execute([$driverId]);

        }


        // ==================================
        // PASSENGER DELETION CHECKS
        // ==================================

        if ($user['role'] === 'passenger') {

            $stmt = $pdo->prepare("
                SELECT passenger_id

                FROM passengers

                WHERE user_id = ?

                FOR UPDATE
            ");

            $stmt->execute([$userId]);

            $passenger = $stmt->fetch();

            if (!$passenger) {
                failTransaction(
                    $pdo,
                    404,
                    'Passenger profile not found.'
                );
            }

            $passengerId = (int) $passenger['passenger_id'];


            // PRESERVE ALL PICKUP REQUEST HISTORY

            $stmt = $pdo->prepare("
                SELECT request_id

                FROM pickup_requests

                WHERE passenger_id = ?

                LIMIT 1

                FOR UPDATE
            ");

            $stmt->execute([$passengerId]);

            if ($stmt->fetch()) {
                failTransaction(
                    $pdo,
                    409,
                    'This passenger cannot be deleted because pickup request records are linked to this account. Preserve the pickup history and deactivate the account instead.'
                );
            }

        }


        // ==================================
        // PERMANENTLY DELETE USER
        // ==================================

        // Database cascade rules will remove:
        // - passenger profile
        // - driver profile
        // - API keys
        // - notifications
        // - remember tokens
        //
        // Activity logs use ON DELETE SET NULL.
        //
        // Driver verifications were deleted above.

        $stmt = $pdo->prepare("
            DELETE FROM users

            WHERE user_id = ?
              AND role IN ('passenger', 'driver')
        ");

        $stmt->execute([$userId]);

        if ($stmt->rowCount() !== 1) {
            failTransaction(
                $pdo,
                409,
                'Unable to delete this user account.'
            );
        }


        // ==================================
        // ADMIN ACTIVITY LOG
        // ==================================

        // Log the action under the administrator,
        // not under the deleted user.

        log_activity(
            $adminId,
            'user_permanently_deleted',
            'Permanently deleted user #' .
            $userId .
            ' (' .
            $user['full_name'] .
            ', ' .
            $user['email'] .
            ', role: ' .
            $user['role'] .
            '). Reason: ' .
            $reason
        );


        // COMMIT TRANSACTION

        $pdo->commit();

        respond(
            200,
            'User account permanently deleted.',
            [
                'user_id' => $userId,
                'role' => $user['role']
            ]
        );

    }


    // ======================================
    // METHOD NOT ALLOWED
    // ======================================

    header('Allow: GET, PATCH, DELETE');

    respond(405, 'Method not allowed.');


} catch (Throwable $exception) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    error_log(
        'User Management API: ' .
        $exception->getMessage()
    );

    respond(
        500,
        'Unable to process the user management request.'
    );

}
