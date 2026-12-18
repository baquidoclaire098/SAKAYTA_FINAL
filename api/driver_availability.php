
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');


// ==========================================
// JSON RESPONSE
// ==========================================

function jsonResponse(
    int $status,
    bool $success,
    string $message,
    array $data = []
): void {

    http_response_code($status);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}


// ==========================================
// CHECK AVAILABLE AUTHORIZED VEHICLE
// ==========================================

function hasAvailableAuthorizedVehicle(
    PDO $pdo,
    int $driverId,
    bool $lock = false
): bool {

    $sql = "
        SELECT dv.verification_id
        FROM driver_vehicle_verifications dv

        INNER JOIN vehicles v
            ON v.vehicle_id = dv.vehicle_id

        WHERE dv.driver_id = ?
          AND dv.verification_status = 'approved'
          AND v.vehicle_status = 'available'

        LIMIT 1
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([$driverId]);

    return (bool) $stmt->fetchColumn();
}


$pdo = null;

try {

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {

        jsonResponse(
            401,
            false,
            'Please log in first.'
        );

    }

    if ($user['role'] !== 'driver') {

        jsonResponse(
            403,
            false,
            'Access denied. Drivers only.'
        );

    }

    $pdo = db();

    $userId = (int) $user['user_id'];


    // ==========================================
    // GET DRIVER PROFILE
    // ==========================================

    $stmt = $pdo->prepare("
        SELECT
            d.driver_id,
            d.user_id,
            d.availability_status,
            d.license_expiry,
            u.account_status,
            u.role

        FROM drivers d

        INNER JOIN users u
            ON d.user_id = u.user_id

        WHERE d.user_id = ?

        LIMIT 1
    ");

    $stmt->execute([$userId]);

    $driver = $stmt->fetch();

    if (!$driver) {

        jsonResponse(
            404,
            false,
            'Driver profile not found.'
        );

    }


    // ==========================================
    // ACCOUNT STATUS VALIDATION
    // ==========================================

    if (
        $driver['account_status'] !== 'active' ||
        $driver['role'] !== 'driver'
    ) {

        jsonResponse(
            403,
            false,
            'Your driver account is not active.'
        );

    }


    // ==========================================
    // DRIVER VERIFICATION
    // ==========================================

    if (!is_driver_verified($userId)) {

        jsonResponse(
            403,
            false,
            'Your driver account does not have an approved vehicle authorization.'
        );

    }

    $driverId = (int) $driver['driver_id'];

    $method = $_SERVER['REQUEST_METHOD'];


    // ==========================================
    // GET: RETRIEVE AVAILABILITY
    // ==========================================

    if ($method === 'GET') {

        $licenseValid =
            !empty($driver['license_expiry']) &&
            $driver['license_expiry'] >= date('Y-m-d');

        $vehicleAvailable =
            hasAvailableAuthorizedVehicle(
                $pdo,
                $driverId
            );

        jsonResponse(
            200,
            true,
            'Driver availability retrieved successfully.',
            [
                'driver_id' => $driverId,

                'availability_status' =>
                    $driver['availability_status'],

                'license_valid' =>
                    $licenseValid,

                'driver_verified' =>
                    true,

                'authorized_vehicle_available' =>
                    $vehicleAvailable,

                'can_become_available' =>
                    $licenseValid && $vehicleAvailable
            ]
        );

    }


    // ==========================================
    // PATCH: UPDATE AVAILABILITY
    // ==========================================

    if ($method === 'PATCH') {

        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($input)) {

            jsonResponse(
                400,
                false,
                'Invalid request data.'
            );

        }


        // ======================================
        // CSRF PROTECTION
        // ======================================

        $csrfToken = $input['csrf_token'] ?? '';

        if (
            !is_string($csrfToken) ||
            !verify_csrf($csrfToken)
        ) {

            jsonResponse(
                403,
                false,
                'Invalid security token. Refresh the page.'
            );

        }


        // ======================================
        // VALIDATE AVAILABILITY STATUS
        // ======================================

        $availability =
            $input['availability_status'] ?? '';

        $allowedStatuses = [
            'available',
            'unavailable'
        ];

        if (
            !is_string($availability) ||
            !in_array(
                $availability,
                $allowedStatuses,
                true
            )
        ) {

            jsonResponse(
                422,
                false,
                'Invalid availability status.'
            );

        }


        // ======================================
        // START DATABASE TRANSACTION
        // ======================================

        $pdo->beginTransaction();


        // ======================================
        // LOCK AND RECHECK DRIVER RECORD
        // ======================================

        $stmt = $pdo->prepare("
            SELECT
                d.driver_id,
                d.availability_status,
                d.license_expiry,
                u.account_status,
                u.role

            FROM drivers d

            INNER JOIN users u
                ON d.user_id = u.user_id

            WHERE d.driver_id = ?
              AND d.user_id = ?

            FOR UPDATE
        ");

        $stmt->execute([
            $driverId,
            $userId
        ]);

        $currentDriver = $stmt->fetch();

        if (
            !$currentDriver ||
            $currentDriver['account_status'] !== 'active' ||
            $currentDriver['role'] !== 'driver'
        ) {

            $pdo->rollBack();

            jsonResponse(
                403,
                false,
                'Your driver account is not active.'
            );

        }


        // ======================================
        // RECHECK DRIVER VERIFICATION
        // ======================================

        $stmt = $pdo->prepare("
            SELECT dv.verification_id

            FROM driver_vehicle_verifications dv

            INNER JOIN vehicles v
                ON v.vehicle_id = dv.vehicle_id

            WHERE dv.driver_id = ?
              AND dv.verification_status = 'approved'

            LIMIT 1

            FOR UPDATE
        ");

        $stmt->execute([$driverId]);

        $driverVerified =
            (bool) $stmt->fetchColumn();

        if (!$driverVerified) {

            $pdo->rollBack();

            jsonResponse(
                403,
                false,
                'Your driver verification is no longer approved.'
            );

        }


        // ======================================
        // VALIDATE DRIVER'S LICENSE
        // ======================================

        $licenseValid =
            !empty($currentDriver['license_expiry']) &&
            $currentDriver['license_expiry'] >= date('Y-m-d');

        if (
            $availability === 'available' &&
            !$licenseValid
        ) {

            $pdo->rollBack();

            jsonResponse(
                422,
                false,
                'You cannot become available with an expired or missing driver license.'
            );

        }


        // ======================================
        // CHECK AUTHORIZED VEHICLE
        // ======================================

        $vehicleAvailable =
            hasAvailableAuthorizedVehicle(
                $pdo,
                $driverId,
                true
            );

        if (
            $availability === 'available' &&
            !$vehicleAvailable
        ) {

            $pdo->rollBack();

            jsonResponse(
                422,
                false,
                'You cannot become available because you do not have an available authorized vehicle.'
            );

        }


        // ======================================
        // CHECK IF STATUS IS ALREADY THE SAME
        // ======================================

        if (
            $currentDriver['availability_status']
            === $availability
        ) {

            $pdo->commit();

            jsonResponse(
                200,
                true,
                'Your availability is already up to date.',
                [
                    'driver_id' =>
                        $driverId,

                    'availability_status' =>
                        $availability,

                    'license_valid' =>
                        $licenseValid,

                    'driver_verified' =>
                        $driverVerified,

                    'authorized_vehicle_available' =>
                        $vehicleAvailable,

                    'can_become_available' =>
                        $licenseValid && $vehicleAvailable
                ]
            );

        }


        // ======================================
        // UPDATE DRIVER AVAILABILITY
        // ======================================

        $stmt = $pdo->prepare("
            UPDATE drivers

            SET availability_status = ?

            WHERE driver_id = ?
              AND user_id = ?
        ");

        $stmt->execute([
            $availability,
            $driverId,
            $userId
        ]);


        // ======================================
        // RECORD ACTIVITY LOG
        // ======================================

        log_activity(
            $userId,
            'driver_availability_updated',

            'Driver changed availability from ' .
            $currentDriver['availability_status'] .
            ' to ' .
            $availability . '.'
        );


        // ======================================
        // SAVE DATABASE CHANGES
        // ======================================

        $pdo->commit();


        // ======================================
        // SUCCESS RESPONSE
        // ======================================

        jsonResponse(
            200,
            true,
            'Availability status updated successfully.',
            [
                'driver_id' =>
                    $driverId,

                'availability_status' =>
                    $availability,

                'license_valid' =>
                    $licenseValid,

                'driver_verified' =>
                    $driverVerified,

                'authorized_vehicle_available' =>
                    $vehicleAvailable,

                'can_become_available' =>
                    $licenseValid && $vehicleAvailable
            ]
        );

    }


    // ==========================================
    // UNSUPPORTED REQUEST METHOD
    // ==========================================

    header('Allow: GET, PATCH');

    jsonResponse(
        405,
        false,
        'Method not allowed.'
    );


} catch (Throwable $error) {

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    error_log(
        'Driver Availability API Error: ' .
        $error->getMessage()
    );

    jsonResponse(
        500,
        false,
        'Unable to process your request. Please try again.'
    );

}
