<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_permission('backup');

$collections = [
    'staff',
    'members',
    'member_fees',
    'payments',
    'seats',
    'lockers',
    'attendance',
    'enquiries',
    'expenses',
    'settings',
    'counters',
];

function sql_escape_val(mixed $val): string {
    if ($val === null) {
        return 'NULL';
    }
    if (is_bool($val)) {
        return $val ? '1' : '0';
    }
    if (is_int($val) || is_float($val)) {
        return (string)$val;
    }
    if (is_array($val) || is_object($val)) {
        $val = json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $str = (string)$val;
    $escaped = str_replace(
        ["\\", "\x00", "\n", "\r", "'", '"', "\x1a"],
        ["\\\\", "\\0", "\\n", "\\r", "\\'", '\\"', "\\Z"],
        $str
    );
    return "'" . $escaped . "'";
}

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="AR-Library-Backup-' . date('Y-m-d-His') . '.sql"');
header('Cache-Control: no-store, no-cache, must-revalidate');

echo "-- AR Library Management System SQL Backup\n";
echo "-- Generated at: " . date('Y-m-d H:i:s') . "\n\n";

foreach ($collections as $colName) {
    $docs = $mongoDB->selectCollection($colName)->find([])->toArray();
    echo "-- Table: `{$colName}`\n";
    echo "DELETE FROM `{$colName}`;\n";

    foreach ($docs as $doc) {
        $row = (array)$doc;
        unset($row['_id']);
        if (empty($row)) {
            continue;
        }
        $cols = [];
        $vals = [];
        foreach ($row as $k => $v) {
            if ($v instanceof \MongoDB\Model\BSONArray || $v instanceof \MongoDB\Model\BSONDocument) {
                $v = $v->getArrayCopy();
            }
            $cols[] = '`' . str_replace('`', '', (string)$k) . '`';
            $vals[] = sql_escape_val($v);
        }
        echo "INSERT INTO `{$colName}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
    }
    echo "\n";
}
exit;
