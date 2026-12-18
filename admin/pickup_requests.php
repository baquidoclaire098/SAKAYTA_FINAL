<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Pickup Requests';

$pdo = db();

$requests = $pdo->query("
    SELECT
        pr.*,
        pu.full_name AS passenger_name,
        pu.phone_number AS passenger_phone,
        du.full_name AS driver_name,
        du.phone_number AS driver_phone,
        r.route_name,
        v.vehicle_name,
        v.plate_number,
        vt.type_name,
        t.departure_date,
        t.departure_time,
        t.trip_status,
        t.fare,
        (t.fare * pr.number_of_seats) AS total_fare

    FROM pickup_requests pr

    JOIN passengers p
        ON p.passenger_id = pr.passenger_id

    JOIN users pu
        ON pu.user_id = p.user_id

    JOIN trips t
        ON t.trip_id = pr.trip_id

    JOIN routes r
        ON r.route_id = t.route_id

    JOIN vehicles v
        ON v.vehicle_id = t.vehicle_id

    JOIN vehicle_types vt
        ON vt.type_id = v.type_id

    JOIN drivers d
        ON d.driver_id = t.driver_id

    JOIN users du
        ON du.user_id = d.user_id

    ORDER BY pr.requested_at DESC

")->fetchAll();

$stats = [
    'total' => count($requests),
    'pending' => 0,
    'confirmed' => 0,
    'picked_up' => 0,
    'completed' => 0,
    'closed' => 0
];

foreach ($requests as $request) {

    $status = $request['request_status'];

    if (in_array($status, ['cancelled', 'rejected'], true)) {

        $stats['closed']++;

    } elseif (isset($stats[$status])) {

        $stats[$status]++;
    }
}

$statusLabels = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'picked_up' => 'Picked Up',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'rejected' => 'Rejected'
];

