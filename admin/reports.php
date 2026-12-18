<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Reports';

$pdo = db();

$vehicleTypes = $pdo->query("
    SELECT type_id, type_name
    FROM vehicle_types
    ORDER BY type_name
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Reports | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/reports.css?v=11">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content reports-page">

        <section class="analytics-banner">

    <div class="analytics-banner-content">

        <span class="analytics-eyebrow">
            <i class="bi bi-graph-up-arrow"></i>
            TRANSPORT ANALYTICS
        </span>

        <h2>
            Insights that drive<br>
            better journeys.
        </h2>

        <p>
            Monitor transportation performance,
            analyze passenger activity and generate
            comprehensive operational reports.
        </p>

        <div class="analytics-tags">

            <span>
                <i class="bi bi-database-check"></i>
                Database Reports
            </span>

            <span>
                <i class="bi bi-bar-chart-line"></i>
                Trip Analytics
            </span>

        </div>

    </div>

    <div class="analytics-art" aria-hidden="true">

        <svg viewBox="0 0 380 260">

            <rect x="30" y="25"
                  width="320" height="210"
                  rx="22"
                  fill="#ffffff"
                  opacity=".07"/>

            <g stroke="#ffffff"
               opacity=".15"
               stroke-dasharray="5 7">

                <path d="M55 65 H325"/>
                <path d="M55 105 H325"/>
                <path d="M55 145 H325"/>
                <path d="M55 185 H325"/>

            </g>

            <g class="analytics-bars">

                <rect x="65" y="150"
                      width="32" height="65"
                      rx="7" fill="#399d83"/>

                <rect x="115" y="115"
                      width="32" height="100"
                      rx="7" fill="#4db89b"/>

                <rect x="165" y="135"
                      width="32" height="80"
                      rx="7" fill="#65c9ac"/>

                <rect x="215" y="80"
                      width="32" height="135"
                      rx="7" fill="#85dfc2"/>

                <rect x="265" y="45"
                      width="32" height="170"
                      rx="7" fill="#b5f4dc"/>

            </g>

            <path class="analytics-line"
                  d="M81 125 L131 85 L181 105 L231 50 L281 15"
                  fill="none"
                  stroke="#d1fae5"
                  stroke-width="4"
                  stroke-linecap="round"
                  stroke-linejoin="round"/>

            <g fill="#ffffff">

                <circle cx="81" cy="125" r="5"/>
                <circle cx="131" cy="85" r="5"/>
                <circle cx="181" cy="105" r="5"/>
                <circle cx="231" cy="50" r="5"/>
                <circle cx="281" cy="15" r="5"/>

            </g>

        </svg>

    </div>

</section>

            <!-- PAGE HEADING -->

            <div class="report-heading">

                <div>

                    <h1>Reports & Analytics</h1>

                    <p>
                        Monitor transportation operations
                        and generate performance reports.
                    </p>

                </div>

                <div class="report-buttons">

                    <button type="button"
                            id="exportReport"
                            class="report-secondary"
                            disabled>

                        <i class="bi bi-download"></i>
                        Export CSV

                    </button>

                    <button type="button"
                            id="printReport"
                            class="report-primary"
                            disabled>

                        <i class="bi bi-printer"></i>
                        Print Report

                    </button>

                </div>

            </div>

            <div id="reportMessage"
                 role="status"
                 hidden></div>


            <!-- REPORT FILTERS -->

            <section class="report-card report-filter-card">

                <h2>

                    <i class="bi bi-funnel"></i>
                    Report Filters

                </h2>

                <form id="reportFilterForm" method="get">

                    <div class="report-filter-grid">

                        <label>

                            Start Date

                            <input type="date"
                                   name="start_date"
                                   id="startDate">

                        </label>

                        <label>

                            End Date

                            <input type="date"
                                   name="end_date"
                                   id="endDate">

                        </label>

                        <label>

                            Vehicle Type

                            <select name="type_id"
                                    id="vehicleType">

                                <option value="">
                                    All Vehicles
                                </option>

                                <?php foreach ($vehicleTypes as $type): ?>

                                    <option value="<?= (int) $type['type_id'] ?>">

                                        <?= e($type['type_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </label>

                    </div>

                    <div class="report-filter-actions">

                        <button type="button"
                                id="resetReport"
                                class="report-secondary">

                            <i class="bi bi-arrow-counterclockwise"></i>
                            Reset

                        </button>

                        <button type="submit"
                                id="generateReport"
                                class="report-primary">

                            <i class="bi bi-bar-chart"></i>
                            Generate Report

                        </button>

                    </div>

                </form>

            </section>


            <!-- PRINTABLE REPORT -->

            <div id="reportContent">

                <div class="report-document-heading">

                    <h2>SAKAYTA</h2>

                    <p>
                        Transportation Operations and
                        Performance Report
                    </p>

                    <span id="reportPeriod">
                        All travel dates
                    </span>

                    <span id="generatedAt"></span>

                </div>


                <!-- STATISTICS -->

                <section class="report-stats">

                    <?php

                    $cards = [

                        [
                            'Total Trips',
                            'totalTrips',
                            'bus-front-fill',
                            'navy'
                        ],

                        [
                            'Completed Trips',
                            'completedTrips',
                            'check-circle-fill',
                            'green'
                        ],

                        [
                            'Cancelled Trips',
                            'cancelledTrips',
                            'x-circle-fill',
                            'red'
                        ],

                        [
                            'Pickup Requests',
                            'totalRequests',
                            'clipboard-data',
                            'blue'
                        ],

                        [
                            'Completed Passenger Seats',
                            'completedSeats',
                            'people-fill',
                            'purple'
                        ],

                        [
                            'Estimated Fare',
                            'estimatedFare',
                            'wallet2',
                            'yellow'
                        ]

                    ];

                    foreach ($cards as $card):

                    ?>

                        <div class="report-stat">

                            <div class="report-stat-icon <?= e($card[3]) ?>">

                                <i class="bi bi-<?= e($card[2]) ?>"></i>

                            </div>

                            <div>

                                <span><?= e($card[0]) ?></span>

                                <h3 id="<?= e($card[1]) ?>">

                                    <?= $card[1] === 'estimatedFare'
                                        ? '₱0.00'
                                        : '0' ?>

                                </h3>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </section>


                <!-- CHARTS -->

                <section class="report-chart-grid">

                    <div class="report-card">

                        <h2>

                            <i class="bi bi-bar-chart-fill"></i>
                            Trip Status Summary

                        </h2>

                        <div id="tripStatusChart"
                             class="report-chart"></div>

                    </div>

                    <div class="report-card">

                        <h2>

                            <i class="bi bi-pie-chart-fill"></i>
                            Vehicle Performance

                        </h2>

                        <div id="vehiclePerformance"></div>

                    </div>

                </section>


                <!-- DESTINATION PERFORMANCE -->

                <section class="report-card">

                    <h2>

                        <i class="bi bi-geo-alt-fill"></i>
                        Destination Performance

                    </h2>

                    <p class="report-description">
                        Trip activity and completed passenger
                        seats grouped by destination.
                    </p>

                    <div class="report-table-wrapper">

                        <table class="report-table">

                            <thead>

                                <tr>

                                    <th>Destination</th>

                                    <th>Total Trips</th>

                                    <th>Completed Trips</th>

                                    <th>Completed Passenger Seats</th>

                                </tr>

                            </thead>

                            <tbody id="destinationRows"></tbody>

                        </table>

                    </div>

                    <div id="destinationEmpty"
                         class="report-empty">

                        No destination records available.

                    </div>

                </section>


                <!-- TRIP REPORT TABLE -->

                <section class="report-card">

                    <h2>

                        <i class="bi bi-file-earmark-bar-graph"></i>
                        Trip Performance Report

                    </h2>

                    <p class="report-description">
                        Detailed trip records based on the
                        selected report filters.
                    </p>

                    <div class="report-table-wrapper">

                        <table class="report-table trip-report-table">

                            <thead>

                                <tr>

                                    <th>Trip ID</th>

                                    <th>Route</th>

                                    <th>Vehicle</th>

                                    <th>Driver</th>

                                    <th>Departure</th>

                                    <th>Requests</th>

                                    <th>Completed Seats</th>

                                    <th>Estimated Fare</th>

                                    <th>Status</th>

                                </tr>

                            </thead>

                            <tbody id="reportRows"></tbody>

                        </table>

                    </div>

                    <div id="reportEmpty"
                         class="report-empty">

                        <i class="bi bi-file-earmark-x"></i>

                        <h3>No Report Records</h3>

                        <p>
                            Trip records will appear here.
                        </p>

                    </div>

                    <div id="reportCount"
                         class="report-count">

                        Showing 0 records

                    </div>

                </section>


                <!-- REPORT NOTE -->

                <div class="report-note">

                    <i class="bi bi-info-circle-fill"></i>

                    <p>
    Estimated fare is calculated using the total
    completed pickup passenger seats and recorded
    walk-in passengers from completed trips,
    multiplied by the recorded trip fare.

    This amount does not represent verified
    payments or actual collected revenue.
</p>

                </div>

            </div>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/reports.js"></script>

</body>
</html>