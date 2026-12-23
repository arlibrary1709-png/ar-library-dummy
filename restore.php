<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (strtolower((string)($_SESSION['staff_role'] ?? '')) !== 'admin') {
    json_error('Admin access required for restore.', 403);
}
verify_csrf();

if (empty($_FILES['backup_file']['tmp_name'])) {
    json_error('Please select a valid .sql backup file.');
}

$sqlContent = file_get_contents($_FILES['backup_file']['tmp_name']);
if ($sqlContent === false || trim($sqlContent) === '') {
    json_error('Uploaded SQL file is empty.');
}

function parse_sql_values(string $valStr): array {
    $values = [];
    $len = strlen($valStr);
    $i = 0;

    while ($i < $len) {
        while ($i < $len && ctype_space($valStr[$i])) $i++;
        if ($i >= $len) break;

        if ($valStr[$i] === "'") {
            $i++;
            $buf = '';
            while ($i < $len) {
                $ch = $valStr[$i];
                if ($ch === '\\' && ($i + 1) < $len) {
                    $next = $valStr[$i + 1];
                    $buf .= match ($next) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        '0' => "\0",
                        'Z' => "\x1a",
                        default => $next,
                    };
                    $i += 2;
                    continue;
                }
                if ($ch === "'") {
                    if (($i + 1) < $len && $valStr[$i + 1] === "'") {
                        $buf .= "'";
                        $i += 2;
                        continue;
                    }
                    $i++;
                    break;
                }
                $buf .= $ch;
                $i++;
            }
            $decoded = json_decode($buf, true);
            $values[] = (is_array($decoded) && (str_starts_with(trim($buf), '[') || str_starts_with(trim($buf), '{')))
                ? $decoded
                : $buf;
        } else {
            $start = $i;
            while ($i < $len && $valStr[$i] !== ',') $i++;
            $token = trim(substr($valStr, $start, $i - $start));
            if (strcasecmp($token, 'NULL') === 0) {
                $values[] = null;
            } elseif (is_numeric($token)) {
                $values[] = str_contains($token, '.') ? (float)$token : (int)$token;
            } else {
                $values[] = $token;
            }
        }
        while ($i < $len && $valStr[$i] !== ',') $i++;
        if ($i < $len && $valStr[$i] === ',') $i++;
    }
    return $values;
}

// Split SQL statements safely outside single quotes
$statements = [];
$curr = '';
$inQuote = false;
$len = strlen($sqlContent);
for ($i = 0; $i < $len; $i++) {
    $c = $sqlContent[$i];
    if ($c === '\\' && $inQuote && ($i + 1) < $len) {
        $curr .= $c . $sqlContent[$i + 1];
        $i++;
        continue;
    }
    if ($c === "'") {
        $inQuote = !$inQuote;
    }
    if ($c === ';' && !$inQuote) {
        $trimmed = trim($curr);
        if ($trimmed !== '') $statements[] = $trimmed;
        $curr = '';
    } else {
        $curr .= $c;
    }
}

$allowedTables = [
    'staff', 'members', 'member_fees', 'payments', 'seats',
    'lockers', 'attendance', 'enquiries', 'expenses', 'settings', 'counters'
];

$insertsByTable = [];
$clearedTables = [];

foreach ($statements as $stmt) {
    // Strip leading comments
    $stmt = preg_replace('/^(--[^\n]*\n|\s)+/', '', $stmt);
    if ($stmt === '') continue;

    if (preg_match('/^(?:DELETE\s+FROM|TRUNCATE\s+TABLE)\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
        $tbl = strtolower($m[1]);
        if (in_array($tbl, $allowedTables, true)) {
            $clearedTables[$tbl] = true;
        }
    } elseif (preg_match('/^INSERT\s+(?:IGNORE\s+)?INTO\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)\s*VALUES\s*\((.+)\)$/is', $stmt, $m)) {
        $tbl = strtolower($m[1]);
        if (!in_array($tbl, $allowedTables, true)) continue;

        $cols = array_map(fn($c) => trim($c, " \t\n\r`'\""), explode(',', $m[2]));
        $vals = parse_sql_values($m[3]);
        if (count($cols) !== count($vals)) continue;

        $row = array_combine($cols, $vals);
        if (isset($row['id']) && is_numeric($row['id'])) {
            $row['id'] = (int)$row['id'];
        }
        if (isset($row['member_id']) && is_numeric($row['member_id'])) {
            $row['member_id'] = (int)$row['member_id'];
        }
        if (isset($row['member_db_id']) && is_numeric($row['member_db_id'])) {
            $row['member_db_id'] = (int)$row['member_db_id'];
        }
        if (isset($row['archived'])) {
            $row['archived'] = (bool)$row['archived'];
        }
        $insertsByTable[$tbl][] = $row;
    }
}

if (empty($insertsByTable) && empty($clearedTables)) {
    json_error('No valid SQL backup statements found in the uploaded file.');
}

foreach ($allowedTables as $tbl) {
    if (isset($clearedTables[$tbl]) || isset($insertsByTable[$tbl])) {
        $col = $mongoDB->selectCollection($tbl);
        $col->deleteMany([]);
        if (!empty($insertsByTable[$tbl])) {
            $col->insertMany($insertsByTable[$tbl]);
        }
    }
}

json_response(['success' => true, 'message' => 'SQL Backup restored successfully!']);
