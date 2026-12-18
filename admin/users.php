
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'User Management';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>User Management | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/users.css">

    <link rel="stylesheet"
          href="../assets/css/users_bento.css">

</head>

<body>

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content users-page">

            <!-- PAGE HEADING -->

            <section class="users-heading">

                <h1>User Management</h1>

                <p>Monitor and manage registered user accounts.</p>

            </section>

            <div id="userMessage" role="status" hidden></div>


            <!-- STATISTICS -->

            <section class="users-stats">

                <?php

                $stats = [
                    ['total', 'Total Users', 'people-fill'],
                    ['passenger', 'Passengers', 'person-fill'],
                    ['driver', 'Drivers', 'bus-front-fill'],
                    ['active', 'Active Accounts', 'person-check-fill']
                ];

                foreach ($stats as $stat):

                ?>

                    <div class="user-stat-card">

                        <div class="user-stat-icon">

                            <i class="bi bi-<?= e($stat[2]) ?>"></i>

                        </div>

                        <div>

                            <span><?= e($stat[1]) ?></span>

                            <h2 id="count-<?= e($stat[0]) ?>">—</h2>

                        </div>

                    </div>

                <?php endforeach; ?>

            </section>


            <!-- USERS TABLE -->

            <section class="admin-card">

                <div class="admin-card-header">

                    <div>

                        <h2>Registered Users</h2>

                        <p>
                            View and manage passenger and driver accounts.
                        </p>

                    </div>

                    <button id="refreshUsers"
                            class="user-secondary"
                            type="button">

                        <i class="bi bi-arrow-clockwise"></i>

                        Refresh

                    </button>

                </div>


                <!-- SEARCH AND FILTER -->

                <div class="user-filters">

                    <div class="user-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               id="searchUser"
                               placeholder="Search name, email or phone..."
                               aria-label="Search users">

                    </div>

                    <select id="roleFilter"
                            aria-label="Filter user role">

                        <option value="">All Roles</option>

                        <option value="passenger">Passenger</option>

                        <option value="driver">Driver</option>

                    </select>

                    <select id="statusFilter"
                            aria-label="Filter account status">

                        <option value="">All Status</option>

                        <option value="active">Active</option>

                        <option value="pending">Pending</option>

                        <option value="inactive">Inactive</option>

                    </select>

                </div>


                <!-- USERS TABLE -->

                <div class="admin-table-wrapper">

                    <table class="admin-table users-table">

                        <thead>

                            <tr>

                                <th>User ID</th>

                                <th>User Information</th>

                                <th>Phone Number</th>

                                <th>Role</th>

                                <th>Date Registered</th>

                                <th>Status</th>

                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="userRows"></tbody>

                    </table>

                </div>


                <!-- EMPTY STATE -->

                <div id="userEmpty" class="user-empty">

                    <i class="bi bi-people"></i>

                    <p id="userEmptyText">Loading users...</p>

                </div>


                <!-- TABLE FOOTER -->

                <div class="user-table-footer">

                    <span id="userCount">0 users</span>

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
     USER DETAILS MODAL
========================================== -->

<dialog id="userDetailModal"
        class="user-modal"
        aria-labelledby="userDetailTitle">

    <div class="user-modal-heading">

        <h2 id="userDetailTitle">User Details</h2>

        <button id="closeUserDetails"
                class="user-close"
                type="button"
                aria-label="Close">

            <i class="bi bi-x-lg"></i>

        </button>

    </div>


    <div id="userDetails"></div>


    <!-- DRIVER DETAILS -->

    <div id="driverDetails" hidden>

        <h3>Driver Information</h3>

        <div id="driverInformation"></div>

        <h3>Vehicle Authorizations</h3>

        <div id="driverAuthorizations"></div>

    </div>


    <div class="user-modal-actions">

        <button type="button"
                id="closeDetailBtn"
                class="user-secondary">

            Close

        </button>

    </div>

</dialog>


<!-- ==========================================
     ACCOUNT STATUS MODAL
========================================== -->

<dialog id="userStatusModal"
        class="user-modal status-modal"
        aria-labelledby="statusModalTitle">

    <form id="userStatusForm" method="post">

        <div class="user-modal-icon">

            <i class="bi bi-person-gear"></i>

        </div>


        <h2 id="statusModalTitle">
            Update Account Status
        </h2>


        <p id="statusModalText"></p>


        <input type="hidden" name="user_id">

        <input type="hidden" name="account_status">


        <div class="user-form-group">

            <label for="statusReason">Reason *</label>

            <textarea id="statusReason"
                      name="reason"
                      rows="4"
                      maxlength="500"
                      placeholder="Enter the reason for this action..."
                      required></textarea>

        </div>


        <p id="statusError"
           role="alert"
           hidden></p>


        <div class="user-modal-actions">

            <button type="button"
                    id="cancelStatus"
                    class="user-secondary">

                Cancel

            </button>


            <button type="submit"
                    id="confirmStatus"
                    class="user-primary">

                Confirm

            </button>

        </div>

    </form>

</dialog>


<!-- ==========================================
     DELETE USER MODAL
========================================== -->

<dialog id="userDeleteModal"
        class="user-modal status-modal"
        aria-labelledby="deleteModalTitle">

    <form id="userDeleteForm" method="post">

        <div class="user-modal-icon">

            <i class="bi bi-trash3"></i>

        </div>
<!-- DELETE SUCCESS MODAL -->
<dialog id="userDeleteSuccessModal" class="user-success-modal">

    <div class="user-success-content">

        <div class="user-success-icon">
            <i class="bi bi-check-lg"></i>
        </div>

        <h2>User Deleted Successfully!</h2>

        <p id="deleteSuccessText">
            The user account has been permanently deleted.
        </p>

        <div class="user-success-details">

            <div>
                <span>Deletion Status</span>
                <strong class="success-status">Permanently Deleted</strong>
            </div>

            <div>
                <span>Action</span>
                <strong>Permanent Account Deletion</strong>
            </div>

        </div>

        <button type="button" id="doneDeleteSuccess">
            Done
        </button>

    </div>

</dialog>

        <h2 id="deleteModalTitle">
            Delete User
        </h2>


        <p id="deleteModalText">

            This action cannot be undone.

        </p>


        <input type="hidden" name="user_id">


        <div class="user-form-group">

            <label for="deleteReason">Reason *</label>

            <textarea id="deleteReason"
                      name="reason"
                      rows="4"
                      maxlength="500"
                      placeholder="Enter the reason for deletion..."
                      required></textarea>

        </div>


        <p id="deleteError"
           role="alert"
           hidden></p>


        <div class="user-modal-actions">

            <button type="button"
                    id="cancelDelete"
                    class="user-secondary">

                Cancel

            </button>


            <button type="submit"
                    id="confirmDelete"
                    class="user-primary">

                Delete User

            </button>

        </div>

    </form>

</dialog>


<!-- ==========================================
     JAVASCRIPT
========================================== -->

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/users_bento.js"></script>

<script src="../assets/js/users.js"></script>

</body>

</html>
