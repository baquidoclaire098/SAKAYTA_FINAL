
<?php

require_once __DIR__ . '/../includes/functions.php';

require_role('admin');

date_default_timezone_set('Asia/Manila');

$pdo = db();

$message = '';
$error = '';

$created = 0;
$skipped = 0;
$skipReasons = [];


// =====================================================
// HELPER: RECORD SKIPPED REASON
// =====================================================

function addSkipReason(&$skipReasons, $reason)
{
    if (!isset($skipReasons[$reason])) {
        $skipReasons[$reason] = 0;
    }

    $skipReasons[$reason]++;
}


// =====================================================
// HELPER: HAVERSINE DISTANCE
// =====================================================

function calculateDistance($lat1, $lon1, $lat2, $lon2)
{
    $earthRadius = 6371;

    $lat1 = deg2rad((float) $lat1);
    $lon1 = deg2rad((float) $lon1);
    $lat2 = deg2rad((float) $lat2);
    $lon2 = deg2rad((float) $lon2);

    $latDiff = $lat2 - $lat1;
    $lonDiff = $lon2 - $lon1;

    $a = sin($latDiff / 2) ** 2
        + cos($lat1) * cos($lat2)
        * sin($lonDiff / 2) ** 2;

    return 2 * $earthRadius * asin(sqrt($a));
}


// =====================================================
// HELPER: FIND TERMINAL
// =====================================================

