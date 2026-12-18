<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// ==========================================
// PREVENT UNSUPPORTED FORM SUBMISSION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    http_response_code(405);

    exit('Please enable JavaScript to update your profile.');

}

$pageTitle = 'My Profile';

$user = current_user();

$pdo = db();


// ==========================================
// GET PASSENGER PROFILE
// ==========================================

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
        p.passenger_id,
        p.address

    FROM users u

    INNER JOIN passengers p
        ON u.user_id = p.user_id

    WHERE u.user_id = ?

      AND u.role = 'passenger'

      AND u.account_status = 'active'

    LIMIT 1
");

$stmt->execute([$user['user_id']]);

$profile = $stmt->fetch();

if (!$profile) {

    http_response_code(404);

    exit('Passenger profile not found.');

}


// ==========================================
// SECURE PROFILE IMAGE
// ==========================================

$profileImage = null;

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

        $profileImage =
            BASE_URL .
            'uploads/profiles/' .
            rawurlencode($imageName);

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>My Profile | SAKAYTA</title>

    <link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<link rel="stylesheet"
      href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">

<link rel="stylesheet"
      href="../assets/css/profile.css">

<link rel="stylesheet"
      href="../assets/css/passenger_profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/passenger_profile.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <!-- SIDEBAR -->

    <?php include __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <!-- TOPBAR -->

        <?php include __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content passenger-profile-page">
            <!-- PASSENGER PROFILE BANNER -->

<section class="pp-banner">

    <div class="pp-banner-content">

        <span class="pp-banner-label">

            <i class="bi bi-person-circle"></i>

            SAKAYTA PASSENGER ACCOUNT

        </span>

        <h1>Your profile, your journey.</h1>

        <p>
            Manage your personal information,
            personalize your profile, and keep
            your SAKAYTA account secure.
        </p>

    </div>

    <div class="pp-banner-art" aria-hidden="true">

        <svg viewBox="0 0 360 260"
             xmlns="http://www.w3.org/2000/svg">

            <!-- BACKGROUND CIRCLES -->

            <circle cx="180" cy="130" r="115"
                    fill="#ffffff" opacity=".05"/>

            <circle cx="180" cy="130" r="95"
                    fill="none"
                    stroke="#ffffff"
                    stroke-opacity=".15"/>

            <circle cx="310" cy="45" r="8"
                    fill="#9ce4c9" opacity=".8"/>

            <circle cx="45" cy="190" r="6"
                    fill="#9ce4c9" opacity=".6"/>

            <!-- PROFILE CARD SHADOW -->

            <rect x="48" y="62"
                  width="252" height="160"
                  rx="22"
                  fill="#09241e"
                  opacity=".3"
                  transform="rotate(-7 174 142)"/>

            <!-- PROFILE CARD -->

            <g transform="rotate(-7 174 130)">

                <rect x="45" y="48"
                      width="252" height="160"
                      rx="22"
                      fill="#f0faf6"/>

                <rect x="45" y="48"
                      width="252" height="28"
                      rx="14"
                      fill="#9ed8c4"/>

                <circle cx="111" cy="130"
                        r="43"
                        fill="#d4eee4"/>

                <!-- PROFILE ICON -->

                <circle cx="111" cy="116"
                        r="17"
                        fill="#087f68"/>

                <path d="M78 158
                         Q78 137 111 137
                         Q144 137 144 158 Z"
                      fill="#087f68"/>

                <!-- INFORMATION LINES -->

                <rect x="170" y="102"
                      width="100" height="12"
                      rx="6"
                      fill="#087f68"/>

                <rect x="170" y="126"
                      width="78" height="8"
                      rx="4"
                      fill="#a5c9bb"/>

                <rect x="170" y="145"
                      width="92" height="8"
                      rx="4"
                      fill="#a5c9bb"/>

                <rect x="170" y="164"
                      width="60" height="8"
                      rx="4"
                      fill="#a5c9bb"/>

            </g>

            <!-- SECURITY SHIELD -->

            <g transform="translate(246 144)">

                <path d="M42 0
                         L82 15
                         V48
                         Q82 77 42 94
                         Q2 77 2 48
                         V15 Z"
                      fill="#087f68"
                      stroke="#d4eee4"
                      stroke-width="4"/>

                <path d="M24 44
                         L37 57
                         L61 31"
                      fill="none"
                      stroke="#ffffff"
                      stroke-width="7"
                      stroke-linecap="round"
                      stroke-linejoin="round"/>

            </g>

        </svg>

    </div>

