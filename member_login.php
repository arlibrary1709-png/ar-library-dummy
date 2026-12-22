<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (!empty($_SESSION['member_app_id'])) {
    header('Location: member_app.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    check_rate_limit('member_login', 8, 300);

    $memberCode = strtoupper(trim((string)($_POST['member_id'] ?? '')));
    $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));

    $m = $mongoDB->selectCollection('members')->findOne([
        'member_id' => $memberCode,
        'archived' => ['$ne' => true],
    ]);

    if ($m && preg_replace('/\D/', '', (string)($m['phone'] ?? '')) === $phone && $phone !== '') {
        session_regenerate_id(true);
        $_SESSION['member_app_id'] = (int)$m['id'];
        $_SESSION['member_code'] = (string)$m['member_id'];
        $qrParam = isset($_POST['qr']) && $_POST['qr'] !== '' ? '?qr=' . urlencode((string)$_POST['qr']) : '';
        header('Location: member_app.php' . $qrParam);
        exit;
    } else {
        $error = 'Invalid Member ID or Mobile Number.';
    }
}
$qrToken = htmlspecialchars((string)($_GET['qr'] ?? $_POST['qr'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Member Login — AR Library</title>
<style>
  body { font-family: system-ui, -apple-system, Arial, sans-serif; background: #edf3fb; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 16px; }
  .card { background: #fff; padding: 32px 24px; border-radius: 22px; max-width: 400px; width: 100%; box-shadow: 0 12px 35px rgba(18, 61, 120, .12); text-align: center; border: 1px solid #e1eaf5; }
  input { width: 100%; box-sizing: border-box; padding: 14px; margin: 8px 0 16px; border: 1px solid #cbd5e1; border-radius: 12px; font-size: 15px; outline: none; }
  input:focus { border-color: #0868db; }
  .btn { width: 100%; background: linear-gradient(135deg, #123d78, #0868db); color: #fff; border: 0; padding: 14px; border-radius: 12px; font-size: 16px; font-weight: 800; cursor: pointer; }
  .err { background: #ffe9ec; color: #c53048; padding: 11px; border-radius: 10px; margin-bottom: 14px; font-size: 13px; font-weight: 700; }
</style>
</head>
<body>
<div class="card">
  <img src="assets/ar-library-logo.webp" onerror="this.src='assets/ar-library-logo.png'" style="height:60px;border-radius:12px" alt="Logo">
  <h2 style="color:#123d78;margin:10px 0 4px">AR LIBRARY</h2>
  <p style="color:#687b9c;font-size:13px;margin:0 0 22px">Member App Login</p>
  <?php if ($error): ?><div class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="qr" value="<?= $qrToken ?>">
    <input type="text" name="member_id" placeholder="Member ID (e.g. AR-0001)" required>
    <input type="tel" name="phone" placeholder="Registered Mobile Number" required>
    <button type="submit" class="btn">Login to Member App</button>
  </form>
  <p style="margin-top:20px;font-size:13px"><a href="index.php" style="color:#0868db;text-decoration:none;font-weight:700">← Back to Home</a></p>
</div>
</body>
</html>
