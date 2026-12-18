
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Terminal Management';

$pdo = db();

$destinations = $pdo->query("
    SELECT
        destination_id,
        destination_name,
        latitude,
        longitude
    FROM destinations
    WHERE is_active = 1
    ORDER BY destination_name ASC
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

    <title>Terminal Management | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_terminals.css?v=7">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content terminal-page">

            <!-- PAGE HEADING -->

            <section class="th-banner">

    <div class="th-banner-content">

        <span class="th-eyebrow">
            <i class="bi bi-geo-alt-fill"></i>
            TRANSPORTATION NETWORK
        </span>

        <h2>Connecting Every Journey.</h2>

        <p>
            Manage departure terminals, organize boarding
            locations, and connect passengers across
            Davao Oriental.
        </p>

        <div class="th-banner-tags">
            <span>
                <i class="bi bi-bus-front"></i>
                Bus Terminals
            </span>

            <span>
                <i class="bi bi-car-front"></i>
                Van Terminals
            </span>
        </div>

    </div>

    <div class="th-banner-art" aria-hidden="true">

        <svg viewBox="0 0 420 240" fill="none">

            <circle cx="220" cy="120" r="105"
                    fill="#ffffff" opacity=".05"/>

            <circle cx="220" cy="120" r="80"
                    stroke="#ffffff" opacity=".12"/>

            <path class="th-route-line"
                  d="M10 205 Q110 145 200 205 T410 180"
                  stroke="#79D8B7"
                  stroke-width="3"
                  stroke-dasharray="9 12"/>

            <rect x="90" y="85" width="240" height="110"
                  rx="5" fill="#B9DCD0"/>

            <path d="M70 85 L210 30 L350 85 Z"
                  fill="#EAF5F0"/>

            <rect x="110" y="100" width="200" height="30"
                  rx="5" fill="#142D28"/>

            <text x="210" y="120"
                  text-anchor="middle"
                  fill="white"
                  font-size="13"
                  font-weight="bold">
                SAKAYTA TERMINAL
            </text>

            <rect x="115" y="145" width="50" height="50"
                  fill="#437D70"/>

            <rect x="185" y="145" width="50" height="50"
                  fill="#437D70"/>

            <rect x="255" y="145" width="50" height="50"
                  fill="#437D70"/>

            <g class="th-bus">

                <rect x="35" y="155" width="135" height="58"
                      rx="12" fill="#F5F7F6"/>

                <rect x="46" y="165" width="110" height="23"
                      rx="5" fill="#142D28"/>

                <path d="M75 165 V188 M110 165 V188"
                      stroke="#B9DCD0" stroke-width="3"/>

                <rect x="35" y="195" width="135" height="9"
                      fill="#087F68"/>

                <circle cx="65" cy="213" r="12"
                        fill="#142D28"/>

                <circle cx="140" cy="213" r="12"
                        fill="#142D28"/>

            </g>

            <g class="th-pin">

                <path d="M350 15 C318 15 309 48 328 72
                         L350 99 L372 72
                         C391 48 382 15 350 15Z"
                      fill="#79D8B7"/>

                <circle cx="350" cy="47" r="12"
                        fill="#142D28"/>

            </g>

        </svg>

    </div>

</section>

            <div class="terminal-heading">

                <div>

                    <h1>Terminal Management</h1>

                    <p>
                        Manage bus and van departure terminals
                        across Davao Oriental.
                    </p>

                </div>

                <button type="button"
                        id="addTerminal"
                        class="terminal-primary">

                    <i class="bi bi-plus-circle"></i>

                    Add Terminal

                </button>

            </div>

            <div id="terminalMessage"
                 role="status"
                 hidden></div>


            <!-- STATISTICS -->

            <section class="terminal-stats">

                <div class="terminal-stat">

                    <i class="bi bi-building-fill"></i>

                    <div>

                        <span>Total Terminals</span>

                        <h2 id="totalTerminals">—</h2>

                    </div>

                </div>

                <div class="terminal-stat">

                    <i class="bi bi-check-circle-fill"></i>

                    <div>

                        <span>Active Terminals</span>

                        <h2 id="activeTerminals">—</h2>

                    </div>

                </div>

                <div class="terminal-stat">

                    <i class="bi bi-x-circle-fill"></i>

                    <div>

                        <span>Inactive Terminals</span>

                        <h2 id="inactiveTerminals">—</h2>

                    </div>

                </div>

            </section>


            <!-- TERMINAL TABLE -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <h2>Registered Terminals</h2>

                    <button type="button"
                            class="terminal-secondary"
                            id="refreshTerminals">

                        <i class="bi bi-arrow-clockwise"></i>

                        Refresh

                    </button>

                </div>


                <!-- SEARCH AND FILTER -->

                <div class="terminal-filters">

                    <div class="terminal-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="searchTerminal"
                               placeholder="Search terminal or location..."
                               aria-label="Search terminals">

                    </div>

                    <select id="terminalTypeFilter"
                            aria-label="Filter terminal type">

                        <option value="">All Types</option>

                        <option value="bus">Bus</option>

                        <option value="van">Van</option>

                        <option value="both">Bus and Van</option>

                    </select>

                    <select id="terminalStatusFilter"
                            aria-label="Filter terminal status">

                        <option value="">All Status</option>

                        <option value="1">Active</option>

                        <option value="0">Inactive</option>

                    </select>

                </div>


                <!-- TABLE -->

                <div class="admin-table-wrapper">

                    <table class="admin-table terminal-table">

                        <thead>

                            <tr>

                                <th>Terminal ID</th>

                                <th>Terminal Name</th>

                                <th>Municipality / City</th>

                                <th>Address</th>

                                <th>Type</th>

                                <th>Status</th>

                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="terminalRows"></tbody>

                    </table>

                </div>


                <!-- EMPTY STATE -->

                <div id="terminalEmpty"
                     class="terminal-empty">

                    <i class="bi bi-building"></i>

                    <p id="terminalEmptyText">

                        Loading terminals...

                    </p>

                </div>

                <div class="terminal-table-footer">

                    <span id="terminalCount"></span>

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
     ADD AND EDIT TERMINAL MODAL
========================================== -->

<dialog id="terminalModal"
        class="terminal-modal"
        aria-labelledby="terminalTitle">

    <form id="terminalForm" method="POST">

        <div class="terminal-modal-heading">

            <div>

                <h2 id="terminalTitle">Add Terminal</h2>

                <p class="modal-description">

                    Enter the terminal information and select
                    its exact location on the map.

                </p>

            </div>

            <button type="button"
                    id="closeTerminalModal"
                    class="terminal-close"
                    aria-label="Close modal">

                <i class="bi bi-x-lg"></i>

            </button>

        </div>

        <input type="hidden"
               name="terminal_id">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">


        <div class="terminal-fields">


            <!-- TERMINAL NAME -->

            <label>

                Terminal Name *

                <input type="text"
                       name="terminal_name"
                       placeholder="Enter terminal name"
                       maxlength="150"
                       required>

            </label>


            <!-- DESTINATION AND TYPE -->

            <div class="terminal-field-grid">

                <label>

                    Municipality / City *

                    <select name="destination_id"
                            id="terminalDestination"
                            required>

                        <option value="">

                            Select destination

                        </option>

                        <?php foreach ($destinations as $destination): ?>

                            <option
                                value="<?= (int) $destination['destination_id'] ?>"
                                data-latitude="<?= e((string) $destination['latitude']) ?>"
                                data-longitude="<?= e((string) $destination['longitude']) ?>">

                                <?= e($destination['destination_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <label>

                    Terminal Type *

                    <select name="terminal_type"
                            required>

                        <option value="">

                            Select terminal type

                        </option>

                        <option value="bus">

                            Bus Terminal

                        </option>

                        <option value="van">

                            Van Terminal

                        </option>

                        <option value="both">

                            Bus and Van Terminal

                        </option>

                    </select>

                </label>

            </div>


            <!-- TERMINAL ADDRESS -->

            <label>

                Terminal Address *

                <input type="text"
                       name="terminal_address"
                       placeholder="Enter complete terminal address"
                       maxlength="255"
                       required>

            </label>


            <!-- TERMINAL MAP -->

            <div class="terminal-map-section">

                <h3>

                    <i class="bi bi-geo-alt-fill"></i>

                    Select Terminal Location *

                </h3>

                <p>

                    Click on the map to place the marker
                    at the actual terminal location.

                </p>

                <div id="terminalMap"
                     class="terminal-map"
                     aria-label="Terminal location map"></div>

                <div class="terminal-map-help">

                    <i class="bi bi-info-circle"></i>

                    Select the exact terminal location,
                    not just the municipality center.

                </div>

            </div>


            <!-- COORDINATES -->

            <div class="terminal-field-grid">

                <label>

                    Latitude *

                    <input type="number"
                           name="latitude"
                           id="terminalLatitude"
                           step="0.0000001"
                           min="-90"
                           max="90"
                           placeholder="Select on map or enter latitude"
                           required>

                </label>

                <label>

                    Longitude *

                    <input type="number"
                           name="longitude"
                           id="terminalLongitude"
                           step="0.0000001"
                           min="-180"
                           max="180"
                           placeholder="Select on map or enter longitude"
                           required>

                </label>

            </div>


            <!-- DESCRIPTION -->

            <label>

                Terminal Description

                <textarea name="terminal_description"
                          rows="4"
                          maxlength="1000"
                          placeholder="Enter landmarks, boarding instructions, or other terminal information"></textarea>

            </label>


            <!-- STATUS -->

            <label>

                Terminal Status *

                <select name="is_active" required>

                    <option value="1">Active</option>

                    <option value="0">Inactive</option>

                </select>

            </label>

        </div>


        <!-- FORM ERROR -->

        <p id="terminalFormError"
           role="alert"
           hidden></p>


        <!-- MODAL ACTIONS -->

        <div class="terminal-actions">

            <button type="button"
                    id="cancelTerminal"
                    class="terminal-secondary">

                Cancel

            </button>

            <button type="submit"
                    id="saveTerminal"
                    class="terminal-primary">

                <i class="bi bi-check-circle"></i>

                Save Terminal

            </button>

        </div>

    </form>

</dialog>


<!-- ==========================================
     VIEW TERMINAL DETAILS MODAL
========================================== -->

<dialog id="terminalDetailModal"
        class="terminal-modal"
        aria-labelledby="terminalDetailTitle">

    <div class="terminal-modal-heading">

        <div>

            <h2 id="terminalDetailTitle">

                Terminal Details

            </h2>

            <p class="modal-description">

                View registered terminal information.

            </p>

        </div>

        <button type="button"
                id="closeTerminalDetailModal"
                class="terminal-close"
                aria-label="Close terminal details">

            <i class="bi bi-x-lg"></i>

        </button>

    </div>

    <div id="terminalDetails"></div>

    <div id="terminalDetailMap"
         class="terminal-map"
         aria-label="Registered terminal location"></div>

    <div class="terminal-actions">

        <button type="button"
                id="closeTerminalDetails"
                class="terminal-secondary">

            Close

        </button>

    </div>

</dialog>


<!-- ==========================================
     DELETE CONFIRMATION MODAL
========================================== -->

<dialog id="terminalDeleteModal"
        class="terminal-modal terminal-delete-modal"
        aria-labelledby="terminalDeleteTitle">

    <div class="terminal-delete-icon">

        <i class="bi bi-exclamation-triangle-fill"></i>

    </div>

    <h2 id="terminalDeleteTitle">

        Delete Terminal?

    </h2>

    <p id="terminalDeleteText">

        Are you sure you want to delete this terminal?
        This action cannot be undone.

    </p>

    <p id="terminalDeleteError"
       role="alert"
       hidden></p>

    <div class="terminal-actions">

        <button type="button"
                id="cancelDeleteTerminal"
                class="terminal-secondary">

            Cancel

        </button>

        <button type="button"
                id="confirmDeleteTerminal"
                class="terminal-danger">

            <i class="bi bi-trash"></i>

            Delete Terminal

        </button>

    </div>

</dialog>


<!-- JAVASCRIPT -->

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/admin_terminals.js?v=7"></script>

</body>

</html>
