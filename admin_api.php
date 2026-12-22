<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_auth();

$action = strtolower(trim((string)($_GET['action'] ?? '')));
$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'GET') {
    verify_csrf();
}

function log_activity(\MongoDB\Database $db, string $act, string $details): void {
    $db->selectCollection('activity_logs')->insertOne([
        'id' => DatabaseManager::nextSequence('activity_logs'),
        'staff_id' => (string)($_SESSION['staff_id'] ?? 'SYSTEM'),
        'action' => $act,
        'details' => $details,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
}

switch ($action) {
    case 'dashboard':
        require_permission('dashboard');
        $today = date('Y-m-d');
        $monthPrefix = date('Y-m');
        $in7Days = date('Y-m-d', strtotime('+7 days'));

        $membersCol = $mongoDB->selectCollection('members');
        $paymentsCol = $mongoDB->selectCollection('payments');
        $expensesCol = $mongoDB->selectCollection('expenses');
        $attCol = $mongoDB->selectCollection('attendance');
        $enqCol = $mongoDB->selectCollection('enquiries');
        $seatsCol = $mongoDB->selectCollection('seats');
        $lockersCol = $mongoDB->selectCollection('lockers');
        $feesCol = $mongoDB->selectCollection('member_fees');

        $allMembers = $membersCol->find(['archived' => ['$ne' => true]])->toArray();
        $totalMembers = count($allMembers);
        $activeCount = 0;
        $expiringCount = 0;
        $expiredCount = 0;
        $expiryList = [];
        $birthdayList = [];

        foreach ($allMembers as $m) {
            $valDate = (string)($m['validity_date'] ?? '');
            $st = strtolower((string)($m['status'] ?? 'active'));
            if ($st === 'active' && $valDate !== '' && $valDate < $today) {
                $st = 'expired';
            }
            if ($st === 'active') {
                $activeCount++;
                if ($valDate >= $today && $valDate <= $in7Days) {
                    $expiringCount++;
                    $expiryList[] = $m;
                }
            } elseif ($st === 'expired') {
                $expiredCount++;
                $expiryList[] = $m;
            }

            $dob = (string)($m['date_of_birth'] ?? '');
            if (strlen($dob) >= 10) {
                $bdayThisYear = date('Y') . substr($dob, 4, 6);
                if ($bdayThisYear >= $today && $bdayThisYear <= $in7Days) {
                    $birthdayList[] = $m;
                }
            }
        }

        $todayAtt = $attCol->find(['attendance_date' => $today])->toArray();
        $presentCount = count($todayAtt);
        $checkedInCount = 0;
        foreach ($todayAtt as $a) {
            if (!empty($a['check_in']) && empty($a['check_out'])) {
                $checkedInCount++;
            }
        }

        $todayPaid = 0.0;
        $monthPaid = 0.0;
        $totalRevenue = 0.0;
        $dailyCollection = [];
        foreach ($paymentsCol->find([]) as $p) {
            $amt = (float)($p['amount'] ?? 0);
            $pDate = (string)($p['payment_date'] ?? '');
            $totalRevenue += $amt;
            if ($pDate === $today) $todayPaid += $amt;
            if (str_starts_with($pDate, $monthPrefix)) $monthPaid += $amt;
            if ($pDate !== '') {
                $dailyCollection[$pDate] = ($dailyCollection[$pDate] ?? 0) + $amt;
            }
        }

        $monthExpenses = 0.0;
        $dailyExpense = [];
        foreach ($expensesCol->find([]) as $ex) {
            $amt = (float)($ex['amount'] ?? 0);
            $eDate = (string)($ex['expense_date'] ?? '');
            if (str_starts_with($eDate, $monthPrefix)) $monthExpenses += $amt;
            if ($eDate !== '') {
                $dailyExpense[$eDate] = ($dailyExpense[$eDate] ?? 0) + $amt;
            }
        }

        $pendingFees = 0.0;
        foreach ($feesCol->find(['status' => 'Pending']) as $f) {
            $pendingFees += (float)($f['amount'] ?? 0);
        }

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $dKey = date('Y-m-d', strtotime("-{$i} days"));
            $trend[] = [
                'day' => $dKey,
                'collection' => $dailyCollection[$dKey] ?? 0,
                'expenses' => $dailyExpense[$dKey] ?? 0,
            ];
        }

        $cfg = $mongoDB->selectCollection('settings')->findOne(['_id' => 'library_config']) ?? [];
        $totalSeats = (int)($cfg['total_seats'] ?? 79);
        $totalLockers = (int)($cfg['total_lockers'] ?? 79);
        $occSeats = $seatsCol->countDocuments(['status' => ['$in' => ['occupied', 'reserved']]]);
        $occLockers = $lockersCol->countDocuments(['status' => ['$in' => ['occupied', 'reserved']]]);

        $openEnq = $enqCol->countDocuments(['status' => ['$in' => ['Open', 'Contacted']]]);
        $convEnq = $enqCol->countDocuments(['status' => 'Converted']);

        $activities = $mongoDB->selectCollection('activity_logs')
            ->find([], ['sort' => ['id' => -1], 'limit' => 10])
            ->toArray();

        json_response([
            'success' => true,
            'stats' => [
                'members' => $totalMembers,
                'active' => $activeCount,
                'expiring' => $expiringCount,
                'expired' => $expiredCount,
                'present' => $presentCount,
                'checked_in' => $checkedInCount,
                'today_paid' => $todayPaid,
                'month_paid' => $monthPaid,
                'month_expenses' => $monthExpenses,
                'total_revenue' => $totalRevenue,
                'pending_fees' => $pendingFees,
                'total_seats' => $totalSeats,
                'occupied' => $occSeats,
                'available_seats' => max(0, $totalSeats - $occSeats),
                'total_lockers' => $totalLockers,
                'occupied_lockers' => $occLockers,
                'available_lockers' => max(0, $totalLockers - $occLockers),
                'open_enquiries' => $openEnq,
                'converted_enquiries' => $convEnq,
            ],
            'trend' => $trend,
            'activities' => $activities,
            'birthdays' => $birthdayList,
            'expiry' => $expiryList,
        ]);

    case 'notifications':
        require_permission('dashboard');
        $today = date('Y-m-d');
        $in3Days = date('Y-m-d', strtotime('+3 days'));
        $notes = [];
        foreach ($mongoDB->selectCollection('members')->find(['archived' => ['$ne' => true]]) as $m) {
            $val = (string)($m['validity_date'] ?? '');
            if ($val === '') continue;
            if ($val < $today) {
                $notes[] = [
                    'icon' => '⚠️',
                    'title' => 'Membership Expired',
                    'message' => ($m['name'] ?? 'Member') . ' (' . ($m['member_id'] ?? '') . ') expired on ' . $val,
                    'member_id' => (int)($m['id'] ?? 0),
                ];
            } elseif ($val <= $in3Days) {
                $notes[] = [
                    'icon' => '⏳',
                    'title' => 'Membership Expiring Soon',
                    'message' => ($m['name'] ?? 'Member') . ' expires on ' . $val,
                    'member_id' => (int)($m['id'] ?? 0),
                ];
            }
        }
        json_response(['success' => true, 'notifications' => array_slice($notes, 0, 12)]);

    case 'attendance':
        require_permission('attendance');
        if ($method === 'GET') {
            $date = trim((string)($_GET['date'] ?? date('Y-m-d')));
            $members = $mongoDB->selectCollection('members')
                ->find(['archived' => ['$ne' => true]], ['sort' => ['name' => 1]])
                ->toArray();

            $seatMap = [];
            foreach ($mongoDB->selectCollection('seats')->find(['status' => ['$in' => ['occupied', 'reserved']]]) as $s) {
                if (!empty($s['member_id'])) {
                    $seatMap[(int)$s['member_id']] = (string)($s['seat_no'] ?? '');
                }
            }
            foreach ($members as &$m) {
                $m['seat_no'] = $seatMap[(int)($m['id'] ?? 0)] ?? '';
            }
            unset($m);

            $records = $mongoDB->selectCollection('attendance')
                ->find(['attendance_date' => $date], ['sort' => ['id' => -1]])
                ->toArray();

            json_response([
                'success' => true,
                'date' => $date,
                'members' => $members,
                'attendance' => $records,
            ]);
        }

        $memberDbId = (int)($_POST['member_id'] ?? 0);
        $actType = strtolower(trim((string)($_POST['action'] ?? 'in')));
        $remarks = trim((string)($_POST['remarks'] ?? ''));
        $today = date('Y-m-d');

        $member = $mongoDB->selectCollection('members')->findOne(['id' => $memberDbId]);
        if (!$member) json_error('Member not found.');

        $attCol = $mongoDB->selectCollection('attendance');
        $existing = $attCol->findOne(['member_db_id' => $memberDbId, 'attendance_date' => $today]);
        $nowIso = date('c');
        $nowTime = date('h:i A');

        if ($actType === 'in') {
            if ($existing && !empty($existing['check_in'])) {
                json_error('Member is already checked in today.');
            }
            $attCol->insertOne([
                'id' => DatabaseManager::nextSequence('attendance'),
                'member_db_id' => $memberDbId,
                'member_id' => (string)($member['member_id'] ?? ''),
                'member_name' => (string)($member['name'] ?? ''),
                'attendance_date' => $today,
                'check_in' => $nowIso,
                'check_out' => null,
                'check_in_time' => $nowTime,
                'check_out_time' => '',
                'status' => 'Open',
                'remarks' => $remarks,
            ]);
            log_activity($mongoDB, 'Check-In', ($member['name'] ?? '') . ' checked in at ' . $nowTime);
            json_response(['success' => true, 'message' => 'Checked in: ' . ($member['name'] ?? '')]);
        } else {
            if (!$existing || empty($existing['check_in'])) {
                json_error('Member has not checked in today.');
            }
            if (!empty($existing['check_out'])) {
                json_error('Member is already checked out.');
            }
            $attCol->updateOne(
                ['id' => (int)$existing['id']],
                ['$set' => ['check_out' => $nowIso, 'check_out_time' => $nowTime, 'status' => 'Closed']]
            );
            log_activity($mongoDB, 'Check-Out', ($member['name'] ?? '') . ' checked out at ' . $nowTime);
            json_response(['success' => true, 'message' => 'Checked out: ' . ($member['name'] ?? '')]);
        }

    case 'enquiries':
        require_permission('enquiry');
        $enqCol = $mongoDB->selectCollection('enquiries');
        if ($method === 'GET') {
            $list = $enqCol->find([], ['sort' => ['id' => -1]])->toArray();
            json_response(['success' => true, 'enquiries' => $list]);
        }

        $id = (int)($_POST['id'] ?? 0);
        if (isset($_GET['convert']) && $id > 0) {
            $enq = $enqCol->findOne(['id' => $id]);
            if (!$enq) json_error('Enquiry not found.');

            $newId = DatabaseManager::nextSequence('members');
            $memberCode = 'AR-' . str_pad((string)$newId, 4, '0', STR_PAD_LEFT);
            $joinDate = trim((string)($_POST['joining_date'] ?? date('Y-m-d')));
            $validDate = date('Y-m-d', strtotime($joinDate . ' +1 month -1 day'));

            $mongoDB->selectCollection('members')->insertOne([
                'id' => $newId,
                'member_id' => $memberCode,
                'name' => (string)($enq['name'] ?? 'Member'),
                'phone' => (string)($enq['phone'] ?? ''),
                'email' => '',
                'membership_plan' => '1 Month',
                'shift' => 'Full Day',
                'joining_date' => $joinDate,
                'validity_date' => $validDate,
                'status' => 'Active',
                'archived' => false,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $enqCol->updateOne(['id' => $id], ['$set' => ['status' => 'Converted']]);
            log_activity($mongoDB, 'Enquiry Converted', ($enq['name'] ?? '') . ' converted to ' . $memberCode);
            json_response(['success' => true, 'message' => 'Enquiry converted to member (' . $memberCode . ')!']);
        }

        $data = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'phone' => trim((string)($_POST['phone'] ?? '')),
            'requirement' => trim((string)($_POST['requirement'] ?? '')),
            'follow_up' => trim((string)($_POST['follow_up'] ?? '')),
            'status' => trim((string)($_POST['status'] ?? 'Open')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
        ];
        if ($data['name'] === '') json_error('Name is required.');

        if ($id > 0) {
            $enqCol->updateOne(['id' => $id], ['$set' => $data]);
            json_response(['success' => true, 'message' => 'Enquiry updated.']);
        } else {
            $data['id'] = DatabaseManager::nextSequence('enquiries');
            $data['created_at'] = date('Y-m-d H:i:s');
            $enqCol->insertOne($data);
            json_response(['success' => true, 'message' => 'Enquiry added.']);
        }

    case 'expenses':
        require_permission('expenses');
        $expCol = $mongoDB->selectCollection('expenses');
        if ($method === 'GET') {
            $list = $expCol->find([], ['sort' => ['expense_date' => -1, 'id' => -1]])->toArray();
            $mPrefix = date('Y-m');
            $mTotal = 0.0;
            foreach ($list as $e) {
                if (str_starts_with((string)($e['expense_date'] ?? ''), $mPrefix)) {
                    $mTotal += (float)($e['amount'] ?? 0);
                }
            }
            json_response(['success' => true, 'expenses' => $list, 'month_total' => $mTotal]);
        }

        $id = (int)($_POST['id'] ?? 0);
        $data = [
            'expense_date' => trim((string)($_POST['expense_date'] ?? date('Y-m-d'))),
            'category' => trim((string)($_POST['category'] ?? 'General')),
            'description' => trim((string)($_POST['description'] ?? '')),
            'amount' => (float)($_POST['amount'] ?? 0),
            'payment_method' => trim((string)($_POST['payment_method'] ?? 'Cash')),
            'vendor' => trim((string)($_POST['vendor'] ?? '')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
        ];
        if ($data['amount'] <= 0) json_error('Please enter a valid expense amount.');

        if ($id > 0) {
            $expCol->updateOne(['id' => $id], ['$set' => $data]);
            json_response(['success' => true, 'message' => 'Expense updated.']);
        } else {
            $data['id'] = DatabaseManager::nextSequence('expenses');
            $data['created_at'] = date('Y-m-d H:i:s');
            $expCol->insertOne($data);
            log_activity($mongoDB, 'Expense Added', $data['category'] . ' - ₹' . $data['amount']);
            json_response(['success' => true, 'message' => 'Expense added.']);
        }

    case 'report':
        require_permission('reports');
        $type = strtolower(trim((string)($_GET['type'] ?? 'summary')));
        $from = trim((string)($_GET['from'] ?? date('Y-m-01')));
        $to = trim((string)($_GET['to'] ?? date('Y-m-d')));

        if ($type === 'summary') {
            $mCount = $mongoDB->selectCollection('members')->countDocuments(['archived' => ['$ne' => true]]);
            $aCount = $mongoDB->selectCollection('attendance')->countDocuments(['attendance_date' => ['$gte' => $from, '$lte' => $to]]);
            $eCount = $mongoDB->selectCollection('enquiries')->countDocuments([]);

            $feesTotal = 0.0;
            foreach ($mongoDB->selectCollection('payments')->find(['payment_date' => ['$gte' => $from, '$lte' => $to]]) as $p) {
                $feesTotal += (float)($p['amount'] ?? 0);
            }
            $expTotal = 0.0;
            foreach ($mongoDB->selectCollection('expenses')->find(['expense_date' => ['$gte' => $from, '$lte' => $to]]) as $ex) {
                $expTotal += (float)($ex['amount'] ?? 0);
            }

            json_response([
                'success' => true,
                'data' => [
                    'members' => $mCount,
                    'attendance' => $aCount,
                    'fees' => $feesTotal,
                    'expenses' => $expTotal,
                    'net_income' => $feesTotal - $expTotal,
                    'enquiries' => $eCount,
                ],
            ]);
        }

        if ($type === 'members') {
            $rows = [];
            foreach ($mongoDB->selectCollection('members')->find(['archived' => ['$ne' => true]]) as $m) {
                $rows[] = [
                    'Member ID' => $m['member_id'] ?? '',
                    'Name' => $m['name'] ?? '',
                    'Phone' => $m['phone'] ?? '',
                    'Plan' => $m['membership_plan'] ?? '',
                    'Shift' => $m['shift'] ?? '',
                    'Valid Till' => $m['validity_date'] ?? '',
                    'Status' => $m['status'] ?? '',
                ];
            }
            json_response(['success' => true, 'data' => $rows]);
        }

        if ($type === 'fees') {
            $rows = [];
            foreach ($mongoDB->selectCollection('payments')->find(['payment_date' => ['$gte' => $from, '$lte' => $to]]) as $p) {
                $rows[] = [
                    'Receipt' => $p['receipt_no'] ?? '',
                    'Member' => $p['member_name'] ?? $p['member_code'] ?? '',
                    'Amount' => $p['amount'] ?? 0,
                    'Mode' => $p['payment_method'] ?? '',
                    'Date' => $p['payment_date'] ?? '',
                ];
            }
            json_response(['success' => true, 'data' => $rows]);
        }

        if ($type === 'attendance') {
            $rows = [];
            foreach ($mongoDB->selectCollection('attendance')->find(['attendance_date' => ['$gte' => $from, '$lte' => $to]]) as $a) {
                $rows[] = [
                    'Date' => $a['attendance_date'] ?? '',
                    'Member ID' => $a['member_id'] ?? '',
                    'Name' => $a['member_name'] ?? '',
                    'Check In' => $a['check_in_time'] ?? '',
                    'Check Out' => $a['check_out_time'] ?? '—',
                ];
            }
            json_response(['success' => true, 'data' => $rows]);
        }

        if ($type === 'expenses') {
            $rows = [];
            foreach ($mongoDB->selectCollection('expenses')->find(['expense_date' => ['$gte' => $from, '$lte' => $to]]) as $ex) {
                $rows[] = [
                    'Date' => $ex['expense_date'] ?? '',
                    'Category' => $ex['category'] ?? '',
                    'Description' => $ex['description'] ?? '',
                    'Amount' => $ex['amount'] ?? 0,
                    'Method' => $ex['payment_method'] ?? '',
                ];
            }
            json_response(['success' => true, 'data' => $rows]);
        }
        json_error('Invalid report type.');

    case 'staff':
        if (strtolower((string)($_SESSION['staff_role'] ?? '')) !== 'admin') {
            json_error('Admin access required.', 403);
        }
        $staffCol = $mongoDB->selectCollection('staff');

        if ($method === 'GET') {
            $list = [];
            foreach ($staffCol->find([], ['sort' => ['id' => 1]]) as $s) {
                $perms = $s['permissions'] ?? [];
                if ($perms instanceof \MongoDB\Model\BSONArray) $perms = $perms->getArrayCopy();
                $list[] = [
                    'id' => (int)($s['id'] ?? 1),
                    'staff_id' => $s['staff_id'] ?? '',
                    'name' => $s['name'] ?? '',
                    'role' => $s['role'] ?? 'staff',
                    'status' => $s['status'] ?? 'active',
                    'permissions' => $perms,
                ];
            }
            json_response(['success' => true, 'staff' => $list]);
        }

        if ($method === 'DELETE') {
            $delId = (int)($_GET['id'] ?? 0);
            if ($delId === (int)($_SESSION['staff_db_id'] ?? 0)) {
                json_error('You cannot delete your own active admin account.');
            }
            $staffCol->deleteOne(['id' => $delId]);
            json_response(['success' => true, 'message' => 'Staff account deleted.']);
        }

        $id = (int)($_POST['id'] ?? 0);
        $staffCode = strtoupper(trim((string)($_POST['staff_id'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        $role = strtolower(trim((string)($_POST['role'] ?? 'staff')));
        $status = strtolower(trim((string)($_POST['status'] ?? 'active')));
        $perms = json_decode((string)($_POST['permissions'] ?? '[]'), true);
        if (!is_array($perms)) $perms = [];

        if ($staffCode === '' || $name === '') json_error('Staff ID and Name are required.');

        $update = [
            'staff_id' => $staffCode,
            'name' => $name,
            'role' => $role,
            'status' => $status,
            'permissions' => $role === 'admin' ? ['all'] : array_values($perms),
        ];
        if ($pass !== '') {
            $update['password'] = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
        }

        if ($id > 0) {
            $staffCol->updateOne(['id' => $id], ['$set' => $update]);
            json_response(['success' => true, 'message' => 'Staff account updated.']);
        } else {
            if ($pass === '') json_error('Password is required for new staff.');
            if ($staffCol->findOne(['staff_id' => $staffCode])) json_error('Staff ID already exists.');
            $update['id'] = DatabaseManager::nextSequence('staff');
            $update['created_at'] = date('Y-m-d H:i:s');
            $staffCol->insertOne($update);
            json_response(['success' => true, 'message' => 'New staff account created.']);
        }

    case 'settings':
        require_permission('settings');
        $setCol = $mongoDB->selectCollection('settings');
        if ($method === 'GET') {
            $cfg = $setCol->findOne(['_id' => 'library_config']) ?? [];
            json_response(['success' => true, 'settings' => $cfg]);
        }

        $fields = [
            'library_name', 'phone', 'opening_time', 'closing_time',
            'monthly_fee', 'total_seats', 'total_lockers',
            'morning_end', 'evening_start',
            'attendance_latitude', 'attendance_longitude', 'attendance_radius_meters',
            'address', 'receipt_footer'
        ];
        $save = [];
        foreach ($fields as $f) {
            if (isset($_POST[$f])) {
                $save[$f] = trim((string)$_POST[$f]);
            }
        }
        $setCol->updateOne(['_id' => 'library_config'], ['$set' => $save], ['upsert' => true]);
        log_activity($mongoDB, 'Settings Updated', 'Library settings updated.');
        json_response(['success' => true, 'message' => 'Settings saved successfully.']);

    default:
        json_error('Unknown action.');
}
