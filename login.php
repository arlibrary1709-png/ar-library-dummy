<?php
declare(strict_types=1);
ob_start();
error_reporting(0);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Location: index.php');
    exit;
}

check_rate_limit('staff_login', 15, 300);

// Support both FormData ($_POST) and JSON body
$rawInput = file_get_contents('php://input');
$jsonBody = json_decode((string)$rawInput, true);
if (!is_array($jsonBody)) {
    $jsonBody = [];
}

$staffId = strtoupper(trim((string)($_POST['staff_id'] ?? $jsonBody['staff_id'] ?? '')));
$password = (string)($_POST['password'] ?? $jsonBody['password'] ?? '');
$selectedRole = strtolower(trim((string)($_POST['role'] ?? $jsonBody['role'] ?? '')));

if ($staffId === '' || $password === '') {
    ob_end_clean();
    json_error('Staff ID and password are required.');
}

try {
    $staffCol = $mongoDB->selectCollection('staff');
    $user = $staffCol->findOne(['staff_id' => $staffId]);

    if (!$user || !password_verify($password, (string)($user['password'] ?? ''))) {
        ob_end_clean();
        json_error('Invalid Staff ID or Password.', 401);
    }

    if (strtolower((string)($user['status'] ?? '')) !== 'active') {
        ob_end_clean();
        json_error('This account is inactive. Contact Administrator.', 403);
    }

    $actualRole = strtolower((string)($user['role'] ?? 'staff'));
    if ($selectedRole !== '' && $actualRole !== $selectedRole) {
        ob_end_clean();
        json_error('Selected login role does not match this account.', 403);
    }

    session_regenerate_id(true);
    unset($_SESSION['rl_staff_login']);

    $perms = $user['permissions'] ?? [];
    if ($perms instanceof \MongoDB\Model\BSONArray) {
        $perms = $perms->getArrayCopy();
    }

    $_SESSION['staff_db_id'] = (int)($user['id'] ?? 1);
    $_SESSION['staff_id'] = (string)$user['staff_id'];
    $_SESSION['staff_name'] = (string)$user['name'];
    $_SESSION['staff_role'] = $actualRole;
    $_SESSION['staff_photo'] = (string)($user['photo'] ?? '');
    $_SESSION['staff_permissions'] = is_array($perms) ? $perms : [];

    $mongoDB->selectCollection('activity_logs')->insertOne([
        'id' => DatabaseManager::nextSequence('activity_logs'),
        'staff_id' => $staffId,
        'action' => 'Login',
        'details' => $user['name'] . ' logged in as ' . strtoupper($actualRole),
        'created_at' => date('Y-m-d H:i:s'),
    ]);

    ob_end_clean();
    json_response([
        'success' => true,
        'role' => $actualRole,
        'name' => (string)$user['name'],
    ]);
} catch (Throwable $e) {
    ob_end_clean();
    json_error('Login error: ' . $e->getMessage(), 500);
}
