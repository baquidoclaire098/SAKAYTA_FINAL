<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

$pageTitle = 'Find a Ride';

$pdo = db();

$error = '';
$trips = [];


// ==========================================
// GET SEARCH PARAMETERS
// ==========================================

$origin = filter_var(
    $_GET['origin'] ?? '',
    FILTER_VALIDATE_INT
) ?: 0;

$destination = filter_var(
    $_GET['destination'] ?? '',
    FILTER_VALIDATE_INT
) ?: 0;

$travelDate = is_string($_GET['travel_date'] ?? null)
    ? trim($_GET['travel_date'])
    : '';

$vehicleType = is_string($_GET['vehicle_type'] ?? null)
    ? strtolower(trim($_GET['vehicle_type']))
    : 'all';

$searched = isset($_GET['origin'])
    || isset($_GET['destination'])
    || isset($_GET['travel_date'])
    || isset($_GET['vehicle_type']);


// ==========================================
// GET ACTIVE DESTINATIONS
// ==========================================

$destinations = $pdo->query("
    SELECT
        destination_id,
        destination_name
    FROM destinations
    WHERE is_active = 1
    ORDER BY destination_name ASC
")->fetchAll();

$destinationIds = array_map(
    'intval',
    array_column($destinations, 'destination_id')
);


// ==========================================
// VALIDATE SEARCH PARAMETERS
// ==========================================

if ($searched) {

    $date = false;

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $travelDate)) {

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $travelDate
        );
    }

    if (
        !in_array($origin, $destinationIds, true) ||
        !in_array($destination, $destinationIds, true)
    ) {

        $error = 'Please select a valid origin and destination.';

    } elseif ($origin === $destination) {

        $error = 'Origin and destination must be different.';

    } elseif (
        !$date ||
        $date->format('Y-m-d') !== $travelDate
    ) {

        $error = 'Please select a valid travel date.';

    } elseif (
        isset($_GET['vehicle_type']) &&
        !is_string($_GET['vehicle_type'])
    ) {

        $error = 'Please select a valid vehicle type.';

    } elseif (!in_array(
        $vehicleType,
        ['all', 'bus', 'van'],
        true
    )) {

        $error = 'Please select a valid vehicle type.';

    }
}


// ==========================================
// SEARCH TRIPS
// INCLUDING DEPARTED / COMPLETED / CANCELLED
// ==========================================

