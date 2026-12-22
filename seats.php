<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}
require_permission('seats');

$seatsCol = $mongoDB->selectCollection('seats');
$lockersCol = $mongoDB->selectCollection('lockers');
$membersCol = $mongoDB->selectCollection('members');
$cfg = $mongoDB->selectCollection('settings')->findOne(['_id' => 'library_config']) ?? [];

$totalSeats = (int)($cfg['total_seats'] ?? 79);
$totalLockers = (int)($cfg['total_lockers'] ?? 79);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = trim((string)($_POST['action'] ?? ''));

    if ($act === 'assign_seat') {
        $seatNo = trim((string)($_POST['seat_no'] ?? ''));
        $memberId = (int)($_POST['member_id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? 'occupied'));

        if ($status === 'available' || $memberId <= 0) {
            $seatsCol->deleteMany(['seat_no' => $seatNo]);
            json_response(['success' => true, 'message' => 'Seat ' . $seatNo . ' is now available.']);
        }

        $m = $membersCol->findOne(['id' => $memberId]);
        if (!$m) json_error('Member not found.');

        $seatsCol->updateOne(
            ['seat_no' => $seatNo],
            ['$set' => [
                'seat_no' => $seatNo,
                'member_id' => $memberId,
                'member_code' => (string)($m['member_id'] ?? ''),
                'member_name' => (string)($m['name'] ?? ''),
                'shift' => (string)($m['shift'] ?? 'Full Day'),
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s'),
            ]],
            ['upsert' => true]
        );
        json_response(['success' => true, 'message' => 'Seat ' . $seatNo . ' assigned to ' . $m['name']]);
    }

    if ($act === 'assign_locker') {
        $lockerNo = trim((string)($_POST['locker_no'] ?? ''));
        $memberId = (int)($_POST['member_id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? 'occupied'));

        if ($status === 'available' || $memberId <= 0) {
            $lockersCol->deleteMany(['locker_no' => $lockerNo]);
            json_response(['success' => true, 'message' => 'Locker ' . $lockerNo . ' is now available.']);
        }

        $m = $membersCol->findOne(['id' => $memberId]);
        if (!$m) json_error('Member not found.');

        $lockersCol->updateOne(
            ['locker_no' => $lockerNo],
            ['$set' => [
                'locker_no' => $lockerNo,
                'member_id' => $memberId,
                'member_name' => (string)($m['name'] ?? ''),
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s'),
            ]],
            ['upsert' => true]
        );
        json_response(['success' => true, 'message' => 'Locker ' . $lockerNo . ' assigned to ' . $m['name']]);
    }
    json_error('Invalid action.');
}

$seatMap = [];
foreach ($seatsCol->find([]) as $s) {
    $seatMap[(string)$s['seat_no']] = $s;
}
$lockerMap = [];
foreach ($lockersCol->find([]) as $l) {
    $lockerMap[(string)$l['locker_no']] = $l;
}
$activeMembers = $membersCol->find(['archived' => ['$ne' => true]], ['sort' => ['name' => 1]])->toArray();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Seats & Lockers — AR Library</title>
<meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
<link href="https://googleapis.com" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=2">
</head>
<body style="padding:20px;background:#f0f2f9">

<div style="max-width:1300px;margin:0 auto">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;background:#fff;padding:16px 22px;border-radius:16px;box-shadow:0 4px 16px rgba(0,0,0,.05)">
    <div>
      <h2 style="margin:0;color:#26365b">💺 Seats & Lockers Management</h2>
      <small style="color:#7c88a2">Click any seat or locker to assign or release</small>
    </div>
    <a href="index.php" class="small-btn" style="text-decoration:none">← Back to Dashboard</a>
  </div>

  <div class="seat-management-pro">
    <div class="seat-pro-card" style="grid-column:1/-1">
      <div class="seat-pro-head">
        <div>
          <h3>LIBRARY STUDY HALL (<?= $totalSeats ?> SEATS)</h3>
          <small>Shift Color Legend: White = Free | Green = Morning | Orange = Evening | Red = Full Day</small>
        </div>
        <div class="seat-pro-summary"><?= count($seatMap) ?> / <?= $totalSeats ?> Assigned</div>
      </div>

      <div class="seat-pro-legend">
        <span><i class="legend-dot available"></i>Free</span>
        <span><i class="legend-dot" style="background:#39a96b"></i>Morning</span>
        <span><i class="legend-dot" style="background:#f39a2f"></i>Evening</span>
        <span><i class="legend-dot" style="background:#d84b4b"></i>Full Day</span>
        <span><i class="legend-dot reserved"></i>Reserved</span>
      </div>

      <div class="seat-pro-row-grid" style="margin-top:12px">
        <?php for ($i = 1; $i <= $totalSeats; $i++):
          $sNo = 'S-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
          $info = $seatMap[$sNo] ?? null;
          $st = $info['status'] ?? 'available';
          $shiftLow = strtolower((string)($info['shift'] ?? ''));
          $shiftCls = str_contains($shiftLow, 'morning') ? 'morning-seat' : (str_contains($shiftLow, 'evening') ? 'evening-seat' : 'full-seat');
          $mName = $info['member_name'] ?? 'Free';
          $mId = (int)($info['member_id'] ?? 0);
        ?>
        <button type="button" class="seat-pro-tile <?= htmlspecialchars($st) ?> <?= $st !== 'available' ? $shiftCls : '' ?>"
                onclick="openSeatModal('<?= $sNo ?>', <?= $mId ?>, '<?= htmlspecialchars($st) ?>')">
          <span class="seat-icon">💺</span>
          <b><?= $sNo ?></b>
          <small><?= htmlspecialchars($mName) ?></small>
        </button>
        <?php endfor; ?>
      </div>
    </div>

    <div class="seat-pro-card locker-pro-card">
      <div class="seat-pro-head">
        <div>
          <h3>PERSONAL LOCKERS (<?= $totalLockers ?> LOCKERS)</h3>
          <small>Black = Occupied | Yellow = Reserved | White = Free</small>
        </div>
        <div class="seat-pro-summary"><?= count($lockerMap) ?> / <?= $totalLockers ?> Assigned</div>
      </div>

      <div class="locker-pro-map">
        <?php for ($i = 1; $i <= $totalLockers; $i++):
          $lNo = 'L-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
          $info = $lockerMap[$lNo] ?? null;
          $st = $info['status'] ?? 'available';
          $mName = $info['member_name'] ?? '';
          $mId = (int)($info['member_id'] ?? 0);
        ?>
        <button type="button" class="locker-pro-tile <?= htmlspecialchars($st) ?>"
                title="<?= htmlspecialchars($lNo . ($mName ? ' - ' . $mName : ' (Free)')) ?>"
                onclick="openLockerModal('<?= $lNo ?>', <?= $mId ?>, '<?= htmlspecialchars($st) ?>')">
          <span>🔐</span>
          <b><?= $lNo ?></b>
        </button>
        <?php endfor; ?>
      </div>
    </div>
  </div>
</div>

<div id="assignModal" class="modal-backdrop hidden">
  <div class="modal-card" style="max-width:440px">
    <h3 id="modalTitle" style="margin-top:0">Assign Seat</h3>
    <form id="assignForm">
      <input type="hidden" name="action" id="assignAction">
      <input type="hidden" name="seat_no" id="assignSeatNo">
      <input type="hidden" name="locker_no" id="assignLockerNo">

      <div class="field" style="margin-bottom:14px">
        <label>Select Member</label>
        <select name="member_id" id="assignMember">
          <option value="0">-- Free / Release --</option>
          <?php foreach ($activeMembers as $m): ?>
            <option value="<?= (int)$m['id'] ?>"><?= htmlspecialchars(($m['member_id'] ?? '') . ' — ' . ($m['name'] ?? '') . ' (' . ($m['shift'] ?? '') . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" style="margin-bottom:14px">
        <label>Status</label>
        <select name="status" id="assignStatus">
          <option value="occupied">Occupied</option>
          <option value="reserved">Reserved</option>
          <option value="available">Available (Release)</option>
        </select>
      </div>

      <div class="modal-actions">
        <button type="button" class="secondary btn" onclick="document.getElementById('assignModal').classList.add('hidden')">Cancel</button>
        <button type="submit" class="primary btn">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;

function openSeatModal(seatNo, memberId, status) {
  document.getElementById('modalTitle').textContent = 'Manage ' + seatNo;
  document.getElementById('assignAction').value = 'assign_seat';
  document.getElementById('assignSeatNo').value = seatNo;
  document.getElementById('assignMember').value = memberId || 0;
  document.getElementById('assignStatus').value = status === 'available' ? 'occupied' : status;
  document.getElementById('assignModal').classList.remove('hidden');
}

function openLockerModal(lockerNo, memberId, status) {
  document.getElementById('modalTitle').textContent = 'Manage ' + lockerNo;
  document.getElementById('assignAction').value = 'assign_locker';
  document.getElementById('assignLockerNo').value = lockerNo;
  document.getElementById('assignMember').value = memberId || 0;
  document.getElementById('assignStatus').value = status === 'available' ? 'occupied' : status;
  document.getElementById('assignModal').classList.remove('hidden');
}

document.getElementById('assignForm').onsubmit = async (e) => {
  e.preventDefault();
  const res = await fetch('seats.php', {
    method: 'POST',
    headers: { 'X-CSRF-Token': csrf },
    body: new FormData(e.target)
  });
  const data = await res.json();
  if (data.success) {
    location.reload();
  } else {
    alert(data.message || 'Error updating assignment');
  }
};
</script>
</body>
</html>
