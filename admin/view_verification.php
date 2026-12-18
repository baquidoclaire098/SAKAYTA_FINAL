
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Driver Verification';

$pdo = db();


// ==========================================
// VALIDATE APPLICATION ID
// ==========================================

$verificationId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$verificationId || $verificationId < 1) {

    redirect('admin/driver_verification.php');

}


// ==========================================
// RETRIEVE APPLICATION DETAILS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        dv.*,

        d.license_number,
        d.license_expiry,
        d.availability_status,

        u.full_name,
        u.email,
        u.phone_number,
        u.account_status,

        reviewer.full_name AS reviewer_name,

        v.vehicle_name AS approved_vehicle_name,
        v.plate_number AS approved_plate_number

    FROM driver_vehicle_verifications dv

    INNER JOIN drivers d
        ON dv.driver_id = d.driver_id

    INNER JOIN users u
        ON d.user_id = u.user_id

    LEFT JOIN users reviewer
        ON dv.reviewed_by = reviewer.user_id

    LEFT JOIN vehicles v
        ON dv.vehicle_id = v.vehicle_id

    WHERE dv.verification_id = ?

    LIMIT 1
");

$stmt->execute([$verificationId]);

$application = $stmt->fetch();

if (!$application) {

    http_response_code(404);

    exit('Driver application not found.');

}


// ==========================================
// APPLICATION STATUS
// ==========================================

$status = $application['verification_status'];

$isPending = $status === 'pending';

$isApproved = $status === 'approved';

$licenseValid =
    !empty($application['license_expiry']) &&
    $application['license_expiry'] >= date('Y-m-d');

$applicationNumber = 'DV-' . str_pad(
    (string) $verificationId,
    5,
    '0',
    STR_PAD_LEFT
);


// ==========================================
// FIND MATCHING REGISTERED VEHICLES
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        v.vehicle_id,
        v.vehicle_name,
        v.plate_number,
        v.unit_number,
        v.operator_name,
        v.seating_capacity,
        v.vehicle_status,

        vt.type_name

    FROM vehicles v

    INNER JOIN vehicle_types vt
        ON v.type_id = vt.type_id

    WHERE REPLACE(
        REPLACE(UPPER(v.plate_number), ' ', ''),
        '-',
        ''
    ) = REPLACE(
        REPLACE(UPPER(?), ' ', ''),
        '-',
        ''
    )

    AND LOWER(vt.type_name) = LOWER(?)

    ORDER BY v.vehicle_name ASC
");

$stmt->execute([
    $application['submitted_plate_number'],
    $application['submitted_vehicle_type']
]);

$matchingVehicles = $stmt->fetchAll();


// ==========================================
// PRIVATE DOCUMENT LINKS
// ==========================================

$licenseDocumentUrl =
    BASE_URL .
    'api/verification_document.php?' .
    http_build_query([
        'id' => $verificationId,
        'type' => 'license'
    ]);

