
<?php

require_once __DIR__ . '/../includes/functions.php';

date_default_timezone_set('Asia/Manila');

require_role('driver');

$pageTitle = 'Pickup Requests';

$pdo = db();
$user = current_user();

// ==========================================
// GET DRIVER ID
// ==========================================

$stmt = $pdo->prepare("
    SELECT driver_id
    FROM drivers
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$user['user_id']]);

$driverId = (int) $stmt->fetchColumn();

if (!$driverId) {
    http_response_code(403);
    exit('Driver profile not found.');
}

// ==========================================
// RETRIEVE ASSIGNED TRIPS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        t.trip_id,
        t.departure_date,
        t.departure_time,
        o.destination_name AS origin_name,
        ds.destination_name AS destination_name
    FROM trips t
    JOIN routes r
        ON r.route_id = t.route_id
    JOIN destinations o
        ON o.destination_id = r.origin_id
    JOIN destinations ds
        ON ds.destination_id = r.destination_id
    WHERE t.driver_id = ?
    ORDER BY
        t.departure_date DESC,
        t.departure_time DESC
");

$stmt->execute([$driverId]);

$trips = $stmt->fetchAll();

// ==========================================
// RETRIEVE TODAY'S PASSENGER REQUESTS ONLY
// ==========================================

$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

$stmt = $pdo->prepare("
    SELECT
        pr.*,
        u.full_name AS passenger_name,
        u.phone_number,
        t.departure_date,
        t.departure_time,
        t.trip_status,
        t.fare,
        t.total_seats,
        o.destination_name AS origin_name,
        ds.destination_name AS destination_name,
        v.vehicle_name,
        v.plate_number,
        vt.type_name,
        COALESCE(sa.available_seats, t.total_seats)
            AS available_seats
    FROM pickup_requests pr
    JOIN passengers p
        ON p.passenger_id = pr.passenger_id
    JOIN users u
        ON u.user_id = p.user_id
    JOIN trips t
        ON t.trip_id = pr.trip_id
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
      AND pr.requested_at >= ?
      AND pr.requested_at < ?
    ORDER BY
        CASE pr.request_status
            WHEN 'pending' THEN 1
            WHEN 'confirmed' THEN 2
            WHEN 'picked_up' THEN 3
            ELSE 4
        END,
        pr.requested_at DESC
");

$stmt->execute([
    $driverId,
    $today,
    $tomorrow
]);

$requests = $stmt->fetchAll();

// ==========================================
// REQUEST STATISTICS
// TODAY'S REQUESTS ONLY
// ==========================================

$stats = [
    'pending' => 0,
    'confirmed' => 0,
    'picked_up' => 0,
    'completed' => 0
];

foreach ($requests as $request) {

    if (isset($stats[$request['request_status']])) {
        $stats[$request['request_status']]++;
    }

}

// ==========================================
// STATUS LABELS
// ==========================================

$statusLabels = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'rejected' => 'Rejected',
    'picked_up' => 'Picked Up',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled'
];

// ==========================================
// SELECTED TRIP FILTER
// ==========================================

$selectedTrip = filter_var(
    $_GET['trip_id'] ?? 0,
    FILTER_VALIDATE_INT
);

