
<?php

require_once __DIR__ . '/../includes/functions.php';

date_default_timezone_set('Asia/Manila');

require_role('driver');

$pageTitle = 'Boarding';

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
// VALIDATE TRIP ID
// ==========================================

$tripId = filter_var(
    $_GET['trip_id'] ?? 0,
    FILTER_VALIDATE_INT
);

$tripId = $tripId ?: 0;

if ($tripId < 1) {
    http_response_code(400);
    exit('Invalid trip selected.');
}

// ==========================================
// VERIFY TRIP BELONGS TO DRIVER
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        t.trip_id,
        t.trip_status,
        t.departure_date,
        t.departure_time,
        r.route_name,
        o.destination_name AS origin_name,
        ds.destination_name AS destination_name,
        v.vehicle_name,
        v.plate_number
    FROM trips t
    JOIN routes r
        ON r.route_id = t.route_id
    JOIN destinations o
        ON o.destination_id = r.origin_id
    JOIN destinations ds
        ON ds.destination_id = r.destination_id
    JOIN vehicles v
        ON v.vehicle_id = t.vehicle_id
    WHERE t.trip_id = ?
      AND t.driver_id = ?
    LIMIT 1
");

$stmt->execute([$tripId, $driverId]);

$trip = $stmt->fetch();

if (!$trip) {
    http_response_code(403);
    exit('This trip is not assigned to your driver account.');
}

// ==========================================
// GET TODAY'S PICKUP REQUESTS
// PHILIPPINE TIME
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
        o.destination_name AS origin_name,
        ds.destination_name AS destination_name,
        v.vehicle_name,
        vt.type_name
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
    WHERE pr.trip_id = ?
      AND t.driver_id = ?
      AND pr.requested_at >= ?
      AND pr.requested_at < ?
      AND pr.request_status IN (
          'pending',
          'confirmed',
          'picked_up'
      )
    ORDER BY
        CASE pr.request_status
            WHEN 'confirmed' THEN 1
            WHEN 'pending' THEN 2
            WHEN 'picked_up' THEN 3
            ELSE 4
        END,
        pr.requested_at DESC
");

$stmt->execute([
    $tripId,
    $driverId,
    $today,
    $tomorrow
]);

$requests = $stmt->fetchAll();

// ==========================================
// STATUS LABELS
// ==========================================