</section>


            <!-- ==========================================
                 PAGE HEADING
            ========================================== -->

            <div class="profile-heading">

                <h1>My Profile</h1>

                <p>
                    Manage your personal information
                    and account settings.
                </p>

            </div>


            <!-- PROFILE MESSAGE -->

            <div id="profileMessage"
                 class="profile-message"
                 role="status"
                 hidden>
            </div>


            <!-- JAVASCRIPT REQUIREMENT -->

            <noscript>

                <p>
                    Please enable JavaScript to update
                    your profile, password, and profile picture.
                </p>

            </noscript>


            <!-- ==========================================
                 PROFILE LAYOUT
            ========================================== -->

            <div class="profile-layout">


                <!-- LEFT COLUMN -->

                <div class="profile-left">


                    <!-- ==========================================
                         PROFILE OVERVIEW
                    ========================================== -->

                    <section class="profile-card profile-overview">

                        <div class="profile-photo-wrapper">

                            <div class="profile-photo">

                                <img
                                    id="profileImagePreview"
                                    src="<?= e($profileImage ?? '') ?>"
                                    alt="Profile picture"
                                    <?= $profileImage ? '' : 'hidden' ?>>

                                <i
                                    id="profileDefaultIcon"
                                    class="bi bi-person-fill"
                                    <?= $profileImage ? 'hidden' : '' ?>>
                                </i>

                            </div>


                            <button
                                type="button"
                                class="profile-camera-btn"
                                id="changePhotoBtn"
                                title="Change profile picture"
                                aria-label="Change profile picture">

                                <i class="bi bi-camera-fill"></i>

                            </button>

                        </div>


                        <!-- PROFILE NAME -->

                        <h2 id="profileDisplayName">

                            <?= e($profile['full_name']) ?>

                        </h2>


                        <!-- PROFILE ROLE -->

                        <p class="profile-role">

                            <?= e(ucfirst($profile['role'])) ?>

                        </p>


                        <!-- ACCOUNT STATUS -->

                        <span class="profile-status">

                            <i class="bi bi-check-circle-fill"></i>

                            <?= e(ucfirst($profile['account_status'])) ?>
                            Account

                        </span>


                        <!-- ==========================================
                             PROFILE PHOTO FORM
                        ========================================== -->

                        <form id="profilePhotoForm"
                              method="POST"
                              action="profile.php"
                              enctype="multipart/form-data">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">

                            <input
                                type="file"
                                name="profile_image"
                                id="profileImageInput"
                                accept="image/jpeg,image/png,image/webp"
                                hidden>


                            <div class="profile-photo-actions">

                                <button
                                    type="button"
                                    id="selectPhotoBtn"
                                    class="profile-primary-btn">

                                    <i class="bi bi-camera"></i>

                                    Change Photo

                                </button>


                                <button
                                    type="button"
                                    id="removePhotoBtn"
                                    class="profile-outline-btn"
                                    <?= $profileImage ? '' : 'hidden' ?>>

                                    <i class="bi bi-trash"></i>

                                    Remove

                                </button>

                            </div>


                            <button
                                type="submit"
                                id="uploadPhotoBtn"
                                class="profile-primary-btn"
                                hidden>

                                <i class="bi bi-upload"></i>

                                Save Photo

                            </button>


                            <p class="photo-hint">

                                JPG, PNG or WEBP.
                                Maximum file size: 2 MB.

                            </p>

                        </form>

                    </section>


                    <!-- ==========================================
                         ACCOUNT INFORMATION
                    ========================================== -->

                    <section class="profile-card account-card">

                        <div class="profile-card-heading">

                            <h2>

                                <i class="bi bi-person-vcard"></i>

                                Account Information

                            </h2>

                        </div>


                        <!-- PASSENGER ID -->

                        <div class="account-detail">

                            <span>Passenger ID</span>

                            <strong>

                                <?= e(
                                    'PSG-' . str_pad(
                                        (string) $profile['passenger_id'],
                                        5,
                                        '0',
                                        STR_PAD_LEFT
                                    )
                                ) ?>

                            </strong>

                        </div>


                        <!-- ACCOUNT ROLE -->

                        <div class="account-detail">

                            <span>Account Role</span>

                            <strong>

                                <?= e(ucfirst($profile['role'])) ?>

                            </strong>

                        </div>


                        <!-- ACCOUNT STATUS -->

                        <div class="account-detail">

                            <span>Account Status</span>

                            <strong class="active-status">

                                <?= e(ucfirst($profile['account_status'])) ?>

                            </strong>

                        </div>


                        <!-- MEMBER SINCE -->

                        <div class="account-detail">

                            <span>Member Since</span>

                            <strong>

                                <?= e(date(
                                    'F d, Y',
                                    strtotime($profile['created_at'])
                                )) ?>

                            </strong>

                        </div>

                    </section>

                </div>


                <!-- ==========================================
                     RIGHT COLUMN
                ========================================== -->

                <div class="profile-right">


                    <!-- ==========================================
                         PERSONAL INFORMATION
                    ========================================== -->

                    <section class="profile-card">

                        <div class="profile-card-heading">

                            <h2>

                                <i class="bi bi-person"></i>

                                Personal Information

                            </h2>

                            <p>
                                Update your personal and contact details.
                            </p>

                        </div>


                        <form id="personalInfoForm"
                              method="POST"
                              action="profile.php">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">


                            <div class="profile-form-grid">


                                <!-- FULL NAME -->

                                <div class="profile-form-group">

                                    <label for="fullName">

                                        Full Name

                                    </label>

                                    <input
                                        type="text"
                                        id="fullName"
                                        name="full_name"
                                        maxlength="150"
                                        value="<?= e($profile['full_name']) ?>"
                                        autocomplete="name"
                                        required>

                                </div>


                                <!-- EMAIL ADDRESS -->

                                <div class="profile-form-group">

                                    <label for="email">

                                        Email Address

                                    </label>

                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        maxlength="150"
                                        value="<?= e($profile['email']) ?>"
                                        autocomplete="email"
                                        required>

                                </div>


                                <!-- PHONE NUMBER -->

                                <div class="profile-form-group">

                                    <label for="phoneNumber">

                                        Phone Number

                                    </label>

                                    <input
                                        type="tel"
                                        id="phoneNumber"
                                        name="phone_number"
                                        maxlength="11"
                                        pattern="09[0-9]{9}"
                                        value="<?= e($profile['phone_number']) ?>"
                                        placeholder="09XXXXXXXXX"
                                        autocomplete="tel"
                                        required>

                                </div>


                                <!-- ACCOUNT ROLE -->

                                <div class="profile-form-group">

                                    <label for="accountRole">

                                        Account Role

                                    </label>

                                    <input
                                        type="text"
                                        id="accountRole"
                                        value="<?= e(ucfirst($profile['role'])) ?>"
                                        readonly>

                                </div>


                                <!-- ADDRESS -->

                                <div class="profile-form-group full-width">

                                    <label for="address">

                                        Address

                                    </label>

                                    <textarea
                                        id="address"
                                        name="address"
                                        rows="3"
                                        maxlength="255"
                                        autocomplete="street-address"
                                        placeholder="Enter your address"><?= e($profile['address'] ?? '') ?></textarea>

                                </div>

                            </div>


                            <!-- FORM ACTIONS -->

                            <div class="profile-form-actions">

                                <button
                                    type="reset"
                                    class="profile-outline-btn">

                                    Reset

                                </button>


                                <button
                                    type="submit"
                                    id="saveProfileBtn"
                                    class="profile-primary-btn">

                                    <i class="bi bi-check-lg"></i>

                                    Save Changes

                                </button>

                            </div>

                        </form>

                    </section>


                    <!-- ==========================================
                         CHANGE PASSWORD
                    ========================================== -->

                    <section class="profile-card">

                        <div class="profile-card-heading">

                            <h2>

                                <i class="bi bi-shield-lock"></i>

                                Change Password

                            </h2>

                            <p>
                                Keep your account secure
                                by updating your password.
                            </p>

                        </div>


                        <form id="changePasswordForm"
                              method="POST"
                              action="profile.php">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">


                            <!-- CURRENT PASSWORD -->

                            <div class="profile-form-group">

                                <label for="currentPassword">

                                    Current Password

                                </label>

                                <div class="profile-password-wrapper">

                                    <input
                                        type="password"
                                        id="currentPassword"
                                        name="current_password"
                                        maxlength="72"
                                        autocomplete="current-password"
                                        placeholder="Enter current password"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="currentPassword"
                                        aria-label="Show password">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                            </div>


                            <div class="profile-form-grid">


                                <!-- NEW PASSWORD -->

                                <div class="profile-form-group">

                                    <label for="newPassword">

                                        New Password

                                    </label>

                                    <div class="profile-password-wrapper">

                                        <input
                                            type="password"
                                            id="newPassword"
                                            name="new_password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            placeholder="Enter new password"
                                            required>

                                        <button
                                            type="button"
                                            class="profile-password-toggle"
                                            data-target="newPassword"
                                            aria-label="Show password">

                                            <i class="bi bi-eye"></i>

                                        </button>

                                    </div>

                                    <small class="password-hint">

                                        At least 8 characters.

                                    </small>

                                </div>


                                <!-- CONFIRM PASSWORD -->

                                <div class="profile-form-group">

                                    <label for="confirmPassword">

                                        Confirm New Password

                                    </label>

                                    <div class="profile-password-wrapper">

                                        <input
                                            type="password"
                                            id="confirmPassword"
                                            name="confirm_password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            placeholder="Confirm new password"
                                            required>

                                        <button
                                            type="button"
                                            class="profile-password-toggle"
                                            data-target="confirmPassword"
                                            aria-label="Show password">

                                            <i class="bi bi-eye"></i>

                                        </button>

                                    </div>

                                </div>

                            </div>


                            <!-- PASSWORD FORM ACTION -->

                            <div class="profile-form-actions">

                                <button
                                    type="submit"
                                    id="updatePasswordBtn"
                                    class="profile-primary-btn">

                                    <i class="bi bi-lock"></i>

                                    Update Password

                                </button>

                            </div>

                        </form>

                    </section>

                </div>

            </div>

        </main>


        <!-- ==========================================
             FOOTER
        ========================================== -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- JAVASCRIPT -->

<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/profile.js"></script>
</body>
</html>
