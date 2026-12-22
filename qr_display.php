<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}
require_permission('attendance_qr');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance QR — AR Library</title>
<script src="https://cloudflare.com"></script>
<style>
  body { font-family: Arial, sans-serif; background: #061a33; color: #fff; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
  .qr-card { background: #fff; color: #0b2447; padding: 32px; border-radius: 24px; text-align: center; max-width: 420px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.4); }
  #qrcode { display: flex; justify-content: center; margin: 22px 0; padding: 14px; background: #f8fafc; border-radius: 16px; border: 2px dashed #cbd5e1; }
  .badge { display: inline-block; background: #e0f2fe; color: #0369a1; padding: 6px 14px; border-radius: 99px; font-weight: bold; font-size: 13px; }
  .btn { display: inline-block; margin-top: 16px; background: #0b2447; color: #fff; text-decoration: none; padding: 10px 20px; border-radius: 10px; font-weight: bold; }
</style>
</head>
<body>
<div class="qr-card">
  <img src="assets/ar-library-logo.webp" onerror="this.src='assets/ar-library-logo.png'" style="height:54px;margin-bottom:8px" alt="Logo">
  <h2 style="margin:0">AR LIBRARY ATTENDANCE</h2>
  <p style="color:#64748b;font-size:14px;margin:6px 0 14px">Scan with Member App to Check-In / Check-Out</p>
  <span class="badge" id="timerBadge">Loading QR...</span>
  <div id="qrcode"></div>
  <p style="font-size:12px;color:#64748b">GPS location verification is active inside library premises.</p>
  <a href="index.php" class="btn">← Back to Dashboard</a>
</div>

<script>
async function loadQr() {
  try {
    const res = await fetch('qr_generate.php');
    const data = await res.json();
    if (!data.success) return;
    const box = document.getElementById('qrcode');
    box.innerHTML = '';
    new QRCode(box, { text: data.scan_url, width: 230, height: 230 });
    document.getElementById('timerBadge').textContent = '● Office QR Active';
  } catch (e) {
    document.getElementById('timerBadge').textContent = 'Connection error';
  }
}
loadQr();
</script>
</body>
</html>