$statusLabels = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'picked_up' => 'Picked Up'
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

    <title>Boarding | SAKAYTA</title>

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>"
    >

    <link
        rel="stylesheet"
        href="../assets/css/driver_pickup_requests.css?v=<?= filemtime(__DIR__ . '/../assets/css/driver_pickup_requests.css') ?>"
    >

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

            <!-- PAGE HEADING -->

            <div class="dp-heading">

                <div>

                    <h1>
                        <i class="bi bi-geo-alt-fill"></i>
                        Boarding
                    </h1>

                    <p>
                        View passenger pickup locations
                        for your active boarding trip.
                    </p>

                </div>

                <a href="my_trips.php"
                   class="dp-secondary">

                    <i class="bi bi-arrow-left"></i>
                    Back to My Trips

                </a>

            </div>

            <!-- TRIP INFORMATION -->

            <section class="dp-information">

                <i class="bi bi-bus-front-fill"></i>

                <p>

                    <strong>
                        TRP-<?= str_pad(
                            (string) $trip['trip_id'],
                            5,
                            '0',
                            STR_PAD_LEFT
                        ) ?>
                    </strong>

                    &nbsp;|&nbsp;

                    <?= e($trip['origin_name']) ?>

                    <i class="bi bi-arrow-right"></i>

                    <?= e($trip['destination_name']) ?>

                    &nbsp;|&nbsp;

                    <?= e($trip['vehicle_name']) ?>

                    (<?= e($trip['plate_number']) ?>)

                    &nbsp;|&nbsp;

                    Status:
                    <strong>
                        <?= e(ucfirst($trip['trip_status'])) ?>
                    </strong>

                </p>

            </section>

            <!-- MAP AND PASSENGER REQUESTS -->

            <div class="dp-map-workspace">

                <!-- MAP -->

                <section class="dp-map-panel">

                    <div class="dp-map-heading">

                        <div>

                            <h2>
                                <i class="bi bi-map-fill"></i>
                                Passenger Pickup Map
                            </h2>

                            <p>
                                Select a marker to view passenger details.
                            </p>

                        </div>

                        <span class="dp-map-live-label">
                            <span></span>
                            Pickup Locations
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

                <!-- PASSENGER LIST -->

                <section class="dp-requests-panel">

                    <div class="dp-filter-card">

                        <div class="dp-panel-heading">

                            <div>

                                <h2>Passengers</h2>

                                <p>
                                    Today's pickup requests for this trip.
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
                                    placeholder="Search passenger..."
                                    aria-label="Search passengers"
                                >

                            </div>

                            <select
                                id="driverPickupStatus"
                                aria-label="Filter passenger status"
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

                        </div>

                    </div>

                    <section
                        class="dp-request-grid"
                        id="driverPickupList"
                    >

                        <?php foreach ($requests as $request): ?>

                            <?php

                            $rawLatitude = $request['pickup_latitude'];
                            $rawLongitude = $request['pickup_longitude'];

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

                            $totalFare =
                                (float) $request['fare'] *
                                (int) $request['number_of_seats'];

                            $status = $request['request_status'];

                            ?>

                            <article
                                class="dp-request-card"
                                data-request-id="<?= (int) $request['request_id'] ?>"
                                data-status="<?= e($status) ?>"
                                data-trip-id="<?= (int) $request['trip_id'] ?>"
                                data-latitude="<?= e((string) $latitude) ?>"
                                data-longitude="<?= e((string) $longitude) ?>"
                            >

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

                                <div class="dp-details">

                                    <div>
                                        <span>Contact Number</span>

                                        <strong>
                                            <?= e(
                                                $request['phone_number']
                                                ?: 'Not provided'
                                            ) ?>
                                        </strong>
                                    </div>

                                    <div>
                                        <span>Requested Seats</span>

                                        <strong>
                                            <?= (int) $request['number_of_seats'] ?>
                                        </strong>
                                    </div>

                                    <div>
                                        <span>Estimated Fare</span>

                                        <strong>
                                            ₱<?= number_format($totalFare, 2) ?>
                                        </strong>
                                    </div>

                                    <div>
                                        <span>Pickup Status</span>

                                        <strong>
                                            <?= e(
                                                $statusLabels[$status] ?? $status
                                            ) ?>
                                        </strong>
                                    </div>

                                </div>

                                <div class="dp-location">

                                    <h4>
                                        <i class="bi bi-geo-alt-fill"></i>
                                        Pickup Location
                                    </h4>

                                    <p>
                                        <?= e($request['pickup_address']) ?>
                                    </p>

                                    <?php if ($hasValidCoordinates): ?>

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

                                <div class="dp-notes">

                                    <span>Passenger Notes</span>

                                    <p>
                                        <?= !empty($request['passenger_notes'])
                                            ? nl2br(e($request['passenger_notes']))
                                            : 'No additional notes.' ?>
                                    </p>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </section>

                    <div
                        id="driverPickupEmpty"
                        class="dp-empty"
                        <?= count($requests) > 0 ? 'hidden' : '' ?>
                    >

                        <i class="bi bi-clipboard-x"></i>

                        <h3>No Pickup Requests</h3>

                        <p>
                            There are no pickup requests made today
                            for this trip.
                        </p>

                    </div>

                    <div id="driverPickupCount" class="dp-count">

                        Showing <?= count($requests) ?>
                        of <?= count($requests) ?> passengers

                    </div>

                </section>

            </div>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script src="../assets/js/driver_pickup_map.js?v=2"></script>

</body>
</html>
