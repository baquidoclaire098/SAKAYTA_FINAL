<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('driver');

$pageTitle = 'Trip History';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Trip History | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/driver_trip_history.css?v=<?= filemtime(__DIR__ . '/../assets/css/driver_trip_history.css') ?>">

</head>
<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/driver_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content driver-history-page">

            <!-- PAGE HEADING -->

            <div class="dh-heading">
                <div>
                    <h1>Trip History</h1>

                    <p>
                        View and monitor your previous trips
                        and passenger records.
                    </p>
                </div>

                <button type="button"
                        id="refreshHistory"
                        class="dh-secondary">

                    <i class="bi bi-arrow-clockwise"></i>
                    Refresh

                </button>
            </div>

            <div id="historyMessage"
                 role="status"
                 hidden></div>

            <!-- STATISTICS -->

            <section class="dh-stats">

                <div class="dh-stat-card">

                    <div class="dh-stat-icon green">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>

                    <div>
                        <span>Completed Trips</span>
                        <h2 id="completedTrips">0</h2>
                    </div>

                </div>

                <div class="dh-stat-card">

                    <div class="dh-stat-icon red">
                        <i class="bi bi-x-circle-fill"></i>
                    </div>

                    <div>
                        <span>Cancelled Trips</span>
                        <h2 id="cancelledTrips">0</h2>
                    </div>

                </div>

                <div class="dh-stat-card">

                    <div class="dh-stat-icon blue">
                        <i class="bi bi-people-fill"></i>
                    </div>

                    <div>
                        <span>Passengers Served</span>
                        <h2 id="passengersServed">0</h2>
                    </div>

                </div>

                <div class="dh-stat-card">

                    <div class="dh-stat-icon orange">
                        <i class="bi bi-wallet2"></i>
                    </div>

                    <div>
                        <span>Estimated Total Fare</span>
                        <h2 id="estimatedTotalFare">₱0.00</h2>
                    </div>

                </div>

            </section>

            <!-- INFORMATION -->

            <div class="dh-information">

    <i class="bi bi-info-circle-fill"></i>

    <p>
        This page displays your completed and cancelled trips.
        Passenger totals and estimated fares include completed
        pickup passengers and recorded walk-in passengers
        from completed trips. Estimated fares do not represent
        verified payments.
    </p>

</div>

            <!-- HISTORY TABLE -->

            <section class="dh-table-card">

                <div class="dh-card-heading">

                    <h2>Previous Trips</h2>

                    <p>
                        Review your assigned trip history.
                    </p>

                </div>

                <!-- FILTERS -->

                <div class="dh-filters">

                    <div class="dh-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="historySearch"
                               placeholder="Search route or vehicle..."
                               aria-label="Search trip history">

                    </div>

                    <select id="historyStatus"
                            aria-label="Trip status">

                        <option value="">All Status</option>

                        <option value="completed">
                            Completed
                        </option>

                        <option value="cancelled">
                            Cancelled
                        </option>

                    </select>

                    <div class="dh-date-group">

                        <label for="historyDateFrom">
                            From
                        </label>

                        <input type="date"
                               id="historyDateFrom">

                    </div>

                    <div class="dh-date-group">

                        <label for="historyDateTo">
                            To
                        </label>

                        <input type="date"
                               id="historyDateTo">

                    </div>

                    <button type="button"
                            id="clearHistoryFilters"
                            class="dh-secondary">

                        <i class="bi bi-x-circle"></i>
                        Clear

                    </button>

                </div>

                <!-- TABLE -->

                <div class="dh-table-wrapper">

                    <table class="dh-table">

                        <thead>
                            <tr>
                                <th>Trip ID</th>
                                <th>Route</th>
                                <th>Vehicle</th>
                                <th>Departure</th>
                                <th>Passengers</th>
                                <th>Estimated Fare</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody id="historyRows"></tbody>

                    </table>

                </div>

                <!-- EMPTY STATE -->

                <div id="historyEmpty"
                     class="dh-empty">

                    <i class="bi bi-clock-history"></i>

                    <h3 id="historyEmptyTitle">
                        Loading Trip History
                    </h3>

                    <p id="historyEmptyText">
                        Retrieving your previous trips...
                    </p>

                </div>

                <div class="dh-table-footer">

                    <span id="historyCount">
                        Showing 0 of 0 trips
                    </span>

                </div>

            </section>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<!-- TRIP DETAILS MODAL -->

<dialog id="historyDetailsModal"
        class="dh-modal">

    <div class="dh-modal-header">

        <h2>Trip Details</h2>

        <button type="button"
                id="closeHistoryDetails"
                class="dh-close"
                aria-label="Close trip details">

            <i class="bi bi-x-lg"></i>

        </button>

    </div>

    <div id="historyDetailsContent"></div>

    <div class="dh-modal-footer">

        <button type="button"
                id="closeHistoryModal"
                class="dh-primary">

            Close

        </button>

    </div>

</dialog>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/driver_trip_history.js?v=<?= filemtime(__DIR__ . '/../assets/js/driver_trip_history.js') ?>"></script>

</body>
</html>