$authorizationDocumentUrl =
    BASE_URL .
    'api/verification_document.php?' .
    http_build_query([
        'id' => $verificationId,
        'type' => 'authorization'
    ]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Review Driver Verification | SAKAYTA</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/admin_dashboard.css">

    <link rel="stylesheet"
          href="../assets/css/driver_verification.css">
    <link rel="stylesheet"
      href="../assets/css/verification_workspace.css">

</head>

<body>

<div class="dashboard-layout"
     id="dashboardLayout">

    <?php require __DIR__ .
        '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ .
            '/../includes/topbar.php'; ?>


        <main class="main-content verification-page">


            <!-- BACK BUTTON -->

            <a href="driver_verification.php"
               class="verification-back-btn">

                <i class="bi bi-arrow-left"></i>

                Back to Driver Applications

            </a>


            <!-- PAGE HEADING -->

            <section class="verification-page-heading">

                <div>

                    <h1>Driver Application Details</h1>

                    <p>

                        Review submitted information and
                        supporting documents.

                    </p>

                </div>

                <span class="admin-status <?= e($status) ?>">

                    <?= e(ucfirst($status)) ?>

                </span>

            </section>


            <!-- APPLICATION SUMMARY -->

            <section class="verification-summary">

                <div class="verification-summary-avatar">

                    <i class="bi bi-person-fill"></i>

                </div>

                <div class="verification-summary-info">

                    <span>

                        APPLICATION #<?= e($applicationNumber) ?>

                    </span>

                    <h2>

                        <?= e($application['full_name']) ?>

                    </h2>

                    <p>

                        Submitted on

                        <?= date(
                            'F d, Y - h:i A',
                            strtotime($application['submitted_at'])
                        ) ?>

                    </p>

                </div>

            </section>


            <!-- RESPONSE MESSAGE -->

            <div id="verificationMessage"
                 class="verification-message"
                 role="status"
                 hidden>

            </div>


            <div class="verification-detail-grid">


                <!-- LEFT COLUMN -->

                <div class="verification-detail-content">


                    <!-- PERSONAL INFORMATION -->

                    <section class="admin-card">

                        <div class="admin-card-header">

                            <div>

                                <h2>

                                    <i class="bi bi-person-vcard"></i>

                                    Personal Information

                                </h2>

                                <p>

                                    Registered driver account details.

                                </p>

                            </div>

                        </div>

                        <div class="verification-info-grid">

                            <div class="verification-info-item">

                                <label>Full Name</label>

                                <strong>

                                    <?= e($application['full_name']) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>Email Address</label>

                                <strong>

                                    <?= e($application['email']) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>Phone Number</label>

                                <strong>

                                    <?= e(
                                        $application['phone_number']
                                        ?: 'Not provided'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>Account Status</label>

                                <span class="admin-status <?= e($application['account_status']) ?>">

                                    <?= e(
                                        ucfirst(
                                            $application['account_status']
                                        )
                                    ) ?>

                                </span>

                            </div>

                        </div>

                    </section>


                    <!-- DRIVER LICENSE -->

                    <section class="admin-card">

                        <div class="admin-card-header">

                            <div>

                                <h2>

                                    <i class="bi bi-card-heading"></i>

                                    Driver's License

                                </h2>

                                <p>

                                    Verify the driver's license
                                    information.

                                </p>

                            </div>

                        </div>

                        <div class="verification-info-grid">

                            <div class="verification-info-item">

                                <label>License Number</label>

                                <strong>

                                    <?= e($application['license_number']) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>License Expiration</label>

                                <strong>

                                    <?= !empty($application['license_expiry'])
                                        ? e(date(
                                            'F d, Y',
                                            strtotime($application['license_expiry'])
                                        ))
                                        : 'Not provided' ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>License Expiry Status</label>

                                <span class="admin-status <?= $licenseValid
                                    ? 'approved'
                                    : 'rejected' ?>">

                                    <?= $licenseValid
                                        ? 'Not Expired'
                                        : 'Expired or Invalid' ?>

                                </span>

                            </div>

                        </div>

                    </section>


                    <!-- VEHICLE INFORMATION -->

                    <section class="admin-card">

                        <div class="admin-card-header">

                            <div>

                                <h2>

                                    <i class="bi bi-bus-front"></i>

                                    Submitted Vehicle Information

                                </h2>

                                <p>

                                    Vehicle information provided
                                    during registration.

                                </p>

                            </div>

                        </div>

                        <div class="verification-info-grid">

                            <div class="verification-info-item">

                                <label>Vehicle Type</label>

                                <strong>

                                    <?= e($application['submitted_vehicle_type']) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>Plate Number</label>

                                <strong>

                                    <?= e($application['submitted_plate_number']) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>Bus / Van Unit Number</label>

                                <strong>

                                    <?= e(
                                        $application['submitted_unit_number']
                                        ?: 'Not provided'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="verification-info-item">

                                <label>Operator / Company</label>

                                <strong>

                                    <?= e($application['submitted_operator']) ?>

                                </strong>

                            </div>

                        </div>

                    </section>


                    <!-- SUPPORTING DOCUMENTS -->

                    <section class="admin-card">

                        <div class="admin-card-header">

                            <div>

                                <h2>

                                    <i class="bi bi-folder2-open"></i>

                                    Supporting Documents

                                </h2>

                                <p>

                                    Review the uploaded documents
                                    before making a decision.

                                </p>

                            </div>

                        </div>

                        <div class="verification-document-list">


                            <!-- LICENSE DOCUMENT -->

                            <div class="verification-document-card">

                                <div class="document-icon">

                                    <i class="bi bi-file-earmark-person"></i>

                                </div>

                                <div class="document-info">

                                    <strong>Driver's License</strong>

                                    <p>

                                        Uploaded proof of driver's license.

                                    </p>

                                </div>

                                <?php if (!empty($application['license_document'])): ?>

                                    <a href="<?= e($licenseDocumentUrl) ?>"

                                       target="_blank"

                                       rel="noopener noreferrer"

                                       class="review-btn">

                                        <i class="bi bi-eye"></i>

                                        View Document

                                    </a>

                                <?php else: ?>

                                    <span class="admin-status rejected">

                                        Missing

                                    </span>

                                <?php endif; ?>

                            </div>


                            <!-- AUTHORIZATION DOCUMENT -->

                            <div class="verification-document-card">

                                <div class="document-icon">

                                    <i class="bi bi-file-earmark-check"></i>

                                </div>

                                <div class="document-info">

                                    <strong>Vehicle Authorization</strong>

                                    <p>

                                        Proof of permission to operate
                                        the submitted vehicle.

                                    </p>

                                </div>

                                <?php if (!empty($application['authorization_document'])): ?>

                                    <a href="<?= e($authorizationDocumentUrl) ?>"

                                       target="_blank"

                                       rel="noopener noreferrer"

                                       class="review-btn">

                                        <i class="bi bi-eye"></i>

                                        View Document

                                    </a>

                                <?php else: ?>

                                    <span class="admin-status rejected">

                                        Missing

                                    </span>

                                <?php endif; ?>

                            </div>

                        </div>

                        <div class="document-privacy-notice">

                            <i class="bi bi-lock-fill"></i>

                            These documents contain confidential
                            information and are restricted to
                            authorized administrators.

                        </div>

                    </section>

                </div>


                <!-- RIGHT COLUMN -->

                <aside class="verification-action-panel">


                    <!-- VEHICLE MATCHING -->

                    <section class="admin-card">

                        <div class="admin-card-header">

                            <div>

                                <h2>

                                    <i class="bi bi-bus-front-fill"></i>

                                    Vehicle Matching

                                </h2>

                                <p>

                                    Match the submitted vehicle
                                    with a registered vehicle.

                                </p>

                            </div>

                        </div>

                        <?php if ($isPending): ?>

                            <?php if (empty($matchingVehicles)): ?>

                                <div class="vehicle-match-warning">

                                    <i class="bi bi-exclamation-triangle"></i>

                                    <strong>No Matching Vehicle</strong>

                                    <p>

                                        No registered vehicle matches
                                        the submitted plate number
                                        and vehicle type.

                                    </p>

                                    <a href="vehicles.php"
                                       class="register-vehicle-btn">

                                        <i class="bi bi-plus-circle"></i>

                                        Manage Vehicles

                                    </a>

                                </div>

                            <?php else: ?>

                                <div class="vehicle-match-success">

                                    <i class="bi bi-check-circle-fill"></i>

                                    Matching vehicle found.

                                </div>

                                <div class="verification-form-group">

                                    <label for="vehicleId">

                                        Select Registered Vehicle

                                    </label>

                                    <select id="vehicleId">

                                        <option value="">

                                            Select Vehicle

                                        </option>

                                        <?php foreach (
                                            $matchingVehicles as $vehicle
                                        ): ?>

                                            <option value="<?= (int) $vehicle['vehicle_id'] ?>">

                                                <?= e(
                                                    $vehicle['vehicle_name'] .
                                                    ' - ' .
                                                    $vehicle['plate_number']
                                                ) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <?php foreach (
                                    $matchingVehicles as $vehicle
                                ): ?>

                                    <div class="matched-vehicle-details">

                                        <strong>

                                            <?= e($vehicle['vehicle_name']) ?>

                                        </strong>

                                        <p>

                                            Plate:

                                            <?= e($vehicle['plate_number']) ?>

                                        </p>

                                        <p>

                                            Unit:

                                            <?= e(
                                                $vehicle['unit_number']
                                                ?: 'N/A'
                                            ) ?>

                                        </p>

                                        <p>

                                            Operator:

                                            <?= e(
                                                $vehicle['operator_name']
                                                ?: 'N/A'
                                            ) ?>

                                        </p>

                                        <p>

                                            Seating Capacity:

                                            <?= (int) $vehicle['seating_capacity'] ?>

                                        </p>

                                        <span class="admin-status <?= e($vehicle['vehicle_status']) ?>">

                                            <?= e(
                                                ucfirst(
                                                    $vehicle['vehicle_status']
                                                )
                                            ) ?>

                                        </span>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        <?php else: ?>

                            <div class="verification-info-item">

                                <label>Authorized Vehicle</label>

                                <strong>

                                    <?= e(
                                        $application['approved_vehicle_name']
                                        ?: 'No vehicle assigned'
                                    ) ?>

                                </strong>

                            </div>

                            <?php if (!empty($application['approved_plate_number'])): ?>

                                <div class="verification-info-item">

                                    <label>Plate Number</label>

                                    <strong>

                                        <?= e($application['approved_plate_number']) ?>

                                    </strong>

                                </div>

                            <?php endif; ?>

                        <?php endif; ?>

                    </section>


                    <!-- VERIFICATION DECISION -->

                    <section class="admin-card">

                        <div class="admin-card-header">

                            <div>

                                <h2>

                                    <i class="bi bi-shield-check"></i>

                                    Verification Decision

                                </h2>

                                <p>

                                    Review and manage this application.

                                </p>

                            </div>

                        </div>

                        <input type="hidden"

                               id="verificationId"

                               value="<?= (int) $verificationId ?>">


                        <?php if ($isPending): ?>

                            <div class="verification-checklist">

                                <h3>Verification Checklist</h3>

                                <label>

                                    <input type="checkbox"
                                           class="verification-check">

                                    Driver's license reviewed and
                                    verified.

                                </label>

                                <label>

                                    <input type="checkbox"
                                           class="verification-check">

                                    Vehicle information matches
                                    official records.

                                </label>

                                <label>

                                    <input type="checkbox"
                                           class="verification-check">

                                    Vehicle authorization confirmed
                                    with the operator.

                                </label>

                            </div>

                            <?php if (!$licenseValid): ?>

                                <div class="vehicle-match-warning">

                                    <i class="bi bi-exclamation-circle"></i>

                                    Approval is unavailable because
                                    the driver's license is expired
                                    or invalid.

                                </div>

                            <?php endif; ?>

                            <div class="verification-form-group">

                                <label for="adminRemarks">

                                    Administrator Remarks

                                </label>

                                <textarea id="adminRemarks"

                                          rows="4"

                                          maxlength="1000"

                                          placeholder="Enter remarks or reason for rejection..."></textarea>

                                <small>

                                    Remarks are required when
                                    rejecting an application.

                                </small>

                            </div>

                            <div class="verification-action-buttons">

                                <button type="button"

                                        id="approveBtn"

                                        class="approve-btn"

                                        data-eligible="<?= (
                                            $licenseValid &&
                                            !empty($matchingVehicles) &&
                                            !empty($application['license_document']) &&
                                            !empty($application['authorization_document'])
                                        ) ? '1' : '0' ?>"

                                        disabled>

                                    <i class="bi bi-check-circle"></i>

                                    Approve Application

                                </button>

                                <button type="button"

                                        id="rejectBtn"

                                        class="reject-btn">

                                    <i class="bi bi-x-circle"></i>

                                    Reject Application

                                </button>

                            </div>

                        <?php else: ?>


                            <!-- REVIEW HISTORY -->

                            <div class="verification-review-history">

                                <div class="verification-info-item">

                                    <label>Verification Status</label>

                                    <span class="admin-status <?= e($status) ?>">

                                        <?= e(ucfirst($status)) ?>

                                    </span>

                                </div>

                                <div class="verification-info-item">

                                    <label>Reviewed By</label>

                                    <strong>

                                        <?= e(
                                            $application['reviewer_name']
                                            ?: 'Not available'
                                        ) ?>

                                    </strong>

                                </div>

                                <div class="verification-info-item">

                                    <label>Date Reviewed</label>

                                    <strong>

                                        <?= !empty($application['reviewed_at'])
                                            ? e(date(
                                                'M d, Y - h:i A',
                                                strtotime($application['reviewed_at'])
                                            ))
                                            : 'Not available' ?>

                                    </strong>

                                </div>

                                <div class="verification-info-item">

                                    <label>Administrator Remarks</label>

                                    <p>

                                        <?= nl2br(e(
                                            $application['admin_remarks']
                                            ?: 'No remarks provided.'
                                        )) ?>

                                    </p>

                                </div>

                            </div>

                            <?php if ($isApproved): ?>

                                <div class="verification-form-group">

                                    <label for="adminRemarks">

                                        Reason for Revocation

                                    </label>

                                    <textarea id="adminRemarks"

                                              rows="4"

                                              maxlength="1000"

                                              placeholder="Enter reason for revoking authorization..."></textarea>

                                </div>

                                <button type="button"

                                        id="revokeBtn"

                                        class="reject-btn">

                                    <i class="bi bi-shield-x"></i>

                                    Revoke Authorization

                                </button>

                            <?php endif; ?>

                        <?php endif; ?>

                    </section>

                </aside>

            </div>

        </main>


        <!-- FOOTER -->

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.

            All rights reserved.

        </footer>

    </div>

</div>


<!-- CONFIRMATION MODAL -->

<dialog id="verificationModal"
        class="verification-modal">

    <div class="verification-modal-content">

        <div class="verification-modal-icon"
             id="verificationModalIcon">

            <i class="bi bi-shield-check"></i>

        </div>

        <h2 id="verificationModalTitle">

            Confirm Verification

        </h2>

        <p id="verificationModalMessage">

            Are you sure you want to continue?

        </p>

        <div class="verification-modal-actions">

            <button type="button"

                    id="cancelVerificationBtn"

                    class="modal-cancel-btn">

                Cancel

            </button>

            <button type="button"

                    id="confirmVerificationBtn"

                    class="modal-confirm-btn">

                Confirm

            </button>

        </div>

    </div>

</dialog>


<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/driver_verification.js"></script>

</body>

</html>
