<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('driver');

$pageTitle = 'My Profile';

$pdo = db();
$user = current_user();

// RETRIEVE DRIVER PROFILE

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
        d.driver_id,
        d.license_number,
        d.license_expiry,
        d.availability_status
    FROM users u
    JOIN drivers d
        ON d.user_id = u.user_id
    WHERE u.user_id = ?
      AND u.role = 'driver'
    LIMIT 1
");

$stmt->execute([$user['user_id']]);

$profile = $stmt->fetch();

if (!$profile) {
    http_response_code(404);
    exit('Driver profile not found.');
}

// PROFILE IMAGE

$profileImage = '';

$imageName = basename(
    (string) ($profile['profile_image'] ?? '')
);

if (
    preg_match(
        '/^[a-f0-9]{32}\.(jpg|png|webp)$/i',
        $imageName
    ) &&
    is_file(
        __DIR__ . '/../uploads/profiles/' . $imageName
    )
) {
    $profileImage =
        BASE_URL . 'uploads/profiles/' . $imageName;
}

// DRIVER VERIFICATION

$isVerified = is_driver_verified(
    (int) $profile['user_id']
);

$licenseValid =
    !empty($profile['license_expiry']) &&
    $profile['license_expiry'] >= date('Y-m-d');

// RETRIEVE AUTHORIZED VEHICLES

