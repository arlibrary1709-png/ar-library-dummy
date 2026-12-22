<?php
declare(strict_types=1);

@date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/vendor/autoload.php';

use MongoDB\Client;
use MongoDB\Database;

function ar_env(string $key, string $default = ''): string {
    $val = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);
    return ($val === false || $val === null || trim((string)$val) === '') ? $default : trim((string)$val);
}

final class DatabaseManager {
    private static ?Database $db = null;

    public static function getConnection(): Database {
        if (self::$db !== null) {
            return self::$db;
        }

        if (!extension_loaded('mongodb')) {
            self::abort('MongoDB PHP extension is not loaded.');
        }

        $uri = ar_env('MONGODB_URI');
        $rawDbName = ar_env('MONGODB_DATABASE', 'ar_library_v2');
        $dbName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $rawDbName) ?: 'ar_library_v2';

        if ($uri === '') {
            self::abort('MONGODB_URI is missing in Render Environment Variables.');
        }

        try {
            $client = new Client($uri, [
                'serverSelectionTimeoutMS' => 8000,
                'connectTimeoutMS' => 8000,
                'retryWrites' => true,
            ]);
            self::$db = $client->selectDatabase($dbName);
            self::bootstrapOnce(self::$db);
            return self::$db;
        } catch (Throwable $e) {
            error_log('MongoDB Connection Error: ' . $e->getMessage());
            self::abort('Database error: ' . $e->getMessage());
        }
    }

    private static function bootstrapOnce(Database $db): void {
        $marker = sys_get_temp_dir() . '/ar_lib_v2_bootstrapped.lock';
        if (is_file($marker)) {
            return;
        }

        $db->selectCollection('staff')->createIndex(['staff_id' => 1], ['unique' => true]);
        $db->selectCollection('members')->createIndex(['member_id' => 1], ['unique' => true]);
        $db->selectCollection('members')->createIndex(['phone' => 1]);
        $db->selectCollection('members')->createIndex(['status' => 1, 'validity_date' => 1]);
        $db->selectCollection('payments')->createIndex(['receipt_no' => 1], ['unique' => true]);
        $db->selectCollection('payments')->createIndex(['member_id' => 1, 'payment_date' => -1]);
        $db->selectCollection('attendance')->createIndex(['member_db_id' => 1, 'attendance_date' => 1], ['unique' => true]);
        $db->selectCollection('seats')->createIndex(['seat_no' => 1]);
        $db->selectCollection('activity_logs')->createIndex(['created_at' => -1]);

        $staffCol = $db->selectCollection('staff');
        if ($staffCol->countDocuments([]) === 0) {
            $staffCol->insertOne([
                'id' => 1,
                'staff_id' => 'STF-001',
                'name' => 'Administrator',
                'password' => password_hash('admin123', PASSWORD_BCRYPT, ['cost' => 12]),
                'role' => 'admin',
                'status' => 'active',
                'permissions' => ['all'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $db->selectCollection('counters')->updateOne(['_id' => 'staff'], ['$set' => ['seq' => 1]], ['upsert' => true]);
        }

        $settingsCol = $db->selectCollection('settings');
        if ($settingsCol->countDocuments(['_id' => 'library_config']) === 0) {
            $settingsCol->insertOne([
                '_id' => 'library_config',
                'library_name' => 'AR LIBRARY',
                'phone' => '8349852152',
                'address' => 'Ward No. 15, Sarkari Hospital ke Samane, Baikunthpur, Rewa, MP - 486441',
                'total_seats' => 79,
                'total_lockers' => 79,
                'attendance_latitude' => '24.735323',
                'attendance_longitude' => '81.409182',
                'attendance_radius_meters' => '100',
                'fees' => [
                    'half_day' => ['one_month' => 600, 'three_month' => 1710, 'six_month' => 3240],
                    'half_reserved' => ['one_month' => 800, 'three_month' => 2280, 'six_month' => 4320],
                    'full_day' => ['one_month' => 1100, 'three_month' => 3135, 'six_month' => 5940],
                    'full_reserved' => ['one_month' => 1300, 'three_month' => 3705, 'six_month' => 7020],
                ],
            ]);
        }

        @file_put_contents($marker, (string)time(), LOCK_EX);
    }

    public static function nextSequence(string $name): int {
        $db = self::getConnection();
        $res = $db->selectCollection('counters')->findOneAndUpdate(
            ['_id' => $name],
            ['$inc' => ['seq' => 1]],
            ['upsert' => true, 'returnDocument' => \MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
        );
        return (int)($res['seq'] ?? 1);
    }

    private static function abort(string $message): never {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$mongoDB = DatabaseManager::getConnection();
