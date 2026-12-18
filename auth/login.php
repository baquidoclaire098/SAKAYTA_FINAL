
<?php

require_once __DIR__ . '/../includes/functions.php';

restore_remembered_login();

if (is_logged_in()) {

    if (current_user()['role'] === 'driver') {

        require_driver_verification_access();

        $stmt = db()->prepare("
            SELECT account_status
            FROM users
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            current_user()['user_id']
        ]);

        if ($stmt->fetchColumn() === 'pending') {
            redirect('driver/verification.php');
        }
    }

    require_login();

    redirect_dashboard(current_user()['role']);
}

$error = '';
$success = get_flash('success');

$email = '';
$remember = false;


// LOGIN PROCESS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = is_string($_POST['email'] ?? null)
        ? strtolower(trim($_POST['email']))
        : '';

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password']
        : '';

    $remember = isset($_POST['remember_me']);


    // VALIDATE CSRF TOKEN

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {

        $error = 'Invalid request. Please try again.';

    } elseif ($email === '' || $password === '') {

        $error = 'Please enter your email and password.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    } else {

        try {

            // FIND USER ACCOUNT

            $stmt = db()->prepare("
                SELECT
                    user_id,
                    full_name,
                    email,
                    password_hash,
                    role,
                    account_status
                FROM users
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            $user = $stmt->fetch();


            // VALIDATE EMAIL AND PASSWORD

            if (
                !$user ||
                !password_verify(
                    $password,
                    $user['password_hash']
                )
            ) {

                $error = 'Incorrect email or password.';

            // RESTRICTED DRIVER LOGIN

            } elseif (
                $user['role'] === 'driver' &&
                $user['account_status'] === 'pending'
            ) {

                clear_remember_cookie();

                login_user($user);

                unset($_SESSION['csrf_token']);

                redirect('driver/verification.php');

            // CHECK PENDING ACCOUNT

            } elseif ($user['account_status'] === 'pending') {

                if ($user['role'] === 'driver') {

                    $stmt = db()->prepare("
                        SELECT dv.verification_status
                        FROM driver_vehicle_verifications dv

                        INNER JOIN drivers d
                            ON d.driver_id = dv.driver_id

                        WHERE d.user_id = ?

                        ORDER BY dv.verification_id DESC
                        LIMIT 1
                    ");

                    $stmt->execute([
                        (int) $user['user_id']
                    ]);

                    $verificationStatus =
                        $stmt->fetchColumn();

                    if ($verificationStatus === 'rejected') {

                        $error = 'Your driver verification was rejected. Please contact the administrator.';

                    } elseif ($verificationStatus === 'revoked') {

                        $error = 'Your driver authorization has been revoked. Please contact the administrator.';

                    } else {

                        $error = 'Your driver account is awaiting administrator verification and approval.';

                    }

                } else {

                    $error = 'Your account is awaiting administrator approval.';

                }


            // CHECK INACTIVE ACCOUNT

            } elseif ($user['account_status'] !== 'active') {

                $error = 'Your account is inactive. Please contact the administrator.';


            // CHECK ACCOUNT AND DRIVER VERIFICATION

            } elseif (!can_access_account($user)) {

                if ($user['role'] === 'driver') {

                    $error = 'Your driver account does not have an approved vehicle authorization. Please contact the administrator.';

                } else {

                    $error = 'Your account is not authorized for access.';

                }


            // SUCCESSFUL LOGIN

            } else {

                // Remove previous remember token

                clear_remember_cookie();


                // Create user session

                login_user($user);


                // Create remember cookie

                if ($remember) {

                    try {

                        create_remember_cookie(
                            (int) $user['user_id']
                        );

                    } catch (PDOException $cookieError) {

                        error_log(
                            $cookieError->getMessage()
                        );

                    }

                }


                // Record login activity

                try {

                    log_activity(
                        (int) $user['user_id'],
                        'login',
                        'User successfully logged in.'
                    );

                } catch (PDOException $logError) {

                    error_log(
                        $logError->getMessage()
                    );

                }


                // Remove previous CSRF token

                unset($_SESSION['csrf_token']);


                // Redirect based on role

                redirect_dashboard($user['role']);

            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = 'Unable to log in. Please try again.';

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

    <title>Login | SAKAYTA</title>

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

    <!-- LEFT SIDE -->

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


    <!-- RIGHT SIDE -->

    <section class="auth-form-section">

        <div class="auth-card login-card">

            <div class="auth-heading">

                <h2>Welcome Back!</h2>

                <p>
                    Login to your SAKAYTA account.
                </p>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if (!empty($success)): ?>

                <div class="alert alert-success"
                     role="status">

                    <i class="bi bi-check-circle"></i>

                    <?= e($success) ?>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($error !== ''): ?>

                <div class="alert alert-error"
                     role="alert">

                    <i class="bi bi-exclamation-circle"></i>

                    <?= e($error) ?>

                </div>

            <?php endif; ?>


            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">


                <!-- EMAIL -->

                <div class="form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="input-wrapper">

                        <i class="bi bi-envelope"></i>

                        <input type="email"
                               id="email"
                               name="email"
                               placeholder="Enter your email"
                               value="<?= e($email) ?>"
                               autocomplete="email"
                               required>

                    </div>

                </div>


                <!-- PASSWORD -->

                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <div class="input-wrapper">

                        <i class="bi bi-lock"></i>

                        <input type="password"
                               id="password"
                               name="password"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="password"
                                aria-label="Show password">

                            <i class="bi bi-eye"></i>

                        </button>

                    </div>

                </div>


                <!-- REMEMBER ME -->

                <div class="form-options">

                    <label class="remember-me">

                        <input type="checkbox"
                               name="remember_me"
                               value="1"
                               <?= $remember ? 'checked' : '' ?>>

                        Remember me

                    </label>

                </div>


                <!-- LOGIN BUTTON -->

                <button type="submit" class="auth-btn">

                    Login

                    <i class="bi bi-arrow-right"></i>

                </button>

            </form>


            <div class="auth-bottom">

                Don't have an account?

                <a href="register.php">
                    Register
                </a>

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
