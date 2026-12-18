<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

$pageTitle = 'My Pickup Requests';

$user = current_user();
$pdo = db();

function pickupRequestDistanceKm(
    float $lat1,
    float $lon1,
    float $lat2,
    float $lon2
): float {

    $earthRadius = 6371;

    $latDifference = deg2rad($lat2 - $lat1);
    $lonDifference = deg2rad($lon2 - $lon1);

    $a =
        sin($latDifference / 2) ** 2 +
        cos(deg2rad($lat1)) *
        cos(deg2rad($lat2)) *
        sin($lonDifference / 2) ** 2;

    return $earthRadius * 2 * atan2(
        sqrt($a),
        sqrt(1 - $a)
    );
}

function getPickupRouteStops(PDO $pdo, int $routeId): array
{
    $stmt = $pdo->prepare("
        SELECT
            rs.stop_id,
            rs.stop_name,
            rs.stop_order,
            COALESCE(rs.latitude, tm.latitude) AS latitude,
            COALESCE(rs.longitude, tm.longitude) AS longitude

        FROM route_stops rs

        LEFT JOIN terminals tm
            ON rs.terminal_id = tm.terminal_id

        WHERE rs.route_id = ?

        ORDER BY rs.stop_order ASC
    ");

    $stmt->execute([$routeId]);

    $stops = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $cumulativeDistance = 0;
    $previousStop = null;
    $allCoordinatesAvailable = true;

    foreach ($stops as &$stop) {

        $latitude = $stop['latitude'];
        $longitude = $stop['longitude'];

        if (
            $latitude === null ||
            $longitude === null ||
            !is_numeric($latitude) ||
            !is_numeric($longitude)
        ) {

            $allCoordinatesAvailable = false;

            $stop['cumulative_distance'] = null;

            $previousStop = null;

            continue;
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        if ($previousStop !== null) {

            $cumulativeDistance += pickupRequestDistanceKm(
                $previousStop['latitude'],
                $previousStop['longitude'],
                $latitude,
                $longitude
            );

        }

        $stop['latitude'] = $latitude;
        $stop['longitude'] = $longitude;

        $stop['cumulative_distance'] = $cumulativeDistance;

        $previousStop = [
            'latitude' => $latitude,
            'longitude' => $longitude
        ];
    }

    unset($stop);

    return [
        'stops' => $stops,
        'coordinates_available' => $allCoordinatesAvailable
    ];
}


// ==========================================
// GET PASSENGER PROFILE
// ==========================================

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


// ==========================================
// GET PICKUP REQUESTS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        pr.request_id,
        pr.trip_id,
        pr.pickup_stop_id,
        pr.dropoff_stop_id,

        pr.pickup_address,
        pr.pickup_latitude,
        pr.pickup_longitude,

        pr.number_of_seats,

        pr.passenger_notes,
        pr.driver_notes,

        pr.request_status,
        pr.requested_at,

        t.route_id,
        t.departure_date,
        t.departure_time,
        t.trip_status,
        t.fare,

        o.destination_name AS origin_name,
        dest.destination_name AS destination_name,

        pickup_stop.stop_name AS pickup_stop_name,
        pickup_stop.stop_order AS pickup_stop_order,

        dropoff_stop.stop_name AS dropoff_stop_name,
        dropoff_stop.stop_order AS dropoff_stop_order,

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

    LEFT JOIN route_stops pickup_stop
        ON pr.pickup_stop_id = pickup_stop.stop_id
        AND pickup_stop.route_id = t.route_id

    LEFT JOIN route_stops dropoff_stop
        ON pr.dropoff_stop_id = dropoff_stop.stop_id
        AND dropoff_stop.route_id = t.route_id

    WHERE pr.passenger_id = ?

    ORDER BY pr.requested_at DESC
");

$stmt->execute([$passengerId]);

$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// CALCULATE SEGMENT FARES
// ==========================================

// Cache route stop information so we only load
// each route once.

$routeStopCache = [];

foreach ($requests as &$request) {

    $routeId = (int) $request['route_id'];

    if (!isset($routeStopCache[$routeId])) {

        $routeStopCache[$routeId] = getPickupRouteStops(
            $pdo,
            $routeId
        );

    }

    $routeInformation = $routeStopCache[$routeId];

    $stops = $routeInformation['stops'];

    $fullRouteFare = (float) $request['fare'];

    $numberOfSeats = max(
        1,
        (int) $request['number_of_seats']
    );

    $segmentFare = $fullRouteFare;

    $fareIsSegmentBased = false;

    $pickupStopId = $request['pickup_stop_id'];
    $dropoffStopId = $request['dropoff_stop_id'];

    // Only calculate segment fare when both official
    // route stops exist and have valid coordinates.

    if (
        $pickupStopId &&
        $dropoffStopId &&
        $routeInformation['coordinates_available']
    ) {

        $pickupDistance = null;
        $dropoffDistance = null;
        $fullRouteDistance = null;

        foreach ($stops as $stop) {

            if ($stop['cumulative_distance'] === null) {
                continue;
            }

            if ((int) $stop['stop_id'] === (int) $pickupStopId) {

                $pickupDistance = (float) $stop['cumulative_distance'];

            }

            if ((int) $stop['stop_id'] === (int) $dropoffStopId) {

                $dropoffDistance = (float) $stop['cumulative_distance'];

            }

        }

        if (
            $pickupDistance !== null &&
            $dropoffDistance !== null &&
            $dropoffDistance > $pickupDistance
        ) {

            $fullRouteDistance = (float) end($stops)['cumulative_distance'];

            if ($fullRouteDistance > 0) {

                $segmentDistance =
                    $dropoffDistance - $pickupDistance;

                $distanceRatio =
                    $segmentDistance / $fullRouteDistance;

                $segmentFare = round(
                    $fullRouteFare * $distanceRatio,
                    2
                );

                $fareIsSegmentBased = true;

            }

        }

    }

    $request['segment_fare'] = $segmentFare;

    $request['total_fare'] = round(
        $segmentFare * $numberOfSeats,
        2
    );

    $request['fare_is_segment_based'] = $fareIsSegmentBased;

}

unset($request);


// ==========================================
// STATISTICS
// ==========================================

$totalRequests = count($requests);

$pendingRequests = 0;
$confirmedRequests = 0;
$completedRequests = 0;

foreach ($requests as $request) {

    switch ($request['request_status']) {

        case 'pending':
            $pendingRequests++;
            break;

        case 'confirmed':
            $confirmedRequests++;
            break;

        case 'completed':
            $completedRequests++;
            break;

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

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Pickup Requests | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/dashboard.css') ?>">

    <link rel="stylesheet"
          href="../assets/css/passenger_pickup_requests.css?v=<?= filemtime(__DIR__ . '/../assets/css/passenger_pickup_requests.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php include __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content passenger-pickup-page">


            <!-- PAGE HEADING -->

            <section class="requests-heading">

                <div>

                    <h1>My Pickup Requests</h1>

                    <p>
                        View and monitor your submitted
                        pickup requests.
                    </p>

                </div>

                <a href="find_ride.php"
                   class="new-request-btn">

                    <i class="bi bi-plus-lg"></i>

                    Find a Ride

                </a>

            </section>


            <!-- STATISTICS -->

            <section class="request-stats">

                <div class="request-stat-card">

                    <div class="request-stat-icon total">

                        <i class="bi bi-clipboard-check"></i>

                    </div>

                    <div>

                        <span>Total Requests</span>

                        <h2><?= $totalRequests ?></h2>

                    </div>

                </div>


                <div class="request-stat-card">

                    <div class="request-stat-icon pending">

                        <i class="bi bi-clock-history"></i>

                    </div>

                    <div>

                        <span>Pending</span>

                        <h2><?= $pendingRequests ?></h2>

                    </div>

                </div>


                <div class="request-stat-card">

                    <div class="request-stat-icon confirmed">

                        <i class="bi bi-check-circle"></i>

                    </div>

                    <div>

                        <span>Confirmed</span>

                        <h2><?= $confirmedRequests ?></h2>

                    </div>

                </div>


                <div class="request-stat-card">

                    <div class="request-stat-icon completed">

                        <i class="bi bi-check2-all"></i>

                    </div>

                    <div>

                        <span>Completed</span>

                        <h2><?= $completedRequests ?></h2>

                    </div>

                </div>

            </section>


            <!-- REQUEST FILTER -->

            <section class="request-filter-card">

                <div>

                    <h2>Pickup Request Records</h2>

                    <p>
                        Manage and track your travel requests.
                    </p>

                </div>

                <div class="request-filter">

                    <label for="statusFilter">
                        Filter by Status
                    </label>

                    <select id="statusFilter">

                        <option value="all">All Status</option>

                        <option value="pending">Pending</option>

                        <option value="confirmed">Confirmed</option>

                        <option value="rejected">Rejected</option>

                        <option value="picked_up">Picked Up</option>

                        <option value="completed">Completed</option>

                        <option value="cancelled">Cancelled</option>

                    </select>

                </div>

            </section>


            <!-- EMPTY STATE -->

            <?php if (empty($requests)): ?>

                <section class="request-empty">

                    <div class="empty-request-icon">

                        <i class="bi bi-geo-alt"></i>

                    </div>

                    <h2>No Pickup Requests Yet</h2>

                    <p>
                        You haven't submitted any pickup requests.

                        Find an available trip and select
                        your preferred pickup location.
                    </p>

                    <a href="find_ride.php"
                       class="new-request-btn">

                        <i class="bi bi-search"></i>

                        Find a Ride

                    </a>

                </section>

            <?php else: ?>


                <!-- REQUEST LIST -->

                <section class="request-list"
                         id="requestList">

                    <?php foreach ($requests as $request): ?>

                        <?php

                        $status = $request['request_status'];

                        $totalFare = (float) $request['total_fare'];

                        $mapUrl = null;

                        if (
                            $request['pickup_latitude'] !== null &&
                            $request['pickup_longitude'] !== null
                        ) {

                            $latitude = (float) $request['pickup_latitude'];
                            $longitude = (float) $request['pickup_longitude'];

                            $mapUrl =
                                'https://www.openstreetmap.org/?' .
                                http_build_query([
                                    'mlat' => $latitude,
                                    'mlon' => $longitude
                                ]) .
                                '#map=17/' .
                                $latitude .
                                '/' .
                                $longitude;

                        }

                        ?>


                       <article class="request-card"
         data-request-id="<?= (int) $request['request_id'] ?>"
         data-status="<?= e($status) ?>">

                            <!-- CARD HEADER -->

                            <div class="request-card-header">

                                <div class="request-vehicle-icon">

                                    <i class="bi <?= strtolower($request['type_name']) === 'bus'
                                        ? 'bi-bus-front-fill'
                                        : 'bi-car-front-fill' ?>"></i>

                                </div>

                                <div class="request-route">

                                    <span>

                                        Request #<?= str_pad(
                                            (string) $request['request_id'],
                                            5,
                                            '0',
                                            STR_PAD_LEFT
                                        ) ?>

                                    </span>

                                    <h2>

                                        <?= e($request['origin_name']) ?>

                                        <i class="bi bi-arrow-right"></i>

                                        <?= e($request['destination_name']) ?>

                                    </h2>

                                    <p>

                                        <?= e($request['vehicle_name']) ?>

                                        &bull;

                                        <?= e($request['type_name']) ?>

                                        &bull;

                                        <?= e($request['plate_number']) ?>

                                    </p>

                                </div>

                                <span class="request-status <?= e($status) ?>">

                                    <?= e($statusLabels[$status] ?? $status) ?>

                                </span>

                            </div>


                            <!-- TRIP DETAILS -->

                            <div class="request-details-grid">

                                <div>

                                    <span>

                                        <i class="bi bi-calendar3"></i>

                                        Travel Date

                                    </span>

                                    <strong>

                                        <?= date(
                                            'M d, Y',
                                            strtotime($request['departure_date'])
                                        ) ?>

                                    </strong>

                                </div>


                                <div>

                                    <span>

                                        <i class="bi bi-clock"></i>

                                        Departure

                                    </span>

                                    <strong>

                                        <?= date(
                                            'g:i A',
                                            strtotime($request['departure_time'])
                                        ) ?>

                                    </strong>

                                </div>


                                <div>

                                    <span>

                                        <i class="bi bi-person"></i>

                                        Driver

                                    </span>

                                    <strong>

                                        <?= e($request['driver_name']) ?>

                                    </strong>

                                </div>


                                <div>

                                    <span>

                                        <i class="bi bi-people"></i>

                                        Reserved / Requested Seats

                                    </span>

                                    <strong>

                                        <?= (int) $request['number_of_seats'] ?>

                                        seat(s)

                                    </strong>

                                </div>

                            </div>


                            <!-- OFFICIAL ROUTE STOPS -->

                            <div class="request-location">

                                <i class="bi bi-signpost-2-fill"></i>

                                <div>

                                    <span>Official Boarding Stop</span>

                                    <p>

                                        <?= !empty($request['pickup_stop_name'])
                                            ? e($request['pickup_stop_name'])
                                            : 'Not specified for this request' ?>

                                    </p>

                                </div>

                            </div>


                            <div class="request-location">

                                <i class="bi bi-geo-alt-fill"></i>

                                <div>

                                    <span>Official Drop-off Stop</span>

                                    <p>

                                        <?= !empty($request['dropoff_stop_name'])
                                            ? e($request['dropoff_stop_name'])
                                            : 'Not specified for this request' ?>

                                    </p>

                                </div>

                            </div>


                            <!-- PICKUP LOCATION -->

                            <div class="request-location">

                                <i class="bi bi-pin-map-fill"></i>

                                <div>

                                    <span>Passenger Pickup Location</span>

                                    <p>

                                        <?= e($request['pickup_address']) ?>

                                    </p>

                                    <?php if ($mapUrl): ?>

                                        <a href="<?= e($mapUrl) ?>"
                                           target="_blank"
                                           rel="noopener noreferrer">

                                            View Location on Map

                                            <i class="bi bi-box-arrow-up-right"></i>

                                        </a>

                                    <?php endif; ?>

                                </div>

                            </div>


                            <!-- PASSENGER NOTES -->

                            <?php if (!empty($request['passenger_notes'])): ?>

                                <div class="request-note">

                                    <strong>Passenger Notes</strong>

                                    <p>

                                        <?= nl2br(e($request['passenger_notes'])) ?>

                                    </p>

                                </div>

                            <?php endif; ?>


                            <!-- DRIVER NOTES -->

                            <?php if (!empty($request['driver_notes'])): ?>

                                <div class="request-note driver-note">

                                    <strong>Driver Feedback</strong>

                                    <p>

                                        <?= nl2br(e($request['driver_notes'])) ?>

                                    </p>

                                </div>

                            <?php endif; ?>


                            <!-- REQUEST ACTIONS -->

                            <?php

                            $beforeDeparture = strtotime(
                                $request['departure_date'] . ' ' .
                                $request['departure_time']
                            ) > time();

                            $canCancel = in_array(
                                $request['trip_status'],
                                ['scheduled', 'boarding'],
                                true
                            ) && (
                                $status === 'pending' ||
                                (
                                    $status === 'confirmed' &&
                                    $beforeDeparture
                                )
                            );

                            ?>

                            <?php if ($canCancel): ?>

                                <div class="request-actions">

                                    <button type="button"
                                            class="cancel-request-btn"
                                            data-request-id="<?= (int) $request['request_id'] ?>">

                                        <i class="bi bi-x-circle"></i>

                                        Cancel Request

                                    </button>

                                </div>

                            <?php endif; ?>


                            <!-- CARD FOOTER -->

                            <div class="request-card-footer">

                                <div class="request-submitted">

                                    <span>Requested on</span>

                                    <strong>

                                        <?= date(
                                            'M d, Y - g:i A',
                                            strtotime($request['requested_at'])
                                        ) ?>

                                    </strong>

                                </div>


                                <div class="request-total-fare">

                                    <span>

                                        <?= $request['fare_is_segment_based']
                                            ? 'Estimated Segment Fare'
                                            : 'Estimated Fare' ?>

                                    </span>

                                    <h2>

                                        &#8369;<?= number_format(
                                            (float) $request['segment_fare'],
                                            2
                                        ) ?>

                                    </h2>

                                    <small>

                                        <?= (int) $request['number_of_seats'] ?>
                                        seat(s)
                                        &times;
                                        &#8369;<?= number_format(
                                            (float) $request['segment_fare'],
                                            2
                                        ) ?>

                                    </small>

                                    <h2>

                                        Total:
                                        &#8369;<?= number_format($totalFare, 2) ?>

                                    </h2>

                                    <?php if (!$request['fare_is_segment_based']): ?>

                                        <small>
                                            Segment fare unavailable for this
                                            older request. Displaying the
                                            full-route fare.
                                        </small>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </section>


                <!-- NO FILTER RESULTS -->

                <section class="request-empty"
                         id="noFilterResults"
                         hidden>

                    <div class="empty-request-icon">

                        <i class="bi bi-search"></i>

                    </div>

                    <h2>No Matching Requests</h2>

                    <p>
                        There are no pickup requests
                        with the selected status.
                    </p>

                </section>

            <?php endif; ?>

        </main>


        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- CANCEL REQUEST MODAL -->

<dialog id="cancelModal"
        class="cancel-modal"
        aria-labelledby="cancelModalTitle">

    <div class="cancel-modal-content">

        <div class="cancel-modal-icon">

            <i class="bi bi-exclamation-triangle"></i>

        </div>

        <h2 id="cancelModalTitle">Cancel Pickup Request?</h2>

        <p>
            Are you sure you want to cancel this
            pickup request? This action cannot be undone.
        </p>

        <div id="cancelMessage"
             role="status"
             hidden>
        </div>

        <div class="cancel-modal-actions">

            <button type="button"
                    id="keepRequestBtn"
                    class="keep-request-btn">

                Keep Request

            </button>

            <button type="button"
                    id="confirmCancelBtn"
                    class="confirm-cancel-btn">

                Yes, Cancel

            </button>

        </div>

    </div>

</dialog>


<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/passenger_pickup_requests.js?v=<?= filemtime(__DIR__ . '/../assets/js/passenger_pickup_requests.js') ?>"></script>

</body>
</html>
