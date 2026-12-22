<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (strtolower((string)($_SESSION['staff_role'] ?? '')) !== 'admin') {
    json_error('Admin access required for restore.', 403);
}
verify_csrf();

if (empty($_FILES['backup_file']['tmp_name'])) {
    json_error('Please select a valid backup file.');
}

$raw = file_get_contents($_FILES['backup_file']['tmp_name']);
$data = json_decode((string)$raw, true);

if (!is_array($data) || empty($data['collections']) || !is_array($data['collections'])) {
    json_error('Invalid backup file format. Please upload an AR Library JSON backup file.');
}

foreach ($data['collections'] as $colName => $rows) {
    if (!is_array($rows)) continue;
    $col = $mongoDB->selectCollection((string)$colName);
    $col->deleteMany([]);
    if (count($rows) > 0) {
        $col->insertMany(array_values($rows));
    }
}

json_response(['success' => true, 'message' => 'Database restored successfully!']);
