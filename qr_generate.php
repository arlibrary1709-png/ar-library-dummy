<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_permission('attendance_qr');

$setCol = $mongoDB->selectCollection('settings');
$qrDoc = $setCol->findOne(['_id' => 'permanent_office_qr']);

if (!$qrDoc || empty($qrDoc['token']) || isset($_GET['regenerate'])) {
    $token = 'permanent.' . bin2hex(random_bytes(16));
    $setCol->updateOne(
        ['_id' => 'permanent_office_qr'],
        ['$set' => ['token' => $token, 'updated_at' => date('Y-m-d H:i:s')]],
        ['upsert' => true]
    );
} else {
    $token = (string)$qrDoc['token'];
}

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scanUrl = $protocol . '://' . $host . '/member_app.php?qr=' . $token;

json_response([
    'success' => true,
    'token' => $token,
    'scan_url' => $scanUrl,
]);