$selectedTrip = $selectedTrip ?: 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Pickup Requests | SAKAYTA</title>

    <!-- BOOTSTRAP ICONS -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <!-- SHARED DASHBOARD CSS -->

    <link
        rel="stylesheet"
        href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>"
    >

    <!-- DRIVER PICKUP REQUESTS CSS -->

    <link
        rel="stylesheet"
        href="../assets/css/driver_pickup_requests.css?v=<?= filemtime(__DIR__ . '/../assets/css/driver_pickup_requests.css') ?>"
    >

    <!-- LEAFLET MAP CSS -->

    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    >

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/driver_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content driver-pickup-page">

            <!-- ==================================
                 PAGE HEADING
            =================================== -->

            <div class="dp-heading">

                <div>

                    <h1>Pickup Requests</h1>

                    <p>
                        Manage passenger pickup requests
                        for your assigned trips.
                    </p>

                </div>

                <a href="pickup_requests.php"
                   class="dp-secondary">

                    <i class="bi bi-arrow-clockwise"></i>
                    Refresh

                </a>

            </div>

            <div id="driverPickupMessage"
                 role="status"
                 hidden></div>

            <!-- ==================================
                 STATISTICS
            =================================== -->

            <section class="dp-stats">

                <?php

                $statCards = [
                    ['Pending', 'pending', 'clock'],
                    ['Confirmed', 'confirmed', 'check-circle'],
                    ['Picked Up', 'picked_up', 'people-fill'],
                    ['Completed', 'completed', 'check2-all']
                ];

                foreach ($statCards as $card):

                ?>

                    <div class="dp-stat-card">

                        <div class="dp-stat-icon <?= e($card[1]) ?>">
                            <i class="bi bi-<?= e($card[2]) ?>"></i>
                        </div>

                        <div>

                            <span><?= e($card[0]) ?></span>

                            <h2><?= $stats[$card[1]] ?></h2>

                        </div>

                    </div>

                <?php endforeach; ?>

            </section>

            <!-- ==================================
                 INFORMATION
            =================================== -->

            <div class="dp-information">

                <i class="bi bi-info-circle-fill"></i>

                <p>
                    Review pickup locations before confirming
                    passenger requests. Confirmed requests reserve
                    seats automatically. Mark passengers as picked
                    up only when they have actually boarded.
                </p>

            </div>

            <!-- ==================================
                 MAP AND REQUESTS WORKSPACE
            =================================== -->

            <div class="dp-map-workspace">

                <!-- LEFT SIDE: MAP -->

                <section class="dp-map-panel">

                    <div class="dp-map-heading">

                        <div>

                            <h2>
                                <i class="bi bi-geo-alt-fill"></i>
                                Pickup Locations
                            </h2>

                            <p>
                                Select a map marker to view its
                                corresponding passenger request.
                            </p>

                        </div>

                        <span class="dp-map-live-label">

                            <span></span>

                            Live Locations

                        </span>

                    </div>

                    <div class="dp-map-container">

                        <div id="driverPickupMap"></div>

                        <div
                            id="driverPickupMapMessage"
                            class="dp-map-message"
                        >

                            <i class="bi bi-map"></i>

                            <span>
                                Loading pickup locations...
                            </span>

                        </div>

                    </div>

                    <div class="dp-map-footer">

                        <div>

                            <i class="bi bi-geo-alt-fill"></i>

                            <span>Passenger pickup point</span>

                        </div>

                        <span id="driverPickupMapCount">
                            0 locations
                        </span>

                    </div>

                </section>

                <!-- RIGHT SIDE: REQUEST LIST -->

                <section class="dp-requests-panel">

                    <!-- FILTERS -->

                    <div class="dp-filter-card">

                        <div class="dp-panel-heading">

                            <div>

                                <h2>Passenger Requests</h2>

                                <p>
                                    Today's passenger pickup requests.
                                </p>

                            </div>

                            <span class="dp-request-total">
                                <?= count($requests) ?>
                            </span>

                        </div>

                        <div class="dp-filters">

                            <div class="dp-search">

                                <i class="bi bi-search"></i>

                                <input
                                    type="search"
                                    id="driverPickupSearch"
                                    placeholder="Search passenger or route..."
                                    aria-label="Search requests"
                                >

                            </div>

                            <select
                                id="driverPickupStatus"
                                aria-label="Request status"
                            >

                                <option value="">
                                    All Status
                                </option>

                                <?php foreach ($statusLabels as $value => $label): ?>

                                    <option value="<?= e($value) ?>">
                                        <?= e($label) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <select
                                id="driverPickupTrip"
                                aria-label="Assigned trip"
                            >

                                <option value="">
                                    All Trips
                                </option>

                                <?php foreach ($trips as $trip): ?>

                                    <option
                                        value="<?= (int) $trip['trip_id'] ?>"
                                        <?= $selectedTrip === (int) $trip['trip_id']
                                            ? 'selected' : '' ?>
                                    >

                                        <?= e($trip['origin_name']) ?>

                                        -

                                        <?= e($trip['destination_name']) ?>

                                        (<?= e($trip['departure_date']) ?>

                                        <?= date(
                                            'h:i A',
                                            strtotime($trip['departure_time'])
                                        ) ?>)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button
                                type="button"
                                id="clearPickupFilters"
                                class="dp-secondary"
                            >

                                <i class="bi bi-x-circle"></i>

                                Clear

                            </button>

                        </div>

                    </div>

                    <!-- REQUEST CARDS -->

                    <section
                        class="dp-request-grid"
                        id="driverPickupList"
                    >

                        <?php foreach ($requests as $request): ?>

                            <?php

                            $status = $request['request_status'];

                            $tripStatus = $request['trip_status'];

                            $canReview =
                                $status === 'pending' &&
                                in_array(
                                    $tripStatus,
                                    ['scheduled', 'boarding'],
                                    true
                                );

                            $canPickup =
                                $status === 'confirmed' &&
                                in_array(
                                    $tripStatus,
                                    ['boarding', 'departed'],
                                    true
                                );

                            $canNoShow = $canPickup;

                            // VALIDATE PICKUP COORDINATES

                            $rawLatitude =
                                $request['pickup_latitude'];

                            $rawLongitude =
                                $request['pickup_longitude'];

                            $hasValidCoordinates =
                                $rawLatitude !== null &&
                                $rawLongitude !== null &&
                                $rawLatitude !== '' &&
                                $rawLongitude !== '' &&
                                is_numeric($rawLatitude) &&
                                is_numeric($rawLongitude) &&
                                (float) $rawLatitude >= -90 &&
                                (float) $rawLatitude <= 90 &&
                                (float) $rawLongitude >= -180 &&
                                (float) $rawLongitude <= 180;

                            $latitude = $hasValidCoordinates
                                ? (float) $rawLatitude
                                : '';

                            $longitude = $hasValidCoordinates
                                ? (float) $rawLongitude
                                : '';

                            $mapUrl = $hasValidCoordinates
                                ? 'https://www.openstreetmap.org/?' .
                                    http_build_query([
                                        'mlat' => $latitude,
                                        'mlon' => $longitude
                                    ]) .
                                    '#map=17/' .
                                    $latitude . '/' . $longitude
                                : '';

                            $totalFare =
                                (float) $request['fare'] *
                                (int) $request['number_of_seats'];

                            ?>
