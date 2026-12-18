<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/storage.php';
require_once __DIR__ . '/../patterns/DriverValidation.php';

require_driver_verification_access();

date_default_timezone_set('Asia/Manila');

$pageTitle = 'Driver Verification';

$pdo = db();
$user = current_user();

$errors = [];
$error = '';
$success = get_flash('success');


// ==========================================
// GET DRIVER PROFILE
// ==========================================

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

$stmt->execute([$user['user_id']]);

$driver = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$driver) {
    http_response_code(403);
    exit('Driver profile not found.');
}

$driverId = (int) $driver['driver_id'];


// ==========================================
// GET LATEST VERIFICATION
// ==========================================

$stmt = $pdo->prepare("
    SELECT *
    FROM driver_vehicle_verifications
    WHERE driver_id = ?
    ORDER BY verification_id DESC
    LIMIT 1
");

$stmt->execute([$driverId]);

$verification = $stmt->fetch(PDO::FETCH_ASSOC);

$verificationStatus = $verification
    ? $verification['verification_status']
    : 'not_submitted';

$canSubmit = in_array(
    $verificationStatus,
    ['not_submitted', 'rejected'],
    true
);


// ==========================================
// FORM VALUES
// ==========================================

$data = [
    'license_number' => $driver['license_number'] ?? '',
    'license_expiry' => $driver['license_expiry'] ?? '',
    'vehicle_type' => $verification['submitted_vehicle_type'] ?? '',
    'plate_number' => $verification['submitted_plate_number'] ?? '',
    'unit_number' => $verification['submitted_unit_number'] ?? '',
    'operator_name' => $verification['submitted_operator'] ?? ''
];


// ==========================================
// SECURE DOCUMENT UPLOAD
// ==========================================

function saveVerificationDocument(string $field): string
{
    $file = $_FILES[$field] ?? null;

    if (
        !is_array($file) ||
        ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
        !is_string($file['tmp_name'] ?? null) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        throw new RuntimeException(
            'Please upload both required documents.'
        );
    }

    $size = filesize($file['tmp_name']);

    if (
        $size === false ||
        $size <= 0 ||
        $size > MAX_VERIFICATION_FILE_SIZE
    ) {
        throw new RuntimeException(
            'Each document must not exceed 5 MB.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mime = $finfo->file($file['tmp_name']);

    if (!isset(ALLOWED_VERIFICATION_TYPES[$mime])) {

        throw new RuntimeException(
            'Only JPG, PNG, and PDF files are allowed.'
        );
    }

    if (
        in_array($mime, ['image/jpeg', 'image/png'], true) &&
        @getimagesize($file['tmp_name']) === false
    ) {
        throw new RuntimeException(
            'Invalid image document.'
        );
    }

    if (
        !is_dir(DRIVER_VERIFICATION_PATH) ||
        !is_writable(DRIVER_VERIFICATION_PATH)
    ) {
        throw new RuntimeException(
            'Document storage is unavailable.'
        );
    }

    $extension = ALLOWED_VERIFICATION_TYPES[$mime];

    $filename = bin2hex(random_bytes(32))
        . '.' . $extension;

    $destination = DRIVER_VERIFICATION_PATH
        . DIRECTORY_SEPARATOR
        . $filename;

    if (!move_uploaded_file(
        $file['tmp_name'],
        $destination
    )) {
        throw new RuntimeException(
            'Unable to save document.'
        );
    }

    return $filename;
}


// ==========================================
// PROCESS VERIFICATION SUBMISSION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {

        $error = 'Invalid request. Please try again.';

    } elseif (!$canSubmit) {

        $error = 'You cannot submit another verification at this time.';

    } else {

        foreach ($data as $key => $value) {

            $data[$key] = is_string($_POST[$key] ?? null)
                ? trim($_POST[$key])
                : '';
        }

        $data['plate_number'] = strtoupper(
            $data['plate_number']
        );

        $validator = new DriverValidation();

        $errors = $validator->validateVerification($data);

        if (empty($errors)) {

            $savedDocuments = [];

            try {

                $pdo->beginTransaction();

                // Prevent simultaneous submissions.

                $stmt = $pdo->prepare("
                    SELECT
                        d.driver_id,
                        u.account_status
                    FROM drivers d
                    INNER JOIN users u
                        ON u.user_id = d.user_id
                    WHERE d.driver_id = ?
                      AND u.user_id = ?
                      AND u.role = 'driver'
                    FOR UPDATE
                ");

                $stmt->execute([
                    $driverId,
                    $user['user_id']
                ]);

                $lockedDriver = $stmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$lockedDriver ||
                    $lockedDriver['account_status'] !== 'pending'
                ) {
                    throw new RuntimeException(
                        'Your account cannot submit verification.'
                    );
                }

                $stmt = $pdo->prepare("
                    SELECT verification_status
                    FROM driver_vehicle_verifications
                    WHERE driver_id = ?
                    ORDER BY verification_id DESC
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->execute([$driverId]);

                $latestStatus = $stmt->fetchColumn();

                if (
                    $latestStatus !== false &&
                    $latestStatus !== 'rejected'
                ) {
                    throw new RuntimeException(
                        'A verification record already exists.'
                    );
                }


                // CHECK DUPLICATE LICENSE

                $stmt = $pdo->prepare("
                    SELECT driver_id
                    FROM drivers
                    WHERE license_number = ?
                      AND driver_id <> ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $data['license_number'],
                    $driverId
                ]);

                if ($stmt->fetchColumn()) {

                    throw new RuntimeException(
                        'This license number is already registered.'
                    );
                }


                // SAVE DOCUMENTS

                $savedDocuments[] =
                    saveVerificationDocument(
                        'license_document'
                    );

                $savedDocuments[] =
                    saveVerificationDocument(
                        'authorization_document'
                    );


                // UPDATE DRIVER PROFILE

                $stmt = $pdo->prepare("
                    UPDATE drivers
                    SET
                        license_number = ?,
                        license_expiry = ?,
                        availability_status = 'unavailable'
                    WHERE driver_id = ?
                ");

                $stmt->execute([
                    $data['license_number'],
                    $data['license_expiry'],
                    $driverId
                ]);


                // CREATE VERIFICATION RECORD

                $stmt = $pdo->prepare("
                    INSERT INTO driver_vehicle_verifications (
                        driver_id,
                        submitted_vehicle_type,
                        submitted_plate_number,
                        submitted_unit_number,
                        submitted_operator,
                        license_document,
                        authorization_document,
                        verification_status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
                ");

                $stmt->execute([
                    $driverId,
                    $data['vehicle_type'],
                    $data['plate_number'],
                    $data['unit_number'] !== ''
                        ? $data['unit_number']
                        : null,
                    $data['operator_name'],
                    $savedDocuments[0],
                    $savedDocuments[1]
                ]);


                // NOTIFY ADMINISTRATORS

                $stmt = $pdo->query("
                    SELECT user_id
                    FROM users
                    WHERE role = 'admin'
                      AND account_status = 'active'
                ");

                $adminIds = $stmt->fetchAll(
                    PDO::FETCH_COLUMN
                );

                foreach ($adminIds as $adminId) {

                    create_notification(
                        (int) $adminId,
                        'New Driver Verification',
                        $user['full_name'] .
                        ' submitted driver verification requirements.',
                        'account'
                    );
                }

                $pdo->commit();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                foreach ($savedDocuments as $document) {

                    $path = DRIVER_VERIFICATION_PATH
                        . DIRECTORY_SEPARATOR
                        . $document;

                    if (is_file($path)) {
                        @unlink($path);
                    }
                }

                error_log($e->getMessage());

                $error = $e instanceof PDOException
                    ? 'Unable to submit verification. Please try again.'
                    : (
                        $e instanceof RuntimeException
                            ? $e->getMessage()
                            : 'Unable to submit verification.'
                    );
            }

            if ($error === '') {

                set_flash(
                    'success',
                    'Verification submitted successfully. Please wait for administrator approval.'
                );

                redirect('driver/verification.php');
            }
        }
    }
}


// ==========================================
// INLINE VALIDATION ERROR
// ==========================================

function verificationError(
    array $errors,
    string $field
): void {

    if (isset($errors[$field])) {

        echo '<small class="field-error">'
            . e($errors[$field])
            . '</small>';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Driver Verification | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/auth.css">

    <style>

        body {
            background: #f5f7f6;
        }

        .verification-container {
            max-width: 850px;
            margin: 40px auto;
            padding: 20px;
        }

        .verification-card {
            background: #fff;
            padding: 32px;
            border: 1px solid #dde5e1;
            border-radius: 18px;
        }

        .verification-heading {
            margin: 0 0 24px;
            padding: 0;
            border: none;
            font-weight: 400;
        }

        .verification-heading h1 {
            color: #142d28;
            margin-bottom: 8px;
            font-size: 28px;
        }

        .verification-heading p {
            font-size: 14px;
            font-weight: 400;
            color: #64748b;
            line-height: 1.6;
        }

        .verification-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .verification-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .verification-field label {
            font-weight: 600;
            color: #24352f;
        }

        .verification-field input,
        .verification-field select {
            width: 100%;
            min-height: 46px;
            padding: 12px;
            border: 1px solid #dde5e1;
            border-radius: 8px;
            background: #fff;
            box-sizing: border-box;
        }

        .verification-field small {
            color: #64748b;
            font-size: 12px;
        }

        .verification-field .field-error {
            color: #dc2626;
        }

        .section-heading {
            font-size: 18px;
            color: #142d28;
            margin: 28px 0 18px;
        }

        .verification-status {
            padding: 18px;
            border-radius: 10px;
            background: #f0f5f3;
            color: #24352f;
            margin-bottom: 24px;
            line-height: 1.6;
        }

        .verification-status strong {
            display: block;
            margin-bottom: 6px;
        }

        .verification-submit {
            margin-top: 28px;
        }

        .dashboard-link {
            display: inline-block;
            margin-top: 15px;
            color: #087f68;
            font-weight: 600;
        }

        @media (max-width: 600px) {

            .verification-container {
                margin: 15px auto;
                padding: 12px;
            }

            .verification-card {
                padding: 20px;
            }

            .verification-grid {
                grid-template-columns: 1fr;
            }

            .verification-heading h1 {
                font-size: 23px;
            }
        }

/* VERIFICATION PAGE LAYOUT FIX */

body.verification-page {
    display: flex;
    flex-direction: column;
    min-height: 100vh;
    margin: 0;
    font-family: Arial, sans-serif;
    font-size: 14px;
    font-weight: 400;
    letter-spacing: normal;
}

.verification-page .auth-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    box-sizing: border-box;
}

.verification-page .auth-header form {
    margin: 0;
    margin-left: auto;
    padding: 0;
    width: auto;
}

.verification-page .verification-container {
    flex: 1;
    width: 100%;
    max-width: 850px;
    margin: 40px auto;
    padding: 20px;
    box-sizing: border-box;
}

.verification-page .verification-status {
    font-size: 14px;
    font-weight: 400;
    letter-spacing: normal;
    line-height: 1.6;
}

.verification-page .verification-status strong {
    font-size: 15px;
    font-weight: 600;
}

.verification-page .auth-footer {
    position: static;
    width: 100%;
    margin-top: auto;
    padding: 15px;
    text-align: center;
    font-size: 12px;
    font-weight: 400;
    letter-spacing: normal;
    box-sizing: border-box;
}

@media (max-width: 600px) {
    .verification-page .verification-container {
        margin: 15px auto;
        padding: 12px;
    }
}

    </style>

</head>

<body class="verification-page">

<header class="auth-header">
    <a href="../index.php" class="logo">
        <i class="bi bi-bus-front-fill"></i>
        SAKAYTA
    </a>
    <form method="POST" action="../auth/logout.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button type="submit" class="back-home" style="background: none; border: none; cursor: pointer;">
            <i class="bi bi-box-arrow-right"></i>
            Logout
        </button>
    </form>
</header>


<main class="verification-container">

    <section class="verification-card">

        <div class="verification-heading">

            <h1>Driver Verification</h1>

            <p>
                Welcome, <?= e($user['full_name']) ?>.
                Complete your driver and vehicle information
                to receive authorization from the administrator.
            </p>

        </div>


        <?php if ($success): ?>

            <div class="alert alert-success" role="status">

                <?= e($success) ?>

            </div>

        <?php endif; ?>


        <?php if ($error !== ''): ?>

            <div class="alert alert-error" role="alert">

                <?= e($error) ?>

            </div>

        <?php endif; ?>


        <!-- VERIFICATION STATUS -->

        <div class="verification-status">

            <strong>

                <i class="bi bi-shield-check"></i>

                Verification Status:
                <?= e(ucwords(str_replace(
                    '_',
                    ' ',
                    $verificationStatus
                ))) ?>

            </strong>

            <?php if ($verificationStatus === 'pending'): ?>

                Your documents are under review.
                Please wait for administrator approval.

            <?php elseif ($verificationStatus === 'approved'): ?>

                Your verification has been approved.

                <?php if (is_driver_verified($user['user_id'])): ?>

                    <p>
                        <a class="dashboard-link"
                           href="dashboard.php">
                            Go to Dashboard
                        </a>
                    </p>

                <?php endif; ?>

            <?php elseif ($verificationStatus === 'rejected'): ?>

                Your previous verification was rejected.
                You may correct your information and resubmit.

            <?php elseif ($verificationStatus === 'revoked'): ?>

                Your authorization has been revoked.
                Please contact the administrator.

            <?php else: ?>

                Please submit the required information
                and documents below.

            <?php endif; ?>


            <?php if (!empty($verification['admin_remarks'])): ?>

                <p>

                    <strong>Administrator Remarks:</strong>

                    <?= e($verification['admin_remarks']) ?>

                </p>

            <?php endif; ?>

        </div>


        <?php if ($canSubmit): ?>

            <form method="POST"
                  enctype="multipart/form-data">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">


                <h2 class="section-heading">
                    Driver Information
                </h2>

                <div class="verification-grid">

                    <div class="verification-field">

                        <label for="license_number">
                            Driver's License Number
                        </label>

                        <input type="text"
                               id="license_number"
                               name="license_number"
                               maxlength="50"
                               value="<?= e($data['license_number']) ?>"
                               required>

                        <?php verificationError(
                            $errors,
                            'license_number'
                        ); ?>

                    </div>


                    <div class="verification-field">

                        <label for="license_expiry">
                            License Expiry Date
                        </label>

                        <input type="date"
                               id="license_expiry"
                               name="license_expiry"
                               min="<?= date('Y-m-d') ?>"
                               value="<?= e($data['license_expiry']) ?>"
                               required>

                        <?php verificationError(
                            $errors,
                            'license_expiry'
                        ); ?>

                    </div>

                </div>


                <h2 class="section-heading">
                    Vehicle Information
                </h2>

                <div class="verification-grid">

                    <div class="verification-field">

                        <label for="vehicle_type">
                            Vehicle Type
                        </label>

                        <select id="vehicle_type"
                                name="vehicle_type"
                                required>

                            <option value="">
                                Select vehicle type
                            </option>

                            <option value="Bus"
                                <?= $data['vehicle_type'] === 'Bus'
                                    ? 'selected' : '' ?>>
                                Bus
                            </option>

                            <option value="Van"
                                <?= $data['vehicle_type'] === 'Van'
                                    ? 'selected' : '' ?>>
                                Van
                            </option>

                        </select>

                        <?php verificationError(
                            $errors,
                            'vehicle_type'
                        ); ?>

                    </div>


                    <div class="verification-field">

                        <label for="plate_number">
                            Plate Number
                        </label>

                        <input type="text"
                               id="plate_number"
                               name="plate_number"
                               maxlength="30"
                               value="<?= e($data['plate_number']) ?>"
                               required>

                        <?php verificationError(
                            $errors,
                            'plate_number'
                        ); ?>

                    </div>


                    <div class="verification-field">

                        <label for="unit_number">
                            Unit Number (Optional)
                        </label>

                        <input type="text"
                               id="unit_number"
                               name="unit_number"
                               maxlength="50"
                               value="<?= e($data['unit_number']) ?>">

                        <?php verificationError(
                            $errors,
                            'unit_number'
                        ); ?>

                    </div>


                    <div class="verification-field">

                        <label for="operator_name">
                            Operator Name
                        </label>

                        <input type="text"
                               id="operator_name"
                               name="operator_name"
                               maxlength="150"
                               value="<?= e($data['operator_name']) ?>"
                               required>

                        <?php verificationError(
                            $errors,
                            'operator_name'
                        ); ?>

                    </div>

                </div>


                <h2 class="section-heading">
                    Required Documents
                </h2>

                <div class="verification-grid">

                    <div class="verification-field">

                        <label for="license_document">
                            Driver's License Document
                        </label>

                        <input type="file"
                               id="license_document"
                               name="license_document"
                               accept=".jpg,.jpeg,.png,.pdf"
                               required>

                        <small>
                            JPG, PNG, or PDF. Maximum 5 MB.
                        </small>

                    </div>


                    <div class="verification-field">

                        <label for="authorization_document">
                            Vehicle Authorization Document
                        </label>

                        <input type="file"
                               id="authorization_document"
                               name="authorization_document"
                               accept=".jpg,.jpeg,.png,.pdf"
                               required>

                        <small>
                            JPG, PNG, or PDF. Maximum 5 MB.
                        </small>

                    </div>

                </div>


                <div class="verification-submit">

                    <button type="submit"
                            class="auth-btn">

                        Submit Verification

                        <i class="bi bi-arrow-right"></i>

                    </button>

                </div>

            </form>

        <?php endif; ?>

    </section>

</main>


<footer class="auth-footer">

    &copy; <?= date('Y') ?> SAKAYTA.
    All rights reserved.

</footer>

</body>

</html>