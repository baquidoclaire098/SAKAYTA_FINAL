<?php

$topbarUser = current_user();

$topbarRole = $topbarUser['role'];

$topbarName = $topbarUser['full_name'];

$topbarUserId = (int) $topbarUser['user_id'];

$topbarStmt = db()->prepare("
    SELECT
        full_name,
        profile_image
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

$topbarStmt->execute([$topbarUserId]);

$topbarProfile = $topbarStmt->fetch();

if ($topbarProfile) {

    $topbarName = $topbarProfile['full_name'];

}

$topbarProfileImage = null;

if (!empty($topbarProfile['profile_image'])) {

    $topbarImageName = basename(
        $topbarProfile['profile_image']
    );

    $topbarImagePath =
        __DIR__ . '/../uploads/profiles/' .
        $topbarImageName;

    if (is_file($topbarImagePath)) {

        $topbarProfileImage =
            BASE_URL . 'uploads/profiles/' .
            rawurlencode($topbarImageName);

    }

}

$unreadCount = get_unread_notification_count(
    $topbarUserId
);

?>

<header class="topbar">

    <div class="topbar-left">

        <button type="button"
                class="sidebar-toggle"
                id="sidebarToggle"
                aria-label="Toggle sidebar">

            <i class="bi bi-list"></i>

        </button>

        <h2><?= e($pageTitle ?? 'Dashboard') ?></h2>

    </div>


    <div class="topbar-right">

        <a href="<?= BASE_URL . e($topbarRole) ?>/notifications.php"
           class="notification-btn"
          aria-label="<?= $unreadCount ?> unread notifications"
           title="Notifications">

            <i class="bi bi-bell"></i>

            <span
                class="notification-badge"
                data-notification-count
                aria-label="Unread notifications"
                <?= $unreadCount === 0
                    ? 'hidden'
                    : '' ?>>

                <?= $unreadCount > 99
                    ? '99+'
                    : $unreadCount ?>

            </span>

        </a>

        <div class="profile-menu">

            <button type="button"
                    class="profile-toggle"
                    id="profileToggle"
                    aria-expanded="false"
                    aria-controls="profileDropdown">

                <div class="profile-avatar">

                    <img
                        class="topbar-profile-image"
                        data-profile-image
                        <?php if ($topbarProfileImage): ?>

                            src="<?= e($topbarProfileImage) ?>"

                        <?php else: ?>

                            hidden

                        <?php endif; ?>

                        alt="Profile picture">

                    <i
                        class="bi bi-person-fill"
                        data-profile-icon
                        <?= $topbarProfileImage
                            ? 'hidden'
                            : '' ?>>
                    </i>

                </div>

                <div class="profile-info">

                    <strong data-profile-name>

                        <?= e($topbarName) ?>

                    </strong>

                    <small>

                        <?= e(ucfirst($topbarRole)) ?>

                    </small>

                </div>

                <i class="bi bi-chevron-down dropdown-arrow"></i>

            </button>

            <div class="profile-dropdown"
                 id="profileDropdown">

                <a href="<?= BASE_URL . e($topbarRole) ?>/profile.php">

                    <i class="bi bi-person"></i>

                    My Profile

                </a>

                <form method="POST"
                      action="<?= BASE_URL ?>auth/logout.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrf_token()) ?>">

                    <button type="submit">

                        <i class="bi bi-box-arrow-right"></i>

                        Logout

                    </button>

                </form>

            </div>

        </div>

    </div>

</header>
