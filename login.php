<?php
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(0);
ob_start();

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

function send_login_json(array $data, int $status = 200): never {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Location: index.php');
    exit;
}

$raw = file_get_contents('php://input');
$json = json_decode((string)$raw, true);
if (!is_array($json)) {
    $json = [];
}

$staffId = strtoupper(trim((string)($_POST['staff_id'] ?? $json['staff_id'] ?? '')));
$password = (string)($_POST['password'] ?? $json['password'] ?? '');
$role = strtolower(trim((string)($_POST['role'] ?? $json['role'] ?? '')));

if ($staffId === '' || $password === '') {
    send_login_json(['success' => false, 'message' => 'Staff ID and password are required.'], 400);
}

try {
    $staffCol = $mongoDB->selectCollection('staff');
    $user = $staffCol->findOne(['staff_id' => $staffId]);

    if (!$user || !password_verify($password, (string)($user['password'] ?? ''))) {
        send_login_json(['success' => false, 'message' => 'Invalid Staff ID or Password.'], 401);
    }

    if (strtolower((string)($user['status'] ?? '')) !== 'active') {
        send_login_json(['success' => false, 'message' => 'This account is inactive. Contact Administrator.'], 403);
    }

    $actualRole = strtolower((string)($user['role'] ?? 'staff'));
    if ($role !== '' && $actualRole !== $role) {
        send_login_json(['success' => false, 'message' => 'Selected login role does not match this account.'], 403);
    }

    $rawPerms = $user['permissions'] ?? ['all'];
    if (is_array($rawPerms)) {
        $perms = array_values($rawPerms);
    } elseif ($rawPerms instanceof Traversable) {
        $perms = iterator_to_array($rawPerms, false);
    } else {
        $perms = ['all'];
    }

    $_SESSION['staff_db_id'] = (int)($user['id'] ?? 1);
    $_SESSION['staff_id'] = (string)$user['staff_id'];
    $_SESSION['staff_name'] = (string)$user['name'];
    $_SESSION['staff_role'] = $actualRole;
    $_SESSION['staff_photo'] = (string)($user['photo'] ?? '');
    $_SESSION['staff_permissions'] = $perms;

    try {
        $mongoDB->selectCollection('activity_logs')->insertOne([
            'id' => DatabaseManager::nextSequence('activity_logs'),
            'staff_id' => $staffId,
            'action' => 'Login',
            'details' => ($user['name'] ?? 'Admin') . ' logged in as ' . strtoupper($actualRole),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $ignored) {
    }

    send_login_json([
        'success' => true,
        'role' => $actualRole,
        'name' => (string)$user['name'],
    ], 200);
} catch (Throwable $e) {
    send_login_json(['success' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}
