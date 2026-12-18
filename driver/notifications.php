<?php

require_once __DIR__ . '/../includes/functions.php';

require_notification_access('driver');

$pageTitle = 'Notifications';

$pdo = db();
$user = current_user();
$userId = (int) $user['user_id'];

$stmt = $pdo->prepare("
    SELECT
        notification_id,
        title,
        message,
        notification_type,
        is_read,
        created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC, notification_id DESC
");

$stmt->execute([$userId]);

$notifications = $stmt->fetchAll();

$totalNotifications = count($notifications);
$unreadNotifications = 0;

foreach ($notifications as $notification) {
    if ((int) $notification['is_read'] === 0) {
        $unreadNotifications++;
    }
}

$readNotifications =
    $totalNotifications - $unreadNotifications;

$notificationIcons = [
    'trip' => 'bus-front-fill',
    'pickup' => 'geo-alt-fill',
    'account' => 'person-check-fill',
    'system' => 'bell-fill'
];

$notificationLabels = [
    'trip' => 'Trip Update',
    'pickup' => 'Pickup Request',
    'account' => 'Account Update',
    'system' => 'System Notification'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Notifications | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/notifications.css">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/driver_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content notifications-page">

            <!-- PAGE HEADING -->

            <div class="notification-heading">

                <div>

                    <h1>Notifications</h1>

                    <p>
                        Stay updated with your assigned trips,
                        passenger pickup requests, account
                        verification and system announcements.
                    </p>

                </div>

                <button type="button"
                        id="markAllReadBtn"
                        class="mark-all-read-btn"
                        <?= $unreadNotifications === 0
                            ? 'disabled' : '' ?>>

                    <i class="bi bi-check2-all"></i>

                    Mark All as Read

                </button>

            </div>

            <!-- NOTIFICATION STATISTICS -->

            <section class="notification-stats">

                <div class="notification-stat-card">

                    <div class="notification-stat-icon total">
                        <i class="bi bi-bell-fill"></i>
                    </div>

                    <div>

                        <span>Total Notifications</span>

                        <h2 id="totalNotificationCount">
                            <?= $totalNotifications ?>
                        </h2>

                    </div>

                </div>

                <div class="notification-stat-card">

                    <div class="notification-stat-icon unread">
                        <i class="bi bi-envelope-fill"></i>
                    </div>

                    <div>

                        <span>Unread</span>

                        <h2 id="unreadNotificationCount">
                            <?= $unreadNotifications ?>
                        </h2>

                    </div>

                </div>

                <div class="notification-stat-card">

                    <div class="notification-stat-icon read">
                        <i class="bi bi-envelope-open-fill"></i>
                    </div>

                    <div>

                        <span>Read</span>

                        <h2 id="readNotificationCount">
                            <?= $readNotifications ?>
                        </h2>

                    </div>

                </div>

            </section>

            <!-- RESPONSE MESSAGE -->

            <div id="notificationMessage"
                 role="status"
                 hidden></div>

            <!-- NOTIFICATIONS PANEL -->

            <section class="notification-panel">

                <div class="notification-panel-header">

                    <h2>Recent Notifications</h2>

                </div>

                <!-- FILTERS -->

                <div class="notification-filters">

                    <button type="button"
                            class="notification-filter-btn active"
                            data-filter="all"
                            aria-pressed="true">

                        All

                    </button>

                    <button type="button"
                            class="notification-filter-btn"
                            data-filter="unread"
                            aria-pressed="false">

                        Unread

                        <span id="unreadFilterCount">
                            <?= $unreadNotifications ?>
                        </span>

                    </button>

                    <button type="button"
                            class="notification-filter-btn"
                            data-filter="read"
                            aria-pressed="false">

                        Read

                    </button>

                </div>

                <!-- NOTIFICATION LIST -->

                <div id="notificationList"
                     class="notification-list">

                    <?php foreach ($notifications as $notification): ?>

                        <?php

                        $isRead =
                            (int) $notification['is_read'] === 1;

                        $type =
                            $notification['notification_type'];

                        $icon =
                            $notificationIcons[$type]
                            ?? 'bell-fill';

                        $label =
                            $notificationLabels[$type]
                            ?? 'Notification';

                        ?>

                        <article
                            class="notification-item <?= $isRead
                                ? 'read' : 'unread' ?>"

                            data-notification-id="<?= (int)
                                $notification['notification_id'] ?>"

                            data-status="<?= $isRead
                                ? 'read' : 'unread' ?>">

                            <div class="notification-icon <?= e($type) ?>">

                                <i class="bi bi-<?= e($icon) ?>"></i>

                            </div>

                            <div class="notification-content">

                                <div class="notification-title-row">

                                    <h3>
                                        <?= e($notification['title']) ?>
                                    </h3>

                                    <span
                                        class="notification-unread-dot"
                                        <?= $isRead ? 'hidden' : '' ?>>
                                    </span>

                                </div>

                                <p>
                                    <?= nl2br(
                                        e($notification['message'])
                                    ) ?>
                                </p>

                                <div class="notification-meta">

                                    <span class="notification-type">
                                        <?= e($label) ?>
                                    </span>

                                    <span class="notification-time">

                                        <i class="bi bi-clock"></i>

                                        <?= date(
                                            'M d, Y - h:i A',
                                            strtotime(
                                                $notification['created_at']
                                            )
                                        ) ?>

                                    </span>

                                </div>

                            </div>

                            <div class="notification-actions">

                                <button
                                    type="button"
                                    class="mark-read-btn"

                                    data-notification-id="<?= (int)
                                        $notification['notification_id'] ?>"

                                    <?= $isRead ? 'hidden' : '' ?>

                                    title="Mark as read"
                                    aria-label="Mark notification as read">

                                    <i class="bi bi-check2"></i>

                                    Mark as Read

                                </button>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

                <!-- EMPTY STATE -->

                <div id="noNotificationResults"
                     class="notification-empty"
                     <?= $totalNotifications > 0
                         ? 'hidden' : '' ?>>

                    <i class="bi bi-bell-slash"></i>

                    <h3 id="noNotificationTitle">
                        No Notifications Yet
                    </h3>

                    <p id="noNotificationText">
                        Your trip updates and passenger
                        pickup notifications will appear here.
                    </p>

                </div>

            </section>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/notifications.js"></script>

</body>
</html>