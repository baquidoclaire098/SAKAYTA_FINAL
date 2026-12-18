
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('driver');

$pageTitle = 'Dashboard';

$user = current_user();

$pdo = db();


// ==========================================
// GET DRIVER INFORMATION
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        d.driver_id,
        d.license_number,
        d.license_expiry,
        d.availability_status,
        u.full_name
    FROM drivers d
    INNER JOIN users u
        ON d.user_id = u.user_id
    WHERE d.user_id = ?
    LIMIT 1
");

$stmt->execute([$user['user_id']]);

$driver = $stmt->fetch();

if (!$driver) {

    http_response_code(403);

    exit('Driver profile not found.');

}

$driverId = (int) $driver['driver_id'];

$availability = $driver['availability_status'];

$firstName = explode(
    ' ',
    trim($driver['full_name'])
)[0];

$licenseValid =
    !empty($driver['license_expiry']) &&
    $driver['license_expiry'] >= date('Y-m-d');


// ==========================================
// TODAY'S TRIPS
// ==========================================

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM trips
    WHERE driver_id = ?
    AND departure_date = CURDATE()
    AND trip_status != 'cancelled'
");

$stmt->execute([$driverId]);

$todayTrips = (int) $stmt->fetchColumn();


// ==========================================
// PENDING PICKUP REQUESTS
// ==========================================

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM pickup_requests pr
    INNER JOIN trips t
        ON pr.trip_id = t.trip_id
    WHERE t.driver_id = ?
    AND pr.request_status = 'pending'
    AND t.trip_status IN ('scheduled', 'boarding')
");

$stmt->execute([$driverId]);

$pendingRequests = (int) $stmt->fetchColumn();


// ==========================================
// CONFIRMED PASSENGER SEATS
// ==========================================

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(pr.number_of_seats), 0)
    FROM pickup_requests pr
    INNER JOIN trips t
        ON pr.trip_id = t.trip_id
    WHERE t.driver_id = ?
    AND pr.request_status IN (
        'confirmed',
        'picked_up'
    )
    AND t.trip_status IN (
        'scheduled',
        'boarding',
        'departed'
    )
");

$stmt->execute([$driverId]);

$confirmedPassengers = (int) $stmt->fetchColumn();


// ==========================================
// COMPLETED TRIPS
// ==========================================

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM trips
    WHERE driver_id = ?
    AND trip_status = 'completed'
");

$stmt->execute([$driverId]);

$completedTrips = (int) $stmt->fetchColumn();


// ==========================================
// GET UPCOMING TRIP
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        t.trip_id,
        t.departure_date,
        t.departure_time,
        t.estimated_arrival,
        t.fare,
        t.total_seats,
        t.trip_status,
        r.route_name,
        r.estimated_duration_minutes,
        o.destination_name AS origin_name,
        dest.destination_name AS destination_name,
        v.vehicle_name,
        v.plate_number,
        vt.type_name,
        COALESCE(
            tsa.available_seats,
            t.total_seats
        ) AS available_seats

    FROM trips t

    INNER JOIN routes r
        ON t.route_id = r.route_id

    INNER JOIN destinations o
        ON r.origin_id = o.destination_id

    INNER JOIN destinations dest
        ON r.destination_id = dest.destination_id

    INNER JOIN vehicles v
        ON t.vehicle_id = v.vehicle_id

    INNER JOIN vehicle_types vt
        ON v.type_id = vt.type_id

    LEFT JOIN trip_seat_availability tsa
        ON t.trip_id = tsa.trip_id

    WHERE t.driver_id = ?

    AND t.trip_status IN (
        'scheduled',
        'boarding'
    )

    AND TIMESTAMP(
        t.departure_date,
        t.departure_time
    ) >= NOW()

    ORDER BY
        t.departure_date ASC,
        t.departure_time ASC

    LIMIT 1
");

$stmt->execute([$driverId]);

$upcomingTrip = $stmt->fetch();


