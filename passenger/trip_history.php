<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

$pageTitle = 'Trip History';

$user = current_user();
$pdo = db();


// GET PASSENGER PROFILE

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


// GET TRIP HISTORY

$stmt = $pdo->prepare("
    SELECT
        pr.request_id,
        pr.number_of_seats,
        pr.pickup_address,
        pr.request_status,
        pr.requested_at,

        t.departure_date,
        t.departure_time,
        t.estimated_arrival,
        t.fare,

        o.destination_name AS origin_name,
        dest.destination_name AS destination_name,

        v.vehicle_name,
        v.plate_number,

        vt.type_name,

        u.full_name AS driver_name

    FROM pickup_requests pr

    INNER JOIN trips t
        ON pr.trip_id = t.trip_id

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

    INNER JOIN drivers d
        ON t.driver_id = d.driver_id

    INNER JOIN users u
        ON d.user_id = u.user_id

    WHERE pr.passenger_id = ?

    AND pr.request_status IN (
        'completed',
        'cancelled'
    )

    ORDER BY
        t.departure_date DESC,
        t.departure_time DESC,
        pr.request_id DESC
");

$stmt->execute([$passengerId]);

$history = $stmt->fetchAll();


// STATISTICS

$totalTrips = count($history);

$completedTrips = 0;
$cancelledTrips = 0;

foreach ($history as $trip) {

    if ($trip['request_status'] === 'completed') {

        $completedTrips++;

    } elseif ($trip['request_status'] === 'cancelled') {

        $cancelledTrips++;

    }

}

?>

<!DOCTYPE html>
<html lang="en">


<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Trip History | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">

    <link rel="stylesheet"
          href="../assets/css/trip_history.css?v=<?= filemtime(__DIR__ . '/../assets/css/trip_history.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php include __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . '/../includes/topbar.php'; ?>

    <main class="main-content passenger-history-page">


            <!-- PAGE HEADING -->

            <section class="history-heading">

                <div>

                    <h1>Trip History</h1>

                    <p>
                        View your previous trips and travel records.
                    </p>

                </div>

                <a href="find_ride.php"
                   class="history-ride-btn">

                    <i class="bi bi-search"></i>

                    Find a Ride

                </a>

            </section>


            <!-- STATISTICS -->

            <section class="history-stats">

                <div class="history-stat-card">

                    <div class="history-stat-icon total">

                        <i class="bi bi-bus-front"></i>

                    </div>

                    <div>

                        <span>Total Trip Records</span>

                        <h2><?= $totalTrips ?></h2>

                    </div>

                </div>


                <div class="history-stat-card">

                    <div class="history-stat-icon completed">

                        <i class="bi bi-check-circle"></i>

                    </div>

                    <div>

                        <span>Completed Trips</span>

                        <h2><?= $completedTrips ?></h2>

                    </div>

                </div>


                <div class="history-stat-card">

                    <div class="history-stat-icon cancelled">

                        <i class="bi bi-x-circle"></i>

                    </div>

                    <div>

                        <span>Cancelled Trips</span>

                        <h2><?= $cancelledTrips ?></h2>

                    </div>

                </div>

            </section>


            <!-- TRAVEL RECORDS -->

            <section class="history-card">

                <div class="history-card-header">

                    <div>

                        <h2>Travel Records</h2>

                        <p>
                            Review your completed and cancelled trips.
                        </p>

                    </div>

                    <div class="history-filter">

                        <label for="historyStatusFilter">

                            Filter by Status

                        </label>

                        <select id="historyStatusFilter">

                            <option value="all">
                                All Status
                            </option>

                            <option value="completed">
                                Completed
                            </option>

                            <option value="cancelled">
                                Cancelled
                            </option>

                        </select>

                    </div>

                </div>


                <?php if (empty($history)): ?>

                    <!-- EMPTY STATE -->

                    <div class="history-empty">

                        <div class="history-empty-icon">

                            <i class="bi bi-clock-history"></i>

                        </div>

                        <h2>No Trip History Yet</h2>

                        <p>
                            Your completed and cancelled trip
                            records will appear here.
                        </p>

                        <a href="find_ride.php"
                           class="history-ride-btn">

                            <i class="bi bi-search"></i>

                            Find a Ride

                        </a>

                    </div>

                <?php else: ?>


                    <!-- HISTORY TABLE -->

                    <div class="history-table-wrapper">

                        <table class="history-table">

                            <thead>

                                <tr>

                                    <th>Request ID</th>

                                    <th>Route</th>

                                    <th>Vehicle</th>

                                    <th>Travel Date</th>

                                    <th>Seats</th>

                                    <th>Estimated Fare</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody id="historyTableBody">

                            <?php foreach ($history as $trip): ?>

                                <?php

                                $status = $trip['request_status'];

                                $totalFare =
                                    (float) $trip['fare'] *
                                    (int) $trip['number_of_seats'];

                                $requestNumber = str_pad(
                                    (string) $trip['request_id'],
                                    5,
                                    '0',
                                    STR_PAD_LEFT
                                );

                                ?>

                                <tr class="history-row"
                                    data-status="<?= e($status) ?>">

                                    <td>

                                        <strong>
                                            #<?= e($requestNumber) ?>
                                        </strong>

                                    </td>

                                    <td>

                                        <div class="history-route">

                                            <strong>

                                                <?= e($trip['origin_name']) ?>

                                                <i class="bi bi-arrow-right"></i>

                                                <?= e($trip['destination_name']) ?>

                                            </strong>

                                        </div>

                                    </td>

                                    <td>

                                        <div class="history-vehicle">

                                            <i class="bi <?= strtolower($trip['type_name']) === 'bus'
                                                ? 'bi-bus-front-fill'
                                                : 'bi-car-front-fill' ?>"></i>

                                            <?= e($trip['type_name']) ?>

                                        </div>

                                        <small>

                                            <?= e($trip['plate_number']) ?>

                                        </small>

                                    </td>

                                    <td>

                                        <strong>

                                            <?= date(
                                                'M d, Y',
                                                strtotime($trip['departure_date'])
                                            ) ?>

                                        </strong>

                                        <small>

                                            <?= date(
                                                'g:i A',
                                                strtotime($trip['departure_time'])
                                            ) ?>

                                        </small>

                                    </td>

                                    <td>

                                        <?= (int) $trip['number_of_seats'] ?>

                                    </td>

                                    <td>

                                        <strong>

                                            &#8369;<?= number_format($totalFare, 2) ?>

                                        </strong>

                                    </td>

                                    <td>

                                        <span class="history-status <?= e($status) ?>">

                                            <?= e(ucfirst($status)) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <button
                                            type="button"
                                            class="view-history-btn"
                                            data-modal-id="tripModal<?= (int) $trip['request_id'] ?>">

                                            <i class="bi bi-eye"></i>

                                            View

                                        </button>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>


                    <!-- NO FILTER RESULTS -->

                    <div class="history-empty"
                         id="noHistoryResults"
                         hidden>

                        <div class="history-empty-icon">

                            <i class="bi bi-search"></i>

                        </div>

                        <h2>No Matching Records</h2>

                        <p>
                            No trip records match the selected status.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

        </main>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- TRIP DETAILS MODALS -->

<?php foreach ($history as $trip): ?>

    <?php

    $status = $trip['request_status'];

    $totalFare =
        (float) $trip['fare'] *
        (int) $trip['number_of_seats'];

    $modalId = 'tripModal' . (int) $trip['request_id'];

    ?>

    <dialog id="<?= e($modalId) ?>"
            class="history-modal"
            aria-labelledby="<?= e($modalId . 'Title') ?>">

        <div class="history-modal-content">


            <!-- MODAL HEADER -->

            <div class="history-modal-header">

                <div>

                    <h2 id="<?= e($modalId . 'Title') ?>">

                        Trip Details

                    </h2>

                    <p>

                        Request #<?= str_pad(
                            (string) $trip['request_id'],
                            5,
                            '0',
                            STR_PAD_LEFT
                        ) ?>

                    </p>

                </div>

                <button type="button"
                        class="close-history-modal"
                        aria-label="Close trip details">

                    <i class="bi bi-x-lg"></i>

                </button>

            </div>


            <!-- ROUTE -->

            <div class="history-modal-route">

                <i class="bi bi-geo-alt-fill"></i>

                <h3>

                    <?= e($trip['origin_name']) ?>

                    <i class="bi bi-arrow-right"></i>

                    <?= e($trip['destination_name']) ?>

                </h3>

                <span class="history-status <?= e($status) ?>">

                    <?= e(ucfirst($status)) ?>

                </span>

            </div>


            <!-- DETAILS -->

            <div class="history-modal-grid">

                <div>

                    <span>Travel Date</span>

                    <strong>

                        <?= date(
                            'M d, Y',
                            strtotime($trip['departure_date'])
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Departure Time</span>

                    <strong>

                        <?= date(
                            'g:i A',
                            strtotime($trip['departure_time'])
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Vehicle Name</span>

                    <strong>

                        <?= e($trip['vehicle_name']) ?>

                    </strong>

                </div>

                <div>

                    <span>Vehicle Type</span>

                    <strong>

                        <?= e($trip['type_name']) ?>

                    </strong>

                </div>

                <div>

                    <span>Plate Number</span>

                    <strong>

                        <?= e($trip['plate_number']) ?>

                    </strong>

                </div>

                <div>

                    <span>Driver Name</span>

                    <strong>

                        <?= e($trip['driver_name']) ?>

                    </strong>

                </div>

                <div>

                    <span>Number of Seats</span>

                    <strong>

                        <?= (int) $trip['number_of_seats'] ?>

                        seat(s)

                    </strong>

                </div>

                <div>

                    <span>Estimated Fare per Seat</span>

                    <strong>

                        &#8369;<?= number_format(
                            (float) $trip['fare'],
                            2
                        ) ?>

                    </strong>

                </div>

            </div>


            <!-- PICKUP LOCATION -->

            <div class="history-modal-location">

                <span>

                    <i class="bi bi-geo-alt"></i>

                    Pickup Location

                </span>

                <p>

                    <?= e($trip['pickup_address']) ?>

                </p>

            </div>


            <!-- TOTAL FARE -->

            <div class="history-modal-fare">

                <span>Estimated Total Fare</span>

                <h2>

                    &#8369;<?= number_format($totalFare, 2) ?>

                </h2>

            </div>


            <!-- CLOSE BUTTON -->

            <button type="button"
                    class="history-modal-close-btn">

                Close

            </button>

        </div>

    </dialog>

<?php endforeach; ?>



<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/trip_history.js?v=<?= filemtime(__DIR__ . '/../assets/js/trip_history.js') ?>"></script>

</body>
</html>
