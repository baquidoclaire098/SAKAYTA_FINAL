<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$pageTitle = 'Route Timetable';
$csrf = csrf_token();
$jsPath = __DIR__ . '/../assets/js/route-schedules.js';
$jsVersion = is_file($jsPath) ? filemtime($jsPath) : time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e($csrf) ?>">
<title>Route Timetable | SAKAYTA</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="../assets/css/dashboard.css"><link rel="stylesheet" href="../assets/css/admin_dashboard.css">
<style>
.rt-wrap{max-width:1200px;margin:auto}.rt-head{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin:24px 0}.rt-head h1{margin:0;color:#173b5e}.rt-head p{margin:6px 0;color:#64748b}.rt-card{background:#fff;border:1px solid #e5eaf0;border-radius:14px;padding:22px;margin-bottom:20px;box-shadow:0 4px 18px #142d3c0a}.rt-form{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:12px;align-items:end}.rt-form label{display:block;font-size:13px;font-weight:600;color:#34465a}.rt-form input,.rt-form select{display:block;width:100%;margin-top:7px;padding:11px;border:1px solid #d6dee8;border-radius:8px;background:#fff}.rt-btn{border:0;border-radius:8px;padding:11px 16px;background:#123b68;color:#fff;font-weight:600;cursor:pointer}.rt-btn.alt{background:#e9f0f7;color:#173b5e}.rt-table{width:100%;border-collapse:collapse}.rt-table th,.rt-table td{text-align:left;padding:13px 10px;border-bottom:1px solid #edf0f4;font-size:14px}.rt-table th{color:#64748b;font-size:12px;text-transform:uppercase}.rt-status{padding:5px 9px;border-radius:20px;font-size:12px;font-weight:700}.rt-on{background:#e7f7ee;color:#187044}.rt-off{background:#f1f3f5;color:#64748b}.rt-actions{display:flex;gap:7px;flex-wrap:wrap}.rt-note{color:#64748b;font-size:13px}.rt-msg{padding:12px 15px;border-radius:8px;margin:12px 0;display:none}.rt-msg.show{display:block}.rt-msg.ok{background:#e8f7ee;color:#176b3d}.rt-msg.err{background:#fff0f0;color:#a32626}@media(max-width:850px){.rt-form{grid-template-columns:1fr 1fr}.rt-form button{grid-column:1/-1}.rt-table-wrap{overflow-x:auto}}
</style>
</head>
<body>
<div class="dashboard-layout" id="dashboardLayout">
<?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>
<div class="main-wrapper">
<?php require __DIR__ . '/../includes/topbar.php'; ?>
<main class="main-content"><div class="rt-wrap">
<div class="rt-head"><div><h1>Route Timetable Management</h1><p>Manage recurring BUS and VAN departure times for each active route.</p></div><a class="rt-btn alt" href="trip.php" style="text-decoration:none"><i class="bi bi-arrow-left"></i> Back to Trips</a></div>
<div id="rtMessage" class="rt-msg" role="status"></div>
<section class="rt-card"><h3 style="margin-top:0">Add Departure Schedule</h3>
<form id="rtForm" class="rt-form">
<label>Route<select name="route_id" id="rtRoute" required><option value="">Loading routes...</option></select></label>
<label>Vehicle Category<select name="vehicle_category" required><option value="bus">BUS</option><option value="van">VAN</option></select></label>
<label>Departure Time<input type="time" name="departure_time" required></label>
<label>Travel Duration (minutes)<input type="number" name="travel_duration_minutes" min="1" max="1440" required></label>
<button class="rt-btn" type="submit"><i class="bi bi-plus-lg"></i> Add Schedule</button>
</form><p class="rt-note">Each route + vehicle category + departure time must be unique. These are recurring templates; this page does not create actual passenger trips.</p>
</section>
<section class="rt-card"><div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap"><h3 style="margin:0">Saved Timetable</h3><button type="button" class="rt-btn alt" id="rtRefresh"><i class="bi bi-arrow-clockwise"></i> Refresh</button></div>
<div class="rt-table-wrap"><table class="rt-table"><thead><tr><th>Route</th><th>Category</th><th>Departure</th><th>Duration</th><th>Status</th><th>Action</th></tr></thead><tbody id="rtRows"><tr><td colspan="6">Loading timetable...</td></tr></tbody></table></div></section>
</div></main></div></div>
<script src="../assets/js/route-schedules.js?v=<?= (int)$jsVersion ?>"></script>
</body></html>