function findTerminal(PDO $pdo, $destinationId, $vehicleCategory, $preferredTerminalId = null)
{
    $category = strtolower($vehicleCategory);

    if ($preferredTerminalId) {

        $stmt = $pdo->prepare("
            SELECT terminal_id
            FROM terminals
            WHERE terminal_id = ?
              AND is_active = 1
              AND LOWER(terminal_type) IN (?, 'both')
            LIMIT 1
        ");

        $stmt->execute([
            $preferredTerminalId,
            $category
        ]);

        $terminalId = $stmt->fetchColumn();

        if ($terminalId) {
            return (int) $terminalId;
        }
    }

    $stmt = $pdo->prepare("
        SELECT terminal_id
        FROM terminals
        WHERE destination_id = ?
          AND is_active = 1
          AND LOWER(terminal_type) IN (?, 'both')
        ORDER BY terminal_id ASC
        LIMIT 1
    ");

    $stmt->execute([
        $destinationId,
        $category
    ]);

    $terminalId = $stmt->fetchColumn();

    return $terminalId ? (int) $terminalId : null;
}


// =====================================================
// HELPER: CHECK VEHICLE / DRIVER SCHEDULE CONFLICT
// =====================================================

function hasScheduleConflict(
    PDO $pdo,
    $vehicleId,
    $driverId,
    $departureDateTime,
    $arrivalDateTime
) {

    $stmt = $pdo->prepare("
        SELECT trip_id
        FROM trips
        WHERE trip_status <> 'cancelled'
          AND (
                vehicle_id = ?
                OR driver_id = ?
          )
          AND TIMESTAMP(departure_date, departure_time) < ?
          AND COALESCE(
                estimated_arrival,
                TIMESTAMP(departure_date, departure_time)
          ) > ?
        LIMIT 1
    ");

    $stmt->execute([
        $vehicleId,
        $driverId,
        $arrivalDateTime,
        $departureDateTime
    ]);

    return (bool) $stmt->fetchColumn();
}


// =====================================================
// HELPER: GET APPROVED VEHICLE AND DRIVER PAIRS
// =====================================================

function getAvailablePairs(PDO $pdo, $vehicleCategory)
{
    $stmt = $pdo->prepare("
        SELECT
            v.vehicle_id,
            v.seating_capacity,
            d.driver_id

        FROM vehicles v

        INNER JOIN vehicle_types vt
            ON vt.type_id = v.type_id

        INNER JOIN driver_vehicle_verifications dvv
            ON dvv.vehicle_id = v.vehicle_id

        INNER JOIN drivers d
            ON d.driver_id = dvv.driver_id

        WHERE LOWER(vt.type_name) = LOWER(?)

          AND LOWER(dvv.submitted_vehicle_type) = LOWER(?)

          AND v.vehicle_status = 'available'

          AND d.availability_status = 'available'

          AND dvv.verification_status = 'approved'

          AND dvv.vehicle_id IS NOT NULL

        GROUP BY
            v.vehicle_id,
            v.seating_capacity,
            d.driver_id

        ORDER BY
            v.vehicle_id ASC,
            d.driver_id ASC
    ");

    $stmt->execute([
        $vehicleCategory,
        $vehicleCategory
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// =====================================================
// GENERATE TRIPS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $pdo->beginTransaction();

        // -------------------------------------------------
        // GET ACTIVE TIMETABLE TEMPLATES
        // -------------------------------------------------

        $templateStmt = $pdo->query("
            SELECT
                t.template_id,
                t.route_id,
                t.vehicle_category,
                t.departure_time,
                t.travel_duration_minutes,
                r.origin_id,
                r.destination_id

            FROM route_schedule_templates t

            INNER JOIN routes r
                ON r.route_id = t.route_id

            WHERE t.is_active = 1

            ORDER BY
                t.route_id ASC,
                t.departure_time ASC,
                t.vehicle_category ASC
        ");

        $templates = $templateStmt->fetchAll(PDO::FETCH_ASSOC);


        if (!$templates) {
            throw new Exception(
                'No active timetable templates found.'
            );
        }


        // -------------------------------------------------
        // CACHE VEHICLE / DRIVER PAIRS
        // -------------------------------------------------

        $pairCache = [];

        foreach (['Bus', 'Van'] as $category) {

            $pairCache[strtolower($category)] =
                getAvailablePairs($pdo, $category);
        }


        // -------------------------------------------------
        // CACHE ROUTE FARES
        // -------------------------------------------------

        $fareCache = [];


        // -------------------------------------------------
        // CACHE ROUTE STOPS
        // -------------------------------------------------

        $stopCache = [];


        // -------------------------------------------------
        // PREPARE INSERT STATEMENTS
        // -------------------------------------------------

        $insertTrip = $pdo->prepare("
            INSERT INTO trips (
                route_id,
                departure_terminal_id,
                destination_terminal_id,
                vehicle_id,
                driver_id,
                departure_date,
                departure_time,
                estimated_arrival,
                fare,
                total_seats,
                walk_in_passengers,
                trip_status
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'scheduled'
            )
        ");


        $insertStopTime = $pdo->prepare("
            INSERT INTO trip_stop_times (
                trip_id,
                stop_id,
                stop_order,
                arrival_datetime,
                departure_datetime
            ) VALUES (?, ?, ?, ?, ?)
        ");


        // -------------------------------------------------
        // GENERATE FOR THE NEXT 7 DAYS
        // -------------------------------------------------

        $today = new DateTime('today');

        for ($day = 0; $day < 7; $day++) {

            $travelDate = clone $today;
            $travelDate->modify("+{$day} days");

            $departureDate = $travelDate->format('Y-m-d');


            foreach ($templates as $template) {

                $routeId = (int) $template['route_id'];

                $category = trim($template['vehicle_category']);

                $categoryKey = strtolower($category);

                $departureTime = $template['departure_time'];

                $duration = (int) $template['travel_duration_minutes'];

                $originId = (int) $template['origin_id'];

                $destinationId = (int) $template['destination_id'];


                // -------------------------------------------------
                // VALIDATE VEHICLE CATEGORY
                // -------------------------------------------------

                if (!in_array($categoryKey, ['bus', 'van'], true)) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'Invalid vehicle category'
                    );

                    continue;
                }


                // -------------------------------------------------
                // CHECK DEPARTURE TIME
                // -------------------------------------------------

                $departureDateTime = new DateTime(
                    $departureDate . ' ' . $departureTime
                );

                if ($departureDateTime <= new DateTime()) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'Departure time already passed'
                    );

                    continue;
                }


                // -------------------------------------------------
                // GET EXISTING ROUTE FARE
                // -------------------------------------------------

                if (!array_key_exists($routeId, $fareCache)) {

                    $fareStmt = $pdo->prepare("
                        SELECT fare
                        FROM trips
                        WHERE route_id = ?
                          AND fare > 0
                        ORDER BY created_at DESC
                        LIMIT 1
                    ");

                    $fareStmt->execute([$routeId]);

                    $fare = $fareStmt->fetchColumn();

                    $fareCache[$routeId] =
                        ($fare !== false) ? (float) $fare : null;
                }

                $fare = $fareCache[$routeId];

                if ($fare === null || $fare <= 0) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'Route has no existing fare'
                    );

                    continue;
                }


                // -------------------------------------------------
                // GET ROUTE STOPS
                // -------------------------------------------------

                if (!array_key_exists($routeId, $stopCache)) {

                    $stopStmt = $pdo->prepare("
                        SELECT
                            stop_id,
                            terminal_id,
                            stop_name,
                            latitude,
                            longitude,
                            stop_order

                        FROM route_stops

                        WHERE route_id = ?

                        ORDER BY stop_order ASC
                    ");

                    $stopStmt->execute([$routeId]);

                    $stopCache[$routeId] =
                        $stopStmt->fetchAll(PDO::FETCH_ASSOC);
                }

                $stops = $stopCache[$routeId];

                if (count($stops) < 2) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'Route has incomplete stops'
                    );

                    continue;
                }


                // -------------------------------------------------
                // GET DEPARTURE AND DESTINATION TERMINALS
                // -------------------------------------------------

                $firstStop = $stops[0];

                $lastStop = $stops[count($stops) - 1];


                $departureTerminalId = findTerminal(
                    $pdo,
                    $originId,
                    $category,
                    $firstStop['terminal_id']
                );


                $destinationTerminalId = findTerminal(
                    $pdo,
                    $destinationId,
                    $category,
                    $lastStop['terminal_id']
                );


                if (!$departureTerminalId || !$destinationTerminalId) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'Missing active terminal'
                    );

                    continue;
                }


                // -------------------------------------------------
                // CALCULATE ARRIVAL TIME
                // -------------------------------------------------

                if ($duration <= 0) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'Invalid travel duration'
                    );

                    continue;
                }


                $arrivalDateTime = clone $departureDateTime;

                $arrivalDateTime->modify("+{$duration} minutes");


                $departureString = $departureDateTime->format(
                    'Y-m-d H:i:s'
                );

                $arrivalString = $arrivalDateTime->format(
                    'Y-m-d H:i:s'
                );


                // -------------------------------------------------
                // GET VEHICLE / DRIVER PAIRS FOR CATEGORY
                // -------------------------------------------------

                $pairs = $pairCache[$categoryKey];

                if (!$pairs) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        "No approved available {$category} vehicle/driver"
                    );

                    continue;
                }


                // -------------------------------------------------
                // SELECT A NON-CONFLICTING VEHICLE AND DRIVER
                // -------------------------------------------------

                $selectedPair = null;

                foreach ($pairs as $pair) {

                    $vehicleId = (int) $pair['vehicle_id'];

                    $driverId = (int) $pair['driver_id'];


                    // Prevent duplicate trip for same vehicle slot.

                    $duplicateStmt = $pdo->prepare("
                        SELECT trip_id
                        FROM trips
                        WHERE route_id = ?
                          AND departure_date = ?
                          AND departure_time = ?
                          AND vehicle_id = ?
                          AND trip_status <> 'cancelled'
                        LIMIT 1
                    ");

                    $duplicateStmt->execute([
                        $routeId,
                        $departureDate,
                        $departureTime,
                        $vehicleId
                    ]);

                    if ($duplicateStmt->fetchColumn()) {
                        continue;
                    }


                    // Prevent overlapping vehicle/driver schedules.

                    if (hasScheduleConflict(
                        $pdo,
                        $vehicleId,
                        $driverId,
                        $departureString,
                        $arrivalString
                    )) {
                        continue;
                    }


                    $selectedPair = $pair;

                    break;
                }


                if (!$selectedPair) {

                    $skipped++;

                    addSkipReason(
                        $skipReasons,
                        'No non-conflicting vehicle/driver available'
                    );

                    continue;
                }


                // -------------------------------------------------
                // INSERT ACTUAL TRIP
                // -------------------------------------------------

                $insertTrip->execute([

                    $routeId,

                    $departureTerminalId,

                    $destinationTerminalId,

                    (int) $selectedPair['vehicle_id'],

                    (int) $selectedPair['driver_id'],

                    $departureDate,

                    $departureTime,

                    $arrivalString,

                    $fare,

                    (int) $selectedPair['seating_capacity']

                ]);


                $tripId = (int) $pdo->lastInsertId();


                // -------------------------------------------------
                // INSERT TRIP STOP TIMES
                // -------------------------------------------------

                $distances = [];

                $totalDistance = 0;

                for ($i = 1; $i < count($stops); $i++) {

                    $distance = calculateDistance(
                        $stops[$i - 1]['latitude'],
                        $stops[$i - 1]['longitude'],
                        $stops[$i]['latitude'],
                        $stops[$i]['longitude']
                    );

                    $distances[] = $distance;

                    $totalDistance += $distance;
                }


                $elapsedDistance = 0;

                $stopCount = count($stops);


                foreach ($stops as $index => $stop) {

                    if ($index > 0) {
                        $elapsedDistance += $distances[$index - 1];
                    }


                    if ($index === 0) {

                        $stopArrival = clone $departureDateTime;

                    } elseif ($index === $stopCount - 1) {

                        $stopArrival = clone $arrivalDateTime;

                    } else {

                        if ($totalDistance > 0) {

                            $ratio = $elapsedDistance / $totalDistance;

                        } else {

                            $ratio = $index / ($stopCount - 1);
                        }


                        $minutes = (int) round(
                            $duration * $ratio
                        );

                        $stopArrival = clone $departureDateTime;

                        $stopArrival->modify(
                            "+{$minutes} minutes"
                        );
                    }


                    $stopArrivalString = $stopArrival->format(
                        'Y-m-d H:i:s'
                    );


                    // Final stop has no departure datetime.

                    $stopDepartureString = (
                        $index === $stopCount - 1
                    )
                        ? null
                        : $stopArrivalString;


                    $insertStopTime->execute([

                        $tripId,

                        (int) $stop['stop_id'],

                        (int) $stop['stop_order'],

                        $stopArrivalString,

                        $stopDepartureString

                    ]);
                }


                $created++;
            }
        }


        // -------------------------------------------------
        // COMMIT
        // -------------------------------------------------

        $pdo->commit();


        $message = $created .
            ' trips generated successfully. ' .
            $skipped .
            ' skipped.';


    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}


