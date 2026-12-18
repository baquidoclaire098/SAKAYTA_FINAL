<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Destination Management';

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Destination Management | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/destinations.css?v=3">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content destination-page">

            <!-- PAGE HEADING -->

            <div class="destination-heading">

                <div>

                    <h1>Destination Management</h1>

                    <p>Manage transportation destinations in Davao Oriental.</p>

                </div>

                <button type="button"
                        id="addDestination"
                        class="dest-primary">

                    <i class="bi bi-plus-circle"></i>
                    Add Destination

                </button>

            </div>

            <div id="destinationMessage"
                 role="status"
                 hidden></div>


            <!-- STATISTICS -->

            <section class="destination-stats">

                <div class="dest-stat">

                    <i class="bi bi-geo-alt-fill"></i>

                    <div>

                        <span>Total Destinations</span>

                        <h2 id="totalDestinations">—</h2>

                    </div>

                </div>

                <div class="dest-stat">

                    <i class="bi bi-check-circle-fill"></i>

                    <div>

                        <span>Active Destinations</span>

                        <h2 id="activeDestinations">—</h2>

                    </div>

                </div>

                <div class="dest-stat">

                    <i class="bi bi-x-circle-fill"></i>

                    <div>

                        <span>Inactive Destinations</span>

                        <h2 id="inactiveDestinations">—</h2>

                    </div>

                </div>

            </section>


            <!-- DESTINATION TABLE -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <h2>Registered Destinations</h2>

                    <button type="button"
                            class="dest-secondary"
                            id="refreshDestinations">

                        <i class="bi bi-arrow-clockwise"></i>
                        Refresh

                    </button>

                </div>


                <!-- SEARCH AND FILTER -->

                <div class="destination-filters">

                    <div class="destination-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="searchDestination"
                               placeholder="Search destination or municipality..."
                               aria-label="Search destinations">

                    </div>

                    <select id="destinationStatus"
                            aria-label="Filter destination status">

                        <option value="">All Status</option>

                        <option value="1">Active</option>

                        <option value="0">Inactive</option>

                    </select>

                </div>


                <!-- TABLE -->

                <div class="admin-table-wrapper">

                    <table class="admin-table destination-table">

                        <thead>

                            <tr>

                                <th>Destination ID</th>
                                <th>Destination Name</th>
                                <th>Municipality / City</th>
                                <th>Latitude</th>
                                <th>Longitude</th>
                                <th>Status</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="destinationRows"></tbody>

                    </table>

                </div>

                <div id="destinationEmpty"
                     class="destination-empty">

                    <i class="bi bi-geo-alt"></i>

                    <p id="destinationEmptyText">

                        Loading destinations...

                    </p>

                </div>

                <div class="destination-table-footer">

                    <span id="destinationCount"></span>

                </div>

            </section>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- ADD AND EDIT MODAL -->

<dialog id="destinationModal"
        class="destination-modal"
        aria-labelledby="destinationTitle">

    <form id="destinationForm" method="post">

        <h2 id="destinationTitle">Add Destination</h2>

        <p class="modal-description">

            Enter the destination information and geographic coordinates.

        </p>

        <input type="hidden" name="destination_id">

        <div class="destination-fields">

            <label>

                Destination Name *

                <input name="destination_name"
                       placeholder="Enter destination name"
                       maxlength="100"
                       required>

            </label>

            <label>

                Municipality / City *

                <input name="municipality"
                       placeholder="Enter municipality or city"
                       maxlength="100"
                       required>

            </label>

            <div class="coordinate-fields">

                <label>

                    Latitude *

                    <input type="number"
                           name="latitude"
                           step="0.000001"
                           min="-90"
                           max="90"
                           placeholder="6.955100"
                           required>

                </label>

                <label>

                    Longitude *

                    <input type="number"
                           name="longitude"
                           step="0.000001"
                           min="-180"
                           max="180"
                           placeholder="126.216600"
                           required>

                </label>

            </div>

            <a href="https://www.openstreetmap.org/"
               target="_blank"
               rel="noopener noreferrer"
               class="destination-map-link">

                <i class="bi bi-map"></i>

                Find coordinates using OpenStreetMap

                <i class="bi bi-box-arrow-up-right"></i>

            </a>

            <label>

                Destination Status *

                <select name="is_active" required>

                    <option value="1">Active</option>

                    <option value="0">Inactive</option>

                </select>

            </label>

        </div>

        <p id="destinationFormError"
           role="alert"
           hidden></p>

        <div class="destination-actions">

            <button type="button"
                    id="cancelDestination"
                    class="dest-secondary">

                Cancel

            </button>

            <button type="submit"
                    id="saveDestination"
                    class="dest-primary">

                Save Destination

            </button>

        </div>

    </form>

</dialog>


<!-- VIEW DESTINATION MODAL -->

<dialog id="destinationDetailModal"
        class="destination-modal"
        aria-labelledby="destinationDetailTitle">

    <h2 id="destinationDetailTitle">Destination Details</h2>

    <div id="destinationDetails"></div>

    <div class="destination-actions">

        <button type="button"
                id="closeDestinationDetails"
                class="dest-secondary">

            Close

        </button>

    </div>

</dialog>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/destinations.js?v=3"></script>

</body>
</html>