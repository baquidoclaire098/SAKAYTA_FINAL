
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');


// ==========================================
// JSON RESPONSE
// ==========================================

function jsonResponse(
    int $status,
    bool $success,
    string $message,
    array $data = []
): void {

    http_response_code($status);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}


// ==========================================
// CHECK NOTIFICATION ACCOUNT ACCESS
// ==========================================

function canAccessNotifications(array $account): bool
{
    $role = $account['role'] ?? '';
    $status = $account['account_status'] ?? '';

    if (!in_array(
        $role,
        ['passenger', 'driver', 'admin'],
        true
    )) {
        return false;
    }

    if ($role === 'passenger' || $role === 'admin') {
        return $status === 'active';
    }

    return in_array(
        $status,
        ['pending', 'active'],
        true
    );
}


// ==========================================
// GET NOTIFICATION COUNTS
// ==========================================

function getNotificationCounts(
    PDO $pdo,
    int $userId
): array {

    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,

            COALESCE(
                SUM(
                    CASE
                        WHEN is_read = 0 THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS unread,

            COALESCE(
                SUM(
                    CASE
                        WHEN is_read = 1 THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS `read`

        FROM notifications
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    $counts = $stmt->fetch(PDO::FETCH_ASSOC);

    return [
        'total' => (int) $counts['total'],
        'unread' => (int) $counts['unread'],
        'read' => (int) $counts['read']
    ];
}


// ==========================================
// GET SIDEBAR MENU COUNTS
// ==========================================

function getSidebarMenuCounts(
    PDO $pdo,
    array $account,
    int $userId
): array {

    $role = $account['role'] ?? '';

    $counts = [
        'unread' => get_unread_notification_count($userId),
        'driver_verification' => 0,
        'pickup_requests' => 0
    ];


    // ======================================
    // ADMIN SIDEBAR COUNTS
    // ======================================

    if ($role === 'admin') {

        // PENDING DRIVER VERIFICATIONS

        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM driver_vehicle_verifications
            WHERE verification_status = 'pending'
        ");

        $counts['driver_verification'] =
            (int) $stmt->fetchColumn();


        // ALL PENDING PICKUP REQUESTS

        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM pickup_requests
            WHERE request_status = 'pending'
        ");

        $counts['pickup_requests'] =
            (int) $stmt->fetchColumn();

    }


    // ======================================
    // DRIVER SIDEBAR COUNTS
    // ======================================

    elseif ($role === 'driver') {

        // GET DRIVER ID

        $stmt = $pdo->prepare("
            SELECT driver_id
            FROM drivers
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$userId]);

        $driverId = $stmt->fetchColumn();


        if ($driverId !== false) {

            // PENDING REQUESTS ASSIGNED TO DRIVER'S TRIPS

            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM pickup_requests pr

                INNER JOIN trips t
                    ON t.trip_id = pr.trip_id

                WHERE t.driver_id = ?
                  AND pr.request_status = 'pending'
            ");

            $stmt->execute([(int) $driverId]);

            $counts['pickup_requests'] =
                (int) $stmt->fetchColumn();

        }

    }


    // ======================================
    // PASSENGER SIDEBAR COUNTS
    // ======================================

    elseif ($role === 'passenger') {

        // GET PASSENGER ID

        $stmt = $pdo->prepare("
            SELECT passenger_id
            FROM passengers
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$userId]);

        $passengerId = $stmt->fetchColumn();


        if ($passengerId !== false) {

            // PASSENGER'S OWN PENDING REQUESTS

            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM pickup_requests

                WHERE passenger_id = ?
                  AND request_status = 'pending'
            ");

            $stmt->execute([(int) $passengerId]);

            $counts['pickup_requests'] =
                (int) $stmt->fetchColumn();

        }

    }


    return $counts;
}


// ==========================================
// MAIN API PROCESS
// ==========================================

$pdo = null;

try {

    // ======================================
    // AUTHENTICATION
    // ======================================

    restore_remembered_login();

    $user = current_user();

    if (!$user) {

        jsonResponse(
            401,
            false,
            'Authentication required.'
        );

    }

    $pdo = db();

    $userId = (int) $user['user_id'];


    // ======================================
    // VERIFY ACCOUNT STATUS AND ROLE
    // ======================================

    $stmt = $pdo->prepare("
        SELECT
            user_id,
            role,
            account_status

        FROM users

        WHERE user_id = ?

        LIMIT 1
    ");

    $stmt->execute([$userId]);

    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$account ||
        !canAccessNotifications($account)
    ) {

        jsonResponse(
            403,
            false,
            'Your account is not authorized to access notifications.'
        );

    }


    // ======================================
    // REQUEST METHOD
    // ======================================

    $method = $_SERVER['REQUEST_METHOD'];


    // ==========================================
    // GET - RETRIEVE NOTIFICATIONS
    // ==========================================

    if ($method === 'GET') {

        // ==================================
        // SIDEBAR COUNTS
        // ==================================

        if (($_GET['counts_only'] ?? '') === '1') {

            $counts = getSidebarMenuCounts(
                $pdo,
                $account,
                $userId
            );

            jsonResponse(
                200,
                true,
                'Sidebar counts retrieved successfully.',
                [
                    'counts' => $counts
                ]
            );

        }


        // ==================================
        // NOTIFICATION STATUS FILTER
        // ==================================

        $filter = $_GET['status'] ?? 'all';

        $allowedFilters = [
            'all',
            'unread',
            'read'
        ];

        if (
            !is_string($filter) ||
            !in_array($filter, $allowedFilters, true)
        ) {

            jsonResponse(
                400,
                false,
                'Invalid notification status filter.'
            );

        }


        // ==================================
        // BUILD NOTIFICATION QUERY
        // ==================================

        $sql = "
            SELECT
                notification_id,
                title,
                message,
                notification_type,
                is_read,
                created_at

            FROM notifications

            WHERE user_id = ?
        ";

        if ($filter === 'unread') {

            $sql .= " AND is_read = 0";

        } elseif ($filter === 'read') {

            $sql .= " AND is_read = 1";

        }


        // ==================================
        // ORDER NOTIFICATIONS
        // ==================================

        $sql .= "
            ORDER BY
                created_at DESC,
                notification_id DESC
        ";


        // ==================================
        // EXECUTE QUERY
        // ==================================

        $stmt = $pdo->prepare($sql);

        $stmt->execute([$userId]);

        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);


        // ==================================
        // GET NOTIFICATION COUNTS
        // ==================================

        $counts = getNotificationCounts(
            $pdo,
            $userId
        );


        jsonResponse(
            200,
            true,
            'Notifications retrieved successfully.',
            [
                'notifications' => $notifications,
                'counts' => $counts
            ]
        );

    }


    // ==========================================
    // PATCH - UPDATE NOTIFICATION STATUS
    // ==========================================

    if ($method === 'PATCH') {

        // ==================================
        // READ JSON REQUEST
        // ==================================

        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($input)) {

            jsonResponse(
                400,
                false,
                'Invalid request data.'
            );

        }


        // ==================================
        // CSRF PROTECTION
        // ==================================

        $csrfToken = $input['csrf_token'] ?? '';

        if (
            !is_string($csrfToken) ||
            !verify_csrf($csrfToken)
        ) {

            jsonResponse(
                403,
                false,
                'Invalid security token. Refresh the page.'
            );

        }


        // ==================================
        // VALIDATE REQUEST ACTION
        // ==================================

        $action = $input['action'] ?? '';

        $allowedActions = [
            'mark_read',
            'mark_all_read'
        ];

        if (
            !is_string($action) ||
            !in_array($action, $allowedActions, true)
        ) {

            jsonResponse(
                400,
                false,
                'Invalid notification action.'
            );

        }

        $notificationId = null;

        $updatedCount = 0;


        // ==================================
        // START TRANSACTION
        // ==================================

        $pdo->beginTransaction();


        // ==================================
        // LOCK AND RECHECK USER ACCOUNT
        // ==================================

        $stmt = $pdo->prepare("
            SELECT
                user_id,
                role,
                account_status

            FROM users

            WHERE user_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$userId]);

        $lockedAccount = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$lockedAccount ||
            !canAccessNotifications($lockedAccount)
        ) {

            $pdo->rollBack();

            jsonResponse(
                403,
                false,
                'Your account is no longer authorized.'
            );

        }


        // ==================================
        // MARK ONE NOTIFICATION AS READ
        // ==================================

        if ($action === 'mark_read') {

            $notificationId = filter_var(
                $input['notification_id'] ?? null,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1
                    ]
                ]
            );

            if ($notificationId === false) {

                $pdo->rollBack();

                jsonResponse(
                    400,
                    false,
                    'Invalid notification ID.'
                );

            }


            // VERIFY NOTIFICATION OWNERSHIP

            $stmt = $pdo->prepare("
                SELECT
                    notification_id,
                    is_read

                FROM notifications

                WHERE notification_id = ?
                  AND user_id = ?

                FOR UPDATE
            ");

            $stmt->execute([
                $notificationId,
                $userId
            ]);

            $notification = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$notification) {

                $pdo->rollBack();

                jsonResponse(
                    404,
                    false,
                    'Notification not found.'
                );

            }


            // UPDATE NOTIFICATION STATUS

            $stmt = $pdo->prepare("
                UPDATE notifications

                SET is_read = 1

                WHERE notification_id = ?
                  AND user_id = ?
                  AND is_read = 0
            ");

            $stmt->execute([
                $notificationId,
                $userId
            ]);

            $updatedCount = $stmt->rowCount();

            $message = 'Notification marked as read.';

        }


        // ==================================
        // MARK ALL NOTIFICATIONS AS READ
        // ==================================

        else {

            $stmt = $pdo->prepare("
                UPDATE notifications

                SET is_read = 1

                WHERE user_id = ?
                  AND is_read = 0
            ");

            $stmt->execute([$userId]);

            $updatedCount = $stmt->rowCount();

            $message = 'All notifications marked as read.';

        }


        // ==================================
        // GET UPDATED COUNTS
        // ==================================

        $counts = getNotificationCounts(
            $pdo,
            $userId
        );


        // ==================================
        // COMMIT TRANSACTION
        // ==================================

        $pdo->commit();


        // ==================================
        // SUCCESS RESPONSE
        // ==================================

        jsonResponse(
            200,
            true,
            $message,
            [
                'action' => $action,
                'notification_id' => $notificationId,
                'updated_count' => $updatedCount,
                'counts' => $counts
            ]
        );

    }


    // ==========================================
    // UNSUPPORTED REQUEST METHOD
    // ==========================================

    header('Allow: GET, PATCH');

    jsonResponse(
        405,
        false,
        'Request method not allowed.'
    );


} catch (Throwable $e) {

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    error_log(
        'Notifications API Error: ' .
        $e->getMessage()
    );

    jsonResponse(
        500,
        false,
        'Unable to process notifications. Please try again.'
    );

}
