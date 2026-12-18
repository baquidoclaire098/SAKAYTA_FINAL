
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

$pageTitle = 'Driver Verification';
$pdo = db();


// ==========================================
// VERIFICATION STATISTICS
// ==========================================

$verificationStats = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'revoked' => 0
];

$stmt = $pdo->query("
    SELECT verification_status, COUNT(*) AS total
    FROM driver_vehicle_verifications
    GROUP BY verification_status
");

foreach ($stmt->fetchAll() as $row) {

    $status = $row['verification_status'];

    if (array_key_exists($status, $verificationStats)) {
        $verificationStats[$status] = (int) $row['total'];
    }

}

$totalApplications = array_sum($verificationStats);

$statusColors = [
    'pending' => '#D97706',
    'approved' => '#087F68',
    'rejected' => '#DC2626',
    'revoked' => '#64748B'
];


// ==========================================
// SEARCH AND FILTER
// ==========================================

$search = is_string($_GET['search'] ?? null)
    ? trim($_GET['search'])
    : '';

$statusFilter = is_string($_GET['status'] ?? null)
    ? $_GET['status']
    : '';

$allowedStatuses = [
    'pending',
    'approved',
    'rejected',
    'revoked'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}


// ==========================================
// RETRIEVE APPLICATIONS
// ==========================================

$sql = "
    SELECT
        dv.verification_id,
        dv.driver_id,
        dv.vehicle_id,
        dv.submitted_vehicle_type,
        dv.submitted_plate_number,
        dv.submitted_unit_number,
        dv.submitted_operator,
        dv.verification_status,
        dv.submitted_at,
        dv.reviewed_at,
        d.license_expiry,
        u.full_name,
        u.email,
        u.phone_number,
        u.account_status,
        reviewer.full_name AS reviewed_by_name

    FROM driver_vehicle_verifications dv

    INNER JOIN drivers d
        ON dv.driver_id = d.driver_id

    INNER JOIN users u
        ON d.user_id = u.user_id

    LEFT JOIN users reviewer
        ON dv.reviewed_by = reviewer.user_id

    WHERE 1 = 1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            u.full_name LIKE ?
            OR u.email LIKE ?
            OR dv.submitted_plate_number LIKE ?
            OR dv.submitted_unit_number LIKE ?
            OR dv.submitted_operator LIKE ?
        )
    ";

    $keyword = '%' . $search . '%';

    $params = array_merge(
        $params,
        array_fill(0, 5, $keyword)
    );

}

if ($statusFilter !== '') {

    $sql .= " AND dv.verification_status = ? ";

    $params[] = $statusFilter;

}

$sql .= "
    ORDER BY
        CASE
            WHEN dv.verification_status = 'pending'
            THEN 0
            ELSE 1
        END,
        dv.submitted_at DESC,
        dv.verification_id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$applications = $stmt->fetchAll();
$totalResults = count($applications);


// ==========================================
// DRIVER INITIALS
// ==========================================

