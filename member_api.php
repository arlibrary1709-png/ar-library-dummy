<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

$action = strtolower(trim((string)($_GET['action'] ?? 'me')));

if ($action === 'logout') {
    unset($_SESSION['member_app_id'], $_SESSION['member_code']);
    json_response(['success' => true]);
}

if (empty($_SESSION['member_app_id'])) {
    json_error('Session expired. Please login again.', 401);
}

$mId = (int)$_SESSION['member_app_id'];
$membersCol = $mongoDB->selectCollection('members');
$member = $membersCol->findOne(['id' => $mId, 'archived' => ['$ne' => true]]);

if (!$member) {
    unset($_SESSION['member_app_id']);
    json_error('Member account not found.', 401);
}

switch ($action) {
    case 'me':
        $seat = $mongoDB->selectCollection('seats')->findOne(['member_id' => $mId]);
        $member['seat_no'] = $seat['seat_no'] ?? '';

        $feeDue = 0.0;
        foreach ($mongoDB->selectCollection('member_fees')->find(['member_id' => $mId, 'status' => 'Pending']) as $f) {
            $feeDue += (float)($f['amount'] ?? 0);
        }
        $member['fee_due'] = $feeDue;

        $payments = $mongoDB->selectCollection('payments')
            ->find(['member_id' => $mId], ['sort' => ['id' => -1]])
            ->toArray();

        $attendance = $mongoDB->selectCollection('attendance')
            ->find(['member_db_id' => $mId], ['sort' => ['attendance_date' => -1, 'id' => -1], 'limit' => 90])
            ->toArray();

        $todayDate = date('Y-m-d');
        $todayRec = null;
        foreach ($attendance as $a) {
            if (($a['attendance_date'] ?? '') === $todayDate) {
                $todayRec = $a;
                break;
            }
        }

        json_response([
            'success' => true,
            'member' => $member,
            'payments' => $payments,
            'attendance' => array_slice($attendance, 0, 30),
            'attendance_calendar' => $attendance,
            'today' => $todayRec ?? new stdClass(),
        ]);

    case 'notifications':
        $today = date('Y-m-d');
        $valDate = (string)($member['validity_date'] ?? '');
        $notes = [];

        if ($valDate !== '') {
            if ($valDate < $today) {
                $notes[] = [
                    'icon' => '⚠️',
                    'title' => 'Membership Expired',
                    'message' => 'Your membership expired on ' . $valDate . '. Please renew soon.',
                    'created_at' => $today,
                ];
            } elseif ($valDate <= date('Y-m-d', strtotime('+5 days'))) {
                $notes[] = [
                    'icon' => '⏳',
                    'title' => 'Renewal Reminder',
                    'message' => 'Your membership expires on ' . $valDate . '.',
                    'created_at' => $today,
                ];
            }
        }

        $feeDue = 0.0;
        foreach ($mongoDB->selectCollection('member_fees')->find(['member_id' => $mId, 'status' => 'Pending']) as $f) {
            $feeDue += (float)($f['amount'] ?? 0);
        }
        if ($feeDue > 0) {
            $notes[] = [
                'icon' => '💳',
                'title' => 'Pending Fee Alert',
                'message' => 'You have a pending library fee of ₹' . number_format($feeDue, 0) . '.',
                'created_at' => $today,
            ];
        }

        $notes[] = [
            'icon' => '📖',
            'title' => 'Welcome to AR Library',
            'message' => 'Maintain pin-drop silence and mark your daily QR attendance.',
            'created_at' => (string)($member['joining_date'] ?? $today),
        ];

        json_response(['success' => true, 'notifications' => $notes]);

    case 'profile_update':
        verify_csrf();
        $dob = trim((string)($_POST['date_of_birth'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));

        $membersCol->updateOne(
            ['id' => $mId],
            ['$set' => [
                'date_of_birth' => $dob,
                'address' => $address,
            ]]
        );
        json_response(['success' => true, 'message' => 'Profile updated successfully!']);

    default:
        json_error('Unknown action.');
}
