<?php
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function scheduleResponse(int $status, string $message, array $data = []): void {
    http_response_code($status);
    echo json_encode(['success' => $status < 400, 'message' => $message, 'data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {
    restore_remembered_login();
    $user = current_user();
    if (!$user) scheduleResponse(401, 'Please log in first.');

    $pdo = db();
    $check = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'admin' AND account_status = 'active' LIMIT 1");
    $check->execute([(int)$user['user_id']]);
    if (!$check->fetch()) scheduleResponse(403, 'Administrator access required.');

    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        $rows = $pdo->query("SELECT t.template_id, t.route_id, t.vehicle_category, t.departure_time, t.travel_duration_minutes, t.is_active, r.route_name, o.destination_name AS origin_name, d.destination_name AS destination_name FROM route_schedule_templates t JOIN routes r ON r.route_id = t.route_id JOIN destinations o ON o.destination_id = r.origin_id JOIN destinations d ON d.destination_id = r.destination_id ORDER BY r.route_name, t.vehicle_category, t.departure_time")->fetchAll(PDO::FETCH_ASSOC);
        $routes = $pdo->query("SELECT route_id, route_name, estimated_duration_minutes FROM routes WHERE route_status = 'active' ORDER BY route_name")->fetchAll(PDO::FETCH_ASSOC);
        scheduleResponse(200, 'Timetable loaded.', ['templates' => $rows, 'routes' => $routes]);
    }

    if (!in_array($method, ['POST', 'PATCH'], true)) scheduleResponse(405, 'Method not allowed.');

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) scheduleResponse(400, 'Invalid request data.');
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['csrf_token'] ?? null);
    if (!verify_csrf($token)) scheduleResponse(419, 'Your session token expired. Refresh the page and try again.');

    if ($method === 'POST') {
        $routeId = filter_var($payload['route_id'] ?? null, FILTER_VALIDATE_INT);
        $category = strtolower(trim((string)($payload['vehicle_category'] ?? '')));
        $time = trim((string)($payload['departure_time'] ?? ''));
        $duration = filter_var($payload['travel_duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        if (!$routeId || !in_array($category, ['bus', 'van'], true) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || !$duration || $duration < 1 || $duration > 1440) {
            scheduleResponse(422, 'Please provide a valid route, vehicle category, departure time and travel duration.');
        }
        $route = $pdo->prepare("SELECT route_id FROM routes WHERE route_id = ? AND route_status = 'active'");
        $route->execute([$routeId]);
        if (!$route->fetch()) scheduleResponse(422, 'Selected route is not active.');
        $stmt = $pdo->prepare("INSERT INTO route_schedule_templates (route_id, vehicle_category, departure_time, travel_duration_minutes, is_active) VALUES (?, ?, ?, ?, 1)");
        try { $stmt->execute([$routeId, $category, $time . ':00', $duration]); }
        catch (PDOException $e) { if ((string)$e->getCode() === '23000') scheduleResponse(409, 'A schedule already exists for this route, vehicle category and departure time.'); throw $e; }
        scheduleResponse(201, 'Timetable schedule added.', ['template_id' => (int)$pdo->lastInsertId()]);
    }

    $templateId = filter_var($payload['template_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$templateId) scheduleResponse(422, 'Invalid schedule ID.');
    $action = (string)($payload['action'] ?? '');
    if ($action === 'toggle') {
        $stmt = $pdo->prepare("UPDATE route_schedule_templates SET is_active = IF(is_active = 1, 0, 1) WHERE template_id = ?");
        $stmt->execute([$templateId]);
        if (!$stmt->rowCount()) scheduleResponse(404, 'Schedule not found or unchanged.');
        scheduleResponse(200, 'Schedule status updated.');
    }
    if ($action === 'update') {
        $time = trim((string)($payload['departure_time'] ?? ''));
        $duration = filter_var($payload['travel_duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || !$duration || $duration < 1 || $duration > 1440) scheduleResponse(422, 'Enter a valid time and duration.');
        $stmt = $pdo->prepare("UPDATE route_schedule_templates SET departure_time = ?, travel_duration_minutes = ? WHERE template_id = ?");
        try { $stmt->execute([$time . ':00', $duration, $templateId]); }
        catch (PDOException $e) { if ((string)$e->getCode() === '23000') scheduleResponse(409, 'That departure time already exists for this route and vehicle category.'); throw $e; }
        scheduleResponse(200, 'Schedule updated.');
    }
    scheduleResponse(422, 'Unknown schedule action.');
} catch (Throwable $e) {
    error_log('Route schedule API: ' . $e->getMessage());
    scheduleResponse(500, 'Unable to process timetable request. Check the server error log.');
}
