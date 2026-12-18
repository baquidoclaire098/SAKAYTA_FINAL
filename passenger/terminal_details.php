<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

$pageTitle = 'Terminal Details';

$pdo = db();


// ==========================================
// VALIDATE TRIP ID
// ==========================================

$tripId = filter_var(
    $_GET['trip_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$trip = null;


// ==========================================
// RETRIEVE TRIP AND TERMINAL DETAILS
// ==========================================

if ($tripId) {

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
            r.distance_km,
            r.estimated_duration_minutes,

            o.destination_name AS origin_name,
            ds.destination_name AS destination_name,

            tm.terminal_id,
            tm.terminal_name,
            tm.terminal_address,
            tm.terminal_type,
            tm.terminal_description,
            tm.latitude AS terminal_latitude,
            tm.longitude AS terminal_longitude,

            v.vehicle_name,
            v.plate_number,
            v.unit_number,
            v.operator_name,

            vt.type_name,

            u.full_name AS driver_name,

            sa.available_seats

        FROM trips t

        JOIN routes r
            ON r.route_id = t.route_id

        JOIN destinations o
            ON o.destination_id = r.origin_id

        JOIN destinations ds
            ON ds.destination_id = r.destination_id

        JOIN terminals tm
            ON tm.terminal_id = t.departure_terminal_id

        JOIN vehicles v
            ON v.vehicle_id = t.vehicle_id

        JOIN vehicle_types vt
            ON vt.type_id = v.type_id

        JOIN drivers d
            ON d.driver_id = t.driver_id

        JOIN users u
            ON u.user_id = d.user_id

        JOIN trip_seat_availability sa
            ON sa.trip_id = t.trip_id

        WHERE t.trip_id = ?

          AND t.trip_status IN (
    'scheduled',
    'boarding',
    'departed',
    'completed',
    'cancelled'
)

          AND TIMESTAMP(
              t.departure_date,
              t.departure_time
          ) >= NOW()

     AND (
    t.trip_status IN ('departed', 'completed', 'cancelled')

    OR (

        r.route_status = 'active'

          AND o.is_active = 1

          AND ds.is_active = 1

          AND tm.is_active = 1

          AND tm.destination_id = r.origin_id
AND (
    tm.terminal_type = 'both'
    OR tm.terminal_type COLLATE utf8mb4_unicode_ci
        = LOWER(vt.type_name) COLLATE utf8mb4_unicode_ci
)
          AND v.vehicle_status = 'available'

          AND d.availability_status = 'available'

          AND u.account_status = 'active'

          AND u.role = 'driver'

          AND d.license_expiry >= DATE(t.estimated_arrival)

          AND EXISTS (

              SELECT 1

              FROM driver_vehicle_verifications dv

              WHERE dv.driver_id = t.driver_id

                AND dv.vehicle_id = t.vehicle_id

                AND dv.verification_status = 'approved'
          )
                  )
)

        LIMIT 1
    ");

    $stmt->execute([$tripId]);

    $trip = $stmt->fetch();
}


// ==========================================
// FORMAT TRIP INFORMATION
// ==========================================

if ($trip) {

    $departure = date(
        'F d, Y - h:i A',
        strtotime(
            $trip['departure_date'] . ' ' .
            $trip['departure_time']
        )
    );

    $arrival = date(
        'F d, Y - h:i A',
        strtotime($trip['estimated_arrival'])
    );

    $duration =
        (int) $trip['estimated_duration_minutes'];

    $durationHours = intdiv($duration, 60);

    $durationMinutes = $duration % 60;

    $durationText =
        $durationHours . 'h ' .
        $durationMinutes . 'm';

    $availableSeats =
        (int) $trip['available_seats'];

    $isTripOpen = in_array(
    $trip['trip_status'],
    ['scheduled', 'boarding'],
    true
) && strtotime(
    $trip['departure_date'] . ' ' .
    $trip['departure_time']
) >= time();

$canRequestPickup = $isTripOpen && $availableSeats > 0;

    $latitude =
        (float) $trip['terminal_latitude'];

    $longitude =
        (float) $trip['terminal_longitude'];

    $terminalTypes = [
        'bus' => 'Bus Terminal',
        'van' => 'Van Terminal',
        'both' => 'Bus and Van Terminal'
    ];

    $terminalType =
        $terminalTypes[$trip['terminal_type']]
        ?? 'Transport Terminal';

    $directionsUrl =
        'https://www.google.com/maps/dir/?' .
        http_build_query([
            'api' => 1,
            'destination' =>
                $latitude . ',' . $longitude
        ]);

    $mapData = [
        'latitude' => $latitude,
        'longitude' => $longitude,
        'name' => $trip['terminal_name'],
        'address' => $trip['terminal_address']
    ];

} else {

    http_response_code(404);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Terminal Details | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/terminal_details.css">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content terminal-details-page">

            <!-- PAGE HEADING -->

            <div class="td-heading">

                <div>

                    <a href="find_ride.php"
                       class="td-back-link">

                        <i class="bi bi-arrow-left"></i>

                        Back to Find a Ride

                    </a>

                    <h1>Terminal Details</h1>

                    <p>
                        View the departure terminal and
                        prepare for direct boarding.
                    </p>

                </div>

            </div>


            <?php if (!$trip): ?>

                <!-- UNAVAILABLE TRIP -->

                <section class="td-empty">

                    <i class="bi bi-exclamation-circle"></i>

                    <h2>Terminal Details Unavailable</h2>

                    <p>
                        This trip may no longer be available,
                        or its departure terminal has not
                        been assigned.
                    </p>

                    <a href="find_ride.php"
                       class="td-primary">

                        Find Another Ride

                    </a>

                </section>

            <?php else: ?>


                <!-- DIRECT BOARDING NOTICE -->
<section class="td-notice">

    <div class="td-notice-icon">
        <i class="bi bi-info-circle-fill"></i>
    </div>

    <div>

        <?php if ($isTripOpen): ?>

            <h3>Direct Terminal Boarding</h3>

            <p>
                You can proceed directly to the
                departure terminal without submitting
                a pickup request. Boarding is subject
                to actual seat availability.
            </p>

        <?php else: ?>

            <h3>Trip No Longer Open for Boarding</h3>

            <p>
                This trip is no longer accepting passengers.
                Trip details are provided for reference only.
            </p>

        <?php endif; ?>

    </div>

</section>

<div class="td-layout">

    <!-- LEFT COLUMN -->

    <div class="td-left">

                        <!-- TERMINAL INFORMATION -->

                        <section class="td-card">

                            <div class="td-card-heading">

                                <div class="td-card-icon">

                                    <i class="bi bi-building-fill"></i>

                                </div>

                                <div>

                                    <h2>Departure Terminal</h2>

                                    <p>
                                        Your designated boarding location
                                    </p>

                                </div>

                            </div>


                            <div class="td-terminal-name">

                                <h3>
                                    <?= e($trip['terminal_name']) ?>
                                </h3>

                                <span class="td-type-badge">

                                    <?= e($terminalType) ?>

                                </span>

                            </div>


                            <div class="td-address">

                                <i class="bi bi-geo-alt-fill"></i>

                                <span>

                                    <?= e($trip['terminal_address']) ?>

                                </span>

                            </div>


                            <?php if (!empty(
                                $trip['terminal_description']
                            )): ?>

                                <p class="td-terminal-description">

                                    <?= e(
                                        $trip['terminal_description']
                                    ) ?>

                                </p>

                            <?php endif; ?>


                            <!-- TERMINAL MAP -->

                            <div class="td-map-container">

                                <div id="terminalLocationMap"
                                     aria-label="Departure terminal map">
                                </div>

                            </div>

                            <p id="terminalMapError"
                               class="td-map-error"
                               hidden>

                                Unable to load the interactive map.
                                You may use Get Directions instead.

                            </p>


                            <div class="td-map-caption">

                                <i class="bi bi-pin-map"></i>

                                Registered departure terminal location

                            </div>


                            <a href="<?= e($directionsUrl) ?>"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="td-primary td-directions">

                                <i class="bi bi-signpost-split"></i>

                                Get Directions

                                <i class="bi bi-box-arrow-up-right"></i>

                            </a>

                        </section>


                        <!-- BOARDING INSTRUCTIONS -->

                        <?php if ($isTripOpen): ?>

                        <section class="td-card">

                            <div class="td-card-heading">

                                <div class="td-card-icon">

                                    <i class="bi bi-list-check"></i>

                                </div>

                                <div>

                                    <h2>Boarding Instructions</h2>

                                    <p>
                                        Follow these steps before departure
                                    </p>

                                </div>

                            </div>


                            <div class="td-instructions">

                                <div class="td-instruction">

                                    <span class="td-step">1</span>

                                    <div>

                                        <h4>Proceed to the terminal</h4>

                                        <p>
                                            Use the map or Get Directions
                                            button to locate the departure
                                            terminal.
                                        </p>

                                    </div>

                                </div>


                                <div class="td-instruction">

                                    <span class="td-step">2</span>

                                    <div>

                                        <h4>Arrive before departure</h4>

                                        <p>
                                            Arriving at least 15 minutes
                                            before the scheduled departure
                                            is recommended.
                                        </p>

                                    </div>

                                </div>


                                <div class="td-instruction">

                                    <span class="td-step">3</span>

                                    <div>

                                        <h4>Locate the assigned vehicle</h4>

                                        <p>
                                            Verify the vehicle name,
                                            plate number and destination.
                                        </p>

                                    </div>

                                </div>


                                <div class="td-instruction">

                                    <span class="td-step">4</span>

                                    <div>

                                        <h4>Confirm seat availability</h4>

                                        <p>
                                            Coordinate with the driver
                                            or terminal personnel before
                                            boarding.
                                        </p>

                                    </div>

                                </div>


                                <div class="td-instruction">

                                    <span class="td-step">5</span>

                                    <div>

                                        <h4>Pay your fare directly</h4>


                                        <p>
                                            Pay the passenger fare directly
                                            to the authorized personnel.
                                            No online payment is required.
                                        </p>

                                    </div>

                                </div>

                            </div>

                        </section>

                         <?php endif; ?>

                    </div>


                    <!-- RIGHT COLUMN -->

                    <div class="td-right">


                        <!-- TRIP SUMMARY -->

                        <section class="td-card">

                            <div class="td-card-heading">

                                <div class="td-card-icon">

                                    <i class="bi bi-bus-front-fill"></i>

                                </div>

                                <div>

                                    <h2>Trip Summary</h2>

                                    <p>
                                        #TRP-<?= str_pad(
                                            (string) $trip['trip_id'],
                                            5,
                                            '0',
                                            STR_PAD_LEFT
                                        ) ?>
                                    </p>

                                </div>

                            </div>


                            <div class="td-route">

                                <div>

                                    <small>Origin</small>

                                    <strong>

                                        <?= e($trip['origin_name']) ?>

                                    </strong>

                                </div>

                                <i class="bi bi-arrow-right"></i>

                                <div>

                                    <small>Destination</small>

                                    <strong>

                                        <?= e(
                                            $trip['destination_name']
                                        ) ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="td-detail-list">

                                <div class="td-detail-item">

                                    <i class="bi bi-calendar-event"></i>

                                    <div>

                                        <span>Departure Schedule</span>

                                        <strong>

                                            <?= e($departure) ?>

                                        </strong>

                                    </div>

                                </div>


                                <div class="td-detail-item">

                                    <i class="bi bi-clock"></i>

                                    <div>

                                        <span>Estimated Arrival</span>

                                        <strong>

                                            <?= e($arrival) ?>

                                        </strong>

                                    </div>

                                </div>


                                <div class="td-detail-item">

                                    <i class="bi bi-hourglass-split"></i>

                                    <div>

                                        <span>Travel Duration</span>

                                        <strong>

                                            <?= e($durationText) ?>

                                        </strong>

                                    </div>

                                </div>


                                <div class="td-detail-item">

                                    <i class="bi bi-signpost"></i>

                                    <div>

                                        <span>Travel Distance</span>

                                        <strong>

                                            <?= number_format(
                                                (float) $trip['distance_km'],
                                                1
                                            ) ?> km

                                        </strong>

                                    </div>

                                </div>


                                <div class="td-detail-item">

                                    <i class="bi bi-info-circle"></i>

                                    <div>

                                        <span>Trip Status</span>

                                        <strong class="td-status">

                                            <?= e(
                                                ucfirst(
                                                    $trip['trip_status']
                                                )
                                            ) ?>

                                        </strong>

                                    </div>

                                </div>

                            </div>

                        </section>


                        <!-- VEHICLE INFORMATION -->

                        <section class="td-card">

                            <div class="td-card-heading">

                                <div class="td-card-icon">

                                    <i class="bi bi-truck-front-fill"></i>

                                </div>

                                <div>

                                    <h2>Vehicle Information</h2>

                                    <p>
                                        Identify your assigned vehicle
                                    </p>

                                </div>

                            </div>


                            <div class="td-vehicle-grid">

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

                                    <span>Unit Number</span>

                                    <strong>

                                        <?= e(
                                            $trip['unit_number'] ?: 'N/A'
                                        ) ?>

                                    </strong>

                                </div>


                                <div>

                                    <span>Operator</span>

                                    <strong>

                                        <?= e(
                                            $trip['operator_name']
                                            ?: 'N/A'
                                        ) ?>

                                    </strong>

                                </div>


                                <div>

                                    <span>Assigned Driver</span>

                                    <strong>

                                        <?= e($trip['driver_name']) ?>

                                    </strong>

                                </div>

                            </div>

                        </section>


                        <!-- FARE AND SEAT AVAILABILITY -->

                        <section class="td-card">

                            <div class="td-card-heading">

                                <div class="td-card-icon">

                                    <i class="bi bi-ticket-perforated-fill"></i>

                                </div>

                                <div>

                                    <h2>Fare and Availability</h2>

                                    <p>
                                        Check before proceeding
                                    </p>

                                </div>

                            </div>


                            <div class="td-fare-grid">

                                <div class="td-fare-box">

                                    <span>Fare per Passenger</span>

                                    <strong>

                                        ₱<?= number_format(
                                            (float) $trip['fare'],
                                            2
                                        ) ?>

                                    </strong>

                                </div>


                                <div class="td-seat-box <?= $availableSeats > 0
                                    ? 'has-seats'
                                    : 'no-seats' ?>">

                                    <span>Available Seats</span>

                                    <strong>

                                        <?= $availableSeats ?>

                                        /

                                        <?= (int) $trip['total_seats'] ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="td-seat-notice">

    <i class="bi bi-exclamation-circle"></i>

    <p>

        <?php if (!$isTripOpen): ?>

            This trip is closed for boarding.
            Seat information is provided for reference only.

        <?php elseif ($availableSeats > 0): ?>

            Seat availability may change
            before you arrive at the terminal.
            Viewing this page does not
            reserve a seat.

        <?php else: ?>

            This trip currently has no
            available seats. Please find
            another available trip.

        <?php endif; ?>

    </p>

</div>


                            <a href="terminal_details.php?trip_id=<?= (int) $trip['trip_id'] ?>"
                               class="td-secondary">

                                <i class="bi bi-arrow-clockwise"></i>

                                Refresh Availability

                            </a>

                        </section>


                        <!-- ALTERNATIVE BOARDING OPTION -->

                       <?php if ($canRequestPickup): ?>

                            <section class="td-card td-alternative">

                                <h3>Need a Pickup Instead?</h3>

                                <p>
                                    Request a pickup along the
                                    designated vehicle route instead
                                    of boarding at the terminal.
                                </p>

                                <a href="request_pickup.php?trip_id=<?= (int) $trip['trip_id'] ?>"
                                   class="td-secondary">

                                    <i class="bi bi-geo-alt"></i>

                                    Request Pickup

                                </a>

                            </section>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endif; ?>

        </main>


        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.

            All rights reserved.

        </footer>

    </div>

</div>


<!-- ==========================================
     TERMINAL MAP DATA
========================================== -->

<?php if ($trip): ?>

    <script type="application/json" id="terminalMapData">
        <?= json_encode(
            $mapData,
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_INVALID_UTF8_SUBSTITUTE
        ) ?>
    </script>

<?php endif; ?>


<!-- ==========================================
     JAVASCRIPT
========================================== -->

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/terminal_details.js"></script>

</body>
</html>
