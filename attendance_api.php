<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (empty($_SESSION['member_app_id'])) {
    json_error('Please login to your Member App first.', 401);
}
verify_csrf();

$mId = (int)$_SESSION['member_app_id'];
$token = trim((string)($_POST['token'] ?? ''));
$lat = (float)($_POST['latitude'] ?? 0);
$lng = (float)($_POST['longitude'] ?? 0);

$qrDoc = $mongoDB->selectCollection('settings')->findOne(['_id' => 'permanent_office_qr']);
if (!$qrDoc || !hash_equals((string)($qrDoc['token'] ?? ''), $token)) {
    json_error('Invalid AR Library Office QR code.');
}

$cfg = $mongoDB->selectCollection('settings')->findOne(['_id' => 'library_config']) ?? [];
$libLat = (float)($cfg['attendance_latitude'] ?? $cfg['attendance_lat'] ?? 24.735323);
$libLng = (float)($cfg['attendance_longitude'] ?? $cfg['attendance_lng'] ?? 81.409182);
$maxRadius = (float)($cfg['attendance_radius_meters'] ?? $cfg['attendance_radius_m'] ?? 100);

if ($lat != 0.0 && $lng != 0.0 && $maxRadius > 0) {
    $earthRadius = 6371000;
    $dLat = deg2rad($lat - $libLat);
    $dLng = deg2rad($lng - $libLng);
    $a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($libLat)) * cos(deg2rad($lat)) * sin($dLng / 2) * sin($dLng / 2);
    $distance = $earthRadius * (2 * atan2(sqrt($a), sqrt(1 - $a)));

    if ($distance > $maxRadius) {
        json_error('You are ' . round($distance) . 'm away from AR Library. Please scan inside the library.');
    }
}

$member = $mongoDB->selectCollection('members')->findOne(['id' => $mId]);
if (!$member) json_error('Member record not found.');

$today = date('Y-m-d');
$attCol = $mongoDB->selectCollection('attendance');
$existing = $attCol->findOne(['member_db_id' => $mId, 'attendance_date' => $today]);
$nowIso = date('c');
$nowTime = date('h:i A');

if (!$existing || empty($existing['check_in'])) {
    $attCol->insertOne([
        'id' => DatabaseManager::nextSequence('attendance'),
        'member_db_id' => $mId,
        'member_id' => (string)($member['member_id'] ?? ''),
        'member_name' => (string)($member['name'] ?? ''),
        'attendance_date' => $today,
        'check_in' => $nowIso,
        'check_out' => null,
        'check_in_time' => $nowTime,
        'check_out_time' => '',
        'status' => 'Open',
        'remarks' => 'QR Scan',
    ]);
    json_response(['success' => true, 'message' => 'Checked In at ' . $nowTime . '!']);
} elseif (empty($existing['check_out'])) {
    $attCol->updateOne(
        ['id' => (int)$existing['id']],
        ['$set' => ['check_out' => $nowIso, 'check_out_time' => $nowTime, 'status' => 'Closed']]
    );
    json_response(['success' => true, 'message' => 'Checked Out at ' . $nowTime . '!']);
} else {
    json_error('Today attendance is already completed.');
}