// =====================================================
// GET TEMPLATE COUNTS FOR DISPLAY
// =====================================================

$busCount = 0;
$vanCount = 0;
$totalTemplates = 0;

try {

    $countStmt = $pdo->query("
        SELECT
            LOWER(vehicle_category) AS category,
            COUNT(*) AS total

        FROM route_schedule_templates

        WHERE is_active = 1

        GROUP BY LOWER(vehicle_category)
    ");

    foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if ($row['category'] === 'bus') {
            $busCount = (int) $row['total'];
        }

        if ($row['category'] === 'van') {
            $vanCount = (int) $row['total'];
        }
    }

    $totalTemplates = $busCount + $vanCount;

} catch (Throwable $e) {
    // Keep page accessible if template count query fails.
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Generate Trips | SAKAYTA</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f4f6fa;
            font-family: Arial, sans-serif;
            color: #202938;
        }

        .container {
            max-width: 950px;
            margin: 0 auto;
        }

        .header {
            margin-bottom: 25px;
        }

        .header h1 {
            margin: 0 0 8px;
            font-size: 27px;
        }

        .header p {
            margin: 0;
            color: #667085;
        }

        .card {
            background: #fff;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid #e6eaf0;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat {
            background: #f8fafc;
            border: 1px solid #e6eaf0;
            padding: 20px;
            border-radius: 10px;
        }

        .stat h2 {
            margin: 0 0 8px;
            font-size: 28px;
        }

        .stat p {
            margin: 0;
            color: #667085;
            font-size: 14px;
        }

        .notice {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            padding: 15px;
            border-radius: 9px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .success {
            background: #ecfdf3;
            color: #027a48;
            border: 1px solid #abefc6;
            padding: 15px;
            border-radius: 9px;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .error {
            background: #fef3f2;
            color: #b42318;
            border: 1px solid #fecdca;
            padding: 15px;
            border-radius: 9px;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .button {
            display: inline-block;
            border: 0;
            border-radius: 8px;
            padding: 13px 20px;
            background: #14532d;
            color: white;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            text-decoration: none;
        }

        .button:hover {
            background: #166534;
        }

        .secondary {
            background: #475467;
        }

        .secondary:hover {
            background: #344054;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 20px;
        }

        .reasons {
            margin-top: 15px;
            padding-left: 20px;
            line-height: 1.8;
        }

        @media (max-width: 650px) {

            body {
                padding: 15px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

        }

    </style>

</head>

<body>

<div class="container">

    <div class="header">

        <h1>Generate Trips</h1>

        <p>
            Generate actual passenger trips using the active route timetable.
        </p>

    </div>


    <?php if ($message): ?>

        <div class="success">

            <strong>Generation completed!</strong><br>

            <?= htmlspecialchars($message) ?>


            <?php if ($skipReasons): ?>

                <ul class="reasons">

                    <?php foreach ($skipReasons as $reason => $count): ?>

                        <li>
                            <?= htmlspecialchars($reason) ?>:
                            <?= (int) $count ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="error">

            <strong>Generation failed:</strong><br>

            <?= htmlspecialchars($error) ?>

        </div>

    <?php endif; ?>


    <div class="stats">

        <div class="stat">

            <h2><?= $busCount ?></h2>

            <p>Active Bus Templates</p>

        </div>


        <div class="stat">

            <h2><?= $vanCount ?></h2>

            <p>Active Van Templates</p>

        </div>


        <div class="stat">

            <h2><?= $totalTemplates ?></h2>

            <p>Total Daily Templates</p>

        </div>

    </div>


    <div class="card">

        <h2>Trip Generation</h2>

        <div class="notice">

            <strong>Important:</strong>

            This will generate actual trips for the next 7 days
            using the active timetable templates.

            <br><br>

            Each Bus and Van timetable entry is treated as a separate trip,
            even when their departure times are identical.

            <br><br>

            Maximum expected: <strong>336 trips</strong>
            (48 daily templates × 7 days), provided that approved,
            available vehicles, drivers, terminals, and route fares exist.

        </div>


        <form method="POST"
              onsubmit="return confirm('Generate trips for the next 7 days? Existing non-cancelled trips will not be duplicated.');">

            <button type="submit" class="button">

                Generate Trips

            </button>

        </form>


        <div class="actions">

            <a href="trip.php" class="button secondary">

                Back to Trip Management

            </a>

        </div>

    </div>

</div>

</body>
</html>