// ==========================================
// RECENT PICKUP REQUESTS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        pr.request_id,
        pr.pickup_address,
        pr.number_of_seats,
        pr.request_status,
        pr.requested_at,
        u.full_name AS passenger_name,
        r.route_name

    FROM pickup_requests pr

    INNER JOIN trips t
        ON pr.trip_id = t.trip_id

    INNER JOIN passengers p
        ON pr.passenger_id = p.passenger_id

    INNER JOIN users u
        ON p.user_id = u.user_id

    INNER JOIN routes r
        ON t.route_id = r.route_id

    WHERE t.driver_id = ?

    AND pr.request_status IN (
        'pending',
        'confirmed',
        'picked_up'
    )

    AND t.trip_status IN (
        'scheduled',
        'boarding',
        'departed'
    )

    ORDER BY pr.requested_at DESC

    LIMIT 5
");

$stmt->execute([$driverId]);

$recentRequests = $stmt->fetchAll();


// ==========================================
// DASHBOARD STAT CARDS
// ==========================================

$stats = [

    [
        'label' => "Today's Trips",
        'value' => $todayTrips,
        'icon' => 'bi-bus-front',
        'class' => 'trips-stat'
    ],

    [
        'label' => 'Pending Requests',
        'value' => $pendingRequests,
        'icon' => 'bi-clipboard-list',
        'class' => 'pending-stat'
    ],

    [
        'label' => 'Confirmed Passengers',
        'value' => $confirmedPassengers,
        'icon' => 'bi-people-fill',
        'class' => 'passengers-stat'
    ],

    [
        'label' => 'Completed Trips',
        'value' => $completedTrips,
        'icon' => 'bi-check-circle',
        'class' => 'completed-stat'
    ]

];

