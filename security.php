<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 86400,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        json_error('Security token expired or invalid. Please refresh the page.', 403);
    }
}

function get_staff_permissions(): array {
    $perms = $_SESSION['staff_permissions'] ?? [];
    return is_array($perms) ? $perms : [];
}

function require_auth(): void {
    if (empty($_SESSION['staff_id'])) {
        json_error('Session expired. Please login again.', 401);
    }
}

function require_permission(string $perm): void {
    require_auth();
    $role = strtolower((string)($_SESSION['staff_role'] ?? ''));
    if ($role === 'admin') {
        return;
    }
    $perms = get_staff_permissions();
    if (!in_array('all', $perms, true) && !in_array($perm, $perms, true)) {
        json_error('Access denied: You do not have permission for ' . $perm, 403);
    }
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400): never {
    json_response(['success' => false, 'message' => $message], $status);
}

function check_rate_limit(string $key, int $max = 6, int $window = 300): void {
    $bucket = 'rl_' . $key;
    $now = time();
    $list = array_filter($_SESSION[$bucket] ?? [], fn($t) => ($now - $t) < $window);
    if (count($list) >= $max) {
        json_error('Too many failed attempts. Please wait 5 minutes and try again.', 429);
    }
    $list[] = $now;
    $_SESSION[$bucket] = $list;
}
