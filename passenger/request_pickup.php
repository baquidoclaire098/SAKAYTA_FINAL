<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('passenger');

$pageTitle = 'Request Pickup';

$pdo = db();

function pickupDistanceKm(
    float $lat1,
    float $lng1,
    float $lat2,
    float $lng2
): float {

    $earthRadius = 6371;

    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);

    $a =
        sin($dLat / 2) * sin($dLat / 2) +
        cos(deg2rad($lat1)) *
        cos(deg2rad($lat2)) *
        sin($dLng / 2) *
        sin($dLng / 2);

    $c = 2 * atan2(
        sqrt($a),
        sqrt(1 - $a)
    );

    return $earthRadius * $c;
}

$tripId = filter_input(
    INPUT_GET,
    'trip_id',
    FILTER_VALIDATE_INT
);

if (!$tripId || $tripId < 1) {

    redirect('passenger/find_ride.php');

}

try {

    $stmt = $pdo->prepare("
        SELECT
            t.trip_id,
            t.route_id,
            t.departure_date,
            t.departure_time,
            t.fare,
            t.total_seats,
            t.trip_status,

            r.route_name,
            r.distance_km,
            r.estimated_duration_minutes,

            o.destination_name AS origin_name,
            o.latitude AS origin_latitude,
            o.longitude AS origin_longitude,

            dest.destination_name AS destination_name,
            dest.latitude AS destination_latitude,
            dest.longitude AS destination_longitude,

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

        WHERE t.trip_id = ?

          AND t.trip_status IN ('scheduled', 'boarding')

          AND TIMESTAMP(
              t.departure_date,
              t.departure_time
          ) >= NOW()

          AND sa.available_seats > 0

          AND r.route_status = 'active'

          AND v.vehicle_status = 'available'

          AND d.availability_status = 'available'

          AND d.license_expiry >= CURDATE()

          AND u.account_status = 'active'

          AND u.role = 'driver'

          AND o.is_active = 1

          AND dest.is_active = 1

          AND EXISTS (

              SELECT 1

              FROM driver_vehicle_verifications dv

              WHERE dv.driver_id = t.driver_id

                AND dv.vehicle_id = t.vehicle_id

                AND dv.verification_status = 'approved'

          )

        LIMIT 1
    ");

    $stmt->execute([$tripId]);

    $trip = $stmt->fetch();


} catch (Throwable $e) {

    error_log(
        'Request Pickup Error: ' .
        $e->getMessage()
    );

    set_flash(
        'error',
        'Unable to retrieve the selected trip. Please try again.'
    );

    redirect('passenger/find_ride.php');

}

if (!$trip) {

    set_flash(
        'error',
        'The selected trip is no longer available.'
    );

    redirect('passenger/find_ride.php');

}

try {

    $stopStmt = $pdo->prepare("
        SELECT
            rs.stop_id,
            rs.stop_name,
            rs.stop_order,

            COALESCE(
                rs.latitude,
                tm.latitude
            ) AS latitude,

            COALESCE(
                rs.longitude,
                tm.longitude
            ) AS longitude

        FROM route_stops rs

        LEFT JOIN terminals tm
            ON rs.terminal_id = tm.terminal_id

        WHERE rs.route_id = ?

        ORDER BY rs.stop_order ASC
    ");

    $stopStmt->execute([
        $trip['route_id']
    ]);

    $routeStops = $stopStmt->fetchAll();


} catch (Throwable $e) {

    error_log(
        'Request Pickup Stops Error: ' .
        $e->getMessage()
    );

    set_flash(
        'error',
        'Unable to retrieve the route stops.'
    );

    redirect('passenger/find_ride.php');

}

if (count($routeStops) < 2) {

    set_flash(
        'error',
        'This trip does not have enough configured route stops. Please contact the administrator.'
    );

    redirect('passenger/find_ride.php');

}


$cumulativeDistance = 0;

$previousStop = null;

$validStops = [];

foreach ($routeStops as $index => $stop) {

    $latitude = $stop['latitude'];
    $longitude = $stop['longitude'];

    if (
        $latitude === null ||
        $longitude === null ||
        !is_numeric($latitude) ||
        !is_numeric($longitude)
    ) {

        continue;

    }

    $latitude = (float) $latitude;
    $longitude = (float) $longitude;

    if ($previousStop !== null) {

        $cumulativeDistance += pickupDistanceKm(
            $previousStop['latitude'],
            $previousStop['longitude'],
            $latitude,
            $longitude
        );

    }

    $validStops[] = [
        'stop_id' => (int) $stop['stop_id'],
        'stop_name' => $stop['stop_name'],
        'stop_order' => (int) $stop['stop_order'],
        'latitude' => $latitude,
        'longitude' => $longitude,
        'distance_from_start' => $cumulativeDistance
    ];

    $previousStop = [
        'latitude' => $latitude,
        'longitude' => $longitude
    ];

}


$routeStops = $validStops;

if (count($routeStops) < 2 || $cumulativeDistance <= 0) {

    set_flash(
        'error',
        'Route stop coordinates are incomplete. Please contact the administrator.'
    );

    redirect('passenger/find_ride.php');

}

$availableSeats = (int) $trip['available_seats'];

$fare = (float) $trip['fare'];

$totalRouteDistance = $cumulativeDistance;

$defaultBoardingStop = $routeStops[0];

$defaultDropoffStop = $routeStops[
    count($routeStops) - 1
];

$defaultSegmentDistance =
    $defaultDropoffStop['distance_from_start'] -
    $defaultBoardingStop['distance_from_start'];

$defaultSegmentFare = $fare;

if ($totalRouteDistance > 0) {

    $defaultSegmentFare = $fare *
        ($defaultSegmentDistance / $totalRouteDistance);

}

$defaultSegmentFare = round(
    $defaultSegmentFare,
    2
);

$stopData = [];

foreach ($routeStops as $stop) {

    $stopData[] = [
        'stop_id' => $stop['stop_id'],
        'stop_name' => $stop['stop_name'],
        'stop_order' => $stop['stop_order'],
        'distance_from_start' => round(
            $stop['distance_from_start'],
            6
        )
    ];

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Request Pickup | SAKAYTA</title>

    <!-- BOOTSTRAP ICONS -->

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- MAPLIBRE GL CSS -->

    <link
        href="https://unpkg.com/maplibre-gl@5.6.1/dist/maplibre-gl.css"
        rel="stylesheet"
    >

    <!-- DASHBOARD CSS -->

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <!-- PICKUP REQUEST CSS -->

    <link rel="stylesheet"
          href="../assets/css/request_pickup.css">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php include __DIR__ . '/../includes/passenger_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content">


            <!-- BACK BUTTON -->

            <a href="find_ride.php"
               class="back-link">

                <i class="bi bi-arrow-left"></i>

                Back to Available Trips

            </a>


            <!-- PAGE HEADING -->

            <section class="welcome-section">

                <h1>Request Pickup</h1>

                <p>
                    Choose your boarding and drop-off stops,
                    select your pickup location, and complete
                    your travel details.
                </p>

            </section>


            <!-- TRIP SUMMARY -->

            <section class="pickup-trip-card">

                <div class="pickup-trip-header">

                    <div class="trip-vehicle-icon">

                        <i class="bi <?= strtolower($trip['type_name']) === 'bus'
                            ? 'bi-bus-front-fill'
                            : 'bi-car-front-fill' ?>"></i>

                    </div>


                    <div class="pickup-trip-name">

                        <h2>

                            <?= e($trip['origin_name']) ?>

                            <i class="bi bi-arrow-right"></i>

                            <?= e($trip['destination_name']) ?>

                        </h2>

                        <p>

                            <?= e($trip['vehicle_name']) ?>

                            &bull;

                            <?= e($trip['type_name']) ?>

                            &bull;

                            <?= e($trip['plate_number']) ?>

                        </p>

                    </div>


                    <div class="pickup-trip-fare">

                        <h2 id="tripFareDisplay">

                            &#8369;<?= number_format($defaultSegmentFare, 2) ?>

                        </h2>

                        <span>estimated segment fare</span>

                    </div>

                </div>


                <!-- TRIP DETAILS -->

                <div class="pickup-trip-details">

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

                        <span>Driver</span>

                        <strong>

                            <?= e($trip['driver_name']) ?>

                        </strong>

                    </div>


                    <div>

                        <span>Available Seats</span>

                        <strong class="seat-available">

                            <?= $availableSeats ?> seats

                        </strong>

                    </div>

                </div>

            </section>


            <!-- PICKUP REQUEST FORM -->

            <form id="pickupForm"
                  method="POST"
                  action="request_pickup.php?trip_id=<?= (int) $tripId ?>"
                  class="pickup-layout"

                  data-fare="<?= e((string) $fare) ?>"
                  data-route-distance="<?= e((string) $totalRouteDistance) ?>"
                  data-max-seats="<?= $availableSeats ?>">


                <!-- CSRF TOKEN -->

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">


                <!-- TRIP ID -->

                <input type="hidden"
                       name="trip_id"
                       value="<?= (int) $tripId ?>">


                <!-- SELECTED ROUTE STOP DISTANCES -->

                <input type="hidden"
                       id="routeStopsData"
                       value="<?= e(json_encode($stopData)) ?>">


                <!-- PICKUP COORDINATES -->

                <input type="hidden"
                       name="pickup_latitude"
                       id="pickupLatitude">

                <input type="hidden"
                       name="pickup_longitude"
                       id="pickupLongitude">


                <div class="pickup-main">


                    <section class="pickup-card">

                        <div class="pickup-card-heading">

                            <h2>

                                <i class="bi bi-signpost-split"></i>

                                Travel Stops

                            </h2>

                            <p>
                                Select your official boarding
                                and drop-off stops along this route.
                            </p>

                        </div>


                        <!-- BOARDING STOP -->

                        <div class="pickup-field">

                            <label for="boardingStop">

                                Boarding Stop

                                <span class="required">*</span>

                            </label>

                            <select name="pickup_stop_id"
                                    id="boardingStop"
                                    required>

                                <?php foreach ($routeStops as $index => $stop): ?>

                                    <option
                                        value="<?= (int) $stop['stop_id'] ?>"
                                        data-order="<?= (int) $stop['stop_order'] ?>"
                                        data-distance="<?= e((string) $stop['distance_from_start']) ?>"
                                        <?= $index === 0 ? 'selected' : '' ?>>

                                        <?= e($stop['stop_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                           </select>

<small>
    Choose where you will officially board the vehicle.
</small>

<small class="field-error"
       id="boardingStopError"
       aria-live="polite"></small>

                        </div>


                        <!-- DROP-OFF STOP -->

                        <div class="pickup-field">

                            <label for="dropoffStop">

                                Drop-off Stop

                                <span class="required">*</span>

                            </label>

                            <select name="dropoff_stop_id"
                                    id="dropoffStop"
                                    required>

                                <?php foreach ($routeStops as $index => $stop): ?>

                                    <option
                                        value="<?= (int) $stop['stop_id'] ?>"
                                        data-order="<?= (int) $stop['stop_order'] ?>"
                                        data-distance="<?= e((string) $stop['distance_from_start']) ?>"
                                        <?= $index === count($routeStops) - 1 ? 'selected' : '' ?>>

                                        <?= e($stop['stop_name']) ?>

                                    </option>

                                <?php endforeach; ?>
                        </select>

                        <small>
                             Choose where you will leave the vehicle.
                        </small>

                    <small class="field-error"
                       id="dropoffStopError"
                       aria-live="polite"></small>
                        </div>


                        <div id="stopSelectionMessage"
                             class="map-message"
                             role="status">

                            Select your boarding and drop-off stops.

                        </div>

                    </section>

                    <section class="pickup-card">

                        <div class="pickup-card-heading">

                            <h2>

                                <i class="bi bi-geo-alt"></i>

                                Exact Pickup Location

                            </h2>

                            <p>
                                Click anywhere on the map or
                                drag the marker to select your
                                exact pickup point.
                            </p>

                        </div>


                        <!-- MAP CONTAINER -->

                        <div id="pickupMap"
                             data-origin-lat="<?= e((string) $trip['origin_latitude']) ?>"
                             data-origin-lng="<?= e((string) $trip['origin_longitude']) ?>"
                             data-origin-name="<?= e($trip['origin_name']) ?>"
                             data-destination-lat="<?= e((string) $trip['destination_latitude']) ?>"
                             data-destination-lng="<?= e((string) $trip['destination_longitude']) ?>"
                             data-destination-name="<?= e($trip['destination_name']) ?>">
                        </div>


                        <!-- MAP BUTTONS -->

                        <div class="map-actions">

                            <button type="button"
                                    id="currentLocationBtn"
                                    class="location-btn">

                                <i class="bi bi-crosshair"></i>

                                Use My Current Location

                            </button>


                            <button type="button"
                                    id="resetMapBtn"
                                    class="location-btn">

                                <i class="bi bi-arrow-counterclockwise"></i>

                                Reset Map

                            </button>

                        </div>


                        <!-- MAP STATUS -->

                        <div id="mapMessage"
                             class="map-message"
                             role="status">

                            Please select your exact pickup location.

                        </div>


                        <!-- MAP ATTRIBUTION -->

                        <p class="map-attribution">

                            Map tiles and data powered by

                            <a href="https://openfreemap.org/"
                               target="_blank"
                               rel="noopener noreferrer">

                                OpenFreeMap

                            </a>

                            and

                            <a href="https://www.openstreetmap.org/copyright"
                               target="_blank"
                               rel="noopener noreferrer">

                                OpenStreetMap contributors

                            </a>.

                            Address lookup powered by

                            <a href="https://github.com/komoot/photon"
                               target="_blank"
                               rel="noopener noreferrer">

                                Photon

                            </a>.

                        </p>


                        <!-- PICKUP ADDRESS -->

                        <div class="pickup-field">

                            <label for="pickupAddress">

                                Pickup Address

                                <span class="required">*</span>

                            </label>

                            <input type="text"
                                   name="pickup_address"
                                   id="pickupAddress"
                                   placeholder="Enter your exact pickup address"
                                   maxlength="255"
                                   required>

                            <small>
                                Include a nearby landmark to help
                                the driver locate you.
                            </small>

                            <small class="field-error"
       id="pickupAddressError"
       aria-live="polite"></small>

                        </div>


                        <!-- COORDINATES -->

                        <div class="coordinate-grid">

                            <div class="pickup-field">

                                <label for="latitudeDisplay">
                                    Latitude
                                </label>

                                <input type="text"
                                       id="latitudeDisplay"
                                       placeholder="Not selected"
                                       readonly>

                            </div>


                            <div class="pickup-field">

                                <label for="longitudeDisplay">
                                    Longitude
                                </label>

                                <input type="text"
                                       id="longitudeDisplay"
                                       placeholder="Not selected"
                                       readonly>

                            </div>

                        </div>

                    </section>


                    <!-- ==========================================
                         PASSENGER DETAILS
                    ========================================== -->

                    <section class="pickup-card">

                        <div class="pickup-card-heading">

                            <h2>

                                <i class="bi bi-people"></i>

                                Passenger Details

                            </h2>

                            <p>
                                Specify the number of seats
                                and additional instructions.
                            </p>

                        </div>


                        <!-- NUMBER OF SEATS -->

                        <div class="pickup-field">

                            <label for="numberOfSeats">

                                Number of Seats

                                <span class="required">*</span>

                            </label>

                            <div class="seat-control">

                                <button type="button"
                                        id="decreaseSeats"
                                        aria-label="Decrease seats">

                                    <i class="bi bi-dash-lg"></i>

                                </button>


                                <input type="number"
                                       name="number_of_seats"
                                       id="numberOfSeats"
                                       value="1"
                                       min="1"
                                       max="<?= $availableSeats ?>"
                                       required>


                                <button type="button"
                                        id="increaseSeats"
                                        aria-label="Increase seats">

                                    <i class="bi bi-plus-lg"></i>

                                </button>

                            </div>

                            <small>

                                <?= $availableSeats ?>

                                seats currently available.

                            </small>

                            <small class="field-error"
       id="numberOfSeatsError"
       aria-live="polite"></small>

                        </div>


                        <!-- ADDITIONAL NOTES -->

                        <div class="pickup-field">

                            <label for="passengerNotes">

                                Additional Notes (Optional)

                            </label>

                            <textarea name="passenger_notes"
                                      id="passengerNotes"
                                      rows="4"
                                      maxlength="500"
                                      placeholder="Example: Near the barangay hall, wearing a blue shirt."></textarea>

                        </div>

                    </section>

                </div>


                <!-- ==========================================
                     FARE SUMMARY
                ========================================== -->

                <aside class="pickup-summary">

                    <section class="pickup-card summary-card">

                        <div class="pickup-card-heading">

                            <h2>

                                <i class="bi bi-receipt"></i>

                                Fare Summary

                            </h2>

                        </div>


                        <!-- SELECTED SEGMENT -->

                        <div class="summary-row">

                            <span>Boarding</span>

                            <strong id="summaryBoarding">

                                <?= e($defaultBoardingStop['stop_name']) ?>

                            </strong>

                        </div>


                        <div class="summary-row">

                            <span>Drop-off</span>

                            <strong id="summaryDropoff">

                                <?= e($defaultDropoffStop['stop_name']) ?>

                            </strong>

                        </div>


                        <div class="summary-row">

                            <span>Segment Distance</span>

                            <strong id="summaryDistance">

                                <?= number_format($defaultSegmentDistance, 2) ?> km

                            </strong>

                        </div>


                        <div class="summary-divider"></div>


                        <!-- SEGMENT FARE -->

                        <div class="summary-row">

                            <span>Fare per passenger</span>

                            <strong id="segmentFare">

                                &#8369;<?= number_format($defaultSegmentFare, 2) ?>

                            </strong>

                        </div>


                        <!-- NUMBER OF SEATS -->

                        <div class="summary-row">

                            <span>Number of seats</span>

                            <strong id="summarySeats">1</strong>

                        </div>


                        <div class="summary-divider"></div>


                        <!-- TOTAL FARE -->

                        <div class="summary-total">

                            <span>Estimated Total Fare</span>

                            <h2 id="totalFare">

                                &#8369;<?= number_format($defaultSegmentFare, 2) ?>

                            </h2>

                        </div>


                        <small>
                            Fare is an estimate based on the
                            selected route segment. Final fare
                            will be validated by the server.
                        </small>


                        <!-- PAYMENT NOTICE -->

                        <div class="payment-notice">

                            <i class="bi bi-info-circle"></i>

                            <div>

                                <strong>
                                    Pay directly to the driver
                                </strong>

                                <p>
                                    No online payment is required.
                                    Your request is subject to
                                    driver confirmation.
                                </p>

                            </div>

                        </div>


                        <!-- AGREEMENT -->

                        <label class="agreement">

                            <input type="checkbox"
                                   id="pickupAgreement"
                                   required>

                            <span>
                                I understand that my pickup
                                location and requested seats
                                must be confirmed by the driver.
                            </span>

                        </label>

                        <small class="field-error"
       id="pickupAgreementError"
       aria-live="polite"></small>


                        <!-- FORM RESPONSE -->

                        <div id="formMessage"
                             role="status"
                             hidden>
                        </div>


                        <noscript>

                            <p>
                                Please enable JavaScript to select
                                your pickup location and submit
                                your pickup request.
                            </p>

                        </noscript>


                        <!-- SUBMIT BUTTON -->

                        <button type="submit"
                                class="submit-pickup-btn"
                                id="submitPickupBtn">

                            <i class="bi bi-send"></i>

                            Submit Pickup Request

                        </button>


                        <!-- CANCEL BUTTON -->

                        <a href="find_ride.php"
                           class="cancel-pickup-btn">

                            Cancel

                        </a>

                    </section>

                </aside>

            </form>

        </main>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.

            All rights reserved.

        </footer>

    </div>

</div>


<!-- MAPLIBRE GL JS -->
<script src="https://unpkg.com/maplibre-gl@5.6.1/dist/maplibre-gl.js"></script>

<!-- DASHBOARD JS -->
<script src="../assets/js/dashboard.js"></script>

<!-- PICKUP REQUEST JS: ES MODULE -->
<script type="module" src="../assets/js/request_pickup.js"></script>

</body>
</html>
