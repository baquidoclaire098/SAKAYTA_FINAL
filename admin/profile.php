<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'My Profile';

$pdo = db();

$user = current_user();

$userId = (int) $user['user_id'];


// ==========================================
// RETRIEVE ADMIN PROFILE
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        user_id,
        full_name,
        email,
        phone_number,
        role,
        account_status,
        profile_image,
        created_at
    FROM users
    WHERE user_id = ?
      AND role = 'admin'
    LIMIT 1
");

$stmt->execute([$userId]);

$profile = $stmt->fetch();

if (!$profile) {

    http_response_code(404);

    exit('Administrator profile not found.');

}


// ==========================================
// PROFILE IMAGE
// ==========================================

$profileImage = '';

if (!empty($profile['profile_image'])) {

    $fileName = basename($profile['profile_image']);

    $filePath = __DIR__ .
        '/../uploads/profiles/' .
        $fileName;

    if (
        preg_match(
            '/^[a-f0-9]{32}\.(jpg|png|webp)$/i',
            $fileName
        ) &&
        is_file($filePath)
    ) {

        $profileImage =
            BASE_URL .
            'uploads/profiles/' .
            rawurlencode($fileName);

    }

}

$hasProfileImage = $profileImage !== '';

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
          href="../assets/css/dashboard.css">

  <link rel="stylesheet"
      href="../assets/css/admin_profile.css?v=2">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content profile-page">

            <!-- PAGE HEADING -->

            <div class="profile-heading">

                <h1>My Profile</h1>

                <p>
                    Manage your personal information
                    and account security.
                </p>

            </div>


            <!-- RESPONSE MESSAGE -->

            <div id="profileMessage"
                 role="status"
                 hidden></div>


            <div class="profile-layout">


                <!-- LEFT SIDE: PROFILE SUMMARY -->

                <aside class="profile-sidebar">

                    <section class="profile-card profile-summary-card">

                        <div class="profile-avatar">

                            <img
                                id="profileImagePreview"
                                <?php if ($hasProfileImage): ?>
                                    src="<?= e($profileImage) ?>"
                                <?php endif; ?>
                                alt="Administrator profile picture"
                                <?= !$hasProfileImage
                                    ? 'hidden'
                                    : '' ?>>

                            <div
                                id="profileDefaultIcon"
                                class="profile-default-icon"
                                <?= $hasProfileImage
                                    ? 'hidden'
                                    : '' ?>>

                                <i class="bi bi-person-fill"></i>

                            </div>

                            <button
                                type="button"
                                id="changePhotoBtn"
                                class="change-photo-btn"
                                title="Change profile picture"
                                aria-label="Change profile picture">

                                <i class="bi bi-camera-fill"></i>

                            </button>

                        </div>


                        <h2 id="profileDisplayName">

                            <?= e($profile['full_name']) ?>

                        </h2>

                        <p class="profile-role">

                            Administrator

                        </p>

                        <span class="profile-status active">

                            <i class="bi bi-check-circle-fill"></i>

                            Active Account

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
                                    type="submit"
                                    id="uploadPhotoBtn"
                                    class="profile-primary-btn"
                                    hidden>

                                    <i class="bi bi-upload"></i>

                                    Upload Photo

                                </button>

                                <button
                                    type="button"
                                    id="removePhotoBtn"
                                    class="profile-secondary-btn"
                                    <?= !$hasProfileImage
                                        ? 'hidden'
                                        : '' ?>>

                                    <i class="bi bi-trash"></i>

                                    Remove Photo

                                </button>

                            </div>

                        </form>


                        <p class="profile-photo-hint">

                            JPG, PNG or WEBP.<br>

                            Maximum file size: 2 MB.

                        </p>


                        <!-- ACCOUNT INFORMATION -->

                        <div class="profile-account-info">

                            <div class="profile-info-item">

                                <span>Account ID</span>

                                <strong>

                                    #ADM-<?= str_pad(
                                        (string) $userId,
                                        5,
                                        '0',
                                        STR_PAD_LEFT
                                    ) ?>

                                </strong>

                            </div>

                            <div class="profile-info-item">

                                <span>Account Role</span>

                                <strong>Administrator</strong>

                            </div>

                            <div class="profile-info-item">

                                <span>Member Since</span>

                                <strong>

                                    <?= date(
                                        'M d, Y',
                                        strtotime(
                                            $profile['created_at']
                                        )
                                    ) ?>

                                </strong>

                            </div>

                        </div>

                    </section>

                </aside>


                <!-- RIGHT SIDE -->

                <div class="profile-main">


                    <!-- PERSONAL INFORMATION -->

                    <section class="profile-card">

                        <div class="profile-card-header">

                            <div class="profile-card-icon">

                                <i class="bi bi-person-vcard"></i>

                            </div>

                            <div>

                                <h2>Personal Information</h2>

                                <p>
                                    Update your account details.
                                </p>

                            </div>

                        </div>


                        <form
                            id="personalInfoForm"
                            method="post">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">

                            <!-- FULL NAME -->

                            <div class="profile-form-group">

                                <label for="fullName">

                                    Full Name

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-person"></i>

                                    <input
                                        type="text"
                                        id="fullName"
                                        name="full_name"
                                        maxlength="150"
                                        autocomplete="name"
                                        value="<?= e(
                                            $profile['full_name']
                                        ) ?>"
                                        required>

                                </div>

                            </div>


                            <!-- EMAIL ADDRESS -->

                            <div class="profile-form-group">

                                <label for="email">

                                    Email Address

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-envelope"></i>

                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        maxlength="150"
                                        autocomplete="email"
                                        value="<?= e(
                                            $profile['email']
                                        ) ?>"
                                        required>

                                </div>

                            </div>


                            <!-- PHONE NUMBER -->

                            <div class="profile-form-group">

                                <label for="phoneNumber">

                                    Phone Number

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-telephone"></i>

                                    <input
                                        type="tel"
                                        id="phoneNumber"
                                        name="phone_number"
                                        maxlength="11"
                                        pattern="09[0-9]{9}"
                                        autocomplete="tel"
                                        value="<?= e(
                                            $profile['phone_number'] ?? ''
                                        ) ?>"
                                        required>

                                </div>

                            </div>


                            <!-- ACCOUNT ROLE -->

                            <div class="profile-form-group">

                                <label for="accountRole">

                                    Account Role

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-shield-check"></i>

                                    <input
                                        type="text"
                                        id="accountRole"
                                        value="Administrator"
                                        readonly>

                                </div>

                            </div>


                            <!-- ACCOUNT STATUS -->

                            <div class="profile-form-group">

                                <label for="accountStatus">

                                    Account Status

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-check-circle"></i>

                                    <input
                                        type="text"
                                        id="accountStatus"
                                        value="<?= e(
                                            ucfirst(
                                                $profile['account_status']
                                            )
                                        ) ?>"
                                        readonly>

                                </div>

                            </div>


                            <!-- COMPATIBILITY WITH SHARED JS -->

                            <input
                                type="hidden"
                                id="address"
                                name="address"
                                value="">


                            <div class="profile-form-actions">

                                <button
                                    type="submit"
                                    id="saveProfileBtn"
                                    class="profile-primary-btn">

                                    <i class="bi bi-check2-circle"></i>

                                    Save Changes

                                </button>

                            </div>

                        </form>

                    </section>


                    <!-- CHANGE PASSWORD -->

                    <section class="profile-card">

                        <div class="profile-card-header">

                            <div class="profile-card-icon">

                                <i class="bi bi-shield-lock"></i>

                            </div>

                            <div>

                                <h2>Change Password</h2>

                                <p>
                                    Keep your account secure.
                                </p>

                            </div>

                        </div>


                        <form
                            id="changePasswordForm"
                            method="post">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">


                            <!-- CURRENT PASSWORD -->

                            <div class="profile-form-group">

                                <label for="currentPassword">

                                    Current Password

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-lock"></i>

                                    <input
                                        type="password"
                                        id="currentPassword"
                                        name="current_password"
                                        autocomplete="current-password"
                                        placeholder="Enter current password"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="currentPassword"
                                        aria-label="Show or hide current password">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                            </div>


                            <!-- NEW PASSWORD -->

                            <div class="profile-form-group">

                                <label for="newPassword">

                                    New Password

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-lock"></i>

                                    <input
                                        type="password"
                                        id="newPassword"
                                        name="new_password"
                                        autocomplete="new-password"
                                        minlength="8"
                                        maxlength="72"
                                        placeholder="Enter new password"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="newPassword"
                                        aria-label="Show or hide new password">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                                <small class="profile-input-hint">

                                    Password must contain at least
                                    8 characters.

                                </small>

                            </div>


                            <!-- CONFIRM PASSWORD -->

                            <div class="profile-form-group">

                                <label for="confirmPassword">

                                    Confirm New Password

                                </label>

                                <div class="profile-input-wrapper">

                                    <i class="bi bi-lock"></i>

                                    <input
                                        type="password"
                                        id="confirmPassword"
                                        name="confirm_password"
                                        autocomplete="new-password"
                                        minlength="8"
                                        maxlength="72"
                                        placeholder="Confirm new password"
                                        required>

                                    <button
                                        type="button"
                                        class="profile-password-toggle"
                                        data-target="confirmPassword"
                                        aria-label="Show or hide password confirmation">

                                        <i class="bi bi-eye"></i>

                                    </button>

                                </div>

                            </div>


                            <div class="profile-form-actions">

                                <button
                                    type="submit"
                                    id="updatePasswordBtn"
                                    class="profile-primary-btn">

                                    <i class="bi bi-shield-check"></i>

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