if ($error === '') {

    try {

        $sql = "
            SELECT
                t.trip_id,
                t.route_id,
                t.departure_date,
                t.departure_time,
                t.estimated_arrival,
                t.fare,
                t.total_seats,
                t.trip_status,

                r.route_name,
                r.distance_km,
                r.estimated_duration_minutes,

                o.destination_name AS origin_name,
                dest.destination_name AS destination_name,

                v.vehicle_name,
                v.plate_number,

                vt.type_name,

                u.full_name AS driver_name,

                sa.available_seats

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

            INNER JOIN drivers d
                ON t.driver_id = d.driver_id

            INNER JOIN users u
                ON d.user_id = u.user_id

            INNER JOIN trip_seat_availability sa
                ON t.trip_id = sa.trip_id

            WHERE t.trip_status IN (
                'scheduled',
                'boarding',
                'departed',
                'completed',
                'cancelled'
            )

            AND r.route_status = 'active'

            AND u.role = 'driver'

            AND EXISTS (

                SELECT 1

                FROM driver_vehicle_verifications dv

                WHERE dv.driver_id = t.driver_id

                  AND dv.vehicle_id = t.vehicle_id

                  AND dv.verification_status = 'approved'

            )
        ";

        $params = [];


        // ==========================================
        // SEARCH FILTERS
        // ==========================================

        if ($searched) {

            $sql .= "

                AND t.departure_date = ?

                AND EXISTS (

                    SELECT 1

                    FROM route_stops boarding

                    INNER JOIN terminals boarding_terminal
                        ON boarding.terminal_id =
                           boarding_terminal.terminal_id

                    INNER JOIN route_stops dropping
                        ON dropping.route_id = boarding.route_id

                       AND dropping.stop_order >
                           boarding.stop_order

                    INNER JOIN terminals dropping_terminal
                        ON dropping.terminal_id =
                           dropping_terminal.terminal_id

                    WHERE boarding.route_id = t.route_id

                      AND boarding_terminal.destination_id = ?

                      AND dropping_terminal.destination_id = ?

                )

            ";

            $params[] = $travelDate;
            $params[] = $origin;
            $params[] = $destination;


            if ($vehicleType !== 'all') {

                $sql .= "
                    AND LOWER(vt.type_name) = ?
                ";

                $params[] = $vehicleType;

            }

        }


        // ==========================================
        // ORDER BY
        // ==========================================

        $sql .= "

            ORDER BY

                t.departure_date DESC,

                t.departure_time ASC,

                t.trip_id ASC

        ";


        // ==========================================
        // EXECUTE QUERY
        // ==========================================

        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

        $trips = $stmt->fetchAll();


        // ==========================================
        // DISTANCE CALCULATION FUNCTION
        // ==========================================

        $calculateDistance = function (
            array $pointA,
            array $pointB
        ): float {

            $earthRadius = 6371;

            $lat1 = deg2rad((float) $pointA['latitude']);
            $lat2 = deg2rad((float) $pointB['latitude']);

            $deltaLat = $lat2 - $lat1;

            $deltaLon = deg2rad(
                (float) $pointB['longitude'] -
                (float) $pointA['longitude']
            );

            $a =
                sin($deltaLat / 2) ** 2
                +
                cos($lat1)
                *
                cos($lat2)
                *
                sin($deltaLon / 2) ** 2;

            $a = max(0, min(1, $a));

            return $earthRadius * 2 * atan2(
                sqrt($a),
                sqrt(1 - $a)
            );
        };


        // ==========================================
        // LOAD ROUTE STOPS
        // AND CALCULATE SEGMENT FARE
        // ==========================================

        $stopStmt = $pdo->prepare("

            SELECT

                rs.stop_id,
                rs.route_id,
                rs.terminal_id,
                rs.stop_name,
                rs.stop_order,
                rs.latitude,
                rs.longitude,

                tm.destination_id

            FROM route_stops rs

            LEFT JOIN terminals tm
                ON rs.terminal_id = tm.terminal_id

            WHERE rs.route_id = ?

            ORDER BY rs.stop_order ASC

        ");


        foreach ($trips as &$trip) {

            $stopStmt->execute([
                (int) $trip['route_id']
            ]);

            $routeStops = $stopStmt->fetchAll();

            $trip['route_stops'] = $routeStops;

            $trip['boarding_stop'] = null;

            $trip['dropoff_stop'] = null;

            $trip['segment_fare'] = null;

            $trip['segment_distance'] = 0;

            $boardingIndex = null;

            $dropoffIndex = null;


            // ==========================================
            // FIND BOARDING AND DROPOFF STOPS
            // ==========================================

            foreach ($routeStops as $index => $stop) {

                if (
                    $boardingIndex === null &&
                    (int) $stop['destination_id'] === $origin
                ) {

                    $boardingIndex = $index;

                }

                if (
                    $boardingIndex !== null &&
                    $index > $boardingIndex &&
                    (int) $stop['destination_id'] === $destination
                ) {

                    $dropoffIndex = $index;

                    break;

                }

            }


            if (
                $boardingIndex === null ||
                $dropoffIndex === null
            ) {

                continue;

            }


            $trip['boarding_stop'] =
                $routeStops[$boardingIndex];

            $trip['dropoff_stop'] =
                $routeStops[$dropoffIndex];


            // ==========================================
            // CALCULATE FULL ROUTE AND SEGMENT DISTANCE
            // ==========================================

            $fullDistance = 0;

            $segmentDistance = 0;

            for (
                $i = 1;
                $i < count($routeStops);
                $i++
            ) {

                $legDistance = $calculateDistance(
                    $routeStops[$i - 1],
                    $routeStops[$i]
                );

                $fullDistance += $legDistance;


                if (
                    $i > $boardingIndex &&
                    $i <= $dropoffIndex
                ) {

                    $segmentDistance += $legDistance;

                }

            }


            // ==========================================
            // SEGMENT FARE
            // ==========================================

            if (
                $fullDistance > 0 &&
                $segmentDistance > 0
            ) {

                $trip['segment_distance'] =
                    $segmentDistance;

                $trip['segment_fare'] = round(

                    (float) $trip['fare']
                    *
                    (
                        $segmentDistance /
                        $fullDistance
                    ),

                    2

                );

            }

        }

        unset($trip);


        // ==========================================
        // REMOVE TRIPS WITHOUT VALID STOPS
        // ==========================================

        $trips = array_values(array_filter(

            $trips,

            function ($trip) {

                return

                    !empty($trip['boarding_stop'])

                    &&

                    !empty($trip['dropoff_stop'])

                    &&

                    $trip['segment_fare'] !== null;

            }

        ));

    } catch (Throwable $e) {

        error_log(
            'Find a Ride Error: ' .
            $e->getMessage()
        );

        $error = 'Unable to retrieve available trips. Please try again.';

        $trips = [];

    }

}


// ==========================================
// FORMAT DURATION
// ==========================================

function formatDuration($minutes): string
{

    $minutes = max(0, (int) $minutes);

    $hours = intdiv($minutes, 60);

    $remainingMinutes = $minutes % 60;

    $parts = [];

    if ($hours > 0) {

        $parts[] = $hours . ' hr' .
            ($hours > 1 ? 's' : '');

    }

    if ($remainingMinutes > 0) {

        $parts[] = $remainingMinutes . ' min';

    }

    return empty($parts)
        ? 'Not specified'
        : implode(' ', $parts);

}


// ==========================================
// TRIP STATUS DISPLAY
// ==========================================

function tripStatusLabel(string $status): string
{

    $labels = [

        'scheduled' => 'Scheduled',

        'boarding' => 'Boarding',

        'departed' => 'Already Departed',

        'completed' => 'Trip Completed',

        'cancelled' => 'Cancelled'

    ];

    return $labels[$status] ?? ucfirst($status);

}


// ==========================================
// PICKUP REQUEST AVAILABILITY
// ==========================================

function canRequestPickup(array $trip): bool
{

    return

        in_array(

            $trip['trip_status'],

            ['scheduled', 'boarding'],

            true

        )

        &&

        (int) $trip['available_seats'] > 0

        &&

        strtotime(
            $trip['departure_date'] . ' ' .
            $trip['departure_time']
        ) >= time();

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Find a Ride | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/find_ride.css">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php include __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content">


            <!-- PAGE HEADING -->

            <section class="welcome-section">

                <h1>Find a Ride</h1>

                <p>
                    Search available buses and vans across
                    Davao Oriental.
                </p>

            </section>


            <!-- SEARCH FILTERS -->

            <section class="trip-search-card">

                <div class="search-heading">

                    <h2>Plan Your Journey</h2>

                    <p>
                        Select your travel details to find
                        transportation.
                    </p>

                </div>

                <form method="GET"
                      action="find_ride.php"
                      class="trip-search-form"
                      id="tripSearchForm">


                    <!-- ORIGIN -->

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

                            <?php foreach ($destinations as $item): ?>

                                <option
                                    value="<?= (int) $item['destination_id'] ?>"
                                    <?= $origin === (int) $item['destination_id']
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($item['destination_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- DESTINATION -->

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

                            <?php foreach ($destinations as $item): ?>

                                <option
                                    value="<?= (int) $item['destination_id'] ?>"
                                    <?= $destination === (int) $item['destination_id']
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($item['destination_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- TRAVEL DATE -->

                    <div class="search-field">

                        <label for="travel_date">
                            Travel Date
                        </label>

                        <input type="date"
                               name="travel_date"
                               id="travel_date"
                               min="<?= date('Y-m-d') ?>"
                               value="<?= e($travelDate) ?>"
                               required>

                    </div>


                    <!-- VEHICLE TYPE -->

                    <div class="search-field">

                        <label for="vehicle_type">
                            Vehicle Type
                        </label>

                        <select name="vehicle_type"
                                id="vehicle_type">

                            <option value="all"
                                <?= $vehicleType === 'all'
                                    ? 'selected'
                                    : '' ?>>

                                All Vehicles

                            </option>

                            <option value="bus"
                                <?= $vehicleType === 'bus'
                                    ? 'selected'
                                    : '' ?>>

                                Bus

                            </option>

                            <option value="van"
                                <?= $vehicleType === 'van'
                                    ? 'selected'
                                    : '' ?>>

                                Van

                            </option>

                        </select>

                    </div>


                    <!-- SEARCH BUTTON -->

                    <button type="submit"
                            class="search-btn">

                        <i class="bi bi-search"></i>

                        Search Trips

                    </button>

                </form>

            </section>


            <!-- ERROR MESSAGE -->

            <?php if ($error !== ''): ?>

                <div class="ride-alert">

                    <i class="bi bi-exclamation-circle"></i>

                    <?= e($error) ?>

                </div>

            <?php endif; ?>


            <!-- BOARDING OPTIONS -->

            <div class="boarding-options-info">

                <h3>

                    <i class="bi bi-info-circle-fill"></i>

                    Choose Your Boarding Option

                </h3>

                <div class="boarding-options-grid">

                    <div class="boarding-option">

                        <div class="boarding-option-icon">

                            <i class="bi bi-geo-alt-fill"></i>

                        </div>

                        <div>

                            <h4>Request Pickup</h4>

                            <p>
                                Select your boarding and drop-off
                                stops. You can also provide your
                                precise pickup location.
                                Driver confirmation is required.
                            </p>

                        </div>

                    </div>

                    <div class="boarding-option">

                        <div class="boarding-option-icon">

                            <i class="bi bi-bus-front-fill"></i>

                        </div>

                        <div>

                            <h4>Direct Terminal Boarding</h4>

                            <p>
                                Proceed directly to the departure
                                terminal. Seats are subject to
                                availability.
                            </p>

                        </div>

                    </div>

                </div>

            </div>


            <!-- RESULTS HEADING -->

            <div class="results-heading">

                <div>

                    <h2>Trip Results</h2>

                    <p>

                        <?= $searched
                            ? 'Trips matching your selected journey and travel date.'
                            : 'Browse recorded and upcoming trips.' ?>

                    </p>

                </div>

                <div class="results-actions">

                    <?php if ($searched): ?>

                        <a href="find_ride.php"
                           class="clear-filter">

                            <i class="bi bi-arrow-counterclockwise"></i>

                            Clear Filters

                        </a>

                    <?php endif; ?>

                    <span class="results-count">

                        <?= count($trips) ?>

                        <?= count($trips) === 1
                            ? 'trip found'
                            : 'trips found' ?>

                    </span>

                </div>

            </div>


            <!-- TRIP RESULTS -->

            <?php if (empty($trips)): ?>

                <section class="content-card">

                    <div class="empty-state">

                        <div class="empty-icon">

                            <i class="bi bi-bus-front"></i>

                        </div>

                        <h3>

                            <?= $error !== ''
                                ? 'Unable to display trips'
                                : 'No trips found' ?>

                        </h3>

                        <p>

                            <?= $error !== ''
                                ? 'Please check your search details or try again.'
                                : 'Try another travel date, destination, or vehicle type.' ?>

                        </p>

                        <a href="find_ride.php"
                           class="primary-btn">

                            <i class="bi bi-arrow-counterclockwise"></i>

                            Reset Search

                        </a>

                    </div>

                </section>

            <?php else: ?>

                <section class="trip-results">

                    <?php foreach ($trips as $trip): ?>

                        <?php

                        $status = strtolower(
                            (string) $trip['trip_status']
                        );

                        $pickupAllowed = canRequestPickup($trip);

                        ?>


                        <article class="ride-card">


                            <!-- VEHICLE INFORMATION -->

                            <div class="ride-header">

                                <div class="vehicle-information">

                                    <div class="vehicle-icon">

                                        <i class="bi <?= strtolower($trip['type_name']) === 'bus'
                                            ? 'bi-bus-front-fill'
                                            : 'bi-car-front-fill' ?>"></i>

                                    </div>

                                    <div class="vehicle-details">

                                        <h3>

                                            <?= e($trip['vehicle_name']) ?>

                                        </h3>

                                        <p>

                                            <?= e($trip['type_name']) ?>

                                            &bull;

                                            <?= e($trip['plate_number']) ?>

                                        </p>

                                        <span class="ride-status <?= e($status) ?>">

                                            <?= e(
                                                tripStatusLabel($status)
                                            ) ?>

                                        </span>

                                    </div>

                                </div>


                                <!-- SEGMENT FARE -->

                                <div class="ride-fare">

                                    <h2>

                                        &#8369;<?= number_format(
                                            (float) $trip['segment_fare'],
                                            2
                                        ) ?>

                                    </h2>

                                    <span>
                                        Estimated segment fare / passenger
                                    </span>

                                </div>

                            </div>


                            <!-- ROUTE INFORMATION -->

                            <div class="ride-route">

                                <div class="route-location">

                                    <span>Your Boarding Stop</span>

                                    <strong>

                                        <?= e(
                                            $trip['boarding_stop']['stop_name']
                                        ) ?>

                                    </strong>

                                </div>

                                <div class="route-line">

                                    <span></span>

                                    <i class="bi bi-arrow-right"></i>

                                    <span></span>

                                </div>

                                <div class="route-location destination-location">

                                    <span>Your Drop-off Stop</span>

                                    <strong>

                                        <?= e(
                                            $trip['dropoff_stop']['stop_name']
                                        ) ?>

                                    </strong>

                                </div>

                            </div>


                            <!-- TRAVEL INFORMATION -->

                            <div class="ride-info-grid">


                                <!-- DATE -->

                                <div class="ride-info">

                                    <i class="bi bi-calendar-event"></i>

                                    <div>

                                        <span>Travel Date</span>

                                        <strong>

                                            <?= date(
                                                'M d, Y',
                                                strtotime($trip['departure_date'])
                                            ) ?>

                                        </strong>

                                    </div>

                                </div>


                                <!-- DEPARTURE -->

                                <div class="ride-info">

                                    <i class="bi bi-clock"></i>

                                    <div>

                                        <span>Departure</span>

                                        <strong>

                                            <?= date(
                                                'g:i A',
                                                strtotime($trip['departure_time'])
                                            ) ?>

                                        </strong>

                                    </div>

                                </div>


                                <!-- ARRIVAL -->

                                <div class="ride-info">

                                    <i class="bi bi-clock-history"></i>

                                    <div>

                                        <span>Estimated Arrival</span>

                                        <strong>

                                            <?= !empty($trip['estimated_arrival'])
                                                ? date(
                                                    'g:i A',
                                                    strtotime($trip['estimated_arrival'])
                                                )
                                                : 'Not specified' ?>

                                        </strong>

                                    </div>

                                </div>


                                <!-- DURATION -->

                                <div class="ride-info">

                                    <i class="bi bi-hourglass-split"></i>

                                    <div>

                                        <span>Full Route Duration</span>

                                        <strong>

                                            <?= e(formatDuration(
                                                $trip['estimated_duration_minutes']
                                            )) ?>

                                        </strong>

                                    </div>

                                </div>


                                <!-- SEGMENT DISTANCE -->

                                <div class="ride-info">

                                    <i class="bi bi-signpost-split"></i>

                                    <div>

                                        <span>Segment Distance</span>

                                        <strong>

                                            <?= number_format(
                                                (float) $trip['segment_distance'],
                                                2
                                            ) ?> km

                                        </strong>

                                    </div>

                                </div>


                                <!-- AVAILABLE SEATS -->

                                <div class="ride-info">

                                    <i class="bi bi-people"></i>

                                    <div>

                                        <span>Available Seats</span>

                                        <strong class="available-seats">

                                            <?= max(
                                                0,
                                                (int) $trip['available_seats']
                                            ) ?>

                                            of

                                            <?= (int) $trip['total_seats'] ?>

                                            seats

                                        </strong>

                                    </div>

                                </div>


                                <!-- DRIVER -->

                                <div class="ride-info">

                                    <i class="bi bi-person-badge"></i>

                                    <div>

                                        <span>Driver</span>

                                        <strong>

                                            <?= e($trip['driver_name']) ?>

                                        </strong>

                                    </div>

                                </div>


                                <!-- VEHICLE ROUTE -->

                                <div class="ride-info">

                                    <i class="bi bi-signpost"></i>

                                    <div>

                                        <span>Vehicle Route</span>

                                        <strong>

                                            <?= e($trip['route_name']) ?>

                                        </strong>

                                    </div>

                                </div>

                            </div>


                            <!-- CARD FOOTER -->

                            <div class="ride-footer">

                                <?php if ($status === 'departed'): ?>

                                    <p>

                                        <i class="bi bi-info-circle-fill"></i>

                                        This vehicle has already departed.
                                        New pickup requests are no longer accepted.

                                    </p>

                                <?php elseif ($status === 'completed'): ?>

                                    <p>

                                        <i class="bi bi-check-circle-fill"></i>

                                        This trip has already been completed.

                                    </p>

                                <?php elseif ($status === 'cancelled'): ?>

                                    <p>

                                        <i class="bi bi-x-circle-fill"></i>

                                        This trip has been cancelled.
                                        Please select another trip.

                                    </p>

                                <?php else: ?>

                                    <p>

                                        <i class="bi bi-info-circle"></i>

                                        Pickup requests require driver confirmation.
                                        Available seats are subject to change.

                                    </p>

                                <?php endif; ?>


                                <div class="ride-boarding-actions">


                                    <!-- REQUEST PICKUP -->

                                    <?php if ($pickupAllowed): ?>

                                        <a
                                            href="request_pickup.php?trip_id=<?= (int) $trip['trip_id'] ?>&pickup_stop_id=<?= (int) $trip['boarding_stop']['stop_id'] ?>&dropoff_stop_id=<?= (int) $trip['dropoff_stop']['stop_id'] ?>"
                                            class="pickup-btn">

                                            <i class="bi bi-geo-alt"></i>

                                            Request Pickup

                                        </a>

                                    <?php else: ?>

                                        <button
                                            type="button"
                                            class="pickup-btn"
                                            disabled>

                                            <i class="bi bi-lock"></i>

                                           Pickup Service Was Not Offered

                                        </button>

                                    <?php endif; ?>


                                    <!-- TERMINAL DETAILS -->

                                    <a
                                        href="terminal_details.php?trip_id=<?= (int) $trip['trip_id'] ?>"
                                        class="terminal-btn">

                                        <i class="bi bi-bus-front"></i>

                                        View Trip Details

                                    </a>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </section>

            <?php endif; ?>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>

</body>
</html>