$statusLabels = [

    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'picked_up' => 'Picked Up',
    'scheduled' => 'Scheduled',
    'boarding' => 'Boarding'

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Driver Dashboard | SAKAYTA</title>

    <!-- BOOTSTRAP ICONS -->

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- SHARED DASHBOARD CSS -->

    <link rel="stylesheet"
          href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">

    <!-- DRIVER DASHBOARD CSS -->

    <link rel="stylesheet"
          href="../assets/css/driver_dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/driver_dashboard.css') ?>">

</head>

<body>

<div class="dashboard-layout"
     id="dashboardLayout">


    <!-- DRIVER SIDEBAR -->

    <?php require __DIR__ .
        '/../includes/driver_sidebar.php'; ?>


    <div class="main-wrapper">


        <!-- TOPBAR -->

        <?php require __DIR__ .
            '/../includes/topbar.php'; ?>


        <main class="main-content driver-dashboard">


            <!-- WELCOME SECTION -->

            <section class="driver-welcome">

                <div class="driver-welcome-content">

                    <span class="welcome-label">

                        DRIVER DASHBOARD

                    </span>

                    <h1>

                        Welcome back,
                        <?= e($firstName) ?>!

                    </h1>

                    <p>

                        Manage your assigned trips
                        and coordinate passenger pickups.

                    </p>

                    <div class="welcome-date">

                        <i class="bi bi-calendar3"></i>

                        <?= date('l, F j, Y') ?>

                    </div>

                </div>


                <!-- DRIVER AVAILABILITY -->

                <div class="availability-card">

                    <div class="availability-heading">

                        <i class="bi bi-person-check"></i>

                        <span>Availability Status</span>

                    </div>

                    <div class="availability-status-row">

                        <span
                            id="availabilityBadge"
                            class="availability-badge <?= e($availability) ?>">

                            <span class="status-dot"></span>

                            <span id="availabilityText">

                                <?= e(ucfirst($availability)) ?>

                            </span>

                        </span>

                        <label class="availability-switch">

                            <input
                                type="checkbox"
                                id="availabilityToggle"
                                aria-label="Driver availability"
                                <?= $availability === 'available'
                                    ? 'checked'
                                    : '' ?>
                                <?= !$licenseValid
                                    ? 'disabled'
                                    : '' ?>>

                            <span class="switch-slider"></span>

                        </label>

                    </div>

                    <p id="availabilityDescription">

                        <?php if (!$licenseValid): ?>

                            Your driver's license is expired
                            or missing.

                        <?php elseif ($availability === 'available'): ?>

                            You are available for trips.

                        <?php else: ?>

                            You are currently unavailable.

                        <?php endif; ?>

                    </p>

                    <div id="availabilityMessage"
                         class="availability-message"
                         role="status"
                         hidden>
                    </div>

                </div>

            </section>


            <!-- LICENSE WARNING -->

            <?php if (!$licenseValid): ?>

                <div class="driver-license-warning">

                    <i class="bi bi-exclamation-triangle-fill"></i>

                    <div>

                        <strong>Driver's License Notice</strong>

                        <p>

                            Your license information requires
                            attention. Please contact the
                            administrator before accepting
                            new trips.

                        </p>

                    </div>

                </div>

            <?php endif; ?>


            <!-- STATISTICS -->

            <section class="driver-stats">

                <?php foreach ($stats as $stat): ?>

                    <article class="driver-stat-card">

                        <div class="driver-stat-icon <?= e($stat['class']) ?>">

                            <i class="bi <?= e($stat['icon']) ?>"></i>

                        </div>

                        <div class="driver-stat-info">

                            <span>

                                <?= e($stat['label']) ?>

                            </span>

                            <h2>

                                <?= number_format($stat['value']) ?>

                            </h2>

                        </div>

                    </article>

                <?php endforeach; ?>

            </section>


            <!-- DASHBOARD CONTENT -->

            <div class="driver-dashboard-grid">


                <!-- UPCOMING TRIP -->

                <section class="driver-card upcoming-trip-card">

                    <div class="driver-card-heading">

                        <div>

                            <h2>Upcoming Trip</h2>

                            <p>Your next assigned trip</p>

                        </div>

                        <a href="my_trips.php"
                           class="driver-view-link">

                            View All Trips

                            <i class="bi bi-arrow-right"></i>

                        </a>

                    </div>


                    <?php if ($upcomingTrip): ?>

                        <div class="upcoming-trip-header">

                            <div class="trip-vehicle-icon">

                                <i class="bi bi-bus-front-fill"></i>

                            </div>

                            <div class="upcoming-trip-route">

                                <h3>

                                    <?= e($upcomingTrip['origin_name']) ?>

                                    <i class="bi bi-arrow-right"></i>

                                    <?= e($upcomingTrip['destination_name']) ?>

                                </h3>

                                <p>

                                    <?= e($upcomingTrip['vehicle_name']) ?>

                                    &bull;

                                    <?= e($upcomingTrip['plate_number']) ?>

                                </p>

                            </div>

                            <span class="driver-status-badge <?= e($upcomingTrip['trip_status']) ?>">

                                <?= e(
                                    $statusLabels[
                                        $upcomingTrip['trip_status']
                                    ] ?? ucfirst(
                                        $upcomingTrip['trip_status']
                                    )
                                ) ?>

                            </span>

                        </div>


                        <div class="upcoming-trip-details">

                            <div class="trip-detail-item">

                                <i class="bi bi-calendar-event"></i>

                                <div>

                                    <span>Departure Date</span>

                                    <strong>

                                        <?= date(
                                            'M d, Y',
                                            strtotime(
                                                $upcomingTrip['departure_date']
                                            )
                                        ) ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="trip-detail-item">

                                <i class="bi bi-clock"></i>

                                <div>

                                    <span>Departure Time</span>

                                    <strong>

                                        <?= date(
                                            'g:i A',
                                            strtotime(
                                                $upcomingTrip['departure_time']
                                            )
                                        ) ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="trip-detail-item">

                                <i class="bi bi-people"></i>

                                <div>

                                    <span>Available Seats</span>

                                    <strong>

                                        <?= (int) $upcomingTrip['available_seats'] ?>

                                        /

                                        <?= (int) $upcomingTrip['total_seats'] ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="trip-detail-item">

                                <i class="bi bi-cash-stack"></i>

                                <div>

                                    <span>Fare per Passenger</span>

                                    <strong>

                                        ₱<?= number_format(
                                            (float) $upcomingTrip['fare'],
                                            2
                                        ) ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="trip-detail-item">

                                <i class="bi bi-bus-front"></i>

                                <div>

                                    <span>Vehicle Type</span>

                                    <strong>

                                        <?= e($upcomingTrip['type_name']) ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="trip-detail-item">

                                <i class="bi bi-hourglass-split"></i>

                                <div>

                                    <span>Estimated Duration</span>

                                    <strong>

                                        <?php

                                        $duration =
                                            $upcomingTrip[
                                                'estimated_duration_minutes'
                                            ];

                                        if ($duration !== null) {

                                            $minutes = (int) $duration;

                                            $hours = intdiv($minutes, 60);

                                            $remaining = $minutes % 60;

                                            echo $hours . 'h ' .
                                                $remaining . 'm';

                                        } else {

                                            echo 'Not specified';

                                        }

                                        ?>

                                    </strong>

                                </div>

                            </div>

                        </div>


                        <a href="my_trips.php?trip_id=<?= (int) $upcomingTrip['trip_id'] ?>"
                           class="driver-primary-btn">

                            View Trip Details

                            <i class="bi bi-arrow-right"></i>

                        </a>


                    <?php else: ?>

                        <div class="driver-empty-state">

                            <div class="driver-empty-icon">

                                <i class="bi bi-bus-front"></i>

                            </div>

                            <h3>No Upcoming Trips</h3>

                            <p>

                                You currently have no upcoming
                                assigned trips. Your trip details
                                will appear here once the
                                administrator assigns a schedule.

                            </p>

                        </div>

                    <?php endif; ?>

                </section>


                <!-- RECENT PICKUP REQUESTS -->

                <section class="driver-card recent-requests-card">

                    <div class="driver-card-heading">

                        <div>

                            <h2>Recent Pickup Requests</h2>

                            <p>Latest passenger requests</p>

                        </div>

                        <a href="pickup_requests.php"
                           class="driver-view-link">

                            View All

                            <i class="bi bi-arrow-right"></i>

                        </a>

                    </div>


                    <?php if ($recentRequests): ?>

                        <div class="recent-request-list">

                            <?php foreach ($recentRequests as $request): ?>

                                <article class="recent-request-item">

                                    <div class="request-passenger-icon">

                                        <i class="bi bi-person-fill"></i>

                                    </div>

                                    <div class="recent-request-info">

                                        <h4>

                                            <?= e($request['passenger_name']) ?>

                                        </h4>

                                        <p>

                                            <i class="bi bi-geo-alt"></i>

                                            <?= e($request['pickup_address']) ?>

                                        </p>

                                        <span class="recent-request-seats">

                                            <i class="bi bi-people"></i>

                                            <?= (int) $request['number_of_seats'] ?>

                                            seat(s)

                                        </span>

                                        <small>

                                            <?= e($request['route_name']) ?>

                                        </small>

                                    </div>

                                    <div class="recent-request-status">

                                        <span class="driver-status-badge <?= e($request['request_status']) ?>">

                                            <?= e(
                                                $statusLabels[
                                                    $request['request_status']
                                                ] ?? $request['request_status']
                                            ) ?>

                                        </span>

                                        <small>

                                            <?= date(
                                                'M d, g:i A',
                                                strtotime(
                                                    $request['requested_at']
                                                )
                                            ) ?>

                                        </small>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <div class="driver-empty-state">

                            <div class="driver-empty-icon">

                                <i class="bi bi-clipboard-list"></i>

                            </div>

                            <h3>No Pickup Requests Yet</h3>

                            <p>

                                Passenger pickup requests for
                                your assigned trips will
                                appear here.

                            </p>

                        </div>

                    <?php endif; ?>

                </section>

            </div>


            <!-- QUICK ACTIONS -->

            <section class="driver-card quick-actions-card">

                <div class="driver-card-heading">

                    <div>

                        <h2>Quick Actions</h2>

                        <p>Access frequently used features</p>

                    </div>

                </div>

                <div class="driver-quick-actions">

                    <a href="my_trips.php"
                       class="driver-action-item">

                        <i class="bi bi-bus-front"></i>

                        <span>My Trips</span>

                        <small>Manage assigned trips</small>

                    </a>

                    <a href="pickup_requests.php"
                       class="driver-action-item">

                        <i class="bi bi-clipboard-check"></i>

                        <span>Pickup Requests</span>

                        <small>Review passenger requests</small>

                    </a>

                    <a href="pickup_locations.php"
                       class="driver-action-item">

                        <i class="bi bi-geo-alt"></i>

                        <span>Pickup Locations</span>

                        <small>View pickup points</small>

                    </a>

                    <a href="trip_history.php"
                       class="driver-action-item">

                        <i class="bi bi-clock-history"></i>

                        <span>Trip History</span>

                        <small>View previous trips</small>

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

<script src="../assets/js/driver_dashboard.js"></script>

<script src="../assets/js/driver_dashboard_ui.js?v=<?= filemtime(__DIR__ . 
'/../assets/js/driver_dashboard_ui.js') ?>"></script>

</body>
</html>
