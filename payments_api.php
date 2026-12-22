<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_permission('fees');

$action = strtolower(trim((string)($_GET['action'] ?? 'list')));
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    verify_csrf();
}

$paymentsCol = $mongoDB->selectCollection('payments');
$feesCol = $mongoDB->selectCollection('member_fees');
$membersCol = $mongoDB->selectCollection('members');
$settingsCol = $mongoDB->selectCollection('settings');

switch ($action) {
    case 'list':
        $list = $paymentsCol->find([], ['sort' => ['payment_date' => -1, 'id' => -1]])->toArray();
        $memberMap = [];
        foreach ($membersCol->find([]) as $m) {
            $memberMap[(int)($m['id'] ?? 0)] = $m;
        }
        foreach ($list as &$p) {
            $m = $memberMap[(int)($p['member_id'] ?? 0)] ?? null;
            if ($m) {
                $p['phone'] = $m['phone'] ?? '';
                $p['shift'] = $m['shift'] ?? '';
                $p['name'] = $p['member_name'] ?? $m['name'] ?? '';
            }
        }
        unset($p);
        json_response(['success' => true, 'payments' => $list]);

    case 'add':
        $memberId = (int)($_POST['member_id'] ?? 0);
        $feeAmount = (float)($_POST['fee_amount'] ?? 0);
        $extra = (float)($_POST['additional_charges'] ?? 0);
        $payDate = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
        $method = trim((string)($_POST['payment_method'] ?? 'Cash'));
        $payType = trim((string)($_POST['payment_type'] ?? 'Full'));
        $plan = trim((string)($_POST['plan'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));

        $member = $membersCol->findOne(['id' => $memberId]);
        if (!$member) json_error('Member not found.');
        if ($feeAmount <= 0 && $extra <= 0) json_error('Please enter a valid fee amount.');

        $totalPaid = $feeAmount + $extra;
        $newId = DatabaseManager::nextSequence('payments');
        $receiptNo = 'REC-' . date('Ymd') . '-' . str_pad((string)$newId, 4, '0', STR_PAD_LEFT);

        $remainingPayment = $feeAmount;
        $pendingList = $feesCol->find(['member_id' => $memberId, 'status' => 'Pending'], ['sort' => ['id' => 1]])->toArray();
        foreach ($pendingList as $pf) {
            if ($remainingPayment <= 0) break;
            $dueAmt = (float)($pf['amount'] ?? 0);
            if ($remainingPayment >= $dueAmt) {
                $feesCol->updateOne(['id' => (int)$pf['id']], ['$set' => ['status' => 'Paid', 'paid_date' => $payDate, 'receipt_no' => $receiptNo]]);
                $remainingPayment -= $dueAmt;
            } else {
                $feesCol->updateOne(['id' => (int)$pf['id']], ['$set' => ['amount' => $dueAmt - $remainingPayment]]);
                $remainingPayment = 0;
            }
        }

        $balanceDue = 0.0;
        foreach ($feesCol->find(['member_id' => $memberId, 'status' => 'Pending']) as $rem) {
            $balanceDue += (float)($rem['amount'] ?? 0);
        }

        $paymentsCol->insertOne([
            'id' => $newId,
            'receipt_no' => $receiptNo,
            'member_id' => $memberId,
            'member_code' => (string)($member['member_id'] ?? ''),
            'member_name' => (string)($member['name'] ?? ''),
            'fee_amount' => $feeAmount,
            'additional_charges' => $extra,
            'amount' => $totalPaid,
            'balance_due' => $balanceDue,
            'payment_date' => $payDate,
            'payment_method' => $method,
            'payment_type' => $payType,
            'plan' => $plan !== '' ? $plan : (string)($member['membership_plan'] ?? ''),
            'notes' => $notes,
            'collected_by' => (string)($_SESSION['staff_name'] ?? 'Staff'),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $mongoDB->selectCollection('activity_logs')->insertOne([
            'id' => DatabaseManager::nextSequence('activity_logs'),
            'staff_id' => (string)($_SESSION['staff_id'] ?? 'STAFF'),
            'action' => 'Fee Collected',
            'details' => '₹' . $totalPaid . ' from ' . ($member['name'] ?? '') . ' (' . $receiptNo . ')',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        json_response(['success' => true, 'message' => 'Payment recorded successfully!', 'receipt_no' => $receiptNo, 'id' => $newId]);

    case 'delete':
        $id = (int)($_POST['id'] ?? 0);
        $pay = $paymentsCol->findOne(['id' => $id]);
        if (!$pay) json_error('Payment record not found.');

        $restoreAmt = (float)($pay['fee_amount'] ?? $pay['amount'] ?? 0);
        if ($restoreAmt > 0) {
            $feesCol->insertOne([
                'id' => DatabaseManager::nextSequence('member_fees'),
                'member_id' => (int)($pay['member_id'] ?? 0),
                'member_code' => (string)($pay['member_code'] ?? ''),
                'amount' => $restoreAmt,
                'due_date' => date('Y-m-d'),
                'status' => 'Pending',
                'remarks' => 'Restored after deleting receipt ' . ($pay['receipt_no'] ?? ''),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $paymentsCol->deleteOne(['id' => $id]);
        json_response(['success' => true, 'message' => 'Fee record deleted and due amount restored.']);

    case 'monthly_income':
        $month = trim((string)($_GET['month'] ?? date('Y-m')));
        $byDay = [];
        $totalIncome = 0.0;
        $totalTx = 0;

        foreach ($paymentsCol->find(['payment_date' => ['$regex' => '^' . preg_quote($month, '/')]], ['sort' => ['id' => -1]]) as $p) {
            $d = (string)($p['payment_date'] ?? '');
            if ($d === '') continue;
            $amt = (float)($p['amount'] ?? 0);
            $totalIncome += $amt;
            $totalTx++;

            if (!isset($byDay[$d])) {
                $byDay[$d] = ['payment_date' => $d, 'total_income' => 0.0, 'transactions' => 0, 'payments' => []];
            }
            $byDay[$d]['total_income'] += $amt;
            $byDay[$d]['transactions']++;
            $byDay[$d]['payments'][] = $p;
        }
        json_response([
            'success' => true,
            'month' => $month,
            'total_income' => $totalIncome,
            'total_transactions' => $totalTx,
            'days' => array_values($byDay),
        ]);

    case 'fee_settings':
        $cfg = $settingsCol->findOne(['_id' => 'library_config']) ?? [];
        $fees = (array)($cfg['fees'] ?? []);
        $defaults = [
            'half_day' => ['one_month' => 600, 'three_month' => 1710, 'six_month' => 3240],
            'half_reserved' => ['one_month' => 800, 'three_month' => 2280, 'six_month' => 4320],
            'full_day' => ['one_month' => 1100, 'three_month' => 3135, 'six_month' => 5940],
            'full_reserved' => ['one_month' => 1300, 'three_month' => 3705, 'six_month' => 7020],
        ];
        foreach ($defaults as $g => $vals) {
            if (!isset($fees[$g]) || !is_array($fees[$g])) {
                $fees[$g] = $vals;
            }
        }
        json_response(['success' => true, 'settings' => $fees]);

    case 'save_fee_settings':
        $raw = json_decode((string)($_POST['settings'] ?? '{}'), true);
        if (!is_array($raw)) json_error('Invalid settings format.');
        $clean = [];
        foreach (['half_day', 'half_reserved', 'full_day', 'full_reserved'] as $g) {
            $clean[$g] = [
                'one_month' => (float)($raw[$g]['one_month'] ?? 0),
                'three_month' => (float)($raw[$g]['three_month'] ?? 0),
                'six_month' => (float)($raw[$g]['six_month'] ?? 0),
            ];
        }
        $settingsCol->updateOne(['_id' => 'library_config'], ['$set' => ['fees' => $clean]], ['upsert' => true]);
        json_response(['success' => true, 'message' => 'Fee structure updated successfully!']);

    case 'dues':
        $memberMap = [];
        foreach ($membersCol->find(['archived' => ['$ne' => true]]) as $m) {
            $memberMap[(int)($m['id'] ?? 0)] = $m;
        }
        $dueMembers = [];
        $totalDue = 0.0;

        foreach ($feesCol->find(['status' => 'Pending'], ['sort' => ['id' => -1]]) as $f) {
            $mid = (int)($f['member_id'] ?? 0);
            if (!isset($memberMap[$mid])) continue;
            $amt = (float)($f['amount'] ?? 0);
            if ($amt <= 0) continue;

            $totalDue += $amt;
            if (!isset($dueMembers[$mid])) {
                $m = $memberMap[$mid];
                $dueMembers[$mid] = [
                    'id' => $mid,
                    'member_id' => $m['member_id'] ?? '',
                    'name' => $m['name'] ?? '',
                    'phone' => $m['phone'] ?? '',
                    'membership_plan' => $m['membership_plan'] ?? '',
                    'shift' => $m['shift'] ?? '',
                    'validity_date' => $m['validity_date'] ?? '',
                    'due_date' => $f['due_date'] ?? $m['validity_date'] ?? '',
                    'due_fee_id' => (int)($f['id'] ?? 0),
                    'due_amount' => 0.0,
                ];
            }
            $dueMembers[$mid]['due_amount'] += $amt;
        }
        json_response(['success' => true, 'total_due' => $totalDue, 'members' => array_values($dueMembers)]);

    case 'edit_due':
        $memberId = (int)($_POST['member_id'] ?? 0);
        $dueFeeId = (int)($_POST['due_fee_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        $dueDate = trim((string)($_POST['due_date'] ?? date('Y-m-d')));
        $remarks = trim((string)($_POST['remarks'] ?? 'Manual due adjustment'));

        if ($dueFeeId > 0) {
            if ($amount <= 0) {
                $feesCol->updateOne(['id' => $dueFeeId], ['$set' => ['status' => 'Paid', 'amount' => 0, 'remarks' => $remarks]]);
            } else {
                $feesCol->updateOne(['id' => $dueFeeId], ['$set' => ['amount' => $amount, 'due_date' => $dueDate, 'remarks' => $remarks]]);
            }
        } elseif ($amount > 0) {
            $feesCol->insertOne([
                'id' => DatabaseManager::nextSequence('member_fees'),
                'member_id' => $memberId,
                'amount' => $amount,
                'due_date' => $dueDate,
                'status' => 'Pending',
                'remarks' => $remarks,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        json_response(['success' => true, 'message' => 'Due amount updated successfully.']);

    default:
        json_error('Unknown payment action.');
}
