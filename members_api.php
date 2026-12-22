<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_auth();

$action = strtolower(trim((string)($_GET['action'] ?? 'list')));
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    verify_csrf();
}

$membersCol = $mongoDB->selectCollection('members');
$feesCol = $mongoDB->selectCollection('member_fees');

function calculate_plan_fee(\MongoDB\Database $db, string $plan, string $shift): float {
    $cfg = $db->selectCollection('settings')->findOne(['_id' => 'library_config']) ?? [];
    $fees = (array)($cfg['fees'] ?? []);
    $pLow = strtolower($plan);
    $sLow = strtolower($shift);

    $dur = str_contains($pLow, '6') ? 'six_month' : (str_contains($pLow, '3') ? 'three_month' : 'one_month');
    $isFull = str_contains($sLow, 'full');
    $isRes = str_contains($sLow, 'reserved');
    $group = $isFull ? ($isRes ? 'full_reserved' : 'full_day') : ($isRes ? 'half_reserved' : 'half_day');

    if (isset($fees[$group][$dur])) {
        return (float)$fees[$group][$dur];
    }
    $legacyMap = [
        'half_day_one_month' => 600,
        'half_reserved_one_month' => 800,
        'full_day_one_month' => 1100,
        'full_reserved_one_month' => 1300,
    ];
    return (float)($legacyMap[$group . '_' . $dur] ?? 1100);
}

