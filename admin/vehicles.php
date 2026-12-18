
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Vehicle Management';

$types = db()->query("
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

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Vehicle Management | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/vehicles.css">

    <link rel="stylesheet"
      href="../assets/css/vehicle_workspace.css">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content vehicle-page">

            <!-- PAGE HEADING -->

            <header class="vehicle-heading">

                <div>

                    <h1>Vehicle Management</h1>

                    <p>Manage registered buses and vans.</p>

                </div>

                <button class="v-primary" id="addVehicle">

                    <i class="bi bi-plus-circle"></i>

                    Add Vehicle

                </button>

            </header>


            <!-- RESPONSE MESSAGE -->

            <div id="vehicleMessage"
                 role="status"
                 hidden>
            </div>


            <!-- STATISTICS -->

            <section class="vehicle-stats">

                <?php

                $stats = [
                    'total' => 'Total Vehicles',
                    'available' => 'Available',
                    'unavailable' => 'Unavailable',
                    'maintenance' => 'Maintenance'
                ];

                $icons = [
                    'total' => 'bus-front',
                    'available' => 'check-circle',
                    'unavailable' => 'x-circle',
                    'maintenance' => 'tools'
                ];

                foreach ($stats as $key => $label):

                ?>

                    <div class="v-stat">

                        <i class="bi bi-<?= e($icons[$key]) ?>"></i>

                        <div>

                            <span><?= e($label) ?></span>

                            <h2 id="count-<?= e($key) ?>">—</h2>

                        </div>

                    </div>

                <?php endforeach; ?>

            </section>


            <!-- VEHICLE TABLE -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <h2>Registered Vehicles</h2>

                </div>


                <!-- SEARCH AND FILTER -->

                <div class="v-filters">

                    <input id="searchVehicle"
                           type="search"
                           placeholder="Search vehicle, plate, unit or operator"
                           aria-label="Search vehicles">

                    <select id="filterType"
                            aria-label="Vehicle type">

                        <option value="">All Types</option>

                        <?php foreach ($types as $type): ?>

                            <option value="<?= (int) $type['type_id'] ?>">

                                <?= e($type['type_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <select id="filterStatus"
                            aria-label="Vehicle status">

                        <option value="">All Status</option>

                        <option value="available">Available</option>

                        <option value="unavailable">Unavailable</option>

                        <option value="maintenance">Maintenance</option>

                    </select>

                </div>


                <!-- TABLE -->

                <div class="admin-table-wrapper">

                    <table class="admin-table">

                        <thead>

                            <tr>

                                <th>Vehicle</th>
                                <th>Plate Number</th>
                                <th>Unit Number</th>
                                <th>Operator</th>
                                <th>Seats</th>
                                <th>Status</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="vehicleRows"></tbody>

                    </table>

                </div>

                <p id="vehicleEmpty" class="v-empty">

                    Loading vehicles...

                </p>

            </section>

        </main>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>


<!-- ADD AND EDIT VEHICLE MODAL -->

<dialog id="vehicleModal"
        class="v-modal"
        aria-labelledby="vehicleTitle">

    <form id="vehicleForm" method="post">

        <h2 id="vehicleTitle">Add Vehicle</h2>

        <input type="hidden" name="vehicle_id">

        <div class="v-fields">

            <label>

                Vehicle Name *

                <input name="vehicle_name"
                       placeholder="Enter vehicle name"
                       required
                       maxlength="100">

            </label>

            <label>

                Vehicle Type *

                <select name="type_id" required>

                    <option value="">Select Type</option>

                    <?php foreach ($types as $type): ?>

                        <option value="<?= (int) $type['type_id'] ?>">

                            <?= e($type['type_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>

                Plate Number *

                <input name="plate_number"
                       placeholder="ABC 1234"
                       required
                       maxlength="30">

            </label>

            <label>

                Unit Number

                <input name="unit_number"
                       placeholder="BUS-001"
                       maxlength="50">

            </label>

            <label>

                Operator / Company *

                <input name="operator_name"
                       placeholder="Enter operator name"
                       required
                       maxlength="150">

            </label>

            <label>

                Seating Capacity *

                <input name="seating_capacity"
                       type="number"
                       min="1"
                       max="200"
                       required>

            </label>

            <label>

                Vehicle Status *

                <select name="vehicle_status" required>

                    <option value="available">Available</option>

                    <option value="unavailable">Unavailable</option>

                    <option value="maintenance">Maintenance</option>

                </select>

            </label>

        </div>

        <p id="formError" role="alert" hidden></p>

        <div class="v-actions">

            <button type="button"
                    class="v-secondary"
                    id="closeVehicle">

                Cancel

            </button>

            <button class="v-primary"
                    id="saveVehicle"
                    type="submit">

                Save Vehicle

            </button>

        </div>

    </form>

</dialog>


<!-- VEHICLE DETAILS MODAL -->

<dialog id="detailModal" class="v-modal">

    <h2>Vehicle Details</h2>

    <div id="vehicleDetails"></div>

    <h3>Authorized Drivers</h3>

    <div id="authorizedDrivers"></div>

    <button class="v-secondary" id="closeDetails">

        Close

    </button>

</dialog>


<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/vehicles.js"></script>

<script src="../assets/js/vehicle_workspace.js"></script>

<script src="../assets/js/vehicles.js"></script>

</body>

</html>
