<?php
declare(strict_types=1);
ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

function clean_json_out(array $payload, int $code = 200): never {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Location: index.php');
    exit;
}

$rawInput = file_get_contents('php://input');
$jsonBody = json_decode((string)$rawInput, true);
if (!is_array($jsonBody)) {
    $jsonBody = [];
}

$staffId = strtoupper(trim((string)($_POST['staff_id'] ?? $jsonBody['staff_id'] ?? '')));
$password = (string)($_POST['password'] ?? $jsonBody['password'] ?? '');
$selectedRole = strtolower(trim((string)($_POST['role'] ?? $jsonBody['role'] ?? '')));

if ($staffId === '' || $password === '') {
    clean_json_out(['success' => false, 'message' => 'Staff ID and password are required.'], 400);
}

try {
    $staffCol = $mongoDB->selectCollection('staff');
    $user = $staffCol->findOne(['staff_id' => $staffId]);

    if (!$user || !password_verify($password, (string)($user['password'] ?? ''))) {
        clean_json_out(['success' => false, 'message' => 'Invalid Staff ID or Password.'], 401);
    }

    if (strtolower((string)($user['status'] ?? '')) !== 'active') {
        clean_json_out(['success' => false, 'message' => 'This account is inactive. Contact Administrator.'], 403);
    }

    $actualRole = strtolower((string)($user['role'] ?? 'staff'));
    if ($selectedRole !== '' && $actualRole !== $selectedRole) {
        clean_json_out(['success' => false, 'message' => 'Selected login role does not match this account.'], 403);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    $rawPerms = $user['permissions'] ?? ['all'];
    $perms = is_iterable($rawPerms) ? iterator_to_array($rawPerms, false) : ['all'];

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

    clean_json_out([
        'success' => true,
        'role' => $actualRole,
        'name' => (string)$user['name'],
        'staff_id' => (string)$user['staff_id'],
        'redirect' => 'index.php',
        'user' => [
            'id' => (int)($user['id'] ?? 1),
            'staff_id' => (string)$user['staff_id'],
            'name' => (string)$user['name'],
            'role' => $actualRole,
            'permissions' => $perms,
        ],
    ], 200);
} catch (Throwable $e) {
    clean_json_out(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}
