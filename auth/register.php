
<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/storage.php';

// Behavioral Design Pattern: Strategy
require_once __DIR__ . '/../patterns/RegistrationValidator.php';
require_once __DIR__ . '/../patterns/PassengerValidation.php';
require_once __DIR__ . '/../patterns/DriverValidation.php';


// ==========================================
// REGISTRATION FIELD HELPER
// ==========================================

function registrationField(string $key): string
{
    return is_string($_POST[$key] ?? null)
        ? trim($_POST[$key])
        : '';
}


// ==========================================
// SAVE VERIFICATION DOCUMENT
// ==========================================

function saveVerificationDocument(string $field): string
{
    $file = $_FILES[$field] ?? null;

    if (
        !is_array($file) ||
        ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_string($file['tmp_name'] ?? null) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        throw new InvalidArgumentException(
            'Please upload both verification documents.'
        );
    }

    $size = filesize($file['tmp_name']);

    if (
        $size === false ||
        $size < 1 ||
        $size > MAX_VERIFICATION_FILE_SIZE
    ) {
        throw new InvalidArgumentException(
            'Each document must be at most 5 MB.'
        );
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))
        ->file($file['tmp_name']);

    if (!isset(ALLOWED_VERIFICATION_TYPES[$mime])) {
        throw new InvalidArgumentException(
            'Only JPG, PNG and PDF documents are allowed.'
        );
    }

    if (
        str_starts_with($mime, 'image/') &&
        !getimagesize($file['tmp_name'])
    ) {
        throw new InvalidArgumentException(
            'Invalid image document.'
        );
    }

    if (
        !is_dir(DRIVER_VERIFICATION_PATH) ||
        !is_writable(DRIVER_VERIFICATION_PATH)
    ) {
        throw new RuntimeException(
            'Private document storage is unavailable.'
        );
    }

    $filename = bin2hex(random_bytes(32))
        . '.'
        . ALLOWED_VERIFICATION_TYPES[$mime];

    $destination = DRIVER_VERIFICATION_PATH
        . DIRECTORY_SEPARATOR
        . $filename;

    if (!move_uploaded_file(
        $file['tmp_name'],
        $destination
    )) {
        throw new RuntimeException(
            'Document upload failed.'
        );
    }

    return $filename;
}


// ==========================================
// REMOVE UPLOADED DOCUMENTS
// ==========================================

function removeVerificationDocuments(array $documents): void
{
    foreach ($documents as $document) {

        $path = DRIVER_VERIFICATION_PATH
            . DIRECTORY_SEPARATOR
            . $document;

        if (is_file($path)) {
            unlink($path);
        }
    }
}


// ==========================================
// CHECK EXISTING SESSION
// ==========================================

restore_remembered_login();

if (is_logged_in()) {
    redirect_dashboard(current_user()['role']);
}


// ==========================================
// DEFAULT VALUES
// ==========================================

$error = '';

$fullName = '';
$email = '';
$phoneNumber = '';

$role = 'passenger';

$licenseNumber = '';
$licenseExpiry = '';

$vehicleType = '';
$plateNumber = '';
$unitNumber = '';
$operatorName = '';


