

<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Trip Management';

$pdo = db();


// ==========================================
// ACTIVE ROUTES
// ==========================================

$routes = $pdo->query("
    SELECT
        r.route_id,
        r.route_name,
        r.origin_id,
        r.estimated_duration_minutes
    FROM routes r
    JOIN destinations o
        ON o.destination_id = r.origin_id
    JOIN destinations d
        ON d.destination_id = r.destination_id
    WHERE r.route_status = 'active'
      AND o.is_active = 1
      AND d.is_active = 1
    ORDER BY r.route_name
")->fetchAll();


// ==========================================
// ACTIVE TERMINALS
// ==========================================

$terminals = $pdo->query("
    SELECT
        t.terminal_id,
        t.destination_id,
        t.terminal_name,
        t.terminal_type,
        t.terminal_address
    FROM terminals t
    JOIN destinations d
        ON d.destination_id = t.destination_id
    WHERE t.is_active = 1
      AND d.is_active = 1
    ORDER BY t.terminal_name
")->fetchAll();


// ==========================================
// AVAILABLE VEHICLES
// ==========================================

$vehicles = $pdo->query("
    SELECT
        v.vehicle_id,
        v.vehicle_name,
        v.plate_number,
        v.seating_capacity,
        vt.type_name
    FROM vehicles v
    JOIN vehicle_types vt
        ON vt.type_id = v.type_id
    WHERE v.vehicle_status = 'available'
    ORDER BY v.vehicle_name
")->fetchAll();


// ==========================================
// VERIFIED DRIVERS
// ==========================================

$drivers = $pdo->query("
    SELECT DISTINCT
        d.driver_id,
        u.full_name,
        dv.vehicle_id
    FROM drivers d
    JOIN users u
        ON u.user_id = d.user_id
    JOIN driver_vehicle_verifications dv
        ON dv.driver_id = d.driver_id
    WHERE u.account_status = 'active'
      AND u.role = 'driver'
      AND d.license_expiry >= CURDATE()
      AND dv.verification_status = 'approved'
    ORDER BY u.full_name
")->fetchAll();


// ==========================================
// ASSET CACHE VERSION
// ==========================================

$tripJsPath = __DIR__ . '/../assets/js/trips.js';

$tripJsVersion = is_file($tripJsPath)
    ? filemtime($tripJsPath)
    : time();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Trip Management | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

   <link rel="stylesheet"
      href="../assets/css/trips.css?v=<?= filemtime(__DIR__ . '/../assets/css/trips.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content trip-page">

            <!-- PAGE HEADING -->

            <section class="to-banner">

    <div class="to-banner-content">

        <span class="to-eyebrow">
            <i class="bi bi-bus-front"></i>
            TRANSPORTATION OPERATIONS
        </span>

        <h2>Every Trip Starts Here.</h2>

        <p>
            Schedule journeys, coordinate vehicles
            and monitor passenger capacity across
            Davao Oriental.
        </p>

        <div class="to-banner-tags">

            <span>
                <i class="bi bi-calendar-check"></i>
                Smart Scheduling
            </span>

            <span>
                <i class="bi bi-people"></i>
                Passenger Coordination
            </span>

        </div>

    </div>

    <div class="to-banner-art" aria-hidden="true">

        <svg viewBox="0 0 420 260" fill="none">

            <circle cx="240" cy="125" r="110"
                    fill="white" opacity=".05"/>

            <circle cx="240" cy="125" r="85"
                    fill="white" opacity=".05"/>

            <path d="M10 218 H410"
                  stroke="#79D8B7"
                  stroke-width="3"
                  stroke-dasharray="15 12"
                  class="to-road"/>

            <g class="to-bus">

                <rect x="45" y="70"
                      width="310" height="125"
                      rx="20" fill="#FFFFFF"/>

                <rect x="60" y="85"
                      width="55" height="48"
                      rx="6" fill="#245345"/>

                <rect x="125" y="85"
                      width="55" height="48"
                      rx="6" fill="#245345"/>

                <rect x="190" y="85"
                      width="55" height="48"
                      rx="6" fill="#245345"/>

                <rect x="255" y="85"
                      width="35" height="90"
                      rx="5" fill="#142D28"/>

                <rect x="300" y="85"
                      width="45" height="48"
                      rx="7" fill="#245345"/>

                <rect x="45" y="148"
                      width="210" height="18"
                      fill="#087F68"/>

                <rect x="290" y="148"
                      width="65" height="18"
                      fill="#087F68"/>

                <circle cx="105" cy="195" r="24"
                        fill="#142D28"
                        stroke="#B9DCD0"
                        stroke-width="4"/>

                <circle cx="305" cy="195" r="24"
                        fill="#142D28"
                        stroke="#B9DCD0"
                        stroke-width="4"/>

                <circle cx="105" cy="195" r="9"
                        fill="#FFFFFF"/>

                <circle cx="305" cy="195" r="9"
                        fill="#FFFFFF"/>

                <rect x="340" y="170"
                      width="15" height="10"
                      rx="3" fill="#FDE68A"/>

            </g>

            <g class="to-pin">

                <path d="M365 65
                         C325 20 345 0 365 0
                         C385 0 405 20 365 65Z"
                      fill="#79D8B7"/>

                <circle cx="365" cy="23" r="10"
                        fill="#142D28"/>

            </g>

        </svg>

    </div>

</section>

            <div class="trip-heading">

                <div>

                    <h1>Trip Management</h1>

                    <p>
                        Manage vehicle assignments, trip schedules
                        and passenger fares.
                    </p>

                </div>

                <button type="button"
                        class="trip-primary"
                        id="addTrip">

                    <i class="bi bi-plus-circle"></i>

                    Schedule Trip

                </button>

            </div>

            <div id="tripMessage"
                 role="status"
                 hidden>
            </div>


            <!-- STATISTICS -->

            <section class="trip-stats">

                <div class="trip-stat">

                    <i class="bi bi-bus-front-fill"></i>

                    <div>

                        <span>Total Trips</span>

                        <h2 id="totalTrips">0</h2>

                    </div>

                </div>

                <div class="trip-stat">

                    <i class="bi bi-calendar-check"></i>

                    <div>

                        <span>Scheduled</span>

                        <h2 id="scheduledTrips">0</h2>

                    </div>

                </div>

                <div class="trip-stat">

                    <i class="bi bi-signpost-split"></i>

                    <div>

                        <span>Ongoing</span>

                        <h2 id="ongoingTrips">0</h2>

                    </div>

                </div>

                <div class="trip-stat">

                    <i class="bi bi-check-circle-fill"></i>

                    <div>

                        <span>Completed</span>

                        <h2 id="completedTrips">0</h2>

                    </div>

                </div>

            </section>


            <!-- TRIP TABLE -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <h2>Registered Trips</h2>

                    <button type="button"
                            class="trip-secondary"
                            id="refreshTrips">

                        <i class="bi bi-arrow-clockwise"></i>

                        Refresh

                    </button>

                </div>


                <!-- FILTERS -->

                <div class="trip-filters">

                    <div class="trip-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="searchTrip"
                               placeholder="Search route, vehicle, driver or terminal...">

                    </div>

                    <input type="date"
                           id="filterTripDate"
                           aria-label="Filter departure date">

                    <select id="filterTripStatus">

                        <option value="">
                            All Status
                        </option>

                        <option value="scheduled">
                            Scheduled
                        </option>

                        <option value="boarding">
                            Boarding
                        </option>

                        <option value="departed">
                            Departed
                        </option>

                        <option value="completed">
                            Completed
                        </option>

                        <option value="cancelled">
                            Cancelled
                        </option>

                    </select>

                </div>


                <!-- TABLE -->

                <div class="admin-table-wrapper">

                    <table class="admin-table trip-table">

                        <thead>

                            <tr>

                                <th>Trip ID</th>

                                <th>Route</th>

                                <th>Vehicle</th>

                                <th>Driver</th>

                                <th>Departure</th>

                                <th>Fare</th>

                                <th>Available Seats</th>

                                <th>Status</th>

                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="tripRows"></tbody>

                    </table>

                </div>

                <div id="tripEmpty"
                     class="trip-empty">

                    <i class="bi bi-bus-front"></i>

                    <p id="tripEmptyText">
                        Loading trips...
                    </p>

                </div>

                <div class="trip-table-footer"
                     id="tripCount">
                </div>

            </section>

        </main>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.

            All rights reserved.

        </footer>

    </div>

</div>


<!-- ==========================================
     SCHEDULE / EDIT TRIP MODAL
========================================== -->

<dialog id="tripModal" class="trip-modal">

    <form id="tripForm" method="post">

        <h2 id="tripTitle">

            Schedule New Trip

        </h2>

        <p class="trip-description">

            Assign a route, vehicle, verified driver,
            departure terminal and schedule.

        </p>

        <input type="hidden" name="trip_id">

        <div class="trip-fields">


            <!-- SELECT ROUTE -->

            <label class="full-field">

                Select Route *

                <select name="route_id"
                        id="tripRoute"
                        required>

                    <option value="">

                        Select Route

                    </option>

                    <?php foreach ($routes as $route): ?>

                        <option
                            value="<?= (int) $route['route_id'] ?>"
                            data-origin="<?= (int) $route['origin_id'] ?>"
                            data-duration="<?= (int) $route['estimated_duration_minutes'] ?>">

                            <?= e($route['route_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>


            <!-- SELECT VEHICLE -->

            <label>

                Select Vehicle *

                <select name="vehicle_id"
                        id="tripVehicle"
                        required>

                    <option value="">

                        Select Vehicle

                    </option>

                    <?php foreach ($vehicles as $vehicle): ?>

                        <option
                            value="<?= (int) $vehicle['vehicle_id'] ?>"
                            data-type="<?= e(strtolower(trim($vehicle['type_name']))) ?>"
                            data-capacity="<?= (int) $vehicle['seating_capacity'] ?>">

                            <?= e(
                                $vehicle['vehicle_name'] .
                                ' - ' .
                                $vehicle['plate_number']
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>


            <!-- SELECT VERIFIED DRIVER -->

            <label>

                Select Verified Driver *

                <select name="driver_id"
                        id="tripDriver"
                        required>

                    <option value="">

                        Select Driver

                    </option>

                </select>

            </label>


            <!-- SELECT DEPARTURE TERMINAL -->

            <label class="full-field">

                Select Departure Terminal *

                <select name="departure_terminal_id"
                        id="departureTerminal"
                        required>

                    <option value="">

                        Select Route and Vehicle First

                    </option>

                </select>

                <small id="terminalHelp">

                    Select a terminal that matches the route
                    origin and vehicle type.

                </small>

            </label>


            <!-- DEPARTURE DATE -->

            <label>

                Departure Date *

                <input type="date"
                       name="departure_date"
                       min="<?= date('Y-m-d') ?>"
                       required>

            </label>


            <!-- DEPARTURE TIME -->

            <label>

                Departure Time *

                <input type="time"
                       name="departure_time"
                       required>

            </label>


            <!-- ESTIMATED ARRIVAL -->

            <label class="full-field">

                Estimated Arrival

                <input type="text"
                       id="estimatedArrival"
                       placeholder="Automatically calculated"
                       readonly>

            </label>


            <!-- PASSENGER FARE -->

            <label>

                Passenger Fare (PHP) *

                <input type="number"
                       name="fare"
                       min="0"
                       max="99999.99"
                       step="0.01"
                       placeholder="0.00"
                       required>

            </label>


            <!-- TOTAL PASSENGER SEATS -->

            <label>

                Total Passenger Seats *

                <input type="number"
                       name="total_seats"
                       min="1"
                       step="1"
                       placeholder="Enter seats"
                       required>

            </label>

        </div>


        <!-- INFORMATION -->

        <div class="trip-info">

            <i class="bi bi-info-circle-fill"></i>

            <p>

                Only verified drivers authorized to operate
                the selected vehicle can be assigned to this trip.

                The departure terminal must match the selected
                route origin and vehicle type.

            </p>

        </div>


        <!-- FORM ERROR -->

        <p id="tripFormError"
           role="alert"
           hidden>
        </p>


        <!-- FORM ACTIONS -->

        <div class="trip-actions">

            <button type="button"
                    id="cancelTripForm"
                    class="trip-secondary">

                Cancel

            </button>

            <button type="submit"
                    id="saveTrip"
                    class="trip-primary">

                Save Trip

            </button>

        </div>

    </form>

</dialog>


<!-- ==========================================
     TRIP DETAILS MODAL
========================================== -->

<dialog id="tripDetailModal" class="trip-modal">

    <h2>Trip Details</h2>

    <div id="tripDetails"></div>

    <div class="trip-actions">

        <button type="button"
                id="closeTripDetails"
                class="trip-secondary">

            Close

        </button>

    </div>

</dialog>

<!-- DELETE TRIP CONFIRMATION MODAL -->
<dialog id="deleteTripModal" class="delete-trip-modal">

    <div class="delete-trip-content">

        <button type="button"
                class="delete-trip-close"
                id="closeDeleteTripModal"
                aria-label="Close">
            &times;
        </button>

        <div class="delete-trip-icon">
            <i class="bi bi-trash3"></i>
        </div>

        <h2>Delete Trip</h2>

        <p class="delete-trip-warning">
            Are you sure you want to permanently delete this trip?
        </p>

        <div class="delete-trip-info">
            <span>Trip Reference</span>
            <strong id="deleteTripReference">#TRP-00000</strong>
        </div>

        <p class="delete-trip-note">
            This action cannot be undone. All associated trip information
            may also be affected.
        </p>

        <div class="delete-trip-actions">

            <button type="button"
                    id="cancelDeleteTrip"
                    class="delete-trip-cancel">
                Cancel
            </button>

            <button type="button"
                    id="confirmDeleteTrip"
                    class="delete-trip-confirm">
                <i class="bi bi-trash3"></i>
                Delete Trip
            </button>

        </div>

    </div>

</dialog>

<!-- CANCEL TRIP MODAL -->
<dialog id="cancelTripModal" class="cancel-trip-modal">

    <div class="cancel-trip-content">

        <button type="button"
                class="cancel-trip-close"
                id="closeCancelTripModal"
                aria-label="Close">
            &times;
        </button>

        <div class="cancel-trip-icon">
            <i class="bi bi-exclamation-triangle"></i>
        </div>

        <h2>Cancel Trip</h2>

        <p class="cancel-trip-warning">
            Are you sure you want to cancel this trip?
            Affected passengers and the driver will be notified.
        </p>

        <div class="cancel-trip-info">
            <span>Trip Reference</span>
            <strong id="cancelTripReference">#TRP-00000</strong>
        </div>

        <div class="cancel-trip-field">
            <label for="cancelTripReason">
                Reason for Cancellation
            </label>

            <textarea
                id="cancelTripReason"
                maxlength="500"
                rows="4"
                placeholder="Enter the reason for cancelling this trip..."
                required></textarea>

            <small>Maximum 500 characters.</small>
        </div>

        <div class="cancel-trip-actions">

            <button type="button"
                    id="cancelTripBack"
                    class="cancel-trip-back">
                Go Back
            </button>

            <button type="button"
                    id="confirmCancelTrip"
                    class="cancel-trip-confirm">
                <i class="bi bi-x-circle"></i>
                Cancel Trip
            </button>

        </div>

    </div>

</dialog>
<!-- ==========================================
     VERIFIED DRIVER DATA
========================================== -->

<script type="application/json" id="verifiedDriverData">
<?= json_encode(
    $drivers,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>
</script>


<!-- ==========================================
     TERMINAL DATA
========================================== -->

<script type="application/json" id="terminalData">
<?= json_encode(
    $terminals,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>
</script>


<!-- ==========================================
     JAVASCRIPT
========================================== -->

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/trips.js?v=<?= (int) $tripJsVersion ?>"></script>

</body>
</html>



