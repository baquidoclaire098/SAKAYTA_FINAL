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
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}


// ==========================================
// GET PROFILE INFORMATION
// ==========================================

function getProfile(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("
        SELECT
            u.user_id,
            u.full_name,
            u.email,
            u.phone_number,
            u.role,
            u.account_status,
            u.profile_image,
            u.created_at,
            p.address

        FROM users u

        LEFT JOIN passengers p
            ON u.user_id = p.user_id

        WHERE u.user_id = ?

        LIMIT 1
    ");

    $stmt->execute([$userId]);

    $profile = $stmt->fetch();

    if (!$profile) {
        jsonResponse(404, false, 'Profile not found.');
    }

    $profile['profile_image_url'] = null;

    $imageName = $profile['profile_image'] ?? '';

    if (
        is_string($imageName) &&
        preg_match(
            '/^[a-f0-9]{32}\.(jpg|png|webp)$/D',
            $imageName
        )
    ) {

        $imagePath =
            __DIR__ . '/../uploads/profiles/' . $imageName;

        if (
            is_file($imagePath) &&
            !is_link($imagePath)
        ) {

            $profile['profile_image_url'] =
                BASE_URL .
                'uploads/profiles/' .
                rawurlencode($imageName);

        }

    }

    return $profile;
}


// ==========================================
// DELETE STORED PROFILE IMAGE
// ==========================================

function deleteProfileImage(?string $imageName): void
{
    if (empty($imageName)) {
        return;
    }

    if (!preg_match(
        '/^[a-f0-9]{32}\.(jpg|png|webp)$/D',
        $imageName
    )) {
        return;
    }

    $filePath =
        __DIR__ . '/../uploads/profiles/' . $imageName;

    if (
        is_file($filePath) &&
        !is_link($filePath)
    ) {

        if (!@unlink($filePath)) {

            error_log(
                'Unable to delete profile image: ' .
                $imageName
            );

        }

    }
}


// ==========================================
// VALIDATE CSRF TOKEN
// ==========================================

function validateProfileCsrf(array $input): void
{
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
}


// ==========================================
// GET AND VERIFY USER ACCOUNT
// ==========================================

function getProfileAccount(
    PDO $pdo,
    int $userId,
    bool $lock = false
): array {

    $sql = "
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status,
            password_hash,
            profile_image

        FROM users

        WHERE user_id = ?

        LIMIT 1
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([$userId]);

    $account = $stmt->fetch();

    if (
        !$account ||
        $account['account_status'] !== 'active'
    ) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        jsonResponse(
            403,
            false,
            'Your account is not active.'
        );

    }

    if (!in_array(
        $account['role'],
        ['passenger', 'driver', 'admin'],
        true
    )) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        jsonResponse(
            403,
            false,
            'Access denied.'
        );

    }

    if (
        $account['role'] === 'driver' &&
        !is_driver_verified($userId)
    ) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        jsonResponse(
            403,
            false,
            'Your driver account is not verified.'
        );

    }

    return $account;
}


// ==========================================
// READ JSON REQUEST
// ==========================================

function readProfileJson(): array
{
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

    return $input;
}


// ==========================================
// MAIN API PROCESS
// ==========================================

$pdo = null;

$newUploadedImage = null;

