<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}
require_permission('members');

$id = (int)($_GET['id'] ?? 0);
$m = $mongoDB->selectCollection('members')->findOne(['id' => $id]);
if (!$m) die('Member not found.');

$seat = $mongoDB->selectCollection('seats')->findOne(['member_id' => $id]);
$payments = $mongoDB->selectCollection('payments')->find(['member_id' => $id], ['sort' => ['id' => -1]])->toArray();
$att = $mongoDB->selectCollection('attendance')->find(['member_db_id' => $id], ['sort' => ['id' => -1], 'limit' => 20])->toArray();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($m['name'] ?? 'Member Profile') ?> — AR Library</title>
<link rel="stylesheet" href="style.css?v=2">
</head>
<body style="padding:20px;background:#f0f2f9">
<div style="max-width:900px;margin:auto">
  <div style="display:flex;justify-content:space-between;align-items:center;background:#fff;padding:18px 24px;border-radius:16px;margin-bottom:18px">
    <div>
      <h2 style="margin:0"><?= htmlspecialchars($m['name'] ?? '') ?> <small style="color:#64748b">(<?= htmlspecialchars($m['member_id'] ?? '') ?>)</small></h2>
      <p style="margin:4px 0 0;color:#64748b">📞 <?= htmlspecialchars($m['phone'] ?? '—') ?> · Shift: <b><?= htmlspecialchars($m['shift'] ?? '—') ?></b> · Seat: <b><?= htmlspecialchars($seat['seat_no'] ?? 'None') ?></b></p>
    </div>
    <a href="index.php" class="small-btn" style="text-decoration:none">← Back</a>
  </div>

  <div class="panel">
    <h3>Fee & Payment History</h3>
    <table class="table">
      <thead><tr><th>Receipt</th><th>Amount</th><th>Mode</th><th>Date</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td><b><?= htmlspecialchars($p['receipt_no'] ?? '') ?></b></td>
          <td>₹<?= number_format((float)($p['amount'] ?? 0), 2) ?></td>
          <td><?= htmlspecialchars($p['payment_method'] ?? '') ?></td>
          <td><?= htmlspecialchars($p['payment_date'] ?? '') ?></td>
          <td><a class="small-btn" target="_blank" href="receipt.php?id=<?= (int)$p['id'] ?>" style="text-decoration:none">Receipt</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="panel">
    <h3>Recent Attendance</h3>
    <table class="table">
      <thead><tr><th>Date</th><th>Check In</th><th>Check Out</th></tr></thead>
      <tbody>
        <?php foreach ($att as $a): ?>
        <tr>
          <td><?= htmlspecialchars($a['attendance_date'] ?? '') ?></td>
          <td><?= htmlspecialchars($a['check_in_time'] ?? '—') ?></td>
          <td><?= htmlspecialchars($a['check_out_time'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>
