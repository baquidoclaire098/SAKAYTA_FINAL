<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Route Management';

$destinations = db()->query("
    SELECT destination_id, destination_name, is_active
    FROM destinations
    ORDER BY destination_name
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Route Management | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/routes.css?v=8">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content route-page">

        <section class="rn-banner">

    <div class="rn-banner-content">

        <span class="rn-eyebrow">
            <i class="bi bi-signpost-split"></i>
            SMART TRANSPORTATION NETWORK
        </span>

        <h2>Every Route. Every Journey.</h2>

        <p>
            Connect destinations and manage efficient
            transportation routes across Davao Oriental.
        </p>

        <div class="rn-banner-tags">

            <span>
                <i class="bi bi-geo-alt"></i>
                Connected Destinations
            </span>

            <span>
                <i class="bi bi-signpost"></i>
                Route Coordination
            </span>

        </div>

    </div>

    <div class="rn-banner-art" aria-hidden="true">

        <svg viewBox="0 0 400 260" fill="none">

            <circle cx="200" cy="130" r="120"
                    fill="white" opacity=".04"/>

            <path d="M25 65 L140 25 L260 65 L375 25
                     V205 L260 245 L140 205 L25 245 Z"
                  fill="#245345"
                  stroke="#437D70"
                  stroke-width="2"/>

            <path d="M140 25 V205 M260 65 V245"
                  stroke="#79D8B7"
                  opacity=".3"/>

            <path d="M55 190 C130 190 95 80 195 130
                     S320 150 340 65"
                  class="rn-moving-route"
                  stroke="#79D8B7"
                  stroke-width="5"
                  stroke-linecap="round"
                  stroke-dasharray="10 12"/>

            <g class="rn-origin-pin">

                <path d="M55 190
                         C0 130 35 110 55 110
                         C75 110 110 130 55 190Z"
                      fill="#EAF5F0"/>

                <circle cx="55" cy="139" r="12"
                        fill="#087F68"/>

            </g>

            <g class="rn-destination-pin">

                <path d="M340 65
                         C285 5 320 -15 340 -15
                         C360 -15 395 5 340 65Z"
                      fill="#79D8B7"
                      transform="translate(0 20)"/>

                <circle cx="340" cy="34" r="12"
                        fill="#142D28"/>

            </g>

            <g class="rn-bus">

                <rect x="155" y="105"
                      width="95" height="45"
                      rx="9" fill="#FFFFFF"/>

                <rect x="164" y="113"
                      width="77" height="18"
                      rx="4" fill="#142D28"/>

                <path d="M185 113 V131 M215 113 V131"
                      stroke="#B9DCD0"
                      stroke-width="3"/>

                <rect x="155" y="137"
                      width="95" height="6"
                      fill="#087F68"/>

                <circle cx="175" cy="150" r="9"
                        fill="#142D28"/>

                <circle cx="230" cy="150" r="9"
                        fill="#142D28"/>

            </g>

        </svg>

    </div>

</section>

            <div class="route-heading">

                <div>
                    <h1>Route Management</h1>
                    <p>Manage transportation routes and travel information.</p>
                </div>

                <button type="button"
                        class="route-primary"
                        id="addRoute">

                    <i class="bi bi-plus-circle"></i>
                    Add Route

                </button>

            </div>

            <div id="routeMessage" role="status" hidden></div>


            <!-- STATISTICS -->

            <section class="route-stats">

                <div class="route-stat">

                    <i class="bi bi-signpost-split-fill"></i>

                    <div>
                        <span>Total Routes</span>
                        <h2 id="totalRoutes">—</h2>
                    </div>

                </div>

                <div class="route-stat">

                    <i class="bi bi-check-circle-fill"></i>

                    <div>
                        <span>Active Routes</span>
                        <h2 id="activeRoutes">—</h2>
                    </div>

                </div>

                <div class="route-stat">

                    <i class="bi bi-x-circle-fill"></i>

                    <div>
                        <span>Inactive Routes</span>
                        <h2 id="inactiveRoutes">—</h2>
                    </div>

                </div>

            </section>


            <!-- ROUTE TABLE -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <h2>Registered Routes</h2>

                    <button type="button"
                            class="route-secondary"
                            id="refreshRoutes">

                        <i class="bi bi-arrow-clockwise"></i>
                        Refresh

                    </button>

                </div>

                <div class="route-filters">

                    <div class="route-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="searchRoute"
                               placeholder="Search route, origin or destination..."
                               aria-label="Search routes">

                    </div>

                    <select id="filterRouteStatus"
                            aria-label="Filter route status">

                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>

                    </select>

                </div>

                <div class="admin-table-wrapper">

                    <table class="admin-table route-table">

                        <thead>

                            <tr>
                                <th>Route ID</th>
                                <th>Route Name</th>
                                <th>Origin</th>
                                <th>Destination</th>
                                <th>Distance</th>
                                <th>Travel Duration</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>

                        </thead>

                        <tbody id="routeRows"></tbody>

                    </table>

                </div>

                <div id="routeEmpty" class="route-empty">

                    <i class="bi bi-signpost-split"></i>

                    <p id="routeEmptyText">Loading routes...</p>

                </div>

                <div class="route-table-footer"
                     id="routeCount"></div>

            </section>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- ADD AND EDIT ROUTE MODAL -->

<dialog id="routeModal"
        class="route-modal"
        aria-labelledby="routeTitle">

    <form id="routeForm" method="post">

        <h2 id="routeTitle">Add New Route</h2>

        <p class="route-description">

            Enter the route information and estimated travel details.

        </p>

        <input type="hidden" name="route_id">

        <div class="route-fields">

            <label class="full-field">

                Route Name *

                <input type="text"
                       name="route_name"
                       maxlength="150"
                       placeholder="Mati City - Lupon"
                       required>

            </label>

            <label>

                Origin *

                <select name="origin_id" required>

                    <option value="">Select Origin</option>

                    <?php foreach ($destinations as $destination): ?>

                        <option
                            value="<?= (int) $destination['destination_id'] ?>"
                            data-active="<?= (int) $destination['is_active'] ?>">

                            <?= e($destination['destination_name']) ?>

                            <?= $destination['is_active'] ? '' : ' (Inactive)' ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>

                Destination *

                <select name="destination_id" required>

                    <option value="">Select Destination</option>

                    <?php foreach ($destinations as $destination): ?>

                        <option
                            value="<?= (int) $destination['destination_id'] ?>"
                            data-active="<?= (int) $destination['is_active'] ?>">

                            <?= e($destination['destination_name']) ?>

                            <?= $destination['is_active'] ? '' : ' (Inactive)' ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>

                Distance (km) *

                <input type="number"
                       name="distance_km"
                       min="0.01"
                       max="9999.99"
                       step="0.01"
                       placeholder="Enter distance"
                       required>

            </label>

            <label>

                Estimated Duration (minutes) *

                <input type="number"
                       name="estimated_duration_minutes"
                       min="1"
                       max="1440"
                       step="1"
                       placeholder="Enter minutes"
                       required>

            </label>

            <label class="full-field">

                Route Status *

                <select name="route_status" required>

                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>

                </select>

            </label>

        </div>


        <!-- INTERMEDIATE ROUTE STOPS -->

        <section class="route-stops-section">

            <div class="route-stops-heading">

                <div>
                    <h3>Route Stops</h3>
                    <p>Optional intermediate stops in travel order.</p>
                </div>

                <button type="button"
                        id="addStop"
                        class="route-secondary">

                    <i class="bi bi-plus"></i>
                    Add Stop

                </button>

            </div>

            <div id="routeStops"></div>

        </section>

        <p id="routeFormError" role="alert" hidden></p>

        <div class="route-actions">

            <button type="button"
                    id="cancelRoute"
                    class="route-secondary">

                Cancel

            </button>

            <button type="submit"
                    id="saveRoute"
                    class="route-primary">

                Save Route

            </button>

        </div>

    </form>

</dialog>


<!-- ROUTE DETAILS MODAL -->

<dialog id="routeDetailModal"
        class="route-modal"
        aria-labelledby="routeDetailTitle">

    <h2 id="routeDetailTitle">Route Details</h2>

    <div id="routeDetails"></div>

    <h3>Route Stops</h3>

    <div id="routeDetailStops"></div>

    <div class="route-actions">

        <button type="button"
                id="closeRouteDetails"
                class="route-secondary">

            Close

        </button>

    </div>

</dialog>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/routes.js?v=8"></script>

</body>
</html>