switch ($action) {
    case 'list':
        require_permission('members');
        $active = $membersCol->find(['archived' => ['$ne' => true]], ['sort' => ['id' => -1]])->toArray();
        $archived = $membersCol->find(['archived' => true], ['sort' => ['id' => -1]])->toArray();
        json_response(['success' => true, 'members' => $active, 'archived_members' => $archived]);

    case 'recycle':
        if (strtolower((string)($_SESSION['staff_role'] ?? '')) !== 'admin') {
            json_error('Admin only.', 403);
        }
        $archived = $membersCol->find(['archived' => true], ['sort' => ['id' => -1]])->toArray();
        json_response(['success' => true, 'members' => $archived]);

    case 'get':
        require_permission('members');
        $id = (int)($_GET['id'] ?? 0);
        $m = $membersCol->findOne(['id' => $id]);
        if (!$m) json_error('Member not found.');
        json_response(['success' => true, 'member' => $m]);

    case 'create':
        require_permission('members');
        $memberCode = strtoupper(trim((string)($_POST['member_id'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $plan = trim((string)($_POST['membership_plan'] ?? '1 Month'));
        $shift = trim((string)($_POST['shift'] ?? 'Full Day'));
        $joinDate = trim((string)($_POST['joining_date'] ?? date('Y-m-d')));
        $validDate = trim((string)($_POST['validity_date'] ?? $joinDate));

        if ($name === '') json_error('Member Name is required.');
        if ($memberCode === '') {
            $memberCode = 'AR-' . date('His');
        }
        if ($membersCol->findOne(['member_id' => $memberCode])) {
            json_error('Member ID already exists. Please use a unique ID.');
        }

        $newId = DatabaseManager::nextSequence('members');
        $doc = [
            'id' => $newId,
            'member_id' => $memberCode,
            'name' => $name,
            'father_name' => trim((string)($_POST['father_name'] ?? '')),
            'phone' => $phone,
            'email' => trim((string)($_POST['email'] ?? '')),
            'membership_plan' => $plan,
            'shift' => $shift,
            'joining_date' => $joinDate,
            'date_of_birth' => trim((string)($_POST['date_of_birth'] ?? '')),
            'validity_date' => $validDate,
            'address' => trim((string)($_POST['address'] ?? '')),
            'status' => 'Active',
            'archived' => false,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $membersCol->insertOne($doc);

        $feeAmount = calculate_plan_fee($mongoDB, $plan, $shift);
        if ($feeAmount > 0) {
            $feesCol->insertOne([
                'id' => DatabaseManager::nextSequence('member_fees'),
                'member_id' => $newId,
                'member_code' => $memberCode,
                'amount' => $feeAmount,
                'due_date' => $joinDate,
                'status' => 'Pending',
                'remarks' => 'New Admission (' . $plan . ' - ' . $shift . ')',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $mongoDB->selectCollection('activity_logs')->insertOne([
            'id' => DatabaseManager::nextSequence('activity_logs'),
            'staff_id' => (string)($_SESSION['staff_id'] ?? 'STAFF'),
            'action' => 'Member Added',
            'details' => $name . ' (' . $memberCode . ') registered.',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        json_response(['success' => true, 'message' => 'Member registered successfully!', 'id' => $newId]);

    case 'update':
        require_permission('members');
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) json_error('Invalid member ID.');

        $update = [
            'member_id' => strtoupper(trim((string)($_POST['member_id'] ?? ''))),
            'name' => trim((string)($_POST['name'] ?? '')),
            'father_name' => trim((string)($_POST['father_name'] ?? '')),
            'phone' => trim((string)($_POST['phone'] ?? '')),
            'email' => trim((string)($_POST['email'] ?? '')),
            'membership_plan' => trim((string)($_POST['membership_plan'] ?? '1 Month')),
            'shift' => trim((string)($_POST['shift'] ?? 'Full Day')),
            'joining_date' => trim((string)($_POST['joining_date'] ?? '')),
            'date_of_birth' => trim((string)($_POST['date_of_birth'] ?? '')),
            'validity_date' => trim((string)($_POST['validity_date'] ?? '')),
            'status' => trim((string)($_POST['status'] ?? 'Active')),
            'address' => trim((string)($_POST['address'] ?? '')),
        ];
        if ($update['name'] === '') json_error('Name cannot be empty.');
        $membersCol->updateOne(['id' => $id], ['$set' => $update]);
        json_response(['success' => true, 'message' => 'Member updated successfully.']);

    case 'renew':
        require_permission('members');
        $id = (int)($_POST['id'] ?? 0);
        $m = $membersCol->findOne(['id' => $id]);
        if (!$m) json_error('Member not found.');

        $plan = trim((string)($_POST['membership_plan'] ?? '1 Month'));
        $shift = trim((string)($_POST['shift'] ?? 'Full Day'));
        $startDate = trim((string)($_POST['renewal_date'] ?? date('Y-m-d')));

        $months = str_contains($plan, '6') ? 6 : (str_contains($plan, '3') ? 3 : 1);
        $newValidity = date('Y-m-d', strtotime($startDate . " +{$months} months -1 day"));

        $membersCol->updateOne(
            ['id' => $id],
            ['$set' => [
                'membership_plan' => $plan,
                'shift' => $shift,
                'validity_date' => $newValidity,
                'status' => 'Active',
            ]]
        );

        $feeAmount = calculate_plan_fee($mongoDB, $plan, $shift);
        $feesCol->insertOne([
            'id' => DatabaseManager::nextSequence('member_fees'),
            'member_id' => $id,
            'member_code' => (string)($m['member_id'] ?? ''),
            'amount' => $feeAmount,
            'due_date' => $startDate,
            'status' => 'Pending',
            'remarks' => 'Membership Renewal (' . $plan . ')',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        json_response(['success' => true, 'message' => 'Membership renewed till ' . $newValidity . '. Fee added to Due list.']);

    case 'delete':
        require_permission('members');
        $id = (int)($_POST['id'] ?? 0);
        $membersCol->updateOne(['id' => $id], ['$set' => ['archived' => true, 'status' => 'Inactive']]);
        $mongoDB->selectCollection('seats')->updateMany(['member_id' => $id], ['$set' => ['status' => 'available', 'member_id' => null, 'member_name' => '']]);
        $mongoDB->selectCollection('lockers')->updateMany(['member_id' => $id], ['$set' => ['status' => 'available', 'member_id' => null, 'member_name' => '']]);
        json_response(['success' => true, 'message' => 'Member moved to Recycle Bin.']);

    case 'restore':
        require_permission('members');
        $id = (int)($_POST['id'] ?? 0);
        $membersCol->updateOne(['id' => $id], ['$set' => ['archived' => false, 'status' => 'Active']]);
        json_response(['success' => true, 'message' => 'Member restored to active directory.']);

    case 'reset_system':
        if (strtolower((string)($_SESSION['staff_role'] ?? '')) !== 'admin') {
            json_error('Admin only.', 403);
        }
        if (($_POST['confirm'] ?? '') !== 'RESET') {
            json_error('Type RESET to confirm.');
        }
        foreach (['members', 'member_fees', 'payments', 'seats', 'lockers', 'attendance', 'enquiries', 'expenses', 'activity_logs', 'counters'] as $col) {
            $mongoDB->selectCollection($col)->drop();
        }
        json_response(['success' => true, 'message' => 'System data cleared! Your Admin account has been preserved.']);

    default:
        json_error('Unknown action.');
}