$stmt = $pdo->prepare("
    SELECT
        dv.verification_id,
        dv.verification_status,
        dv.reviewed_at,
        v.vehicle_id,
        v.vehicle_name,
        v.plate_number,
        v.unit_number,
        v.operator_name,
        v.seating_capacity,
        v.vehicle_status,
        vt.type_name
    FROM driver_vehicle_verifications dv
    JOIN vehicles v
        ON v.vehicle_id = dv.vehicle_id
    JOIN vehicle_types vt
        ON vt.type_id = v.type_id
    WHERE dv.driver_id = ?
      AND dv.verification_status = 'approved'
    ORDER BY v.vehicle_name ASC
");

$stmt->execute([$profile['driver_id']]);

$authorizedVehicles = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>My Profile | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">

    <link rel="stylesheet"
          href="../assets/css/driver_profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/driver_profile.css') ?>">

</head>
<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/driver_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content driver-profile-page">

        <!-- DRIVER ACCOUNT BANNER -->

<section class="dp-account-banner">

    <div class="dp-account-content">

        <span class="dp-account-label">
            SAKAYTA · DRIVER ACCOUNT
        </span>

        <h1>Your profile, your journey.</h1>

        <p>
            Manage your personal information,
            driving credentials, authorized vehicles
            and account security in one place.
        </p>

        <div class="dp-account-tag">

            <i class="bi bi-shield-check"></i>

            Driver Account Center

        </div>

    </div>

    <div class="dp-account-art"
         aria-hidden="true">

        <svg viewBox="0 0 320 250"
             xmlns="http://www.w3.org/2000/svg">

            <!-- BACKGROUND -->

            <circle cx="160"
                    cy="125"
                    r="112"
                    fill="#FFFFFF"
                    opacity=".05"/>

            <circle cx="160"
                    cy="125"
                    r="95"
                    fill="none"
                    stroke="#FFFFFF"
                    stroke-width="1"
                    opacity=".12"/>

            <!-- DRIVER ID CARD -->

            <g class="dp-art-id">

                <g transform="rotate(-8 145 110)">

                    <rect x="30"
                          y="45"
                          width="240"
                          height="145"
                          rx="18"
                          fill="#EAF5F0"/>

                    <path d="M30 63
                             Q30 45 48 45
                             H252
                             Q270 45 270 63
                             V76 H30Z"
                          fill="#49B89B"/>

                    <circle cx="90"
                            cy="125"
                            r="35"
                            fill="#B6DCD0"/>

                    <circle cx="90"
                            cy="115"
                            r="13"
                            fill="#087F68"/>

                    <path d="M65 149
                             Q65 127 90 127
                             Q115 127 115 149"
                          fill="#087F68"/>

                    <rect x="145"
                          y="100"
                          width="100"
                          height="10"
                          rx="5"
                          fill="#87B9A9"/>

                    <rect x="145"
                          y="122"
                          width="75"
                          height="8"
                          rx="4"
                          fill="#87B9A9"/>

                    <rect x="145"
                          y="143"
                          width="85"
                          height="8"
                          rx="4"
                          fill="#87B9A9"/>

                    <rect x="145"
                          y="163"
                          width="60"
                          height="8"
                          rx="4"
                          fill="#87B9A9"/>

                </g>

            </g>

            <!-- SECURITY SHIELD -->

            <g class="dp-art-shield">

                <path d="M240 135
                         L292 153
                         V185
                         Q292 217 240 235
                         Q188 217 188 185
                         V153Z"
                      fill="#087F68"
                      stroke="#A7F3D0"
                      stroke-width="3"/>

                <path d="M218 182
                         L233 197
                         L265 166"
                      fill="none"
                      stroke="#FFFFFF"
                      stroke-width="8"
                      stroke-linecap="round"
                      stroke-linejoin="round"/>

            </g>

        </svg>

    </div>

</section>

            <!-- PAGE HEADING -->

            <div class="profile-heading">

                <h1>My Profile</h1>

                <p>
                    Manage your personal information,
                    driver credentials and account security.
                </p>

            </div>

            <div id="profileMessage"
                 role="status"
                 hidden></div>

            <div class="profile-layout">

                <!-- PROFILE SIDEBAR -->

                <div class="profile-sidebar">

                    <section class="profile-card profile-summary-card">

                        <div class="profile-avatar">

                            <img
                                id="profileImagePreview"
                                src="<?= e($profileImage) ?>"
                                alt="Profile picture"
                                <?= !$profileImage ? 'hidden' : '' ?>
                            >

                            <i
                                id="profileDefaultIcon"
                                class="bi bi-person-fill"
                                <?= $profileImage ? 'hidden' : '' ?>
                            ></i>

                            <button
                                type="button"
                                id="changePhotoBtn"
                                class="change-photo-btn"
                                aria-label="Change profile photo">

                                <i class="bi bi-camera-fill"></i>

                            </button>

                        </div>

                        <h2 id="profileDisplayName">

                            <?= e($profile['full_name']) ?>

                        </h2>

                        <p class="profile-role">
                            Driver
                        </p>

                        <span class="driver-profile-badge <?= $isVerified
                            ? 'approved'
                            : 'pending' ?>">

                            <i class="bi bi-shield-check"></i>

                            <?= $isVerified
                                ? 'Verified Driver'
                                : 'Not Verified' ?>

                        </span>

                        <!-- PROFILE PHOTO FORM -->

                        <form
                            id="profilePhotoForm"
                            method="post"
                            enctype="multipart/form-data">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">

                            <input
                                type="file"
                                id="profileImageInput"
                                name="profile_image"
                                accept="image/jpeg,image/png,image/webp"
                                hidden>

                            <div class="profile-photo-actions">

                                <button
                                    type="button"
                                    id="selectPhotoBtn"
                                    class="driver-profile-btn secondary">

                                    <i class="bi bi-camera"></i>
                                    Change Photo

                                </button>

                                <button
                                    type="submit"
                                    id="uploadPhotoBtn"
                                    class="driver-profile-btn"
                                    hidden>

                                    Upload Photo

                                </button>

                                <button
                                    type="button"
                                    id="removePhotoBtn"
                                    class="driver-profile-btn danger"
                                    <?= !$profileImage ? 'hidden' : '' ?>>

                                    Remove Photo

                                </button>

                            </div>

                        </form>

                        <p class="driver-profile-hint">

                            JPG, PNG or WEBP.
                            Maximum file size: 2 MB.

                        </p>

                        <div class="profile-account-info">

                            <div>

                                <span>Driver ID</span>

                                <strong>
                                    #DRV-<?= str_pad(
                                        (string) $profile['driver_id'],
                                        5,
                                        '0',
                                        STR_PAD_LEFT
                                    ) ?>
                                </strong>

                            </div>

                            <div>

                                <span>Account Status</span>

                                <strong>
                                    <?= e(ucfirst(
                                        $profile['account_status']
                                    )) ?>
                                </strong>

                            </div>

                            <div>

                                <span>Member Since</span>

                                <strong>
                                    <?= date(
                                        'M d, Y',
                                        strtotime($profile['created_at'])
                                    ) ?>
                                </strong>

                            </div>

                        </div>

                    </section>

                </div>

                <!-- MAIN PROFILE CONTENT -->

                <div class="profile-main">

                    <!-- PERSONAL INFORMATION -->

                    <section class="profile-card">

                        <div class="profile-card-header">

                            <div class="profile-card-icon">

                                <i class="bi bi-person-fill"></i>

                            </div>

                            <div>

                                <h2>Personal Information</h2>

                                <p>
                                    Update your personal and
                                    contact information.
                                </p>

                            </div>

                        </div>

                        <form id="personalInfoForm"
                              method="post">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">

                            <input
                                type="hidden"
                                id="address"
                                name="address"
                                value="">

                            <div class="driver-profile-form-grid">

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
                                        required>

                                </div>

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
                                        required>

                                </div>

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
                                        required>

                                </div>

                                <div class="profile-form-group">

                                    <label for="accountRole">
                                        Account Role
                                    </label>

                                    <input
                                        type="text"
                                        id="accountRole"
                                        value="Driver"
                                        readonly>

                                </div>

                                <div class="profile-form-group">

                                    <label for="accountStatus">
                                        Account Status
                                    </label>

                                    <input
                                        type="text"
                                        id="accountStatus"
                                        value="<?= e(ucfirst(
                                            $profile['account_status']
                                        )) ?>"
                                        readonly>

                                </div>

                            </div>

                            <div class="driver-profile-form-actions">

                                <button
                                    type="submit"
                                    id="saveProfileBtn"
                                    class="driver-profile-btn">

                                    <i class="bi bi-check-circle"></i>
                                    Save Changes

                                </button>

                            </div>

                        </form>

                    </section>

                    <!-- DRIVER INFORMATION -->

                    <section class="profile-card">

                        <div class="profile-card-header">

                            <div class="profile-card-icon">

                                <i class="bi bi-person-vcard-fill"></i>

                            </div>

                            <div>

                                <h2>Driver Information</h2>

                                <p>
                                    View your registered driver's
                                    license and verification details.
                                </p>

                            </div>

                        </div>

                        <div class="driver-profile-form-grid">

                            <div class="profile-form-group">

                                <label>
                                    Driver's License Number
                                </label>

                                <input
                                    type="text"
                                    value="<?= e($profile['license_number']) ?>"
                                    readonly>

                            </div>

                            <div class="profile-form-group">

                                <label>
                                    License Expiration Date
                                </label>

                                <input
                                    type="text"
                                    value="<?= e(
                                        $profile['license_expiry']
                                            ? date(
                                                'M d, Y',
                                                strtotime(
                                                    $profile['license_expiry']
                                                )
                                            )
                                            : 'Not recorded'
                                    ) ?>"
                                    readonly>

                            </div>

                            <div class="profile-form-group">

                                <label>License Status</label>

                                <span class="driver-profile-badge <?= $licenseValid
                                    ? 'approved'
                                    : 'expired' ?>">

                                    <?= $licenseValid
                                        ? 'Valid'
                                        : 'Expired or Invalid' ?>

                                </span>

                            </div>

                            <div class="profile-form-group">

                                <label>Verification Status</label>

                                <span class="driver-profile-badge <?= $isVerified
                                    ? 'approved'
                                    : 'pending' ?>">

                                    <?= $isVerified
                                        ? 'Approved'
                                        : 'Not Verified' ?>

                                </span>

                            </div>

                            <div class="profile-form-group">

                                <label>Availability Status</label>

                                <span class="driver-profile-badge <?= 
                                    $profile['availability_status'] === 'available'
                                        ? 'approved'
                                        : 'unavailable' ?>">

                                    <?= e(ucfirst(
                                        $profile['availability_status']
                                    )) ?>

                                </span>

                            </div>

                        </div>

                        <?php if (!$licenseValid): ?>

                            <div class="driver-profile-notice warning">

                                <i class="bi bi-exclamation-triangle-fill"></i>

                                <p>
                                    Your driver's license is expired
                                    or invalid. Contact the administrator
                                    before accepting new trips.
                                </p>

                            </div>

                        <?php endif; ?>

                        <div class="driver-profile-notice">

                            <i class="bi bi-info-circle-fill"></i>

                            <p>
                                Driver's license and verification
                                information cannot be edited directly.
                                Contact the administrator for credential
                                corrections or renewal.
                            </p>

                        </div>

                        <a href="dashboard.php"
                           class="driver-profile-btn secondary">

                            <i class="bi bi-toggle-on"></i>
                            Manage Availability

                        </a>

                    </section>

                    <!-- AUTHORIZED VEHICLES -->

                    <section class="profile-card">

                        <div class="profile-card-header">

                            <div class="profile-card-icon">

                                <i class="bi bi-bus-front-fill"></i>

                            </div>

                            <div>

                                <h2>Authorized Vehicles</h2>

                                <p>
                                    Vehicles approved by the
                                    administrator for your account.
                                </p>

                            </div>

                        </div>

                        <?php if (!$authorizedVehicles): ?>

                            <div class="driver-vehicle-empty">

                                <i class="bi bi-bus-front"></i>

                                <h3>No Authorized Vehicles</h3>

                                <p>
                                    Approved vehicle authorizations
                                    will appear here.
                                </p>

                            </div>

                        <?php else: ?>

                            <div class="driver-vehicle-list">

                                <?php foreach (
                                    $authorizedVehicles as $vehicle
                                ): ?>

                                    <article class="driver-vehicle-card">

                                        <div class="driver-vehicle-header">

                                            <div class="driver-vehicle-icon">

                                                <i class="bi <?= strtolower(
                                                    $vehicle['type_name']
                                                ) === 'van'
                                                    ? 'bi-truck-front-fill'
                                                    : 'bi-bus-front-fill' ?>">
                                                </i>

                                            </div>

                                            <div class="driver-vehicle-name">

                                                <h3>
                                                    <?= e(
                                                        $vehicle['vehicle_name']
                                                    ) ?>
                                                </h3>

                                                <p>
                                                    <?= e(
                                                        $vehicle['type_name']
                                                    ) ?>
                                                </p>

                                            </div>

                                            <span class="driver-profile-badge approved">

                                                Approved

                                            </span>

                                        </div>

                                        <div class="driver-vehicle-details">

                                            <div>

                                                <span>Plate Number</span>

                                                <strong>
                                                    <?= e(
                                                        $vehicle['plate_number']
                                                    ) ?>
                                                </strong>

                                            </div>

                                            <div>

                                                <span>Unit Number</span>

                                                <strong>
                                                    <?= e(
                                                        $vehicle['unit_number']
                                                            ?: 'Not assigned'
                                                    ) ?>
                                                </strong>

                                            </div>

                                            <div>

                                                <span>Operator</span>

                                                <strong>
                                                    <?= e(
                                                        $vehicle['operator_name']
                                                            ?: 'Not recorded'
                                                    ) ?>
                                                </strong>

                                            </div>

                                            <div>

                                                <span>Seating Capacity</span>

                                                <strong>
                                                    <?= (int)
                                                        $vehicle['seating_capacity'] ?>
                                                    seats
                                                </strong>

                                            </div>

                                            <div>

                                                <span>Vehicle Status</span>

                                                <strong>
                                                    <?= e(ucfirst(
                                                        $vehicle['vehicle_status']
                                                    )) ?>
                                                </strong>

                                            </div>

                                            <div>

                                                <span>Approved On</span>

                                                <strong>
                                                    <?= $vehicle['reviewed_at']
                                                        ? date(
                                                            'M d, Y',
                                                            strtotime(
                                                                $vehicle['reviewed_at']
                                                            )
                                                        )
                                                        : 'Not recorded' ?>
                                                </strong>

                                            </div>

                                        </div>

                                    </article>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                        <div class="driver-profile-notice">

                            <i class="bi bi-info-circle-fill"></i>

                            <p>
                                Vehicle authorization does not
                                automatically assign a trip.
                                Trip assignments are managed
                                by the administrator.
                            </p>

                        </div>

                    </section>

                    <!-- CHANGE PASSWORD -->

                    <section class="profile-card">

                        <div class="profile-card-header">

                            <div class="profile-card-icon">

                                <i class="bi bi-shield-lock-fill"></i>

                            </div>

                            <div>

                                <h2>Change Password</h2>

                                <p>
                                    Keep your account secure
                                    by updating your password.
                                </p>

                            </div>

                        </div>

                        <form id="changePasswordForm"
                              method="post">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">

                            <div class="profile-form-group">

                                <label for="currentPassword">
                                    Current Password
                                </label>

                                <div class="driver-password-wrapper">

                                    <input
                                        type="password"
                                        id="currentPassword"
                                        name="current_password"
                                        autocomplete="current-password"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="currentPassword"
                                        aria-label="Toggle current password">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                            </div>

                            <div class="profile-form-group">

                                <label for="newPassword">
                                    New Password
                                </label>

                                <div class="driver-password-wrapper">

                                    <input
                                        type="password"
                                        id="newPassword"
                                        name="new_password"
                                        autocomplete="new-password"
                                        minlength="8"
                                        maxlength="72"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="newPassword"
                                        aria-label="Toggle new password">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                                <small class="driver-profile-hint">
                                    Use at least 8 characters.
                                </small>

                            </div>

                            <div class="profile-form-group">

                                <label for="confirmPassword">
                                    Confirm New Password
                                </label>

                                <div class="driver-password-wrapper">

                                    <input
                                        type="password"
                                        id="confirmPassword"
                                        name="confirm_password"
                                        autocomplete="new-password"
                                        minlength="8"
                                        maxlength="72"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="confirmPassword"
                                        aria-label="Toggle confirm password">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                            </div>

                            <div class="driver-profile-form-actions">

                                <button
                                    type="submit"
                                    id="updatePasswordBtn"
                                    class="driver-profile-btn">

                                    <i class="bi bi-lock-fill"></i>
                                    Update Password

                                </button>

                            </div>

                        </form>

                    </section>

                </div>

            </div>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/profile.js"></script>

</body>
</html>