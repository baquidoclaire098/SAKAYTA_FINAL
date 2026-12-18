<?php

require_once __DIR__ . '/functions.php';

$activePage = basename($_SERVER['PHP_SELF']);

$sidebarUser = current_user();

$sidebarUserId = (int) ($sidebarUser['user_id'] ?? 0);

$pdo = db();

$sidebarUnreadCount = $sidebarUser
    ? get_unread_notification_count($sidebarUserId)
    : 0;

$sidebarPassengerId = 0;

if ($sidebarUserId > 0) {

    $stmt = $pdo->prepare("
        SELECT passenger_id
        FROM passengers
        WHERE user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$sidebarUserId]);

    $sidebarPassengerId = (int) $stmt->fetchColumn();

}

$sidebarPendingPickupCount = 0;

if ($sidebarPassengerId > 0) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM pickup_requests
        WHERE passenger_id = ?
          AND request_status = 'pending'
    ");

    $stmt->execute([$sidebarPassengerId]);

    $sidebarPendingPickupCount = (int) $stmt->fetchColumn();

}


$menuItems = [

    ['dashboard.php', 'bi-grid-fill', 'Dashboard'],

    ['find_ride.php', 'bi-search', 'Find a Ride'],

    ['pickup_requests.php', 'bi-geo-alt', 'My Pickup Requests'],

    ['trip_history.php', 'bi-clock-history', 'Trip History'],

   

];

?>

<aside class="sidebar" id="sidebar">

    <a href="<?= BASE_URL ?>passenger/dashboard.php"
       class="sidebar-logo">

        <i class="bi bi-bus-front-fill"></i>

        <span>SAKAYTA</span>

    </a>


    <div class="sidebar-label">
        PASSENGER MENU
    </div>


    <nav class="sidebar-nav">

        <?php foreach ($menuItems as $item): ?>

            <?php
            $isActive = $activePage === $item[0];
            ?>

            <a href="<?= BASE_URL ?>passenger/<?= e($item[0]) ?>"
               class="nav-link <?= $isActive ? 'active' : '' ?>"
               title="<?= e($item[2]) ?>"
               aria-label="<?= e($item[2]) ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>

                <i class="bi <?= e($item[1]) ?>"></i>

                <span><?= e($item[2]) ?></span>


                <?php if ($item[0] === 'pickup_requests.php'): ?>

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


                <?php if ($item[0] === 'notifications.php'): ?>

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
