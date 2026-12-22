<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id']) && empty($_SESSION['member_app_id'])) {
    die('Unauthorized access.');
}

$id = (int)($_GET['id'] ?? 0);
$payment = $mongoDB->selectCollection('payments')->findOne(['id' => $id]);
if (!$payment) {
    die('Receipt not found.');
}

$cfg = $mongoDB->selectCollection('settings')->findOne(['_id' => 'library_config']) ?? [];
$libName = htmlspecialchars($cfg['library_name'] ?? 'AR LIBRARY');
$libPhone = htmlspecialchars($cfg['phone'] ?? '8349852152');
$libAddress = htmlspecialchars($cfg['address'] ?? 'Ward No. 15, Sarkari Hospital ke Samane, Baikunthpur, Rewa, MP - 486441');
$footerNote = htmlspecialchars($cfg['receipt_footer'] ?? 'Thank you for choosing AR Library.');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Receipt <?= htmlspecialchars($payment['receipt_no'] ?? '') ?></title>
<style>
  body { font-family: Arial, sans-serif; background: #f4f6f9; padding: 20px; color: #1e293b; }
  .receipt-box { max-width: 680px; margin: auto; background: #fff; border: 2px solid #0b2447; border-radius: 12px; padding: 28px; }
  .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #e2e8f0; padding-bottom: 16px; }
  .header img { height: 60px; }
  .title { text-align: right; }
  .title h1 { margin: 0; color: #0b2447; font-size: 24px; }
  .title p { margin: 4px 0 0; font-size: 12px; color: #64748b; }
  .meta { display: flex; justify-content: space-between; margin: 18px 0; font-size: 14px; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #cbd5e1; padding: 10px 12px; text-align: left; font-size: 14px; }
  th { background: #f1f5f9; color: #0b2447; }
  .total-row td { font-weight: bold; font-size: 16px; background: #f8fafc; }
  .footer { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 32px; }
  .sig { text-align: center; }
  .sig img { height: 48px; display: block; margin: 0 auto 4px; }
  .no-print { text-align: center; margin-bottom: 16px; }
  .btn { background: #0b2447; color: #fff; border: 0; padding: 10px 18px; border-radius: 8px; cursor: pointer; font-weight: bold; }
  @media print { .no-print { display: none; } body { background: #fff; padding: 0; } .receipt-box { border: 1px solid #000; } }
</style>
</head>
<body>

<div class="no-print">
  <button class="btn" onclick="window.print()">🖨️ Print / Save PDF Receipt</button>
</div>

<div class="receipt-box">
  <div class="header">
    <div>
      <img src="assets/ar-library-logo.webp" onerror="this.src='assets/ar-library-logo.png'" alt="Logo">
    </div>
    <div class="title">
      <h1><?= $libName ?></h1>
      <p><?= $libAddress ?></p>
      <p>Contact: +91-<?= $libPhone ?></p>
    </div>
  </div>

  <div class="meta">
    <div>
      <strong>Received From:</strong><br>
      <?= htmlspecialchars($payment['member_name'] ?? 'Member') ?><br>
      Member ID: <b><?= htmlspecialchars($payment['member_code'] ?? '') ?></b>
    </div>
    <div style="text-align:right">
      <strong>Receipt No:</strong> <?= htmlspecialchars($payment['receipt_no'] ?? '') ?><br>
      <strong>Date:</strong> <?= htmlspecialchars($payment['payment_date'] ?? '') ?><br>
      <strong>Payment Mode:</strong> <?= htmlspecialchars($payment['payment_method'] ?? 'Cash') ?>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th>Description</th>
        <th>Plan</th>
        <th style="text-align:right">Amount (INR)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>Library Membership Fee</td>
        <td><?= htmlspecialchars($payment['plan'] ?? '—') ?></td>
        <td style="text-align:right">₹<?= number_format((float)($payment['fee_amount'] ?? 0), 2) ?></td>
      </tr>
      <?php if ((float)($payment['additional_charges'] ?? 0) > 0): ?>
      <tr>
        <td>Additional / Locker Charges</td>
        <td>—</td>
        <td style="text-align:right">₹<?= number_format((float)$payment['additional_charges'], 2) ?></td>
      </tr>
      <?php endif; ?>
      <tr class="total-row">
        <td colspan="2">Total Paid</td>
        <td style="text-align:right">₹<?= number_format((float)($payment['amount'] ?? 0), 2) ?></td>
      </tr>
    </tbody>
  </table>

  <?php if (!empty($payment['notes'])): ?>
    <p style="font-size:13px;color:#475569;margin-top:12px"><strong>Notes:</strong> <?= htmlspecialchars($payment['notes']) ?></p>
  <?php endif; ?>

  <div class="footer">
    <div style="font-size:12px;color:#64748b">
      <?= $footerNote ?><br>
      Collected by: <?= htmlspecialchars($payment['collected_by'] ?? 'Admin') ?>
    </div>
    <div class="sig">
      <img src="assets/abhimanyu-signature.png" alt="Signature">
      <div style="border-top:1px solid #64748b;padding-top:4px;font-size:12px;font-weight:bold">Authorized Signatory</div>
    </div>
  </div>
</div>

</body>
</html>
