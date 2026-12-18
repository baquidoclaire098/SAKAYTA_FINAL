
<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/storage.php';


// ==========================================
// RESPONSE HEADERS
// ==========================================

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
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
// TRANSACTION ERROR RESPONSE
// ==========================================

function transactionError(
    PDO $pdo,
    int $status,
    string $message
): void {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    jsonResponse($status, false, $message);

}


// ==========================================
// NORMALIZE VEHICLE INFORMATION
// ==========================================

function normalizePlate(string $value): string {

    return strtoupper(
        str_replace(
            [' ', '-'],
            '',
            trim($value)
        )
    );

}

function normalizeText(string $value): string {

    return strtolower(
        preg_replace(
            '/\s+/',
            ' ',
            trim($value)
        )
    );

}


// ==========================================
// CHECK PRIVATE DOCUMENT
// ==========================================

function verificationFileExists($fileName): bool {

    if (
        !is_string($fileName) ||
        $fileName !== basename($fileName) ||
        !preg_match(
            '/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|pdf)$/i',
            $fileName
        )
    ) {

        return false;

    }

    $directory = realpath(
        DRIVER_VERIFICATION_PATH
    );

    if ($directory === false) {

        return false;

    }

    $path = realpath(
        $directory .
        DIRECTORY_SEPARATOR .
        $fileName
    );

    if ($path === false) {

        return false;

    }

    $prefix = rtrim(
        $directory,
        DIRECTORY_SEPARATOR
    ) . DIRECTORY_SEPARATOR;

    $inside = DIRECTORY_SEPARATOR === '\\'
        ? str_starts_with(
            strtolower($path),
            strtolower($prefix)
        )
        : str_starts_with($path, $prefix);

    if (
        !$inside ||
        !is_file($path) ||
        !is_readable($path)
    ) {

        return false;

    }

    $size = filesize($path);

    if (
        $size === false ||
        $size <= 0 ||
        $size > MAX_VERIFICATION_FILE_SIZE
    ) {

        return false;

    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mime = $finfo->file($path);

    return in_array(
        $mime,
        [
            'image/jpeg',
            'image/png',
            'application/pdf'
        ],
        true
    );

}


// ==========================================
// ADMIN AUTHENTICATION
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

if ($user['role'] !== 'admin') {

    jsonResponse(
        403,
        false,
        'Administrator access is required.'
    );

}

$pdo = db();

$adminId = (int) $user['user_id'];


// ==========================================
// VERIFY ACTIVE ADMIN ACCOUNT
// ==========================================

$stmt = $pdo->prepare("
    SELECT user_id
    FROM users
    WHERE user_id = ?
      AND role = 'admin'
      AND account_status = 'active'
    LIMIT 1
");

$stmt->execute([$adminId]);

if (!$stmt->fetch()) {

    jsonResponse(
        403,
        false,
        'Administrator account is unavailable.'
    );

}

$method = $_SERVER['REQUEST_METHOD'];


// ==========================================
// GET - RETRIEVE APPLICATIONS
// ==========================================

if ($method === 'GET') {

    try {

        $status = $_GET['status'] ?? '';

        $allowedStatuses = [
            '',
            'pending',
            'approved',
            'rejected',
            'revoked'
        ];

        if (
            !is_string($status) ||
            !in_array(
                $status,
                $allowedStatuses,
                true
            )
        ) {

            jsonResponse(
                400,
                false,
                'Invalid verification status.'
            );

        }

        $sql = "
            SELECT
                dv.verification_id,
                dv.driver_id,
                dv.vehicle_id,
                dv.submitted_vehicle_type,
                dv.submitted_plate_number,
                dv.submitted_unit_number,
                dv.submitted_operator,
                dv.verification_status,
                dv.admin_remarks,
                dv.submitted_at,
                dv.reviewed_at,

                u.full_name,
                u.email,
                u.phone_number,
                u.account_status,

                d.license_expiry,

                reviewer.full_name
                    AS reviewed_by_name

            FROM driver_vehicle_verifications dv

            INNER JOIN drivers d
                ON dv.driver_id = d.driver_id

            INNER JOIN users u
                ON d.user_id = u.user_id

            LEFT JOIN users reviewer
                ON dv.reviewed_by = reviewer.user_id

            WHERE 1 = 1
        ";

        $params = [];

        if ($status !== '') {

            $sql .= "
                AND dv.verification_status = ?
            ";

            $params[] = $status;

        }

        if (isset($_GET['id'])) {

            $verificationId = filter_input(
                INPUT_GET,
                'id',
                FILTER_VALIDATE_INT
            );

            if (
                !$verificationId ||
                $verificationId < 1
            ) {

                jsonResponse(
                    400,
                    false,
                    'Invalid verification ID.'
                );

            }

            $sql .= "
                AND dv.verification_id = ?
            ";

            $params[] = $verificationId;

        }

        $sql .= "
            ORDER BY
                CASE
                    WHEN dv.verification_status = 'pending'
                        THEN 0
                    ELSE 1
                END,
                dv.submitted_at DESC,
                dv.verification_id DESC
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

        $applications = $stmt->fetchAll();

        if (
            isset($_GET['id']) &&
            empty($applications)
        ) {

            jsonResponse(
                404,
                false,
                'Application not found.'
            );

        }

        jsonResponse(
            200,
            true,
            'Applications retrieved successfully.',
            $applications
        );

    } catch (Throwable $exception) {

        error_log(
            'SAKAYTA verification retrieval failed: ' .
            $exception->getMessage()
        );

        jsonResponse(
            500,
            false,
            'Unable to retrieve applications.'
        );

    }

}


// ==========================================
// PATCH - UPDATE VERIFICATION STATUS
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
            'Invalid JSON request.'
        );

    }


    // CSRF PROTECTION

    $csrfToken = $input['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !verify_csrf($csrfToken)
    ) {

        jsonResponse(
            403,
            false,
            'Invalid security token.'
        );

    }


    // VALIDATE REQUEST DATA

    $verificationId = filter_var(
        $input['verification_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = $input['action'] ?? '';

    $remarks = $input['admin_remarks'] ?? '';

    if (
        !$verificationId ||
        $verificationId < 1
    ) {

        jsonResponse(
            400,
            false,
            'Invalid verification ID.'
        );

    }

    if (
        !is_string($action) ||
        !in_array(
            $action,
            ['approve', 'reject', 'revoke'],
            true
        )
    ) {

        jsonResponse(
            400,
            false,
            'Invalid verification action.'
        );

    }

    if (!is_string($remarks)) {

        jsonResponse(
            400,
            false,
            'Invalid administrator remarks.'
        );

    }

    $remarks = trim($remarks);

    if (strlen($remarks) > 1000) {

        jsonResponse(
            422,
            false,
            'Remarks must not exceed 1000 bytes.'
        );

    }

    if (
        in_array(
            $action,
            ['reject', 'revoke'],
            true
        ) &&
        $remarks === ''
    ) {

        jsonResponse(
            422,
            false,
            'Please provide a reason.'
        );

    }


    // APPROVAL REQUIREMENTS

    $vehicleId = null;

    if ($action === 'approve') {

        $vehicleId = filter_var(
            $input['vehicle_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$vehicleId || $vehicleId < 1) {

            jsonResponse(
                422,
                false,
                'Please select a registered vehicle.'
            );

        }

        $checklist = $input['checklist'] ?? [];

        if (
            !is_array($checklist) ||
            ($checklist['license_verified'] ?? false)
                !== true ||
            ($checklist['vehicle_verified'] ?? false)
                !== true ||
            ($checklist['authorization_verified'] ?? false)
                !== true
        ) {

            jsonResponse(
                422,
                false,
                'Complete all verification checklist items.'
            );

        }

    }


    // ======================================
    // START DATABASE TRANSACTION
    // ======================================

    try {

        $pdo->beginTransaction();


        // FIND APPLICATION OWNER

        $stmt = $pdo->prepare("
            SELECT driver_id
            FROM driver_vehicle_verifications
            WHERE verification_id = ?
            LIMIT 1
        ");

        $stmt->execute([$verificationId]);

        $owner = $stmt->fetch();

        if (!$owner) {

            transactionError(
                $pdo,
                404,
                'Application not found.'
            );

        }

        $driverId = (int) $owner['driver_id'];


        // LOCK DRIVER AND USER RECORDS

        $stmt = $pdo->prepare("
            SELECT
                d.driver_id,
                d.user_id,
                d.license_number,
                d.license_expiry,
                d.availability_status,

                u.full_name,
                u.role,
                u.account_status

            FROM drivers d

            INNER JOIN users u
                ON d.user_id = u.user_id

            WHERE d.driver_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$driverId]);

        $driver = $stmt->fetch();

        if (
            !$driver ||
            $driver['role'] !== 'driver'
        ) {

            transactionError(
                $pdo,
                404,
                'Driver account not found.'
            );

        }

        $driverUserId = (int) $driver['user_id'];


        // LOCK VERIFICATION RECORD

        $stmt = $pdo->prepare("
            SELECT *
            FROM driver_vehicle_verifications
            WHERE verification_id = ?
              AND driver_id = ?
            FOR UPDATE
        ");

        $stmt->execute([
            $verificationId,
            $driverId
        ]);

        $application = $stmt->fetch();

        if (!$application) {

            transactionError(
                $pdo,
                404,
                'Application not found.'
            );

        }

        $currentStatus =
            $application['verification_status'];


        // ==================================
        // APPROVE APPLICATION
        // ==================================

        if ($action === 'approve') {

            if ($currentStatus !== 'pending') {

                transactionError(
                    $pdo,
                    409,
                    'Only pending applications can be approved.'
                );

            }


            // PREVENT REACTIVATION OF
            // ADMINISTRATIVELY DISABLED ACCOUNTS

            if (!in_array(
                $driver['account_status'],
                ['pending', 'active'],
                true
            )) {

                transactionError(
                    $pdo,
                    409,
                    'This driver account is inactive.'
                );

            }


            // VALIDATE DRIVER LICENSE

            if (
                empty($driver['license_number']) ||
                empty($driver['license_expiry']) ||
                $driver['license_expiry'] < date('Y-m-d')
            ) {

                transactionError(
                    $pdo,
                    422,
                    'The driver license is expired or invalid.'
                );

            }


            // VALIDATE SUPPORTING DOCUMENTS

            if (
                !verificationFileExists(
                    $application['license_document']
                ) ||
                !verificationFileExists(
                    $application['authorization_document']
                )
            ) {

                transactionError(
                    $pdo,
                    422,
                    'Required supporting documents are unavailable.'
                );

            }


            // LOCK REGISTERED VEHICLE

            $stmt = $pdo->prepare("
                SELECT
                    v.vehicle_id,
                    v.vehicle_name,
                    v.plate_number,
                    v.unit_number,
                    v.operator_name,
                    v.vehicle_status,
                    vt.type_name

                FROM vehicles v

                INNER JOIN vehicle_types vt
                    ON v.type_id = vt.type_id

                WHERE v.vehicle_id = ?

                FOR UPDATE
            ");

            $stmt->execute([$vehicleId]);

            $vehicle = $stmt->fetch();

            if (!$vehicle) {

                transactionError(
                    $pdo,
                    404,
                    'Registered vehicle not found.'
                );

            }


            // MATCH PLATE NUMBER

            if (
                normalizePlate(
                    $vehicle['plate_number']
                ) !== normalizePlate(
                    $application['submitted_plate_number']
                )
            ) {

                transactionError(
                    $pdo,
                    422,
                    'Vehicle plate number does not match.'
                );

            }


            // MATCH VEHICLE TYPE

            if (
                normalizeText(
                    $vehicle['type_name']
                ) !== normalizeText(
                    $application['submitted_vehicle_type']
                )
            ) {

                transactionError(
                    $pdo,
                    422,
                    'Vehicle type does not match.'
                );

            }


            // MATCH UNIT NUMBER IF SUBMITTED

            if (
                !empty(
                    $application['submitted_unit_number']
                ) &&
                normalizeText(
                    (string) $vehicle['unit_number']
                ) !== normalizeText(
                    $application['submitted_unit_number']
                )
            ) {

                transactionError(
                    $pdo,
                    422,
                    'Vehicle unit number does not match.'
                );

            }


            // MATCH OPERATOR

            if (
                empty($vehicle['operator_name']) ||
                normalizeText(
                    $vehicle['operator_name']
                ) !== normalizeText(
                    $application['submitted_operator']
                )
            ) {

                transactionError(
                    $pdo,
                    422,
                    'Vehicle operator does not match.'
                );

            }


            // PREVENT DUPLICATE AUTHORIZATION

            $stmt = $pdo->prepare("
                SELECT verification_id

                FROM driver_vehicle_verifications

                WHERE driver_id = ?
                  AND vehicle_id = ?
                  AND verification_status = 'approved'
                  AND verification_id <> ?

                LIMIT 1

                FOR UPDATE
            ");

            $stmt->execute([
                $driverId,
                $vehicleId,
                $verificationId
            ]);

            if ($stmt->fetch()) {

                transactionError(
                    $pdo,
                    409,
                    'Driver is already authorized for this vehicle.'
                );

            }


            // UPDATE VERIFICATION STATUS

            $stmt = $pdo->prepare("
                UPDATE driver_vehicle_verifications

                SET
                    vehicle_id = ?,
                    verification_status = 'approved',
                    admin_remarks = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()

                WHERE verification_id = ?
            ");

            $stmt->execute([
                $vehicleId,
                $remarks !== '' ? $remarks : null,
                $adminId,
                $verificationId
            ]);


            // ACTIVATE DRIVER ACCOUNT

            $stmt = $pdo->prepare("
                UPDATE users

                SET
                    account_status = 'active',
                    updated_at = NOW()

                WHERE user_id = ?
            ");

            $stmt->execute([
                $driverUserId
            ]);


            // NEWLY ACTIVATED DRIVERS START
            // AS UNAVAILABLE

            if (
                $driver['account_status'] === 'pending'
            ) {

                $stmt = $pdo->prepare("
                    UPDATE drivers

                    SET availability_status = 'unavailable'

                    WHERE driver_id = ?
                ");

                $stmt->execute([
                    $driverId
                ]);

            }


            // NOTIFY DRIVER

            create_notification(

                $driverUserId,

                'Driver Application Approved',

                'Your driver application has been approved. ' .
                'You are authorized to operate vehicle ' .
                $vehicle['plate_number'] .
                '. You may now access your driver account.',

                'account'

            );


            // ACTIVITY LOG

            log_activity(

                $adminId,

                'driver_verification_approved',

                'Approved verification #' .
                $verificationId .
                ' for driver #' .
                $driverId .
                ' and vehicle #' .
                $vehicleId

            );

            $newStatus = 'approved';

            $message =
                'Driver application approved successfully.';

        }


        // ==================================
        // REJECT APPLICATION
        // ==================================

        elseif ($action === 'reject') {

            if ($currentStatus !== 'pending') {

                transactionError(
                    $pdo,
                    409,
                    'Only pending applications can be rejected.'
                );

            }

            $stmt = $pdo->prepare("
                UPDATE driver_vehicle_verifications

                SET
                    verification_status = 'rejected',
                    admin_remarks = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()

                WHERE verification_id = ?
            ");

            $stmt->execute([
                $remarks,
                $adminId,
                $verificationId
            ]);


            // CHECK OTHER APPROVED AUTHORIZATIONS

            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM driver_vehicle_verifications

                WHERE driver_id = ?
                  AND verification_status = 'approved'
            ");

            $stmt->execute([$driverId]);

            $approvedCount =
                (int) $stmt->fetchColumn();

            if ($approvedCount === 0) {

                $stmt = $pdo->prepare("
                    UPDATE drivers

                    SET availability_status = 'unavailable'

                    WHERE driver_id = ?
                ");

                $stmt->execute([$driverId]);

                if (
                    $driver['account_status'] === 'active'
                ) {

                    $stmt = $pdo->prepare("
                        UPDATE users

                        SET
                            account_status = 'pending',
                            updated_at = NOW()

                        WHERE user_id = ?
                    ");

                    $stmt->execute([
                        $driverUserId
                    ]);

                }

                $stmt = $pdo->prepare("
                    DELETE FROM remember_tokens
                    WHERE user_id = ?
                ");

                $stmt->execute([
                    $driverUserId
                ]);

            }


            // NOTIFY DRIVER

            create_notification(

                $driverUserId,

                'Driver Application Rejected',

                'Your driver application was rejected. ' .
                'Reason: ' . $remarks,

                'account'

            );


            // ACTIVITY LOG

            log_activity(

                $adminId,

                'driver_verification_rejected',

                'Rejected verification #' .
                $verificationId .
                ' for driver #' .
                $driverId

            );

            $newStatus = 'rejected';

            $message =
                'Driver application rejected successfully.';

        }


        // ==================================
        // REVOKE AUTHORIZATION
        // ==================================

        elseif ($action === 'revoke') {

            if ($currentStatus !== 'approved') {

                transactionError(
                    $pdo,
                    409,
                    'Only approved authorizations can be revoked.'
                );

            }

            $authorizedVehicleId =
                (int) $application['vehicle_id'];


            // CHECK ACTIVE TRIPS
            // Prevent revocation while the driver
            // has an unfinished assigned trip.

            $stmt = $pdo->prepare("
                SELECT trip_id

                FROM trips

                WHERE driver_id = ?
                  AND vehicle_id = ?
                  AND trip_status IN (
                      'scheduled',
                      'boarding',
                      'departed'
                  )

                LIMIT 1

                FOR UPDATE
            ");

            $stmt->execute([
                $driverId,
                $authorizedVehicleId
            ]);

            if ($stmt->fetch()) {

                transactionError(
                    $pdo,
                    409,
                    'Resolve the assigned active trips before revoking authorization.'
                );

            }


            // REVOKE AUTHORIZATION

            $stmt = $pdo->prepare("
                UPDATE driver_vehicle_verifications

                SET
                    verification_status = 'revoked',
                    admin_remarks = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()

                WHERE verification_id = ?
            ");

            $stmt->execute([
                $remarks,
                $adminId,
                $verificationId
            ]);


            // CHECK REMAINING AUTHORIZATIONS

            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM driver_vehicle_verifications

                WHERE driver_id = ?
                  AND verification_status = 'approved'
            ");

            $stmt->execute([$driverId]);

            $remainingAuthorizations =
                (int) $stmt->fetchColumn();


            // CHECK AVAILABLE AUTHORIZED VEHICLES

            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM driver_vehicle_verifications dv

                INNER JOIN vehicles v
                    ON dv.vehicle_id = v.vehicle_id

                WHERE dv.driver_id = ?
                  AND dv.verification_status = 'approved'
                  AND v.vehicle_status = 'available'
            ");

            $stmt->execute([$driverId]);

            $availableVehicles =
                (int) $stmt->fetchColumn();


            // DISABLE DRIVER AVAILABILITY
            // IF NO AVAILABLE AUTHORIZED VEHICLE

            if ($availableVehicles === 0) {

                $stmt = $pdo->prepare("
                    UPDATE drivers

                    SET availability_status = 'unavailable'

                    WHERE driver_id = ?
                ");

                $stmt->execute([
                    $driverId
                ]);

            }


            // RESTRICT ACCOUNT IF NO OTHER
            // APPROVED AUTHORIZATION EXISTS

            if ($remainingAuthorizations === 0) {

                $stmt = $pdo->prepare("
                    UPDATE users

                    SET
                        account_status = 'pending',
                        updated_at = NOW()

                    WHERE user_id = ?
                      AND account_status = 'active'
                ");

                $stmt->execute([
                    $driverUserId
                ]);

                $stmt = $pdo->prepare("
                    DELETE FROM remember_tokens
                    WHERE user_id = ?
                ");

                $stmt->execute([
                    $driverUserId
                ]);

            }


            // NOTIFY DRIVER

            create_notification(

                $driverUserId,

                'Vehicle Authorization Revoked',

                'Your vehicle authorization has been revoked. ' .
                'Reason: ' . $remarks,

                'account'

            );


            // ACTIVITY LOG

            log_activity(

                $adminId,

                'driver_verification_revoked',

                'Revoked verification #' .
                $verificationId .
                ' for driver #' .
                $driverId

            );

            $newStatus = 'revoked';

            $message =
                'Vehicle authorization revoked successfully.';

        }


        // ==================================
        // COMMIT TRANSACTION
        // ==================================

        $pdo->commit();

        jsonResponse(

            200,

            true,

            $message,

            [
                'verification_id' => $verificationId,
                'driver_id' => $driverId,
                'verification_status' => $newStatus
            ]

        );

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        error_log(
            'SAKAYTA verification update failed: ' .
            $exception->getMessage()
        );

        jsonResponse(
            500,
            false,
            'Unable to process the verification request.'
        );

    }

}


// ==========================================
// METHOD NOT ALLOWED
// ==========================================

header('Allow: GET, PATCH');

jsonResponse(
    405,
    false,
    'Method not allowed.'
);
