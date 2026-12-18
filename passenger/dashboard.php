<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

$pageTitle = 'Dashboard';

$user = current_user();

$pdo = db();


// GET PASSENGER ID

$stmt = $pdo->prepare("
    SELECT passenger_id
    FROM passengers
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$user['user_id']]);

$passengerId = $stmt->fetchColumn();

if (!$passengerId) {

    http_response_code(403);
    exit('Passenger profile not found.');

}


// AVAILABLE TRIPS

$availableTrips = (int) $pdo->query("
    SELECT COUNT(*)
    FROM trips t
    INNER JOIN trip_seat_availability sa
        ON t.trip_id = sa.trip_id
    INNER JOIN routes r
        ON t.route_id = r.route_id
    INNER JOIN vehicles v
        ON t.vehicle_id = v.vehicle_id
    INNER JOIN drivers d
        ON t.driver_id = d.driver_id
    INNER JOIN users u
        ON d.user_id = u.user_id
    WHERE t.trip_status IN ('scheduled', 'boarding')
      AND TIMESTAMP(t.departure_date, t.departure_time) >= NOW()
      AND sa.available_seats > 0
      AND r.route_status = 'active'
      AND v.vehicle_status = 'available'
      AND d.availability_status = 'available'
      AND u.account_status = 'active'
")->fetchColumn();


// PASSENGER REQUEST STATISTICS

$stmt = $pdo->prepare("
    SELECT
        COUNT(CASE
            WHEN request_status = 'pending'
            THEN 1
        END) AS pending_requests,

        COUNT(CASE
            WHEN request_status = 'confirmed'
            THEN 1
        END) AS confirmed_requests,

        COUNT(CASE
            WHEN request_status = 'completed'
            THEN 1
        END) AS completed_trips

    FROM pickup_requests
    WHERE passenger_id = ?
");

$stmt->execute([$passengerId]);

$stats = $stmt->fetch();


// GET DESTINATIONS

$destinations = $pdo->query("
    SELECT destination_id, destination_name
    FROM destinations
    WHERE is_active = 1
    ORDER BY destination_name ASC
")->fetchAll();


// RECENT PICKUP REQUESTS

$stmt = $pdo->prepare("
    SELECT
        pr.request_id,
        pr.pickup_address,
        pr.number_of_seats,
        pr.request_status,
        pr.requested_at,
        t.departure_date,
        t.departure_time,
        r.route_name,
        vt.type_name

    FROM pickup_requests pr

    INNER JOIN trips t
        ON pr.trip_id = t.trip_id

    INNER JOIN routes r
        ON t.route_id = r.route_id

    INNER JOIN vehicles v
        ON t.vehicle_id = v.vehicle_id

    INNER JOIN vehicle_types vt
        ON v.type_id = vt.type_id

    WHERE pr.passenger_id = ?

    ORDER BY pr.requested_at DESC

    LIMIT 5
");

$stmt->execute([$passengerId]);

$recentRequests = $stmt->fetchAll();

$firstName = explode(' ', trim($user['full_name']))[0];

$cards = [

    [
        'label' => 'Available Trips',
        'value' => $availableTrips,
        'icon' => 'bi-bus-front',
        'class' => 'blue'
    ],

    [
        'label' => 'Pending Requests',
        'value' => $stats['pending_requests'],
        'icon' => 'bi-clock',
        'class' => 'orange'
    ],

    [
        'label' => 'Confirmed Requests',
        'value' => $stats['confirmed_requests'],
        'icon' => 'bi-check-circle',
        'class' => 'green'
    ],

    [
        'label' => 'Completed Trips',
        'value' => $stats['completed_trips'],
        'icon' => 'bi-clock-history',
        'class' => 'purple'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Passenger Dashboard | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">


</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php include __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content">


            <!-- WELCOME SECTION -->

            <section class="welcome-section">

                <h1>Welcome, <?= e($firstName) ?>!</h1>

                <p>
                    Find your next ride and manage your trips with SAKAYTA.
                </p>

            </section>

<section class="content-card audio-intro-card">

    <div class="card-header">
        <div>
            <h2>About SAKAYTA</h2>
            <p>Get to know more about our transportation booking system.</p>
        </div>
    </div>

    <div class="audio-intro-content">
        <div class="audio-player-wrapper">

            <div class="audio-icon">
                <i class="fas fa-headphones"></i>
            </div>

            <div class="audio-details">
                <h3>SAKAYTA Introduction</h3>
                <p>Listen to our system introduction.</p>
            </div>

            <audio controls preload="metadata">
                <source src="../assets/audio/sakayta.mp3" type="audio/mpeg">
                Your browser does not support the audio element.
            </audio>

        </div>
    </div>

</section>


            <section class="stats-grid">

                <?php foreach ($cards as $card): ?>

                    <div class="stat-card">

                        <div class="stat-info">

                            <p><?= e($card['label']) ?></p>

                            <h2><?= (int) $card['value'] ?></h2>

                        </div>

                        <div class="stat-icon <?= e($card['class']) ?>">

                            <i class="bi <?= e($card['icon']) ?>"></i>

                        </div>

                    </div>

                <?php endforeach; ?>

            </section>


            <section class="trip-search-card">

                <div class="search-heading">

                    <h2>Where are you going?</h2>

                    <p>
                        Find available buses and vans for your next destination.
                    </p>

                </div>

                <form method="GET"
                      action="find_ride.php"
                      class="trip-search-form"
                      id="tripSearchForm">

                    <div class="search-field">

                        <label for="origin">
                            Origin
                        </label>

                        <select name="origin"
                                id="origin"
                                required>

                            <option value="">
                                Select origin
                            </option>

                            <?php foreach ($destinations as $destination): ?>

                                <option value="<?= (int) $destination['destination_id'] ?>">

                                    <?= e($destination['destination_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="search-field">

                        <label for="destination">
                            Destination
                        </label>

                        <select name="destination"
                                id="destination"
                                required>

                            <option value="">
                                Select destination
                            </option>

                            <?php foreach ($destinations as $destination): ?>

                                <option value="<?= (int) $destination['destination_id'] ?>">

                                    <?= e($destination['destination_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="search-field">

                        <label for="travel_date">
                            Travel Date
                        </label>

                        <input type="date"
                               name="travel_date"
                               id="travel_date"
                               min="<?= date('Y-m-d') ?>"
                               required>

                    </div>


                    <div class="search-field">

                        <label for="vehicle_type">
                            Vehicle Type
                        </label>

                        <select name="vehicle_type"
                                id="vehicle_type">

                            <option value="all">
                                All Vehicles
                            </option>

                            <option value="bus">
                                Bus
                            </option>

                            <option value="van">
                                Van
                            </option>

                        </select>

                    </div>


                    <button type="submit"
                            class="search-btn">

                        <i class="bi bi-search"></i>

                        Find a Ride

                    </button>

                </form>

            </section>


            <!-- RECENT PICKUP REQUESTS -->

            <section class="content-card">

                <div class="card-header">

                    <div>

                        <h2>Recent Pickup Requests</h2>

                        <p>
                            View your latest pickup request updates.
                        </p>

                    </div>

                    <a href="pickup_requests.php"
                       class="view-all">

                        View All

                        <i class="bi bi-arrow-right"></i>

                    </a>

                </div>


                <?php if (empty($recentRequests)): ?>

                    <div class="empty-state">

                        <div class="empty-icon">

                            <i class="bi bi-clipboard-list"></i>

                        </div>

                        <h3>No pickup requests yet</h3>

                        <p>
                            Your recent pickup requests will appear here.
                        </p>

                        <a href="find_ride.php"
                           class="primary-btn">

                            <i class="bi bi-search"></i>

                            Find a Ride

                        </a>

                    </div>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="data-table">

                            <thead>

                                <tr>

                                    <th>Request ID</th>
                                    <th>Route</th>
                                    <th>Vehicle</th>
                                    <th>Travel Date</th>
                                    <th>Seats</th>
                                    <th>Status</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($recentRequests as $request): ?>

                                    <tr>

                                        <td>
                                            #<?= (int) $request['request_id'] ?>
                                        </td>

                                        <td>
                                            <?= e($request['route_name']) ?>
                                        </td>

                                        <td>
                                            <?= e($request['type_name']) ?>
                                        </td>

                                        <td>
                                            <?= date(
                                                'M d, Y',
                                                strtotime($request['departure_date'])
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= (int) $request['number_of_seats'] ?>
                                        </td>

                                        <td>

                                            <span class="status-badge <?= e($request['request_status']) ?>">

                                                <?= e(ucwords(str_replace(
                                                    '_',
                                                    ' ',
                                                    $request['request_status']
                                                ))) ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>

        </main>


        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>
<script type="module" src="../assets/js/modules/dashboard-entry.js"></script>

</body>
</html>