<article
    class="dp-request-card"
    data-request-id="<?= (int) $request['request_id'] ?>"
    data-status="<?= e($status) ?>"
    data-trip-id="<?= (int) $request['trip_id'] ?>"
    data-latitude="<?= e((string) $latitude) ?>"
    data-longitude="<?= e((string) $longitude) ?>"
    data-passenger-name="<?= e($request['passenger_name']) ?>"
    data-pickup-address="<?= e($request['pickup_address']) ?>"
>                              

                    <!-- CARD HEADER -->

                                <div class="dp-card-header">

                                    <span class="dp-request-id">

                                        #REQ-<?= str_pad(
                                            (string) $request['request_id'],
                                            5,
                                            '0',
                                            STR_PAD_LEFT
                                        ) ?>

                                    </span>

                                    <span class="dp-status <?= e($status) ?>">

                                        <?= e(
                                            $statusLabels[$status] ?? $status
                                        ) ?>

                                    </span>

                                </div>

                                <!-- PASSENGER -->

                                <div class="dp-passenger">

                                    <div class="dp-avatar">

                                        <i class="bi bi-person-fill"></i>

                                    </div>

                                    <div>

                                        <h3>
                                            <?= e($request['passenger_name']) ?>
                                        </h3>

                                        <p>

                                            <?= e($request['origin_name']) ?>

                                            <i class="bi bi-arrow-right"></i>

                                            <?= e($request['destination_name']) ?>

                                        </p>

                                    </div>

                                </div>

                                <!-- REQUEST DETAILS -->

                                <div class="dp-details">

                                    <div>

                                        <span>Departure Date</span>

                                        <strong>
                                            <?= date(
                                                'M d, Y',
                                                strtotime($request['departure_date'])
                                            ) ?>
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Departure Time</span>

                                        <strong>
                                            <?= date(
                                                'h:i A',
                                                strtotime($request['departure_time'])
                                            ) ?>
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Requested Seats</span>

                                        <strong>
                                            <?= (int) $request['number_of_seats'] ?>
                                            passenger(s)
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Available Seats</span>

                                        <strong>
                                            <?= max(
                                                0,
                                                (int) $request['available_seats']
                                            ) ?>
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Vehicle</span>

                                        <strong>
                                            <?= e($request['vehicle_name']) ?>
                                            (<?= e($request['type_name']) ?>)
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Estimated Fare</span>

                                        <strong>
                                            ₱<?= number_format($totalFare, 2) ?>
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Trip Status</span>

                                        <strong>
                                            <?= e(ucfirst($tripStatus)) ?>
                                        </strong>

                                    </div>

                                    <?php if (in_array(
                                        $status,
                                        ['confirmed', 'picked_up'],
                                        true
                                    )): ?>

                                        <div>

                                            <span>Contact Number</span>

                                            <strong>
                                                <?= e(
                                                    $request['phone_number']
                                                    ?: 'Not provided'
                                                ) ?>
                                            </strong>

                                        </div>

                                    <?php endif; ?>

                                </div>

                                <!-- PICKUP LOCATION -->

                                <div class="dp-location">

                                    <h4>

                                        <i class="bi bi-geo-alt-fill"></i>

                                        Pickup Location

                                    </h4>

                                    <p>
                                        <?= e($request['pickup_address']) ?>
                                    </p>

                                    <?php if ($hasValidCoordinates): ?>

                                        <a
                                            href="<?= e($mapUrl) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >

                                            <i class="bi bi-map"></i>

                                            View on Map

                                        </a>

                                        <button
                                            type="button"
                                            class="dp-focus-map-btn"
                                            data-focus-request="<?= (int) $request['request_id'] ?>"
                                        >

                                            <i class="bi bi-crosshair"></i>

                                            Show on Map

                                        </button>

                                    <?php else: ?>

                                        <span class="dp-no-coordinates">

                                            <i class="bi bi-exclamation-circle"></i>

                                            Map coordinates unavailable

                                        </span>

                                    <?php endif; ?>

                                </div>

                                <!-- PASSENGER NOTES -->

                                <div class="dp-notes">

                                    <span>Passenger Notes</span>

                                    <p>
                                        <?= !empty($request['passenger_notes'])
                                            ? nl2br(e($request['passenger_notes']))
                                            : 'No additional notes.' ?>
                                    </p>

                                </div>

                                <!-- DRIVER NOTES -->

                                <?php if (!empty($request['driver_notes'])): ?>

                                    <div class="dp-notes">

                                        <span>Driver Notes</span>

                                        <p>
                                            <?= nl2br(e($request['driver_notes'])) ?>
                                        </p>

                                    </div>

                                <?php endif; ?>

                                <!-- REQUEST TIME -->

                                <div class="dp-request-time">

                                    <i class="bi bi-clock"></i>

                                    Requested:

                                    <?= date(
                                        'M d, Y - h:i A',
                                        strtotime($request['requested_at'])
                                    ) ?>

                                </div>

                                <!-- REQUEST ACTIONS -->

                                <div class="dp-card-actions">

                                    <?php if ($canReview): ?>

                                        <button
                                            type="button"
                                            class="dp-danger dp-action-btn"
                                            data-request-id="<?= (int) $request['request_id'] ?>"
                                            data-action="reject"
                                        >

                                            <i class="bi bi-x-circle"></i>

                                            Reject

                                        </button>

                                        <button
                                            type="button"
                                            class="dp-primary dp-action-btn"
                                            data-request-id="<?= (int) $request['request_id'] ?>"
                                            data-action="confirm"
                                        >

                                            <i class="bi bi-check-circle"></i>

                                            Confirm Request

                                        </button>

                                    <?php elseif ($canPickup): ?>

                                        <?php if ($canNoShow): ?>

                                            <button
                                                type="button"
                                                class="dp-danger dp-action-btn"
                                                data-request-id="<?= (int) $request['request_id'] ?>"
                                                data-action="no_show"
                                            >

                                                <i class="bi bi-person-x"></i>

                                                Mark as No-show

                                            </button>

                                        <?php endif; ?>

                                        <button
                                            type="button"
                                            class="dp-primary dp-action-btn"
                                            data-request-id="<?= (int) $request['request_id'] ?>"
                                            data-action="pickup"
                                        >

                                            <i class="bi bi-person-check"></i>

                                            Mark as Picked Up

                                        </button>

                                    <?php else: ?>

                                        <span class="dp-action-note">

                                            <?= $status === 'confirmed'
                                                ? 'Waiting for boarding.'
                                                : ($status === 'picked_up'
                                                    ? 'Passenger is on board.'
                                                    : 'No further action available.') ?>

                                        </span>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </section>

                    <!-- EMPTY STATE -->

                    <div
                        id="driverPickupEmpty"
                        class="dp-empty"
                        <?= count($requests) > 0 ? 'hidden' : '' ?>
                    >

                        <i class="bi bi-clipboard-x"></i>

                        <h3>No Pickup Requests</h3>

                        <p>
                            There are no pickup requests made today
                            for your assigned trips.
                        </p>

                    </div>

                    <!-- REQUEST COUNT -->

                    <div id="driverPickupCount" class="dp-count">

                        Showing <?= count($requests) ?>
                        of <?= count($requests) ?> requests

                    </div>

                </section>

            </div>

        </main>

        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<!-- ==================================
     CONFIRMATION MODAL
