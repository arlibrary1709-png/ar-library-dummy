<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_permission('backup');

$collections = ['staff', 'members', 'member_fees', 'payments', 'seats', 'lockers', 'attendance', 'enquiries', 'expenses', 'settings', 'counters'];
$dump = ['exported_at' => date('c'), 'collections' => []];

foreach ($collections as $col) {
    $docs = $mongoDB->selectCollection($col)->find([])->toArray();
    $cleanDocs = [];
    foreach ($docs as $d) {
        $arr = (array)$d;
        unset($arr['_id']);
        $cleanDocs[] = $arr;
    }
    $dump['collections'][$col] = $cleanDocs;
}

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="AR-Library-Backup-' . date('Y-m-d-His') . '.json"');
echo json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
exit;
