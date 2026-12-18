<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('driver');

$pageTitle = 'Pickup Locations';

$pdo = db();
$user = current_user();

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

// RETRIEVE ACTIVE ASSIGNED TRIPS

$stmt = $pdo->prepare("
    SELECT
        t.trip_id,
        t.departure_date,
        t.departure_time,
        t.trip_status,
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
    WHERE t.driver_id = ?
      AND t.trip_status IN (
          'scheduled',
          'boarding',
          'departed'
      )
    ORDER BY
        CASE t.trip_status
            WHEN 'departed' THEN 1
            WHEN 'boarding' THEN 2
            ELSE 3
        END,
        t.departure_date ASC,
        t.departure_time ASC
");

$stmt->execute([$driverId]);

$trips = $stmt->fetchAll();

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

    <title>Pickup Locations | SAKAYTA</title>

    <!-- BOOTSTRAP ICONS -->

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- LEAFLET MAP CSS -->

    <link rel="stylesheet"
          href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

    <!-- SHARED DASHBOARD CSS -->

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <!-- PICKUP LOCATIONS CSS -->

    <link rel="stylesheet"
          href="../assets/css/pickup_locations.css?v=<?= filemtime(__DIR__ . '/../assets/css/pickup_locations.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/driver_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content pickup-location-page">

            <!-- PAGE HEADING -->

            <div class="pl-heading">

                <div>
                    <h1>Pickup Locations</h1>

                    <p>
                        Locate and coordinate passenger pickups
                        for your assigned trips.
                    </p>
                </div>

                <a href="pickup_requests.php"
                   class="pl-secondary">

                    <i class="bi bi-clipboard-check"></i>
                    Pickup Requests

                </a>

            </div>

            <div id="pickupLocationMessage"
                 role="status"
                 hidden></div>

            <!-- TRIP SELECTION -->

            <section class="pl-selection-card">

                <div class="pl-selection-heading">

                    <div class="pl-selection-icon">
                        <i class="bi bi-bus-front-fill"></i>
                    </div>

                    <div>
                        <h2>Select Assigned Trip</h2>

                        <p>
                            Choose a trip to display its
                            passenger pickup locations.
                        </p>
                    </div>

                </div>

                <div class="pl-selection-controls">

                    <select id="locationTripSelect"
                            aria-label="Select assigned trip">

                        <option value="">
                            Select a trip
                        </option>

                        <?php foreach ($trips as $trip): ?>

                            <option
                                value="<?= (int) $trip['trip_id'] ?>"
                                <?= $selectedTrip === (int) $trip['trip_id']
                                    ? 'selected' : '' ?>>

                                <?= e($trip['origin_name']) ?>
                                -
                                <?= e($trip['destination_name']) ?>

                                |

                                <?= date(
                                    'M d, Y',
                                    strtotime($trip['departure_date'])
                                ) ?>

                                <?= date(
                                    'h:i A',
                                    strtotime($trip['departure_time'])
                                ) ?>

                                |

                                <?= e(ucfirst($trip['trip_status'])) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button type="button"
                            id="refreshPickupLocations"
                            class="pl-primary">

                        <i class="bi bi-arrow-clockwise"></i>
                        Refresh Locations

                    </button>

                </div>

                <?php if (!$trips): ?>

                    <p class="pl-no-trips">
                        You currently have no active assigned trips.
                    </p>

                <?php endif; ?>

            </section>

            <!-- STATISTICS -->

            <section class="pl-stats">

                <div class="pl-stat-card">

                    <div class="pl-stat-icon blue">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>

                    <div>
                        <span>Pickup Locations</span>
                        <h2 id="totalPickupLocations">0</h2>
                    </div>

                </div>

                <div class="pl-stat-card">

                    <div class="pl-stat-icon orange">
                        <i class="bi bi-people-fill"></i>
                    </div>

                    <div>
                        <span>Waiting Passengers</span>
                        <h2 id="waitingPassengers">0</h2>
                    </div>

                </div>

                <div class="pl-stat-card">

                    <div class="pl-stat-icon green">
                        <i class="bi bi-person-check-fill"></i>
                    </div>

                    <div>
                        <span>Picked Up Passengers</span>
                        <h2 id="pickedUpPassengers">0</h2>
                    </div>

                </div>

            </section>

            <!-- SELECTED TRIP INFORMATION -->

            <section id="selectedTripInformation"
                     class="pl-trip-information"
                     hidden>

                <div>
                    <span>Selected Route</span>
                    <strong id="selectedRouteName">—</strong>
                </div>

                <div>
                    <span>Vehicle</span>
                    <strong id="selectedVehicleName">—</strong>
                </div>

                <div>
                    <span>Departure</span>
                    <strong id="selectedDeparture">—</strong>
                </div>

                <div>
                    <span>Trip Status</span>
                    <strong id="selectedTripStatus">—</strong>
                </div>

            </section>

            <!-- MAP AND PASSENGER LIST -->

            <div class="pl-content-grid">

                <section class="pl-map-card">

                    <div class="pl-card-heading">

                        <div>
                            <h2>Passenger Pickup Map</h2>

                            <p>
                                View passenger pickup points
                                and trip destinations.
                            </p>
                        </div>

                    </div>

                    <div class="pl-map-controls">

                        <button type="button"
                                id="driverCurrentLocation"
                                class="pl-secondary">

                            <i class="bi bi-crosshair"></i>
                            My Location

                        </button>

                        <button type="button"
                                id="fitPickupLocations"
                                class="pl-secondary">

                            <i class="bi bi-arrows-fullscreen"></i>
                            Fit Map

                        </button>

                    </div>

                    <div id="driverPickupMap"
                         aria-label="Passenger pickup map"></div>

                    <!-- MAP LEGEND -->

                    <div class="pl-map-legend">

                        <span>
                            <i class="pl-legend-dot origin"></i>
                            Origin
                        </span>

                        <span>
                            <i class="pl-legend-dot destination"></i>
                            Destination
                        </span>

                        <span>
                            <i class="pl-legend-dot confirmed"></i>
                            Confirmed
                        </span>

                        <span>
                            <i class="pl-legend-dot picked_up"></i>
                            Picked Up
                        </span>

                        <span>
                            <i class="pl-legend-dot current"></i>
                            My Location
                        </span>

                    </div>

                    <p class="pl-map-notice">
                        <i class="bi bi-info-circle"></i>

                        Pickup markers represent locations
                        submitted by passengers. They do not
                        represent live passenger movements.
                    </p>

                </section>

                <!-- PASSENGER LIST -->

                <section class="pl-passenger-card">

                    <div class="pl-card-heading">

                        <div>
                            <h2>Passenger Pickup List</h2>

                            <p>
                                Select a passenger to locate
                                their pickup point.
                            </p>
                        </div>

                    </div>

                    <select id="pickupLocationStatus"
                            class="pl-status-filter"
                            aria-label="Filter passenger status">

                        <option value="">
                            All Pickup Locations
                        </option>

                        <option value="confirmed">
                            Waiting for Pickup
                        </option>

                        <option value="picked_up">
                            Picked Up
                        </option>

                    </select>

                    <div id="pickupPassengerList"
                         class="pl-passenger-list"></div>

                    <div id="pickupLocationEmpty"
                         class="pl-empty">

                        <i class="bi bi-geo-alt"></i>

                        <h3>No Pickup Locations</h3>

                        <p>
                            Select an assigned trip to view
                            passenger pickup locations.
                        </p>

                    </div>

                    <a id="manageTripPickupRequests"
                       href="pickup_requests.php"
                       class="pl-primary pl-manage-btn">

                        <i class="bi bi-clipboard-check"></i>
                        Manage Pickup Requests

                    </a>

                </section>

            </div>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/pickup_locations.js"></script>

<script src="../assets/js/pickup_locations_ui.js?v=<?= filemtime(__DIR__ . '/../assets/js/pickup_locations_ui.js') ?>"></script>

</body>
</html>