function verificationInitials($name)
{
    $words = preg_split('/\s+/u', trim($name));

    $initials = '';

    foreach (array_slice($words, 0, 2) as $word) {

        if ($word !== '') {

            $initials .= function_exists('mb_substr')
                ? mb_substr($word, 0, 1, 'UTF-8')
                : substr($word, 0, 1);

        }

    }

    return function_exists('mb_strtoupper')
        ? mb_strtoupper($initials, 'UTF-8')
        : strtoupper($initials);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="<?= e(csrf_token()) ?>">

    <title>Driver Verification | SAKAYTA</title>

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

<div class="dashboard-layout" id="dashboardLayout">

    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <div class="main-wrapper">

        <?php require __DIR__ . '/../includes/topbar.php'; ?>

        <main class="main-content verification-page">

            <!-- PAGE HEADING -->

            <section class="verification-page-heading">

                <div>

                    <span class="vw-eyebrow">
                        <i class="bi bi-shield-check"></i>
                        TRUST &amp; SAFETY
                    </span>

                    <h1>Driver Verification</h1>

                    <p>
                        Manage driver identities, credentials
                        and vehicle authorizations.
                    </p>

                </div>

                <a href="driver_verification.php"
                   class="refresh-btn">

                    <i class="bi bi-arrow-clockwise"></i>
                    Refresh

                </a>

            </section>


            <!-- ANALYTICS WORKSPACE -->

            <section class="vw-analytics">

                <!-- REVIEW QUEUE -->

                <article class="vw-queue">

                    <div class="vw-queue-content">

                        <span class="vw-queue-label">
                            <span class="vw-indicator"></span>
                            REVIEW QUEUE
                        </span>

                        <h2 class="vw-counter"
                            data-count="<?= $verificationStats['pending'] ?>">

                            <?= number_format($verificationStats['pending']) ?>

                        </h2>

                        <h3>Awaiting verification</h3>

                        <p>
                            Driver applications requiring
                            your attention.
                        </p>

                        <a href="?status=pending"
                           class="vw-queue-link">

                            Review applications
                            <i class="bi bi-arrow-right"></i>

                        </a>

                    </div>


                    <!-- CUSTOM CREDENTIAL ARTWORK -->

                    <div class="vw-artwork" aria-hidden="true">

                        <svg viewBox="0 0 260 250"
                             xmlns="http://www.w3.org/2000/svg">

                            <circle cx="130" cy="125" r="118"
                                    fill="#FFFFFF" opacity=".035"/>

                            <circle cx="130" cy="125" r="100"
                                    fill="none" stroke="#397361"/>

                            <circle cx="130" cy="125" r="78"
                                    fill="none" stroke="#397361"/>

                            <path class="vw-art-route"
                                  d="M0 180 Q65 100 130 180 T260 150"
                                  fill="none"
                                  stroke="#91D5BD"
                                  stroke-width="2"
                                  stroke-dasharray="6 8"/>

                            <g class="vw-art-float">

                                <g transform="rotate(-14 100 120)">

                                    <rect x="35" y="40"
                                          width="125" height="166"
                                          rx="15" fill="#8DBBAB"/>

                                    <rect x="50" y="58"
                                          width="95" height="16"
                                          rx="5" fill="#C8E5D9"/>

                                </g>

                                <g transform="rotate(8 145 110)">

                                    <rect x="85" y="25"
                                          width="135" height="177"
                                          rx="15" fill="#F4FAF7"/>

                                    <rect x="100" y="40"
                                          width="105" height="19"
                                          rx="5" fill="#087F68"/>

                                    <text x="152" y="53"
                                          text-anchor="middle"
                                          font-size="10"
                                          font-weight="bold"
                                          letter-spacing="2"
                                          fill="white">
                                        DRIVER ID
                                    </text>

                                    <circle cx="152" cy="88" r="18"
                                            fill="#087F68"/>

                                    <path d="M122 130
                                             Q122 107 152 107
                                             Q182 107 182 130Z"
                                          fill="#087F68"/>

                                    <rect x="104" y="145"
                                          width="97" height="6"
                                          rx="3" fill="#B7D7C9"/>

                                    <rect x="104" y="159"
                                          width="80" height="6"
                                          rx="3" fill="#B7D7C9"/>

                                    <rect x="104" y="173"
                                          width="90" height="6"
                                          rx="3" fill="#B7D7C9"/>

                                </g>

                                <circle cx="205" cy="192" r="34"
                                        fill="#087F68"
                                        stroke="#142D28"
                                        stroke-width="6"/>

                                <path d="M189 192 L200 203 L221 181"
                                      stroke="white"
                                      stroke-width="7"
                                      stroke-linecap="round"
                                      stroke-linejoin="round"
                                      fill="none"/>

                            </g>

                        </svg>

                    </div>

                </article>


                <!-- VERIFICATION CHART -->

                <article class="vw-overview">

                    <div class="vw-overview-heading">

                        <div>
                            <h2>Verification Overview</h2>
                            <p>Application status distribution</p>
                        </div>

                        <i class="bi bi-pie-chart"></i>

                    </div>

                    <div class="vw-chart-layout">

                        <div class="vw-donut">

                            <svg viewBox="0 0 180 180"
                                 aria-hidden="true">

                                <circle cx="90" cy="90" r="70"
                                        fill="none"
                                        stroke="#EAF0ED"
                                        stroke-width="17"/>

                                <?php

                                $circumference = 2 * pi() * 70;
                                $offset = 0;

                                foreach ($verificationStats as $status => $count):

                                    if ($count === 0 || $totalApplications === 0) {
                                        continue;
                                    }

                                    $length = ($count / $totalApplications)
                                        * $circumference;

                                ?>

                                    <circle class="vw-donut-segment"
                                            cx="90"
                                            cy="90"
                                            r="70"
                                            fill="none"
                                            stroke="<?= e($statusColors[$status]) ?>"
                                            stroke-width="17"
                                            stroke-dasharray="<?= $length ?> <?= $circumference ?>"
                                            stroke-dashoffset="<?= -$offset ?>"
                                            transform="rotate(-90 90 90)"/>

                                <?php

                                    $offset += $length;

                                endforeach;

                                ?>

                            </svg>

                            <div class="vw-donut-center">

                                <strong class="vw-counter"
                                        data-count="<?= $totalApplications ?>">

                                    <?= number_format($totalApplications) ?>

                                </strong>

                                <span>Applications</span>

                            </div>

                        </div>

                        <div class="vw-chart-legend">

                            <?php foreach ($verificationStats as $status => $count): ?>

                                <a href="?status=<?= e($status) ?>"
                                   class="vw-legend-item">

                                    <span class="vw-legend-dot"
                                          style="background: <?= e($statusColors[$status]) ?>">

                                    </span>

                                    <span><?= e(ucfirst($status)) ?></span>

                                    <strong class="vw-counter"
                                            data-count="<?= $count ?>">

                                        <?= number_format($count) ?>

                                    </strong>

                                </a>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </article>

            </section>


            <!-- VERIFICATION GUIDELINES -->

            <details class="vw-guidelines">

                <summary>

                    <i class="bi bi-info-circle"></i>

                    <span>Driver Verification Guidelines</span>

                    <i class="bi bi-chevron-down vw-chevron"></i>

                </summary>

                <p>
                    Review the driver's license, vehicle information,
                    and proof of vehicle authorization before approving
                    an application. Only verified drivers with active
                    accounts can access driver functionalities.
                </p>

            </details>


            <!-- APPLICATION DIRECTORY -->

            <section class="vw-directory">

                <div class="vw-directory-heading">

                    <div>

                        <h2>Application Directory</h2>

                        <p>
                            Review and manage submitted
                            driver applications.
                        </p>

                    </div>

                    <span class="application-count">

                        <?= number_format($totalResults) ?>

                        <?= $totalResults === 1
                            ? 'Application'
                            : 'Applications' ?>

                    </span>

                </div>


                <!-- STATUS FILTER TABS -->

                <nav class="vw-tabs"
                     aria-label="Verification status filters">

                    <?php

                    $tabs = array_merge(
                        ['' => $totalApplications],
                        $verificationStats
                    );

                    foreach ($tabs as $status => $count):

                        $query = http_build_query([
                            'status' => $status,
                            'search' => $search
                        ]);

                    ?>

                        <a href="?<?= e($query) ?>"
                           class="vw-tab <?= $statusFilter === $status ? 'active' : '' ?>"
                           <?= $statusFilter === $status ? 'aria-current="page"' : '' ?>>

                            <?= $status === ''
                                ? 'All Applications'
                                : e(ucfirst($status)) ?>

                            <span><?= number_format($count) ?></span>

                        </a>

                    <?php endforeach; ?>

                </nav>


                <!-- SEARCH -->

                <form method="GET"
      action="#verificationSearchForm"
      id="verificationSearchForm"
      class="verification-filter-form">

                    <input type="hidden"
                           name="status"
                           value="<?= e($statusFilter) ?>">

                    <div class="verification-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               name="search"
                               placeholder="Search driver, plate number or operator..."
                               value="<?= e($search) ?>"
                               maxlength="150"
                               aria-label="Search driver applications">

                    </div>

                    <button type="submit" class="filter-btn">

                        <i class="bi bi-search"></i>
                        Search

                    </button>

                    <?php if ($search !== '' || $statusFilter !== ''): ?>

                        <a href="driver_verification.php"
                           class="clear-filter-btn">

                            Clear

                        </a>

                    <?php endif; ?>

                </form>


                <!-- APPLICATION CARDS -->

                <?php if (empty($applications)): ?>

                    <div class="vw-empty">

                        <div class="vw-empty-icon">

                            <i class="bi bi-person-vcard"></i>

                        </div>

                        <h3>

                            <?= $search !== '' || $statusFilter !== ''
                                ? 'No Matching Applications'
                                : 'No Driver Applications Yet' ?>

                        </h3>

                        <p>

                            <?= $search !== '' || $statusFilter !== ''
                                ? 'Try changing your search or selected status.'
                                : 'Driver applications will appear here after registration.' ?>

                        </p>

                        <?php if ($search !== '' || $statusFilter !== ''): ?>

                            <a href="driver_verification.php"
                               class="empty-reset-btn">

                                View All Applications

                            </a>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <div class="vw-applications">

                        <?php foreach ($applications as $index => $application): ?>

                            <?php

                            $verificationStatus =
                                $application['verification_status'];

                            $licenseValid =
                                !empty($application['license_expiry']) &&
                                $application['license_expiry'] >= date('Y-m-d');

                            ?>

                            <article class="vw-application"
                                     style="--card-delay: <?= min($index, 6) * 120 ?>ms">

                                <div class="vw-application-header">

                                    <div class="vw-driver-avatar">

                                        <?= e(verificationInitials(
                                            $application['full_name']
                                        )) ?>

                                    </div>

                                    <div class="vw-driver-name">

                                        <span class="application-id">

                                            #DV-<?= str_pad(
                                                (string) $application['verification_id'],
                                                5,
                                                '0',
                                                STR_PAD_LEFT
                                            ) ?>

                                        </span>

                                        <h3><?= e($application['full_name']) ?></h3>

                                        <p><?= e($application['email']) ?></p>

                                    </div>

                                    <span class="admin-status <?= e($verificationStatus) ?>">

                                        <?= e(ucfirst($verificationStatus)) ?>

                                    </span>

                                </div>


                                <?php if (!$licenseValid): ?>

                                    <div class="vw-license-warning">

                                        <i class="bi bi-exclamation-triangle"></i>

                                        Invalid or expired driver's license

                                    </div>

                                <?php endif; ?>


                                <div class="vw-application-details">

                                    <div class="vw-detail">

                                        <span>Vehicle Type</span>

                                        <strong>

                                            <i class="bi <?= strtolower($application['submitted_vehicle_type']) === 'bus'
                                                ? 'bi-bus-front'
                                                : 'bi-truck-front' ?>"></i>

                                            <?= e($application['submitted_vehicle_type']) ?>

                                        </strong>

                                    </div>

                                    <div class="vw-detail">

                                        <span>Plate Number</span>

                                        <strong>

                                            <?= e($application['submitted_plate_number']) ?>

                                        </strong>

                                    </div>

                                    <div class="vw-detail">

                                        <span>Unit Number</span>

                                        <strong>

                                            <?= e($application['submitted_unit_number'] ?: 'N/A') ?>

                                        </strong>

                                    </div>

                                    <div class="vw-detail">

                                        <span>Operator / Company</span>

                                        <strong>

                                            <?= e($application['submitted_operator']) ?>

                                        </strong>

                                    </div>

                                    <div class="vw-detail">

                                        <span>Contact Number</span>

                                        <strong>

                                            <?= e($application['phone_number'] ?: 'Not provided') ?>

                                        </strong>

                                    </div>

                                    <div class="vw-detail">

                                        <span>Date Submitted</span>

                                        <strong>

                                            <?= e(date(
                                                'M d, Y',
                                                strtotime($application['submitted_at'])
                                            )) ?>

                                        </strong>

                                    </div>

                                </div>


                                <div class="vw-application-footer">

                                    <span>

                                        <i class="bi bi-clock-history"></i>

                                        <?= e(date(
                                            'h:i A',
                                            strtotime($application['submitted_at'])
                                        )) ?>

                                    </span>

                                    <a href="view_verification.php?id=<?= (int) $application['verification_id'] ?>"
                                       class="review-btn">

                                        <?= $verificationStatus === 'pending'
                                            ? 'Review Application'
                                            : 'View Application' ?>

                                        <i class="bi bi-arrow-right"></i>

                                    </a>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                    <div class="verification-table-footer">

                        Showing <?= number_format($totalResults) ?>

                        <?= $totalResults === 1
                            ? 'application'
                            : 'applications' ?>

                    </div>

                <?php endif; ?>

            </section>

        </main>

        <footer class="dashboard-footer">

            &copy; <?= date('Y') ?> SAKAYTA.
            All rights reserved.

        </footer>

    </div>

</div>

<script src="../assets/js/dashboard.js"></script>

<script src="../assets/js/verification_workspace.js"></script>

</body>

</html>