=================================== -->

<dialog id="driverPickupModal" class="dp-modal">

    <div class="dp-modal-icon">

        <i class="bi bi-question-circle"></i>

    </div>

    <h2 id="driverPickupModalTitle">
        Update Pickup Request
    </h2>

    <p id="driverPickupModalText"></p>

    <form id="driverPickupForm" method="post">

        <div class="dp-form-group">

            <label for="driverNotes" id="driverNotesLabel">
                Driver Notes (Optional)
            </label>

            <textarea
                id="driverNotes"
                name="driver_notes"
                maxlength="500"
                rows="4"
                placeholder="Enter additional information..."
            ></textarea>

        </div>

        <div
            id="driverPickupModalError"
            role="alert"
            hidden
        ></div>

        <div class="dp-modal-actions">

            <button
                type="button"
                id="cancelPickupAction"
                class="dp-secondary"
            >
                Cancel
            </button>

            <button
                type="submit"
                id="confirmPickupAction"
                class="dp-primary"
            >
                Confirm
            </button>

        </div>

    </form>

</dialog>

<!-- ==================================
     JAVASCRIPT
=================================== -->

<script src="../assets/js/dashboard.js"></script>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script
    src="../assets/js/driver_pickup_requests.js?v=<?= filemtime(__DIR__ . '/../assets/js/driver_pickup_requests.js') ?>"
></script>

<script
    src="../assets/js/driver_pickup_ui.js?v=<?= filemtime(__DIR__ . '/../assets/js/driver_pickup_ui.js') ?>"
></script>

<script
    src="../assets/js/driver_pickup_map.js?v=2"
></script>

</body>
</html>
