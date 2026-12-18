
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Dashboard';

$pdo = db();

$user = current_user();


// ==========================================
// ADMIN INFORMATION
// ==========================================

$firstName = explode(
    ' ',
    trim($user['full_name'])
)[0];


// ==========================================
// TOTAL PASSENGERS
// ==========================================

$totalPassengers = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'passenger'
")->fetchColumn();


// ==========================================
// TOTAL DRIVERS
// ==========================================

$totalDrivers = (int) $pdo->query("
    SELECT COUNT(*)
    FROM drivers
")->fetchColumn();


// ==========================================
// PENDING DRIVER VERIFICATIONS
// ==========================================

$pendingVerifications = (int) $pdo->query("
    SELECT COUNT(*)
    FROM driver_vehicle_verifications
    WHERE verification_status = 'pending'
")->fetchColumn();


// ==========================================
// TOTAL VEHICLES
// ==========================================

$totalVehicles = (int) $pdo->query("
    SELECT COUNT(*)
    FROM vehicles
")->fetchColumn();


// ==========================================
// SCHEDULED TRIPS
// ==========================================

$scheduledTrips = (int) $pdo->query("
    SELECT COUNT(*)
    FROM trips
    WHERE trip_status = 'scheduled'
      AND TIMESTAMP(
          departure_date,
          departure_time
      ) >= NOW()
")->fetchColumn();


// ==========================================
// TOTAL PICKUP REQUESTS
// ==========================================

$totalPickupRequests = (int) $pdo->query("
    SELECT COUNT(*)
    FROM pickup_requests
")->fetchColumn();


// ==========================================
// DASHBOARD STATISTICS
// ==========================================

$stats = [

    [
        'label' => 'Total Passengers',
        'value' => $totalPassengers,
        'icon' => 'bi-people-fill',
        'page' => 'users.php',
        'class' => 'passengers'
    ],

    [
        'label' => 'Registered Drivers',
        'value' => $totalDrivers,
        'icon' => 'bi-person-vcard-fill',
        'page' => 'users.php',
        'class' => 'drivers'
    ],

    [
        'label' => 'Pending Verifications',
        'value' => $pendingVerifications,
        'icon' => 'bi-shield-exclamation',
        'page' => 'driver_verification.php',
        'class' => 'verification'
    ],

    [
        'label' => 'Registered Vehicles',
        'value' => $totalVehicles,
        'icon' => 'bi-bus-front-fill',
        'page' => 'vehicles.php',
        'class' => 'vehicles'
    ],

    [
        'label' => 'Scheduled Trips',
        'value' => $scheduledTrips,
        'icon' => 'bi-calendar-check',
        'page' => 'trips.php',
        'class' => 'trips'
    ],

    [
        'label' => 'Pickup Requests',
        'value' => $totalPickupRequests,
        'icon' => 'bi-clipboard-check',
        'page' => 'pickup_requests.php',
        'class' => 'requests'
    ]

];


// ==========================================
// PENDING DRIVER APPLICATIONS
// ==========================================

$stmt = $pdo->query("
    SELECT
        dv.verification_id,
        dv.submitted_vehicle_type,
        dv.submitted_plate_number,
        dv.submitted_unit_number,
        dv.submitted_operator,
        dv.submitted_at,

        u.full_name,
        u.email

    FROM driver_vehicle_verifications dv

    INNER JOIN drivers d
        ON dv.driver_id = d.driver_id

    INNER JOIN users u
        ON d.user_id = u.user_id

    WHERE dv.verification_status = 'pending'

    ORDER BY dv.submitted_at DESC

    LIMIT 5
");

$pendingApplications = $stmt->fetchAll();


// ==========================================
// RECENT SYSTEM ACTIVITIES
// ==========================================

$stmt = $pdo->query("
    SELECT
        al.log_id,
        al.action,
        al.description,
        al.created_at,

        u.full_name,
        u.role

    FROM activity_logs al

    LEFT JOIN users u
        ON al.user_id = u.user_id

    ORDER BY al.created_at DESC,
             al.log_id DESC

    LIMIT 6
");

$recentActivities = $stmt->fetchAll();


// ==========================================
// VEHICLE STATUS SUMMARY
// ==========================================

$vehicleSummary = [

    'available' => 0,
    'unavailable' => 0,
    'maintenance' => 0

];

$stmt = $pdo->query("
    SELECT
        vehicle_status,
        COUNT(*) AS total

    FROM vehicles

    GROUP BY vehicle_status
");

foreach ($stmt->fetchAll() as $row) {

    $status = $row['vehicle_status'];

    if (array_key_exists($status, $vehicleSummary)) {

        $vehicleSummary[$status] =
            (int) $row['total'];

    }

}


// ==========================================
// TRIP STATUS SUMMARY
// ==========================================

$tripSummary = [

    'scheduled' => 0,
    'boarding' => 0,
    'departed' => 0,
    'completed' => 0,
    'cancelled' => 0

];

$stmt = $pdo->query("
    SELECT
        trip_status,
        COUNT(*) AS total

    FROM trips

    GROUP BY trip_status
");

foreach ($stmt->fetchAll() as $row) {

    $status = $row['trip_status'];

    if (array_key_exists($status, $tripSummary)) {

        $tripSummary[$status] =
            (int) $row['total'];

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

    <title>Admin Dashboard | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

</head>

<body>

<div class="dashboard-layout"
     id="dashboardLayout">


    <!-- ADMIN SIDEBAR -->

    <?php require __DIR__ .
        '/../includes/admin_sidebar.php'; ?>


    <div class="main-wrapper">


        <!-- TOPBAR -->

        <?php require __DIR__ .
            '/../includes/topbar.php'; ?>


        <!-- MAIN CONTENT -->

        <main class="main-content admin-dashboard">


            <!-- WELCOME SECTION -->

            <section class="admin-welcome">

                <div class="welcome-content">

                    <span class="welcome-label">

                        ADMIN CONTROL PANEL

                    </span>

                    <h1>

                        Welcome, <?= e($firstName) ?>!

                    </h1>

                    <p>

                        Manage and monitor transportation
                        operations across Davao Oriental.

                    </p>

                </div>

                <div class="welcome-date">

                    <i class="bi bi-calendar3"></i>

                    <span>

                        <?= date('F d, Y') ?>

                    </span>

                </div>

            </section>


            <!-- STATISTICS CARDS -->

            <section class="admin-stats">

                <?php foreach ($stats as $stat): ?>

                    <a href="<?= e($stat['page']) ?>"

                       class="admin-stat-card <?= e($stat['class']) ?>">

                        <div class="stat-icon">

                            <i class="bi <?= e($stat['icon']) ?>"></i>

                        </div>

                        <div class="stat-information">

                            <span class="stat-label">

                                <?= e($stat['label']) ?>

                            </span>

                            <h2>

                                <?= number_format($stat['value']) ?>

                            </h2>

                        </div>

                        <i class="bi bi-chevron-right stat-arrow"></i>

                    </a>

                <?php endforeach; ?>

            </section>


            <!-- PENDING VERIFICATIONS -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <div>

                        <h2>

                            <i class="bi bi-shield-check"></i>

                            Pending Driver Applications

                        </h2>

                        <p>

                            Review newly submitted driver
                            verification requests.

                        </p>

                    </div>

                    <a href="driver_verification.php"
                       class="admin-view-link">

                        View All

                        <i class="bi bi-arrow-right"></i>

                    </a>

                </div>


                <?php if (empty($pendingApplications)): ?>

                    <div class="admin-empty-state">

                        <i class="bi bi-shield-check"></i>

                        <h3>No Pending Applications</h3>

                        <p>

                            New driver applications will
                            appear here.

                        </p>

                    </div>

                <?php else: ?>

                    <div class="admin-table-wrapper">

                        <table class="admin-table">

                            <thead>

                                <tr>

                                    <th>Driver Name</th>

                                    <th>Vehicle Type</th>

                                    <th>Plate Number</th>

                                    <th>Operator</th>

                                    <th>Date Submitted</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach (
                                    $pendingApplications as $application
                                ): ?>

                                    <tr>

                                        <td>

                                            <div class="driver-name">

                                                <strong>

                                                    <?= e($application['full_name']) ?>

                                                </strong>

                                                <small>

                                                    <?= e($application['email']) ?>

                                                </small>

                                            </div>

                                        </td>

                                        <td>

                                            <?= e($application['submitted_vehicle_type']) ?>

                                        </td>

                                        <td>

                                            <?= e($application['submitted_plate_number']) ?>

                                        </td>

                                        <td>

                                            <?= e($application['submitted_operator']) ?>

                                        </td>

                                        <td>

                                            <?= date(
                                                'M d, Y',
                                                strtotime(
                                                    $application['submitted_at']
                                                )
                                            ) ?>

                                        </td>

                                        <td>

                                            <span class="admin-status pending">

                                                Pending

                                            </span>

                                        </td>

                                        <td>

                                            <a href="view_verification.php?id=<?= (int) $application['verification_id'] ?>"

                                               class="review-btn">

                                                <i class="bi bi-eye"></i>

                                                Review

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>


            <!-- VEHICLE AND TRIP OVERVIEW -->

            <section class="admin-overview-grid">


                <!-- VEHICLE OVERVIEW -->

                <div class="admin-card">

                    <div class="admin-card-header">

                        <div>

                            <h2>

                                <i class="bi bi-bus-front"></i>

                                Vehicle Overview

                            </h2>

                            <p>

                                Current registered vehicle statuses.

                            </p>

                        </div>

                        <a href="vehicles.php"
                           class="admin-view-link">

                            View All

                        </a>

                    </div>


                    <div class="overview-list">

                        <?php foreach (
                            $vehicleSummary as $status => $total
                        ): ?>

                            <div class="overview-item">

                                <div class="overview-label">

                                    <span class="status-dot <?= e($status) ?>"></span>

                                    <?= e(ucfirst($status)) ?>

                                </div>

                                <strong>

                                    <?= number_format($total) ?>

                                </strong>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>


                <!-- TRIP OVERVIEW -->

                <div class="admin-card">

                    <div class="admin-card-header">

                        <div>

                            <h2>

                                <i class="bi bi-calendar-event"></i>

                                Trip Overview

                            </h2>

                            <p>

                                Summary of all recorded trips.

                            </p>

                        </div>

                        <a href="trips.php"
                           class="admin-view-link">

                            View All

                        </a>

                    </div>


                    <div class="overview-list">

                        <?php foreach (
                            $tripSummary as $status => $total
                        ): ?>

                            <div class="overview-item">

                                <div class="overview-label">

                                    <span class="status-dot <?= e($status) ?>"></span>

                                    <?= e(ucfirst($status)) ?>

                                </div>

                                <strong>

                                    <?= number_format($total) ?>

                                </strong>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            </section>


            <!-- RECENT ACTIVITIES -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <div>

                        <h2>

                            <i class="bi bi-clock-history"></i>

                            Recent Activities

                        </h2>

                        <p>

                            Latest recorded activities in the system.

                        </p>

                    </div>

                </div>


                <?php if (empty($recentActivities)): ?>

                    <div class="admin-empty-state">

                        <i class="bi bi-clock-history"></i>

                        <h3>No Recent Activities</h3>

                        <p>

                            System activities will appear here.

                        </p>

                    </div>

                <?php else: ?>

                    <div class="activity-list">

                        <?php foreach (
                            $recentActivities as $activity
                        ): ?>

                            <div class="activity-item">

                                <div class="activity-icon">

                                    <i class="bi bi-activity"></i>

                                </div>

                                <div class="activity-content">

                                    <strong>

                                        <?= e(
                                            $activity['full_name']
                                            ?? 'System'
                                        ) ?>

                                    </strong>

                                    <span class="activity-role">

                                        <?= e(
                                            ucfirst(
                                                $activity['role']
                                                ?? 'System'
                                            )
                                        ) ?>

                                    </span>

                                    <p>

                                        <?= e(
                                            $activity['description']
                                            ?: ucfirst(
                                                str_replace(
                                                    '_',
                                                    ' ',
                                                    $activity['action']
                                                )
                                            )
                                        ) ?>

                                    </p>

                                </div>

                                <div class="activity-time">

                                    <?= date(
                                        'M d, Y',
                                        strtotime(
                                            $activity['created_at']
                                        )
                                    ) ?>

                                    <small>

                                        <?= date(
                                            'h:i A',
                                            strtotime(
                                                $activity['created_at']
                                            )
                                        ) ?>

                                    </small>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>


            <!-- QUICK ACTIONS -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <div>

                        <h2>

                            <i class="bi bi-lightning-charge"></i>

                            Quick Actions

                        </h2>

                        <p>

                            Quickly access management modules.

                        </p>

                    </div>

                </div>

                <div class="admin-quick-actions">

                    <a href="driver_verification.php">

                        <i class="bi bi-shield-check"></i>

                        <span>Verify Drivers</span>

                    </a>

                    <a href="vehicles.php">

                        <i class="bi bi-bus-front"></i>

                        <span>Manage Vehicles</span>

                    </a>

                    <a href="trips.php">

                        <i class="bi bi-calendar-plus"></i>

                        <span>Manage Trips</span>

                    </a>

                    <a href="reports.php">

                        <i class="bi bi-file-earmark-bar-graph"></i>

                        <span>Generate Reports</span>

                    </a>

                </div>

            </section>

        </main>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.

            All rights reserved.

        </footer>

    </div>

</div>


<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/admin_dashboard.js"></script>
</body>

</html>
