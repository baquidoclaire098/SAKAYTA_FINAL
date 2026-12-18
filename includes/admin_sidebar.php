<?php

$currentPage = basename($_SERVER['PHP_SELF']);

$sidebarUser = current_user();

$pdo = db();

$sidebarUnreadCount = get_unread_notification_count(
    (int) $sidebarUser['user_id']
);

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM driver_vehicle_verifications
    WHERE verification_status = 'pending'
");

$stmt->execute();

$sidebarPendingVerificationCount = (int) $stmt->fetchColumn();


$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM pickup_requests
    WHERE request_status = 'pending'
");

$stmt->execute();

$sidebarPendingPickupCount = (int) $stmt->fetchColumn();

$menuItems = [

    [
        'label' => 'Dashboard',
        'icon' => 'bi-grid-fill',
        'page' => 'dashboard.php'
    ],

    [
        'label' => 'Driver Verification',
        'icon' => 'bi-shield-check',
        'page' => 'driver_verification.php'
    ],

    [
        'label' => 'User Management',
        'icon' => 'bi-people-fill',
        'page' => 'users.php'
    ],

    [
        'label' => 'Vehicle Management',
        'icon' => 'bi-bus-front-fill',
        'page' => 'vehicles.php'
    ],

    [
        'label' => 'Destination Management',
        'icon' => 'bi-geo-alt-fill',
        'page' => 'destinations.php'
    ],

    [
        'label' => 'Terminal Management',
        'icon' => 'bi-building-fill',
        'page' => 'terminals.php'
    ],

    [
        'label' => 'Trip Management',
        'icon' => 'bi-calendar-check',
        'page' => 'trips.php'
    ],

    [
        'label' => 'Pickup Requests',
        'icon' => 'bi-clipboard-check',
        'page' => 'pickup_requests.php'
    ],

    [
        'label' => 'Reports',
        'icon' => 'bi-bar-chart-line-fill',
        'page' => 'reports.php'
    ],

];


$relatedPages = [

    'view_verification.php' => 'driver_verification.php'

];

$activePage = $relatedPages[$currentPage]
    ?? $currentPage;

?>

<aside class="sidebar" id="sidebar">

    <div class="sidebar-logo">

        <i class="bi bi-bus-front-fill"></i>

        <span>SAKAYTA</span>

    </div>

    <div class="sidebar-label">
        ADMIN MENU
    </div>

    <nav class="sidebar-nav">

        <?php foreach ($menuItems as $item): ?>

            <?php

            $isActive = $activePage === $item['page'];

            ?>

            <a href="<?= BASE_URL . 'admin/' . e($item['page']) ?>"
               class="nav-link <?= $isActive ? 'active' : '' ?>"
               title="<?= e($item['label']) ?>"
               aria-label="<?= e($item['label']) ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>

                <i class="bi <?= e($item['icon']) ?>"></i>

                <span class="menu-text">
                    <?= e($item['label']) ?>
                </span>


                <?php if ($item['page'] === 'driver_verification.php'): ?>

                    <span
                        class="sidebar-notification-badge"
                        data-menu-count="driver-verification"
                        aria-label="<?= $sidebarPendingVerificationCount ?> pending driver verifications"
                        <?= $sidebarPendingVerificationCount === 0 ? 'hidden' : '' ?>>

                        <?= $sidebarPendingVerificationCount > 99
                            ? '99+'
                            : $sidebarPendingVerificationCount ?>

                    </span>

                <?php endif; ?>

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