try {

    // ======================================
    // AUTHENTICATION
    // ======================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {

        jsonResponse(
            401,
            false,
            'Authentication required.'
        );

    }

    $pdo = db();

    $userId = (int) $user['user_id'];

    $account = getProfileAccount(
        $pdo,
        $userId
    );

    $method = $_SERVER['REQUEST_METHOD'];


    // ==========================================
    // GET - RETRIEVE PROFILE
    // ==========================================

    if ($method === 'GET') {

        jsonResponse(
            200,
            true,
            'Profile retrieved successfully.',
            [
                'profile' => getProfile(
                    $pdo,
                    $userId
                )
            ]
        );

    }


    // ==========================================
    // PATCH - UPDATE PROFILE OR PASSWORD
    // ==========================================

    if ($method === 'PATCH') {

        $input = readProfileJson();

        validateProfileCsrf($input);

        $action = $input['action'] ?? '';


        // ======================================
        // UPDATE PERSONAL INFORMATION
        // ======================================

        if ($action === 'update_profile') {

            $fields = [
                'full_name',
                'email',
                'phone_number',
                'address'
            ];

            foreach ($fields as $field) {

                if (
                    array_key_exists($field, $input) &&
                    !is_string($input[$field])
                ) {

                    jsonResponse(
                        400,
                        false,
                        'Invalid profile information.'
                    );

                }

            }

            $fullName = trim(
                $input['full_name'] ?? ''
            );

            $email = trim(
                $input['email'] ?? ''
            );

            $phoneNumber = trim(
                $input['phone_number'] ?? ''
            );

            $address = trim(
                $input['address'] ?? ''
            );


            // VALIDATE FULL NAME

            if (
                $fullName === '' ||
                strlen($fullName) > 150 ||
                str_contains($fullName, "\0")
            ) {

                jsonResponse(
                    400,
                    false,
                    'Enter a valid full name.'
                );

            }


            // VALIDATE EMAIL

            if (
                !filter_var(
                    $email,
                    FILTER_VALIDATE_EMAIL
                ) ||
                strlen($email) > 150
            ) {

                jsonResponse(
                    400,
                    false,
                    'Enter a valid email address.'
                );

            }


            // VALIDATE PHONE NUMBER

            if (!preg_match(
                '/^09[0-9]{9}$/D',
                $phoneNumber
            )) {

                jsonResponse(
                    400,
                    false,
                    'Enter a valid 11-digit mobile number.'
                );

            }


            // VALIDATE ADDRESS

            if (
                strlen($address) > 255 ||
                str_contains($address, "\0")
            ) {

                jsonResponse(
                    400,
                    false,
                    'Enter a valid address not exceeding 255 bytes.'
                );

            }


            // START TRANSACTION

            $pdo->beginTransaction();


            // LOCK AND RECHECK ACCOUNT

            $lockedAccount = getProfileAccount(
                $pdo,
                $userId,
                true
            );


            // CHECK DUPLICATE EMAIL

            $stmt = $pdo->prepare("
                SELECT user_id

                FROM users

                WHERE email = ?

                  AND user_id != ?

                LIMIT 1
            ");

            $stmt->execute([
                $email,
                $userId
            ]);

            if ($stmt->fetch()) {

                $pdo->rollBack();

                jsonResponse(
                    409,
                    false,
                    'Email address is already registered.'
                );

            }


            // UPDATE USERS TABLE

            $stmt = $pdo->prepare("
                UPDATE users

                SET
                    full_name = ?,
                    email = ?,
                    phone_number = ?,
                    updated_at = NOW()

                WHERE user_id = ?
            ");

            $stmt->execute([
                $fullName,
                $email,
                $phoneNumber,
                $userId
            ]);


            // UPDATE PASSENGER ADDRESS

            if ($lockedAccount['role'] === 'passenger') {

                $stmt = $pdo->prepare("
                    UPDATE passengers

                    SET address = ?

                    WHERE user_id = ?
                ");

                $stmt->execute([
                    $address === '' ? null : $address,
                    $userId
                ]);

            }


            // RECORD ACTIVITY

            log_activity(
                $userId,
                'profile_updated',
                'User updated personal information.'
            );


            // SAVE CHANGES

            $pdo->commit();


            // UPDATE SESSION INFORMATION

            $_SESSION['user']['full_name'] = $fullName;

            $_SESSION['user']['email'] = $email;


            // SUCCESS RESPONSE

            jsonResponse(
                200,
                true,
                'Profile updated successfully.',
                [
                    'profile' => getProfile(
                        $pdo,
                        $userId
                    )
                ]
            );

        }


        // ======================================
        // CHANGE PASSWORD
        // ======================================

        if ($action === 'change_password') {

            $currentPassword =
                $input['current_password'] ?? '';

            $newPassword =
                $input['new_password'] ?? '';

            $confirmPassword =
                $input['confirm_password'] ?? '';


            // VALIDATE PASSWORD TYPES

            if (
                !is_string($currentPassword) ||
                !is_string($newPassword) ||
                !is_string($confirmPassword)
            ) {

                jsonResponse(
                    400,
                    false,
                    'Invalid password data.'
                );

            }


            // CHECK REQUIRED FIELDS

            if (
                $currentPassword === '' ||
                $newPassword === '' ||
                $confirmPassword === ''
            ) {

                jsonResponse(
                    400,
                    false,
                    'Complete all password fields.'
                );

            }


            // VALIDATE CURRENT PASSWORD INPUT

            if (
                strlen($currentPassword) > 72 ||
                str_contains($currentPassword, "\0")
            ) {

                jsonResponse(
                    400,
                    false,
                    'Invalid current password.'
                );

            }


            // VALIDATE NEW PASSWORD

            if (
                strlen($newPassword) < 8 ||
                strlen($newPassword) > 72 ||
                str_contains($newPassword, "\0")
            ) {

                jsonResponse(
                    400,
                    false,
                    'Password must contain 8 to 72 bytes and no null characters.'
                );

            }


            // CONFIRM PASSWORD

            if ($newPassword !== $confirmPassword) {

                jsonResponse(
                    400,
                    false,
                    'New passwords do not match.'
                );

            }


            // START TRANSACTION

            $pdo->beginTransaction();


            // LOCK AND RECHECK ACCOUNT

            $lockedAccount = getProfileAccount(
                $pdo,
                $userId,
                true
            );


            // VERIFY CURRENT PASSWORD

            if (!password_verify(
                $currentPassword,
                $lockedAccount['password_hash']
            )) {

                $pdo->rollBack();

                jsonResponse(
                    400,
                    false,
                    'Current password is incorrect.'
                );

            }


            // PREVENT REUSING CURRENT PASSWORD

            if (password_verify(
                $newPassword,
                $lockedAccount['password_hash']
            )) {

                $pdo->rollBack();

                jsonResponse(
                    400,
                    false,
                    'New password must be different from your current password.'
                );

            }


            // HASH NEW PASSWORD

            $passwordHash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );


            // UPDATE PASSWORD

            $stmt = $pdo->prepare("
                UPDATE users

                SET
                    password_hash = ?,
                    updated_at = NOW()

                WHERE user_id = ?

                  AND password_hash = ?
            ");

            $stmt->execute([
                $passwordHash,
                $userId,
                $lockedAccount['password_hash']
            ]);

            if ($stmt->rowCount() !== 1) {

                $pdo->rollBack();

                jsonResponse(
                    409,
                    false,
                    'Password has changed. Refresh and try again.'
                );

            }


            // REVOKE REMEMBER ME TOKENS

            $stmt = $pdo->prepare("
                DELETE FROM remember_tokens

                WHERE user_id = ?
            ");

            $stmt->execute([$userId]);


            // RECORD ACTIVITY

            log_activity(
                $userId,
                'password_changed',
                'User changed account password.'
            );


            // CREATE SECURITY NOTIFICATION

            create_notification(
                $userId,
                'Password Changed',
                'Your account password was successfully updated.',
                'account'
            );


            // SAVE CHANGES

            $pdo->commit();


            // REMOVE REMEMBER ME COOKIE

            setcookie(
                'sakayta_remember',
                '',
                cookie_options(time() - 3600)
            );

            unset($_COOKIE['sakayta_remember']);


            // REGENERATE SESSION ID

            session_regenerate_id(true);


            // SUCCESS RESPONSE

            jsonResponse(
                200,
                true,
                'Password updated successfully.'
            );

        }


        // INVALID PATCH ACTION

        jsonResponse(
            400,
            false,
            'Invalid profile action.'
        );

    }


    // ==========================================
    // POST - UPLOAD PROFILE PICTURE
    // ==========================================

    if ($method === 'POST') {

        validateProfileCsrf($_POST);

        $action = $_POST['action'] ?? '';

        if ($action !== 'upload_photo') {

            jsonResponse(
                400,
                false,
                'Invalid upload action.'
            );

        }


        // CHECK UPLOADED FILE

        if (
            !isset($_FILES['profile_image']) ||
            !is_array($_FILES['profile_image'])
        ) {

            jsonResponse(
                400,
                false,
                'Please select a profile picture.'
            );

        }

        $file = $_FILES['profile_image'];

        if (
            !isset($file['error']) ||
            $file['error'] !== UPLOAD_ERR_OK ||
            !is_string($file['tmp_name'] ?? null)
        ) {

            jsonResponse(
                400,
                false,
                'Unable to upload the selected image.'
            );

        }


        // VERIFY ACTUAL UPLOADED FILE

        if (!is_uploaded_file($file['tmp_name'])) {

            jsonResponse(
                400,
                false,
                'Invalid uploaded file.'
            );

        }


        // MAXIMUM FILE SIZE: 2 MB

        $maxFileSize = 2 * 1024 * 1024;

        $actualSize = filesize(
            $file['tmp_name']
        );

        if (
            $actualSize === false ||
            $actualSize <= 0 ||
            $actualSize > $maxFileSize
        ) {

            jsonResponse(
                400,
                false,
                'Profile picture must not exceed 2 MB.'
            );

        }


        // VALIDATE ACTUAL MIME TYPE

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        $finfo = new finfo(
            FILEINFO_MIME_TYPE
        );

        $mimeType = $finfo->file(
            $file['tmp_name']
        );

        if (
            !is_string($mimeType) ||
            !isset($allowedTypes[$mimeType])
        ) {

            jsonResponse(
                400,
                false,
                'Only JPG, PNG and WEBP images are allowed.'
            );

        }


        // VALIDATE IMAGE DIMENSIONS

        $imageInfo = @getimagesize(
            $file['tmp_name']
        );

        if (
            $imageInfo === false ||
            ($imageInfo['mime'] ?? '') !== $mimeType ||
            $imageInfo[0] < 1 ||
            $imageInfo[1] < 1 ||
            $imageInfo[0] > 4096 ||
            $imageInfo[1] > 4096
        ) {

            jsonResponse(
                400,
                false,
                'Invalid image or image dimensions exceed 4096 pixels.'
            );

        }


        // UPLOAD DIRECTORY

        $uploadDir =
            __DIR__ . '/../uploads/profiles/';

        if (
            !is_dir($uploadDir) ||
            !is_writable($uploadDir)
        ) {

            jsonResponse(
                500,
                false,
                'Profile upload directory is unavailable.'
            );

        }


        // REQUIRE UPLOAD SECURITY CONFIGURATION

        if (!is_file($uploadDir . '.htaccess')) {

            jsonResponse(
                500,
                false,
                'Profile upload security is not configured.'
            );

        }


        // GENERATE SECURE RANDOM FILE NAME

        $extension = $allowedTypes[$mimeType];

        $fileName =
            bin2hex(random_bytes(16)) .
            '.' .
            $extension;

        $filePath = $uploadDir . $fileName;


        // START TRANSACTION

        $pdo->beginTransaction();


        // LOCK AND RECHECK ACCOUNT

        $lockedAccount = getProfileAccount(
            $pdo,
            $userId,
            true
        );

        $oldImage =
            $lockedAccount['profile_image'] ?? null;


        // MOVE UPLOADED FILE

        if (!move_uploaded_file(
            $file['tmp_name'],
            $filePath
        )) {

            $pdo->rollBack();

            jsonResponse(
                500,
                false,
                'Unable to save profile picture.'
            );

        }

        $newUploadedImage = $fileName;


        // UPDATE PROFILE IMAGE

        $stmt = $pdo->prepare("
            UPDATE users

            SET
                profile_image = ?,
                updated_at = NOW()

            WHERE user_id = ?
        ");

        $stmt->execute([
            $fileName,
            $userId
        ]);


        // RECORD ACTIVITY

        log_activity(
            $userId,
            'profile_photo_updated',
            'User updated profile picture.'
        );


        // SAVE CHANGES

        $pdo->commit();

        $newUploadedImage = null;


        // DELETE PREVIOUS PROFILE PICTURE

        deleteProfileImage(
            is_string($oldImage)
                ? $oldImage
                : null
        );


        // SUCCESS RESPONSE

        jsonResponse(
            200,
            true,
            'Profile picture updated successfully.',
            [
                'profile' => getProfile(
                    $pdo,
                    $userId
                )
            ]
        );

    }


    // ==========================================
    // DELETE - REMOVE PROFILE PICTURE
    // ==========================================

    if ($method === 'DELETE') {

        $input = readProfileJson();

        validateProfileCsrf($input);

        if (($input['action'] ?? '') !== 'remove_photo') {

            jsonResponse(
                400,
                false,
                'Invalid delete action.'
            );

        }


        // START TRANSACTION

        $pdo->beginTransaction();


        // LOCK AND RECHECK ACCOUNT

        $lockedAccount = getProfileAccount(
            $pdo,
            $userId,
            true
        );

        $oldImage =
            $lockedAccount['profile_image'] ?? null;


        // REMOVE IMAGE FROM DATABASE

        $stmt = $pdo->prepare("
            UPDATE users

            SET
                profile_image = NULL,
                updated_at = NOW()

            WHERE user_id = ?
        ");

        $stmt->execute([$userId]);


        // RECORD ACTIVITY

        log_activity(
            $userId,
            'profile_photo_removed',
            'User removed profile picture.'
        );


        // SAVE CHANGES

        $pdo->commit();


        // DELETE STORED IMAGE

        deleteProfileImage(
            is_string($oldImage)
                ? $oldImage
                : null
        );


        // SUCCESS RESPONSE

        jsonResponse(
            200,
            true,
            'Profile picture removed successfully.',
            [
                'profile' => getProfile(
                    $pdo,
                    $userId
                )
            ]
        );

    }


    // ==========================================
    // UNSUPPORTED REQUEST METHOD
    // ==========================================

    header('Allow: GET, POST, PATCH, DELETE');

    jsonResponse(
        405,
        false,
        'Request method not allowed.'
    );


} catch (Throwable $e) {


    // ROLLBACK DATABASE TRANSACTION

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }


    // REMOVE UNCOMMITTED UPLOADED IMAGE

    if (is_string($newUploadedImage)) {

        deleteProfileImage(
            $newUploadedImage
        );

    }


    // RECORD INTERNAL ERROR

    error_log(
        'Profile API Error: ' .
        $e->getMessage()
    );


    // HANDLE DUPLICATE EMAIL

    if (
        $e instanceof PDOException &&
        (int) ($e->errorInfo[1] ?? 0) === 1062
    ) {

        jsonResponse(
            409,
            false,
            'Email address is already registered.'
        );

    }


    // GENERAL ERROR RESPONSE

    jsonResponse(
        500,
        false,
        'Unable to process profile request. Please try again.'
    );

}