// ==========================================
// PROCESS REGISTRATION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = registrationField('full_name');

    $email = strtolower(
        registrationField('email')
    );

    $phoneNumber = registrationField('phone_number');

    $role = registrationField('role');

    $licenseNumber = registrationField('license_number');

    $licenseExpiry = registrationField('license_expiry');

    $vehicleType = registrationField('vehicle_type');

    $plateNumber = strtoupper(
        registrationField('plate_number')
    );

    $unitNumber = registrationField('unit_number');

    $operatorName = registrationField('operator_name');

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password']
        : '';

    $confirmPassword = is_string(
        $_POST['confirm_password'] ?? null
    )
        ? $_POST['confirm_password']
        : '';


    // ==========================================
    // CSRF AND ROLE VALIDATION
    // ==========================================

    if (!verify_csrf(registrationField('csrf_token'))) {

        $error = 'Invalid request. Please try again.';

    } elseif (!in_array(
        $role,
        ['passenger', 'driver'],
        true
    )) {

        $error = 'Please select a valid role.';

    } else {

        // Select validation strategy.

        $strategy = $role === 'driver'
            ? new DriverValidation()
            : new PassengerValidation();

        $validator = new RegistrationValidator(
            $strategy
        );

        $validationErrors = $validator->validate([

            'full_name' => $fullName,
            'email' => $email,
            'phone_number' => $phoneNumber,
            'password' => $password,
            'confirm_password' => $confirmPassword,
            'license_number' => $licenseNumber,
            'license_expiry' => $licenseExpiry,
            'vehicle_type' => $vehicleType,
            'plate_number' => $plateNumber,
            'unit_number' => $unitNumber,
            'operator_name' => $operatorName

        ]);

        if (!empty($validationErrors)) {
            $error = reset($validationErrors);
        }
    }


    // ==========================================
    // DATABASE REGISTRATION
    // ==========================================

    if ($error === '') {

        $pdo = null;
        $savedDocuments = [];
        $committed = false;

        try {

            $pdo = db();


            // ----------------------------------
            // CHECK DUPLICATE EMAIL
            // ----------------------------------

            $stmt = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            if ($stmt->fetchColumn()) {
                throw new InvalidArgumentException(
                    'This email is already registered.'
                );
            }
          

            // ----------------------------------
            // START TRANSACTION
            // ----------------------------------

            $pdo->beginTransaction();


            // ----------------------------------
            // HASH PASSWORD
            // ----------------------------------

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );


            // ----------------------------------
            // ACCOUNT STATUS
            // ----------------------------------

            $accountStatus = $role === 'driver'
                ? 'pending'
                : 'active';


            // ----------------------------------
            // INSERT USER
            // ----------------------------------

            $stmt = $pdo->prepare("
                INSERT INTO users (
                    full_name,
                    email,
                    phone_number,
                    password_hash,
                    role,
                    account_status
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([

                $fullName,
                $email,
                $phoneNumber,
                $passwordHash,
                $role,
                $accountStatus

            ]);

            $userId = (int) $pdo->lastInsertId();


            // ==================================
            // PASSENGER REGISTRATION
            // ==================================

            if ($role === 'passenger') {

                $stmt = $pdo->prepare("
                    INSERT INTO passengers (
                        user_id
                    )
                    VALUES (?)
                ");

                $stmt->execute([$userId]);
            }


// ==================================
// DRIVER REGISTRATION
// ==================================

if ($role === 'driver') {

    $stmt = $pdo->prepare("
        INSERT INTO drivers (
            user_id,
            availability_status
        )
        VALUES (?, 'unavailable')
    ");

    $stmt->execute([$userId]);
}

            // ==================================
            // ACTIVITY LOG
            // ==================================

            log_activity(

                $userId,

                'registration',

                ucfirst($role)
                . ' account successfully created.'

            );


            // ==================================
            // COMMIT
            // ==================================

            $pdo->commit();

            $committed = true;


            // ==================================
            // SUCCESS MESSAGE
            // ==================================

            if ($role === 'driver') {

                set_flash(
                    'success',
                    'Registration submitted successfully! Your account is awaiting administrator approval.'
                );

            } else {

                set_flash(
                    'success',
                    'Registration successful! You may now log in.'
                );
            }

            redirect('auth/login.php');

        } catch (Throwable $e) {

            // ----------------------------------
            // ROLLBACK
            // ----------------------------------

            if (
                $pdo instanceof PDO &&
                $pdo->inTransaction()
            ) {
                $pdo->rollBack();
            }


            // ----------------------------------
            // REMOVE DOCUMENTS IF FAILED
            // ----------------------------------

            if (!$committed) {
                removeVerificationDocuments(
                    $savedDocuments
                );
            }


            // ----------------------------------
            // LOG ERROR
            // ----------------------------------

            error_log(
                'SAKAYTA REGISTRATION ERROR: '
                . $e->getMessage()
            );


            // ----------------------------------
            // DISPLAY ERROR
            // ----------------------------------

            if ($e instanceof InvalidArgumentException) {

                $error = $e->getMessage();

            } elseif (
                $e instanceof PDOException &&
                $e->getCode() === '23000'
            ) {

                $error =
                    'Email, license number, or registration information already exists.';

            } else {

                $error =
                    'Registration failed. Please try again.';

            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Register | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/auth.css">

</head>

<body>

<header class="auth-header">

    <a href="../index.php" class="logo">
        <i class="bi bi-bus-front-fill"></i>
        SAKAYTA
    </a>

    <a href="../index.php" class="back-home">
        <i class="bi bi-arrow-left"></i>
        Back to Home
    </a>

</header>


<main class="auth-layout">

    <section class="auth-banner">

        <div class="banner-content">

            <span class="banner-label">
                YOUR JOURNEY STARTS HERE
            </span>

            <h1>
                Travel smarter.<br>
                Ride easier.
            </h1>

            <p>
                Discover available buses and vans,
                find your next trip, and coordinate
                your pickup location across Davao Oriental.
            </p>

            <div class="banner-features">

                <div>
                    <i class="bi bi-check-circle-fill"></i>
                    Find available trips
                </div>

                <div>
                    <i class="bi bi-check-circle-fill"></i>
                    Convenient pickup coordination
                </div>

                <div>
                    <i class="bi bi-check-circle-fill"></i>
                    Easy access to travel information
                </div>

            </div>

        </div>

    </section>


    <section class="auth-form-section">

        <div class="auth-card register-card">

            <div class="auth-heading">

                <h2>Create Account</h2>

                <p>
                    Join SAKAYTA and find your next ride.
                </p>

            </div>


            <?php if ($error !== ''): ?>

                <div class="alert alert-error">

                    <i class="bi bi-exclamation-circle"></i>

                    <?= e($error) ?>

                </div>

            <?php endif; ?>


          <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">


                <!-- ROLE -->

                <div class="form-group">

                    <label>Register as</label>

                    <div class="role-selection">

                        <label class="role-option">

                            <input type="radio"
                                   name="role"
                                   value="passenger"
                                   <?= $role === 'passenger' ? 'checked' : '' ?>
                                   required>

                            <span class="role-box">

                                <i class="bi bi-person-fill"></i>
                                <span>Passenger</span>

                            </span>

                        </label>


                        <label class="role-option">

                            <input type="radio"
                                   name="role"
                                   value="driver"
                                   <?= $role === 'driver' ? 'checked' : '' ?>
                                   required>

                            <span class="role-box">

                                <i class="bi bi-bus-front-fill"></i>
                                <span>Driver</span>

                            </span>

                        </label>

                    </div>

                </div>


                <!-- FULL NAME -->

                <div class="form-group">

                    <label for="full_name">
                        Full Name
                    </label>

                    <div class="input-wrapper">

                        <i class="bi bi-person"></i>

                        <input type="text"
                               id="full_name"
                               name="full_name"
                               placeholder="Enter your full name"
                               value="<?= e($fullName) ?>"
                               maxlength="150"
                               autocomplete="name"
                               required>

                    </div>

                </div>


                <!-- EMAIL AND PHONE -->

                <div class="form-row">

                    <div class="form-group">

                        <label for="email">
                            Email Address
                        </label>

                        <div class="input-wrapper">

                            <i class="bi bi-envelope"></i>

                            <input type="email"
                                   id="email"
                                   name="email"
                                   placeholder="Enter email"
                                   value="<?= e($email) ?>"
                                   maxlength="150"
                                   autocomplete="email"
                                   required>

                        </div>

                    </div>


                    <div class="form-group">

                        <label for="phone_number">
                            Phone Number
                        </label>

                        <div class="input-wrapper">

                            <i class="bi bi-telephone"></i>

                            <input type="tel"
                                   id="phone_number"
                                   name="phone_number"
                                   placeholder="09XXXXXXXXX"
                                   value="<?= e($phoneNumber) ?>"
                                   maxlength="11"
                                   pattern="09[0-9]{9}"
                                   autocomplete="tel"
                                   required>

                        </div>

                    </div>

                </div>

                <!-- PASSWORD -->

                <div class="form-row">

                    <div class="form-group">

                        <label for="password">
                            Password
                        </label>

                        <div class="input-wrapper">

                            <i class="bi bi-lock"></i>

                            <input type="password"
                                   id="password"
                                   name="password"
                                   placeholder="Enter password"
                                   minlength="8"
                                   maxlength="72"
                                   autocomplete="new-password"
                                   required>

                            <button type="button"
                                    class="toggle-password"
                                    data-target="password"
                                    aria-label="Show password">

                                <i class="bi bi-eye"></i>

                            </button>

                        </div>

                        <small class="input-hint">
                            At least 8 characters.
                        </small>

                    </div>


                    <div class="form-group">

                        <label for="confirm_password">
                            Confirm Password
                        </label>

                        <div class="input-wrapper">

                            <i class="bi bi-lock"></i>

                            <input type="password"
                                   id="confirm_password"
                                   name="confirm_password"
                                   placeholder="Confirm password"
                                   minlength="8"
                                   maxlength="72"
                                   autocomplete="new-password"
                                   required>

                            <button type="button"
                                    class="toggle-password"
                                    data-target="confirm_password"
                                    aria-label="Show password">

                                <i class="bi bi-eye"></i>

                            </button>

                        </div>

                    </div>

                </div>


                <button type="submit" class="auth-btn">

                    Create Account

                    <i class="bi bi-arrow-right"></i>

                </button>

            </form>


            <div class="auth-bottom">

                Already have an account?

                <a href="login.php">Login</a>

            </div>

        </div>

    </section>

</main>


<footer class="auth-footer">

    &copy; <?= date('Y') ?> SAKAYTA.
    All rights reserved.

</footer>


<script src="/sakayta/assets/js/auth.js?v=2" defer></script>

</body>
</html>
