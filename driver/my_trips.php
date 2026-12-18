
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('driver');

$pageTitle = 'My Trips';

$pdo = db();

$user = current_user();

$stmt = $pdo->prepare("
    SELECT driver_id
    FROM drivers
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$user['user_id']]);

$driverId = $stmt->fetchColumn();

if (!$driverId) {
    http_response_code(403);
    exit('Driver profile not found.');
}

$stmt = $pdo->prepare("
    SELECT
        t.*,
        r.route_name,
        r.distance_km,
        r.estimated_duration_minutes,
        o.destination_name AS origin_name,
        ds.destination_name AS destination_name,
        v.vehicle_name,
        v.plate_number,
        v.unit_number,
        vt.type_name,
        COALESCE(sa.reserved_seats, 0) AS reserved_seats,

        (
            SELECT COUNT(*)
            FROM pickup_requests pr
            WHERE pr.trip_id = t.trip_id
              AND pr.request_status = 'pending'
        ) AS pending_requests

    FROM trips t

    JOIN routes r
        ON r.route_id = t.route_id

    JOIN destinations o
        ON o.destination_id = r.origin_id

    JOIN destinations ds
        ON ds.destination_id = r.destination_id

    JOIN vehicles v
        ON v.vehicle_id = t.vehicle_id

    JOIN vehicle_types vt
        ON vt.type_id = v.type_id

    LEFT JOIN trip_seat_availability sa
        ON sa.trip_id = t.trip_id

    WHERE t.driver_id = ?

    ORDER BY
        CASE t.trip_status
            WHEN 'boarding' THEN 1
            WHEN 'departed' THEN 2
            WHEN 'scheduled' THEN 3
            WHEN 'completed' THEN 4
            ELSE 5
        END,
        t.departure_date DESC,
        t.departure_time DESC
");

$stmt->execute([$driverId]);

$trips = $stmt->fetchAll();

// GET ROUTE STOPS FOR ALL ASSIGNED TRIPS

$routeStopsByRoute = [];

$routeIds = array_unique(
    array_column($trips, 'route_id')
);

if (!empty($routeIds)) {

    $placeholders = implode(
        ',',
        array_fill(0, count($routeIds), '?')
    );

    $stopStmt = $pdo->prepare("
        SELECT
            stop_id,
            route_id,
            stop_name,
            stop_order
        FROM route_stops
        WHERE route_id IN ($placeholders)
        ORDER BY route_id, stop_order ASC
    ");

    $stopStmt->execute(array_values($routeIds));

    foreach ($stopStmt->fetchAll(PDO::FETCH_ASSOC) as $stop) {

        $routeStopsByRoute[(int) $stop['route_id']][] = $stop;
    }
}

// TRIP STATISTICS

$stats = [
    'scheduled' => 0,
    'boarding' => 0,
    'departed' => 0,
    'completed' => 0
];

foreach ($trips as $trip) {

    if (isset($stats[$trip['trip_status']])) {
        $stats[$trip['trip_status']]++;
    }
}

$statusLabels = [
    'scheduled' => 'Scheduled',
    'boarding' => 'Boarding',
    'departed' => 'Departed',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled'
];

$actions = [
    'scheduled' => [
        'status' => 'boarding',
        'label' => 'Start Boarding',
        'icon' => 'people'
    ],
    'boarding' => [
        'status' => 'departed',
        'label' => 'Start Trip',
        'icon' => 'play-circle'
    ],
    'departed' => [
        'status' => 'completed',
        'label' => 'Complete Trip',
        'icon' => 'check-circle'
    ]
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

    <title>My Trips | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- SHARED DASHBOARD CSS -->

    <link rel="stylesheet"
          href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">

    <!-- DRIVER TRIPS CSS -->

    <link rel="stylesheet"
          href="../assets/css/driver_trips.css?v=<?= filemtime(__DIR__ . '/../assets/css/driver_trips.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/driver_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content driver-trips-page">

            <!-- PAGE HEADING -->

            <div class="driver-trip-heading">

                <div>

                    <h1>My Trips</h1>

                    <p>
                        Manage your assigned transportation
                        trips and schedules.
                    </p>

                </div>

                <a href="my_trips.php"
                   class="dt-secondary">

                    <i class="bi bi-arrow-clockwise"></i>
                    Refresh

                </a>

            </div>

            <div id="driverTripMessage"
                 role="status"
                 hidden></div>

            <!-- STATISTICS -->

            <section class="dt-stats">

                <?php

                $cards = [
                    ['Scheduled', 'scheduled', 'calendar-event'],
                    ['Boarding', 'boarding', 'people-fill'],
                    ['Departed', 'departed', 'bus-front-fill'],
                    ['Completed', 'completed', 'check-circle-fill']
                ];

                foreach ($cards as $card):

                ?>

                    <div class="dt-stat-card">

                        <div class="dt-stat-icon <?= e($card[1]) ?>">

                            <i class="bi bi-<?= e($card[2]) ?>"></i>

                        </div>

                        <div>

                            <span><?= e($card[0]) ?></span>

                            <h2>
                                <?= $stats[$card[1]] ?>
                            </h2>

                        </div>

                    </div>

                <?php endforeach; ?>

            </section>

            <!-- INFORMATION -->

            <div class="dt-information">

                <i class="bi bi-info-circle-fill"></i>

                <p>
                    Trip schedules, vehicles and fares are
                    assigned by the administrator. Update your
                    trip status according to your actual
                    transportation activities.
                </p>

            </div>

            <!-- TRIP FILTERS -->

            <section class="dt-filter-card">

                <h2>Assigned Trips</h2>

                <div class="dt-filters">

                    <div class="dt-search">

                        <i class="bi bi-search"></i>

                        <input
                            type="search"
                            id="driverTripSearch"
                            placeholder="Search route or vehicle..."
                            aria-label="Search assigned trips">

                    </div>

                    <select
                        id="driverTripStatus"
                        aria-label="Filter trip status">

                        <option value="">All Status</option>

                        <?php foreach ($statusLabels as $value => $label): ?>

                            <option value="<?= e($value) ?>">
                                <?= e($label) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <input
                        type="date"
                        id="driverTripDate"
                        aria-label="Filter departure date">

                    <button
                        type="button"
                        id="clearDriverTripFilters"
                        class="dt-secondary">

                        <i class="bi bi-x-circle"></i>
                        Clear

                    </button>

                </div>

            </section>

            <!-- ASSIGNED TRIP CARDS -->

            <section class="dt-trip-grid" id="driverTripList">

                <?php foreach ($trips as $trip): ?>

                    <?php

                    $status = $trip['trip_status'];

                    $action = $actions[$status] ?? null;

                    $totalSeats = (int) $trip['total_seats'];

                    $walkInPassengers = (int) $trip['walk_in_passengers'];

                    $reservedSeats = (int) $trip['reserved_seats'];

                    $duration =
                        (int) $trip['estimated_duration_minutes'];

                    $durationText =
                        intdiv($duration, 60) . 'h ' .
                        ($duration % 60) . 'm';

                    ?>

                    <article
                        class="dt-trip-card"
                        data-status="<?= e($status) ?>"
                        data-date="<?= e($trip['departure_date']) ?>">

                        <!-- CARD HEADER -->

                        <div class="dt-card-header">

                            <span class="dt-trip-id">

                                #TRP-<?= str_pad(
                                    (string) $trip['trip_id'],
                                    5,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>

                            </span>

                            <span class="dt-status <?= e($status) ?>">

                                <?= e(
                                    $statusLabels[$status] ?? $status
                                ) ?>

                            </span>

                        </div>

                        <!-- ROUTE AND VEHICLE -->

                        <div class="dt-route">

                            <div class="dt-vehicle-icon">

                                <i class="bi bi-bus-front-fill"></i>

                            </div>

                            <div>

                                <h3>

                                    <?= e($trip['origin_name']) ?>

                                    <i class="bi bi-arrow-right"></i>

                                    <?= e($trip['destination_name']) ?>

                                </h3>

                                <p>

                                    <?= e($trip['vehicle_name']) ?>

                                    |

                                    <?= e($trip['type_name']) ?>

                                </p>

                            </div>

                        </div>

                        <div class="dt-vehicle-details">

                            <span>

                                <i class="bi bi-card-text"></i>

                                <?= e($trip['plate_number']) ?>

                            </span>

                            <span>

                                Unit:

                                <?= e(
                                    $trip['unit_number'] ?: 'N/A'
                                ) ?>

                            </span>

                        </div>

                        <!-- TRIP DETAILS -->

                        <div class="dt-details">

                            <div class="dt-detail">

                                <span>Departure Date</span>

                                <strong>

                                    <?= date(
                                        'M d, Y',
                                        strtotime(
                                            $trip['departure_date']
                                        )
                                    ) ?>

                                </strong>

                            </div>

                            <div class="dt-detail">

                                <span>Departure Time</span>

                                <strong>

                                    <?= date(
                                        'h:i A',
                                        strtotime(
                                            $trip['departure_time']
                                        )
                                    ) ?>

                                </strong>

                            </div>

                            <div class="dt-detail">

                                <span>Estimated Arrival</span>

                                <strong>

                                    <?= !empty($trip['estimated_arrival'])
                                        ? e($trip['estimated_arrival'])
                                        : 'N/A' ?>

                                </strong>

                            </div>

                            <div class="dt-detail">

                                <span>Travel Duration</span>

                                <strong>
                                    <?= e($durationText) ?>
                                </strong>

                            </div>

                            <div class="dt-detail">

                                <span>Distance</span>

                                <strong>

                                    <?= number_format(
                                        (float) $trip['distance_km'],
                                        1
                                    ) ?> km

                                </strong>

                            </div>

                            <div class="dt-detail">

                                <span>Fare per Passenger</span>

                                <strong>

                                    ₱<?= number_format(
                                        (float) $trip['fare'],
                                        2
                                    ) ?>

                                </strong>

                            </div>

                        </div>

                        <!-- PASSENGER SUMMARY -->

                        <div class="dt-seat-section">

                            <div class="dt-seat-heading">

                                <span>

                                    <i class="bi bi-people"></i>

                                    Passenger Summary

                                </span>

                                <strong>
                                    <?= $totalSeats ?> Total Seats
                                </strong>

                            </div>

                            <div class="dt-passenger-summary">

                                <div class="dt-passenger-stat">

                                    <span>Total Vehicle Seats</span>

                                    <strong>
                                        <?= $totalSeats ?>
                                    </strong>

                                </div>

                                <div class="dt-passenger-stat">

                                    <span>Reserved Pickup Seats</span>

                                    <strong>
                                        <?= $reservedSeats ?>
                                    </strong>

                                </div>

                                <div class="dt-passenger-stat">

                                    <span>Walk-in Passengers</span>

                                    <strong>
                                        <?= $walkInPassengers ?>
                                    </strong>

                                </div>

                                <div class="dt-passenger-stat">

                                    <span>Pending Requests</span>

                                    <strong>
                                        <?= (int) $trip['pending_requests'] ?>
                                    </strong>

                                </div>

                            </div>

                            <div class="dt-walkin-notice">

                                <i class="bi bi-info-circle"></i>

                                Seat availability is validated based on
                                overlapping boarding and drop-off route
                                segments. Passenger reservations and
                                walk-in groups are checked before
                                confirmation or registration.

                            </div>

                            <!-- WALK-IN PASSENGER MANAGEMENT -->

                            <?php if ($status === 'boarding'): ?>

                                <?php

                                $routeStops = $routeStopsByRoute[
                                    (int) $trip['route_id']
                                ] ?? [];

                                ?>

                                <div class="dt-walkin-section">

                                    <h4>

                                        <i class="bi bi-person-plus-fill"></i>

                                        Manage Walk-in Passenger Groups

                                    </h4>

                                    <p>

                                        Add each walk-in group separately.
                                        Select the boarding and destination
                                        stops for every group.

                                    </p>

                                    <?php if (count($routeStops) < 2): ?>

                                        <div class="dt-walkin-message error">

                                            This route does not have enough
                                            stops for walk-in passenger
                                            registration.

                                        </div>

                                    <?php else: ?>

                                        <form
                                            class="dt-walkin-form"
                                            method="post"
                                            action="../api/driver_walkin.php">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>">

                                            <input
                                                type="hidden"
                                                name="trip_id"
                                                value="<?= (int) $trip['trip_id'] ?>">

                                            <div class="dt-walkin-groups">

                                                <div class="dt-walkin-group">

                                                    <div class="dt-walkin-group-header">

                                                        <strong>
                                                            Passenger Group
                                                        </strong>

                                                        <button
                                                            type="button"
                                                            class="dt-walkin-remove dt-secondary">

                                                            <i class="bi bi-trash"></i>

                                                            Remove

                                                        </button>

                                                    </div>

                                                    <label>

                                                        Number of Passengers

                                                        <input
                                                            type="number"
                                                            name="number_of_seats"
                                                            min="1"
                                                            max="<?= $totalSeats ?>"
                                                            step="1"
                                                            placeholder="Enter passenger count"
                                                            required>

                                                    </label>

                                                    <label>

                                                        Boarding Stop

                                                        <select
                                                            name="boarding_stop_id"
                                                            required>

                                                            <option value="">
                                                                Select boarding stop
                                                            </option>

                                                            <?php foreach ($routeStops as $stop): ?>

                                                                <option value="<?= (int) $stop['stop_id'] ?>">

                                                                    <?= e($stop['stop_name']) ?>

                                                                </option>

                                                            <?php endforeach; ?>

                                                        </select>

                                                    </label>

                                                    <label>

                                                        Drop-off Stop

                                                        <select
                                                            name="dropoff_stop_id"
                                                            required>

                                                            <option value="">
                                                                Select drop-off stop
                                                            </option>

                                                            <?php foreach ($routeStops as $stop): ?>

                                                                <option value="<?= (int) $stop['stop_id'] ?>">

                                                                    <?= e($stop['stop_name']) ?>

                                                                </option>

                                                            <?php endforeach; ?>

                                                        </select>

                                                    </label>

                                                    <label>

                                                        Passenger Details

                                                        <small>(Optional)</small>

                                                        <input
                                                            type="text"
                                                            name="passenger_details"
                                                            maxlength="255"
                                                            placeholder="Optional passenger information">

                                                    </label>

                                                    <label>

                                                        Notes

                                                        <small>(Optional)</small>

                                                        <textarea
                                                            name="notes"
                                                            rows="2"
                                                            maxlength="5000"
                                                            placeholder="Additional information"></textarea>

                                                    </label>

                                                </div>

                                            </div>

                                            <button
                                                type="button"
                                                class="dt-secondary dt-walkin-add">

                                                <i class="bi bi-plus-circle"></i>

                                                Add Another Group

                                            </button>

                                            <div class="dt-walkin-summary">

                                                <span>Total Groups</span>

                                                <strong class="dt-walkin-group-count">
                                                    1
                                                </strong>

                                            </div>

                                            <button
                                                type="submit"
                                                class="dt-primary dt-walkin-save">

                                                <i class="bi bi-check-circle"></i>

                                                Save Walk-in Groups

                                            </button>

                                            <div
                                                class="dt-walkin-message"
                                                role="status"
                                                hidden>
                                            </div>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            <?php elseif ($status === 'scheduled'): ?>

                                <div class="dt-walkin-notice">

                                    <i class="bi bi-info-circle"></i>

                                    Start boarding to manage walk-in
                                    passengers.

                                </div>

                            <?php elseif (in_array(
                                $status,
                                ['departed', 'completed', 'cancelled'],
                                true
                            )): ?>

                                <div class="dt-walkin-notice">

                                    <i class="bi bi-lock-fill"></i>

                                    Walk-in passenger groups are locked.

                                </div>

                            <?php endif; ?>

                        </div>

                        <!-- ACTIONS -->

                        <div class="dt-card-actions">

                            <a
                                href="pickup_requests.php?trip_id=<?= (int) $trip['trip_id'] ?>"
                                class="dt-secondary">

                                <i class="bi bi-clipboard-check"></i>

                                Pickup Requests

                            </a>

                            <?php if ($action): ?>

                                <button
                                    type="button"
                                    class="dt-primary dt-status-btn"
                                    data-trip-id="<?= (int) $trip['trip_id'] ?>"
                                    data-next-status="<?= e($action['status']) ?>">

                                    <i class="bi bi-<?= e($action['icon']) ?>"></i>

                                    <?= e($action['label']) ?>

                                </button>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </section>

            <!-- EMPTY STATE -->

            <div
                id="driverTripEmpty"
                class="dt-empty"
                <?= count($trips) > 0 ? 'hidden' : '' ?>>

                <i class="bi bi-bus-front"></i>

                <h3>No Assigned Trips</h3>

                <p>
                    Your assigned trips will appear here.
                </p>

            </div>

            <div id="driverTripCount"
                 class="dt-count">

                Showing <?= count($trips) ?>
                of <?= count($trips) ?> trips

            </div>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<!-- CONFIRMATION MODAL -->

<dialog id="driverTripModal"
        class="dt-modal">

    <div class="dt-modal-icon">

        <i class="bi bi-question-circle"></i>

    </div>

    <h2 id="driverTripModalTitle">
        Update Trip Status
    </h2>

    <p id="driverTripModalText"></p>

    <div id="driverTripModalError"
         role="alert"
         hidden></div>

    <div class="dt-modal-actions">

        <button
            type="button"
            id="cancelTripUpdate"
            class="dt-secondary">

            Cancel

        </button>

        <button
            type="button"
            id="confirmTripUpdate"
            class="dt-primary">

            Confirm

        </button>

    </div>

</dialog>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/driver_trips.js"></script>

<script src="../assets/js/driver_walkin.js"></script>

<script src="../assets/js/driver_trips_ui.js?v=<?= filemtime(__DIR__ . '/../assets/js/driver_trips_ui.js') ?>"></script>

</body>
</html>