$cards = [
    ['Total Requests', 'total', 'clipboard-data', 'navy'],
    ['Pending', 'pending', 'clock-history', 'yellow'],
    ['Confirmed', 'confirmed', 'check-circle', 'blue'],
    ['Picked Up', 'picked_up', 'geo-alt-fill', 'purple'],
    ['Completed', 'completed', 'check-all', 'green'],
    ['Cancelled / Rejected', 'closed', 'x-circle', 'red']
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Pickup Requests | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_pickup_requests.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin_pickup_requests.css') ?>">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content admin-pickup-page">

            <!-- PAGE HEADING -->

            <div class="pickup-heading">

                <div>

                    <span class="pc-eyebrow">
                        TRANSPORTATION MANAGEMENT
                    </span>

                    <h1>Pickup Requests Management</h1>

                    <p>
                        Monitor and coordinate passenger pickup activities.
                    </p>

                </div>

                <a href="pickup_requests.php"
                   class="pickup-refresh">

                    <i class="bi bi-arrow-clockwise"></i>

                    Refresh Records

                </a>

            </div>


            <!-- ANIMATED BANNER -->

            <section class="pc-banner">

                <div class="pc-banner-content">

                    <span class="pc-banner-label">

                        <i class="bi bi-geo-alt-fill"></i>

                        PASSENGER COORDINATION

                    </span>

                    <h2>
                        Connecting People.<br>
                        Simplifying Journeys.
                    </h2>

                    <p>
                        Monitor passenger pickup locations,
                        driver confirmations and request progress
                        in one centralized workspace.
                    </p>

                    <div class="pc-banner-metrics">

                        <div>

                            <strong>
                                <?= (int) $stats['total'] ?>
                            </strong>

                            <span>Total Requests</span>

                        </div>

                        <div>

                            <strong>
                                <?= (int) $stats['pending'] ?>
                            </strong>

                            <span>Awaiting Confirmation</span>

                        </div>

                    </div>

                </div>

                <div class="pc-banner-art" aria-hidden="true">

                    <svg viewBox="0 0 440 320" fill="none">

                        <circle cx="230" cy="160" r="145"
                                fill="white" opacity=".04"/>

                        <circle cx="230" cy="160" r="110"
                                fill="white" opacity=".05"/>

                        <!-- FOLDED MAP -->

                        <g class="pc-map">

                            <path d="M35 105 L145 65 L265 110
                                     L390 65 L390 235 L265 280
                                     L145 235 L35 275 Z"
                                  fill="#DCEFE6"/>

                            <path d="M145 65 L265 110
                                     L265 280 L145 235 Z"
                                  fill="#B5D8C8"/>

                            <path d="M35 160 L145 120
                                     L265 165 L390 120"
                                  stroke="#FFFFFF"
                                  stroke-width="15"/>

                            <path d="M35 220 L145 180
                                     L265 225 L390 180"
                                  stroke="#FFFFFF"
                                  stroke-width="12"/>

                            <path d="M90 85 L90 255
                                     M210 90 L210 255
                                     M330 85 L330 255"
                                  stroke="#FFFFFF"
                                  stroke-width="10"/>

                            <path class="pc-route-line"
                                  d="M90 220 L90 140
                                     L145 120 L265 165
                                     L330 140 L330 90"
                                  stroke="#087F68"
                                  stroke-width="6"
                                  stroke-linecap="round"
                                  stroke-dasharray="12 9"/>

                        </g>

                        <!-- LOCATION PIN -->

                        <g class="pc-location-pin">

                            <ellipse cx="330" cy="104"
                                     rx="22" ry="8"
                                     fill="#142D28" opacity=".2"/>

                            <path d="M330 102
                                     C320 85 300 65 300 45
                                     A30 30 0 1 1 360 45
                                     C360 65 340 85 330 102Z"
                                  fill="#087F68"/>

                            <circle cx="330" cy="45"
                                    r="12" fill="#FFFFFF"/>

                        </g>

                        <!-- PASSENGER -->

                        <g class="pc-passenger">

                            <circle cx="75" cy="140"
                                    r="19" fill="#F3C8A9"/>

                            <path d="M57 137
                                     Q56 111 77 116
                                     Q96 116 94 138Z"
                                  fill="#142D28"/>

                            <rect x="53" y="160"
                                  width="45" height="65"
                                  rx="15" fill="#087F68"/>

                            <path d="M63 220 L59 260
                                     M87 220 L92 260"
                                  stroke="#142D28"
                                  stroke-width="13"
                                  stroke-linecap="round"/>

                            <path d="M53 175 L38 205
                                     M98 175 L111 205"
                                  stroke="#F3C8A9"
                                  stroke-width="10"
                                  stroke-linecap="round"/>

                            <rect x="105" y="200"
                                  width="26" height="42"
                                  rx="5" fill="#245345"/>

                        </g>

                        <!-- VEHICLE -->

                        <g class="pc-vehicle">

                            <rect x="190" y="175"
                                  width="145" height="65"
                                  rx="12" fill="#FFFFFF"/>

                            <path d="M300 175 L325 175
                                     L350 208 L350 240
                                     L300 240Z"
                                  fill="#FFFFFF"/>

                            <rect x="202" y="185"
                                  width="30" height="23"
                                  rx="4" fill="#245345"/>

                            <rect x="240" y="185"
                                  width="30" height="23"
                                  rx="4" fill="#245345"/>

                            <path d="M305 185 L320 185
                                     L338 207 L305 207Z"
                                  fill="#245345"/>

                            <rect x="190" y="216"
                                  width="160" height="10"
                                  fill="#087F68"/>

                            <circle cx="222" cy="240"
                                    r="16" fill="#142D28"/>

                            <circle cx="320" cy="240"
                                    r="16" fill="#142D28"/>

                            <circle cx="222" cy="240"
                                    r="6" fill="#FFFFFF"/>

                            <circle cx="320" cy="240"
                                    r="6" fill="#FFFFFF"/>

                        </g>

                    </svg>

                </div>

            </section>


            <!-- STATISTICS -->

            <div class="pc-section-heading">

                <div>

                    <h2>Request Overview</h2>

                    <p>
                        Current passenger pickup request distribution.
                    </p>

                </div>

                <span class="pc-monitoring-label">

                    <i class="bi bi-shield-check"></i>

                    Administrative Monitoring

                </span>

            </div>

            <section class="pickup-stats">

                <?php foreach ($cards as $card): ?>

                    <div class="pickup-stat">

                        <div class="pickup-stat-icon <?= e($card[3]) ?>">

                            <i class="bi bi-<?= e($card[2]) ?>"></i>

                        </div>

                        <div>

                            <span><?= e($card[0]) ?></span>

                            <h2 data-count="<?= (int) $stats[$card[1]] ?>">

                                <?= (int) $stats[$card[1]] ?>

                            </h2>

                        </div>

                    </div>

                <?php endforeach; ?>

            </section>


            <!-- REQUEST DISTRIBUTION -->

            <section class="pc-distribution">

                <div class="pc-distribution-heading">

                    <div>

                        <h3>Request Distribution</h3>

                        <p>Breakdown of all recorded pickup requests.</p>

                    </div>

                    <strong>

                        <?= (int) $stats['total'] ?> Requests

                    </strong>

                </div>

                <div class="pc-distribution-track">

                    <?php foreach (array_slice($cards, 1) as $card): ?>

                        <?php

                        $percentage = $stats['total'] > 0
                            ? ($stats[$card[1]] / $stats['total']) * 100
                            : 0;

                        ?>

                        <div class="pc-segment <?= e($card[3]) ?>"
                             style="width: <?= number_format($percentage, 4, '.', '') ?>%"
                             title="<?= e($card[0]) ?>: <?= (int) $stats[$card[1]] ?>">

                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="pc-distribution-legend">

                    <?php foreach (array_slice($cards, 1) as $card): ?>

                        <span>

                            <i class="pc-legend-dot <?= e($card[3]) ?>"></i>

                            <?= e($card[0]) ?>

                            <strong>
                                <?= (int) $stats[$card[1]] ?>
                            </strong>

                        </span>

                    <?php endforeach; ?>

                </div>

            </section>


            <!-- INFORMATION -->

            <div class="pickup-info">

                <i class="bi bi-info-circle-fill"></i>

                <div>

                    <strong>Monitoring Access</strong>

                    <p>
                        Pickup requests are processed by their assigned
                        drivers. Administrators can monitor request details,
                        passenger locations and trip progress.
                    </p>

                </div>

            </div>


            <!-- REQUEST DIRECTORY -->

            <section class="admin-card pc-directory">

                <div class="admin-card-header">

                    <div>

                        <h2>Passenger Pickup Requests</h2>

                        <p>
                            View and monitor passenger coordination records.
                        </p>

                    </div>

                    <div class="pc-view-toggle">

                        <button type="button"
                                data-view="grid"
                                class="active"
                                aria-label="Grid view"
                                aria-pressed="true"
                                title="Grid View">

                            <i class="bi bi-grid"></i>

                        </button>

                        <button type="button"
                                data-view="list"
                                aria-label="List view"
                                aria-pressed="false"
                                title="List View">

                            <i class="bi bi-list-ul"></i>

                        </button>

                    </div>

                </div>


                <!-- FILTERS -->

                <div class="pickup-filters">

                    <div class="pickup-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="pickupSearch"
                               aria-label="Search pickup requests"
                               placeholder="Search passenger, driver or route...">

                    </div>

                    <select id="pickupStatusFilter"
                            aria-label="Filter request status">

                        <option value="">All Status</option>

                        <?php foreach ($statusLabels as $value => $label): ?>

                            <option value="<?= e($value) ?>">

                                <?= e($label) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <input type="date"
                           id="pickupDateFilter"
                           aria-label="Filter travel date">

                    <button type="button"
                            id="clearPickupFilters"
                            class="pickup-secondary">

                        <i class="bi bi-x-circle"></i>

                        Clear

                    </button>

                </div>


                <!-- STATUS TABS -->

                <div class="pc-status-tabs">

                    <button type="button"
                            data-status=""
                            class="active"
                            aria-pressed="true">

                        All Requests

                    </button>

                    <?php foreach ($statusLabels as $value => $label): ?>

                        <button type="button"
                                data-status="<?= e($value) ?>"
                                aria-pressed="false">

                            <?= e($label) ?>

                        </button>

                    <?php endforeach; ?>

                </div>


                <!-- TABLE -->

                <div class="admin-table-wrapper"
                     id="pickupTableWrapper">

                    <table class="admin-table pickup-table">

                        <thead>

                            <tr>

                                <th>Request ID</th>
                                <th>Passenger</th>
                                <th>Route / Vehicle</th>
                                <th>Driver</th>
                                <th>Travel Date</th>
                                <th>Seats</th>
                                <th>Estimated Fare</th>
                                <th>Status</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="pickupRows">

                            <?php foreach ($requests as $request): ?>

                                <tr class="pickup-row"
                                    data-request-id="<?= (int) $request['request_id'] ?>"
                                    data-status="<?= e($request['request_status']) ?>"
                                    data-date="<?= e($request['departure_date']) ?>">

                                    <td>

                                        <strong class="pickup-id">

                                            #PR-<?= str_pad(
                                                (string) $request['request_id'],
                                                5,
                                                '0',
                                                STR_PAD_LEFT
                                            ) ?>

                                        </strong>

                                    </td>

                                    <td>

                                        <span class="pickup-cell-main">

                                            <?= e($request['passenger_name']) ?>

                                        </span>

                                        <span class="pickup-cell-sub">

                                            <?= e($request['passenger_phone'] ?? 'N/A') ?>

                                        </span>

                                    </td>

                                    <td>

                                        <span class="pickup-cell-main">

                                            <?= e($request['route_name']) ?>

                                        </span>

                                        <span class="pickup-cell-sub">

                                            <?= e($request['vehicle_name']) ?>

                                            |

                                            <?= e($request['type_name']) ?>

                                            |

                                            <?= e($request['plate_number']) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= e($request['driver_name']) ?>

                                    </td>

                                    <td>

                                        <span class="pickup-cell-main">

                                            <?= date(
                                                'M d, Y',
                                                strtotime($request['departure_date'])
                                            ) ?>

                                        </span>

                                        <span class="pickup-cell-sub">

                                            <?= date(
                                                'h:i A',
                                                strtotime($request['departure_time'])
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= (int) $request['number_of_seats'] ?>

                                    </td>

                                    <td>

                                        ₱<?= number_format(
                                            (float) $request['total_fare'],
                                            2
                                        ) ?>

                                    </td>

                                    <td>

                                        <span class="pickup-status <?= e($request['request_status']) ?>">

                                            <?= e(
                                                $statusLabels[$request['request_status']]
                                                ?? $request['request_status']
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <button type="button"
                                                class="pickup-view-btn"
                                                data-request-id="<?= (int) $request['request_id'] ?>">

                                            <i class="bi bi-eye"></i>

                                            View

                                        </button>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <!-- GRID VIEW -->

                <div class="pc-request-grid"
                     id="pickupCardGrid"
                     hidden>

                </div>


                <!-- EMPTY STATE -->

                <div id="pickupEmpty"
                     class="pickup-empty"
                     <?= count($requests) > 0 ? 'hidden' : '' ?>>

                    <div class="pc-empty-art">

                        <i class="bi bi-geo-alt"></i>

                        <span>

                            <i class="bi bi-person-check"></i>

                        </span>

                    </div>

                    <h3>No Pickup Requests Found</h3>

                    <p>
                        Passenger pickup requests will appear here.
                    </p>

                </div>

                <div class="pickup-table-footer"
                     id="pickupCount">

                    Showing <?= count($requests) ?>
                    of <?= count($requests) ?> requests

                </div>

            </section>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- REQUEST DETAILS MODAL -->

<dialog id="pickupDetailModal"
        class="pickup-detail-modal"
        aria-labelledby="pickupModalTitle">

    <div class="pickup-modal-heading">

        <div>

            <span class="pc-eyebrow">
                PASSENGER COORDINATION
            </span>

            <h2 id="pickupModalTitle">
                Pickup Request Details
            </h2>

            <p id="modalRequestId"></p>

        </div>

        <button type="button"
                id="closePickupModal"
                class="pickup-close"
                aria-label="Close details">

            <i class="bi bi-x-lg"></i>

        </button>

    </div>

    <div id="pickupModalContent"></div>

    <div class="pickup-modal-footer">

        <button type="button"
                id="closePickupDetails"
                class="pickup-primary">

            Close Details

        </button>

    </div>

</dialog>


<script type="application/json" id="pickupRequestData">

<?= json_encode(
    $requests,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>

</script>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/admin_pickup_requests.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin_pickup_requests.js') ?>"></script>

</body>
</html>