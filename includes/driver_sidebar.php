<?php

require_once __DIR__ . '/functions.php';

$currentPage = basename($_SERVER['PHP_SELF']);

$sidebarUser = current_user();

$sidebarUserId = (int) $sidebarUser['user_id'];

$pdo = db();

$sidebarUnreadCount = get_unread_notification_count(
    $sidebarUserId
);

$stmt = $pdo->prepare("
    SELECT driver_id
    FROM drivers
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$sidebarUserId]);

$sidebarDriverId = (int) $stmt->fetchColumn();

$sidebarPendingPickupCount = 0;

if ($sidebarDriverId > 0) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM pickup_requests pr

        INNER JOIN trips t
            ON t.trip_id = pr.trip_id

        WHERE t.driver_id = ?
          AND pr.request_status = 'pending'
    ");

    $stmt->execute([$sidebarDriverId]);

    $sidebarPendingPickupCount = (int) $stmt->fetchColumn();

}

$menuItems = [

    [
        'label' => 'Dashboard',
        'icon' => 'bi-grid-fill',
        'page' => 'dashboard.php'
    ],

    [
        'label' => 'My Trips',
        'icon' => 'bi-bus-front',
        'page' => 'my_trips.php'
    ],

   [
    'label' => 'Boarding',
    'icon' => 'bi-geo-alt-fill',
    'page' => 'pickup_requests.php'
],

    [
        'label' => 'Pickup Locations',
        'icon' => 'bi-geo-alt',
        'page' => 'pickup_locations.php'
    ],

    [
        'label' => 'Trip History',
        'icon' => 'bi-clock-history',
        'page' => 'trip_history.php'
    ],



];

?>

<aside class="sidebar" id="sidebar">

    <div class="sidebar-logo">
        <i class="bi bi-bus-front-fill"></i>
        <span>SAKAYTA</span>
    </div>

    <div class="sidebar-label">
        DRIVER MENU
    </div>

    <nav class="sidebar-nav">

        <?php foreach ($menuItems as $item): ?>

            <?php
            $isActive = $currentPage === $item['page'];
            ?>

            <a href="<?= BASE_URL . 'driver/' . e($item['page']) ?>"
               class="nav-link <?= $isActive ? 'active' : '' ?>"
               title="<?= e($item['label']) ?>"
               aria-label="<?= e($item['label']) ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>

                <i class="bi <?= e($item['icon']) ?>"></i>

                <span class="menu-text">
                    <?= e($item['label']) ?>
                </span>

                <?php if ($item['page'] === 'pickup_requests.php'): ?>

                    <span
                        class="sidebar-notification-badge"
                        data-menu-count="pickup-requests"
                        aria-label="<?= $sidebarPendingPickupCount ?> pending pickup requests"
                        <?= $sidebarPendingPickupCount === 0 ? 'hidden' : '' ?>>

                        <?= $sidebarPendingPickupCount > 99
                            ? '99+'
                            : $sidebarPendingPickupCount ?>

                    </span>

                <?php endif; ?>

                <?php if ($item['page'] === 'notifications.php'): ?>

                    <span
                        class="sidebar-notification-badge"
                        data-notification-count
                        aria-label="<?= $sidebarUnreadCount ?> unread notifications"
                        <?= $sidebarUnreadCount === 0 ? 'hidden' : '' ?>>

                        <?= $sidebarUnreadCount > 99
                            ? '99+'
                            : $sidebarUnreadCount ?>

                    </span>

                <?php endif; ?>

            </a>

        <?php endforeach; ?>

    </nav>


    <div class="sidebar-bottom">

        <form method="POST"
              action="<?= BASE_URL ?>auth/logout.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <button type="submit"
                    class="logout-btn"
                    title="Logout"
                    aria-label="Logout">

                <i class="bi bi-box-arrow-right"></i>
                <span>Logout</span>

            </button>

        </form>

    </div>

</aside>
