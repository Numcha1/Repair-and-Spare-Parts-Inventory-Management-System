<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

require_once __DIR__ . '/../src/config/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    fwrite(STDERR, "Database connection is not available.\n");
    exit(1);
}

function out($message)
{
    fwrite(STDOUT, $message . PHP_EOL);
}

function fail($message, $code = 1)
{
    fwrite(STDERR, "[ERROR] " . $message . PHP_EOL);
    exit($code);
}

function q(mysqli $conn, $value)
{
    if ($value === null) {
        return 'NULL';
    }
    return "'" . $conn->real_escape_string((string) $value) . "'";
}

function qi($value)
{
    if ($value === null) {
        return 'NULL';
    }
    return (string) intval($value);
}

function runQuery(mysqli $conn, $sql)
{
    if (!$conn->query($sql)) {
        throw new RuntimeException($conn->error . ' | SQL: ' . $sql);
    }
}

function fetchOne(mysqli $conn, $sql)
{
    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException($conn->error . ' | SQL: ' . $sql);
    }
    $row = $result->fetch_assoc();
    return $row ?: null;
}

function fetchIds(mysqli $conn, $sql, $field = 'id')
{
    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException($conn->error . ' | SQL: ' . $sql);
    }
    $ids = [];
    while ($row = $result->fetch_assoc()) {
        $ids[] = intval($row[$field] ?? 0);
    }
    return $ids;
}

function dateMinusDays($days)
{
    $days = max(0, intval($days));
    return date('Y-m-d', strtotime("-{$days} days"));
}

$count = 12;
$tag = 'DEMO_' . date('Ymd_His');

foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--count=(\d+)$/', $arg, $m)) {
        $count = intval($m[1]);
        continue;
    }
    if (preg_match('/^--tag=([A-Za-z0-9_\-]+)$/', $arg, $m)) {
        $tag = $m[1];
        continue;
    }
    if ($arg === '--help' || $arg === '-h') {
        out("Usage: php scripts/seed_real_test_data.php [--count=12] [--tag=DEMO_X]");
        out("Recommended count: 10-15");
        exit(0);
    }
    fail("Unknown option: {$arg}");
}

if ($count < 10 || $count > 15) {
    fail('--count must be between 10 and 15');
}

try {
    $adminRow = fetchOne($conn, "SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1");
    $serviceIds = fetchIds($conn, "SELECT id FROM users WHERE role='service' ORDER BY id ASC");
    $stockRow = fetchOne($conn, "SELECT id FROM users WHERE role='stock' ORDER BY id ASC LIMIT 1");

    if (!$adminRow) {
        fail("No admin user found.");
    }
    if (count($serviceIds) === 0) {
        fail("No service user found.");
    }

    $adminId = intval($adminRow['id']);
    $stockId = $stockRow ? intval($stockRow['id']) : $adminId;

    $brandIds = fetchIds($conn, "SELECT id FROM device_brands ORDER BY id ASC");
    if (count($brandIds) === 0) {
        runQuery($conn, "INSERT INTO device_brands (brand_name) VALUES ('DemoBrand-A'), ('DemoBrand-B'), ('DemoBrand-C')");
        $brandIds = fetchIds($conn, "SELECT id FROM device_brands ORDER BY id ASC");
    }

    $existingPartIds = fetchIds($conn, "SELECT id FROM parts ORDER BY id ASC");

    $summary = [
        'customer_devices' => 0,
        'repairs' => 0,
        'service_notifications' => 0,
        'parts' => 0,
        'part_requests' => 0,
        'part_transactions' => 0,
        'stock_devices' => 0,
        'borrow_logs' => 0,
        'maintenance_logs' => 0,
        'activity_logs' => 0,
    ];

    $repairIdsQueue = [];
    $repairIdsAssigned = [];
    $repairIdsCompleted = [];
    $repairIdsClosed = [];
    $deviceIdsAll = [];
    $newPartIds = [];

    $conn->begin_transaction();

    // 1) Add 10-15 new parts (for stock_parts + stock_reports)
    for ($i = 1; $i <= $count; $i++) {
        $brandId = $brandIds[($i - 1) % count($brandIds)];
        $partName = "อะไหล่ทดสอบ {$tag} #{$i}";
        $partCode = strtoupper($tag) . '-P-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        $quantity = 20 + ($i % 9) * 3;
        $location = 'TEST-RACK-' . (($i % 4) + 1);

        $sql = "
            INSERT INTO parts (brand_id, part_name, part_code, quantity, unit, location, note)
            VALUES (" . qi($brandId) . ", " . q($conn, $partName) . ", " . q($conn, $partCode) . ", " . qi($quantity) . ", 'ชิ้น', " . q($conn, $location) . ", " . q($conn, "seed {$tag}") . ")
        ";
        runQuery($conn, $sql);

        $partId = intval($conn->insert_id);
        if ($partId > 0) {
            $newPartIds[] = $partId;
            $summary['parts']++;
        }

        $txSql = "
            INSERT INTO part_transactions (part_id, transaction_type, quantity, reference_type, reference_id, note, created_by, created_at)
            VALUES (" . qi($partId) . ", 'in', " . qi($quantity) . ", 'seed', " . qi($partId) . ", " . q($conn, "Seed part in {$tag}") . ", " . qi($stockId) . ", NOW())
        ";
        runQuery($conn, $txSql);
        $summary['part_transactions']++;
    }

    $partIds = array_values(array_unique(array_merge($existingPartIds, $newPartIds)));
    if (count($partIds) === 0) {
        throw new RuntimeException('No part records available for part_requests.');
    }

    // 2) Service queue data (received + pending + unassigned)
    for ($i = 1; $i <= $count; $i++) {
        $brandId = $brandIds[($i - 1) % count($brandIds)];
        $receivedDate = dateMinusDays(2 + $i); // include >=3 days for admin manual assign case
        $serial = $tag . '-Q-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

        $deviceSql = "
            INSERT INTO customer_devices (
                customer_name, brand, model, serial_number, issue_description,
                received_date, status, admin_note, images_before
            ) VALUES (
                " . q($conn, "ลูกค้าคิว {$i}") . ",
                " . q($conn, (string) $brandId) . ",
                " . q($conn, 'Queue-Model-' . (($i % 4) + 1)) . ",
                " . q($conn, $serial) . ",
                " . q($conn, 'เครื่องเปิดไม่ติด (ทดสอบคิว)') . ",
                " . q($conn, $receivedDate) . ",
                'received',
                " . q($conn, "seed {$tag} queue") . ",
                '[]'
            )
        ";
        runQuery($conn, $deviceSql);
        $deviceId = intval($conn->insert_id);
        $deviceIdsAll[] = $deviceId;
        $summary['customer_devices']++;

        $repairSql = "
            INSERT INTO repairs (
                customer_device_id, admin_id, service_id, sent_date, repair_status,
                service_note, repair_summary, completed_date, returned_to_admin_date
            ) VALUES (
                " . qi($deviceId) . ", " . qi($adminId) . ", NULL, NULL, 'pending',
                NULL, NULL, NULL, NULL
            )
        ";
        runQuery($conn, $repairSql);
        $repairId = intval($conn->insert_id);
        $repairIdsQueue[] = $repairId;
        $summary['repairs']++;

        $notifySql = "
            INSERT IGNORE INTO service_notifications (repair_id, customer_device_id, notification_type, created_at)
            VALUES (" . qi($repairId) . ", " . qi($deviceId) . ", 'repair_queue', NOW())
        ";
        runQuery($conn, $notifySql);
        if ($conn->affected_rows > 0) {
            $summary['service_notifications']++;
        }
    }

    // 3) Assigned repairs for service page
    $statusCycle = ['pending', 'in_progress', 'waiting_parts'];
    for ($i = 1; $i <= $count; $i++) {
        $brandId = $brandIds[($i - 1) % count($brandIds)];
        $serviceId = $serviceIds[($i - 1) % count($serviceIds)];
        $receivedDate = dateMinusDays(10 + $i);
        $sentDate = dateMinusDays(8 + $i);
        $repairStatus = $statusCycle[($i - 1) % count($statusCycle)];
        $serial = $tag . '-A-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

        $deviceSql = "
            INSERT INTO customer_devices (
                customer_name, brand, model, serial_number, issue_description,
                received_date, status, admin_note, images_before
            ) VALUES (
                " . q($conn, "ลูกค้าช่าง {$i}") . ",
                " . q($conn, (string) $brandId) . ",
                " . q($conn, 'Service-Model-' . (($i % 5) + 1)) . ",
                " . q($conn, $serial) . ",
                " . q($conn, 'อาการสุ่มสำหรับงานช่าง') . ",
                " . q($conn, $receivedDate) . ",
                'sent_to_service',
                " . q($conn, "seed {$tag} assigned") . ",
                '[]'
            )
        ";
        runQuery($conn, $deviceSql);
        $deviceId = intval($conn->insert_id);
        $deviceIdsAll[] = $deviceId;
        $summary['customer_devices']++;

        $repairSql = "
            INSERT INTO repairs (
                customer_device_id, admin_id, service_id, sent_date, repair_status,
                service_note, repair_summary, completed_date, returned_to_admin_date
            ) VALUES (
                " . qi($deviceId) . ", " . qi($adminId) . ", " . qi($serviceId) . ", " . q($conn, $sentDate) . ", " . q($conn, $repairStatus) . ",
                " . q($conn, "บันทึกช่าง {$tag}") . ", NULL, NULL, NULL
            )
        ";
        runQuery($conn, $repairSql);
        $repairIdsAssigned[] = intval($conn->insert_id);
        $summary['repairs']++;
    }

    // 4) Completed repairs (for admin_receive_from_service + close_job)
    for ($i = 1; $i <= $count; $i++) {
        $brandId = $brandIds[($i - 1) % count($brandIds)];
        $serviceId = $serviceIds[($i - 1) % count($serviceIds)];
        $receivedDate = dateMinusDays(22 + $i);
        $sentDate = dateMinusDays(20 + $i);
        $completedDate = dateMinusDays(3 + ($i % 7));
        $serial = $tag . '-C-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

        $deviceSql = "
            INSERT INTO customer_devices (
                customer_name, brand, model, serial_number, issue_description,
                received_date, status, admin_note, images_before
            ) VALUES (
                " . q($conn, "ลูกค้าเสร็จงาน {$i}") . ",
                " . q($conn, (string) $brandId) . ",
                " . q($conn, 'Complete-Model-' . (($i % 4) + 1)) . ",
                " . q($conn, $serial) . ",
                " . q($conn, 'ทดสอบงานซ่อมเสร็จ') . ",
                " . q($conn, $receivedDate) . ",
                'repaired',
                " . q($conn, "seed {$tag} completed") . ",
                '[]'
            )
        ";
        runQuery($conn, $deviceSql);
        $deviceId = intval($conn->insert_id);
        $deviceIdsAll[] = $deviceId;
        $summary['customer_devices']++;

        $repairSql = "
            INSERT INTO repairs (
                customer_device_id, admin_id, service_id, sent_date, repair_status,
                service_note, repair_summary, completed_date, returned_to_admin_date
            ) VALUES (
                " . qi($deviceId) . ", " . qi($adminId) . ", " . qi($serviceId) . ", " . q($conn, $sentDate) . ", 'completed',
                " . q($conn, "ซ่อมเสร็จ {$tag}") . ",
                " . q($conn, "สรุปงานซ่อม {$tag}") . ",
                " . q($conn, $completedDate) . ",
                NULL
            )
        ";
        runQuery($conn, $repairSql);
        $repairIdsCompleted[] = intval($conn->insert_id);
        $summary['repairs']++;
    }

    // 5) Closed history data (for admin_return_history)
    for ($i = 1; $i <= $count; $i++) {
        $brandId = $brandIds[($i - 1) % count($brandIds)];
        $serviceId = $serviceIds[($i - 1) % count($serviceIds)];
        $receivedDate = dateMinusDays(40 + $i);
        $returnDate = dateMinusDays(15 + $i);
        $returnedToAdminDate = dateMinusDays(16 + $i);
        $serial = $tag . '-H-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

        $deviceSql = "
            INSERT INTO customer_devices (
                customer_name, brand, model, serial_number, issue_description,
                received_date, customer_return_date, status, admin_note, images_before
            ) VALUES (
                " . q($conn, "ลูกค้าปิดงาน {$i}") . ",
                " . q($conn, (string) $brandId) . ",
                " . q($conn, 'History-Model-' . (($i % 3) + 1)) . ",
                " . q($conn, $serial) . ",
                " . q($conn, 'ประวัติงานปิดแล้ว') . ",
                " . q($conn, $receivedDate) . ",
                " . q($conn, $returnDate) . ",
                'closed',
                " . q($conn, "seed {$tag} closed") . ",
                '[]'
            )
        ";
        runQuery($conn, $deviceSql);
        $deviceId = intval($conn->insert_id);
        $deviceIdsAll[] = $deviceId;
        $summary['customer_devices']++;

        $repairSql = "
            INSERT INTO repairs (
                customer_device_id, admin_id, service_id, sent_date, repair_status,
                service_note, repair_summary, completed_date, returned_to_admin_date
            ) VALUES (
                " . qi($deviceId) . ", " . qi($adminId) . ", " . qi($serviceId) . ", " . q($conn, dateMinusDays(35 + $i)) . ", 'returned_to_admin',
                " . q($conn, "ส่งกลับแอดมิน {$tag}") . ",
                " . q($conn, "งานปิดแล้ว {$tag}") . ",
                " . q($conn, dateMinusDays(18 + $i)) . ",
                " . q($conn, $returnedToAdminDate) . "
            )
        ";
        runQuery($conn, $repairSql);
        $repairIdsClosed[] = intval($conn->insert_id);
        $summary['repairs']++;
    }

    // 6) Seed part_requests (pending + history)
    $repairPool = array_values(array_unique(array_merge($repairIdsAssigned, $repairIdsCompleted, $repairIdsClosed)));
    if (count($repairPool) === 0) {
        throw new RuntimeException('Repair pool is empty for part_requests.');
    }

    // pending list
    for ($i = 1; $i <= $count; $i++) {
        $repairId = $repairPool[($i - 1) % count($repairPool)];
        $partId = $partIds[($i - 1) % count($partIds)];
        $qty = ($i % 3) + 1;

        $sql = "
            INSERT INTO part_requests (
                repair_id, part_id, quantity, request_date, requested_by, approved_by, status, note
            ) VALUES (
                " . qi($repairId) . ",
                " . qi($partId) . ",
                " . qi($qty) . ",
                " . q($conn, dateMinusDays(2 + ($i % 5))) . ",
                " . qi($serviceIds[0]) . ",
                NULL,
                'pending',
                " . q($conn, "คำขอทดสอบ pending {$tag} #{$i}") . "
            )
        ";
        runQuery($conn, $sql);
        $summary['part_requests']++;
    }

    // approved/rejected history list (12 items total when count=12)
    for ($i = 1; $i <= $count; $i++) {
        $repairId = $repairPool[($i + 3) % count($repairPool)];
        $partId = $partIds[($i + 5) % count($partIds)];
        $qty = ($i % 2) + 1;
        $status = ($i % 2 === 0) ? 'approved' : 'rejected';
        $approverId = ($status === 'approved') ? $stockId : $adminId;

        $sql = "
            INSERT INTO part_requests (
                repair_id, part_id, quantity, request_date, requested_by, approved_by, status, note
            ) VALUES (
                " . qi($repairId) . ",
                " . qi($partId) . ",
                " . qi($qty) . ",
                " . q($conn, dateMinusDays(5 + ($i % 8))) . ",
                " . qi($serviceIds[0]) . ",
                " . qi($approverId) . ",
                " . q($conn, $status) . ",
                " . q($conn, "คำขอทดสอบ {$status} {$tag} #{$i}") . "
            )
        ";
        runQuery($conn, $sql);
        $requestId = intval($conn->insert_id);
        $summary['part_requests']++;

        if ($status === 'approved') {
            // Optional stock effect for realism.
            runQuery($conn, "UPDATE parts SET quantity = GREATEST(quantity - " . qi($qty) . ", 0) WHERE id = " . qi($partId));

            $txSql = "
                INSERT INTO part_transactions (part_id, transaction_type, quantity, reference_type, reference_id, note, created_by, created_at)
                VALUES (" . qi($partId) . ", 'out', " . qi($qty) . ", 'part_request', " . qi($requestId) . ", " . q($conn, "Seed approved request {$tag}") . ", " . qi($stockId) . ", NOW())
            ";
            runQuery($conn, $txSql);
            $summary['part_transactions']++;
        }
    }

    // 7) Seed stock devices + borrow/maintenance history
    $statusCycleStock = ['Available', 'Borrowed', 'Maintenance', 'Broken', 'Fixed'];
    for ($i = 1; $i <= $count; $i++) {
        $brandId = $brandIds[($i - 1) % count($brandIds)];
        $stockStatus = $statusCycleStock[($i - 1) % count($statusCycleStock)];
        $serial = $tag . '-M-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);

        $sql = "
            INSERT INTO stock_devices (brand_id, model, serial_number, status, location, note)
            VALUES (
                " . qi($brandId) . ",
                " . q($conn, 'Machine-Model-' . (($i % 6) + 1)) . ",
                " . q($conn, $serial) . ",
                " . q($conn, $stockStatus) . ",
                " . q($conn, 'ZONE-' . (($i % 4) + 1)) . ",
                " . q($conn, "seed {$tag}") . "
            )
        ";
        runQuery($conn, $sql);
        $machineId = intval($conn->insert_id);
        $summary['stock_devices']++;

        if ($stockStatus === 'Borrowed') {
            $borrowSql = "
                INSERT INTO borrow_logs (machine_id, borrower_name, department, borrow_date, due_date, return_date, status, note)
                VALUES (
                    " . qi($machineId) . ",
                    " . q($conn, "ผู้ยืมทดสอบ {$i}") . ",
                    " . q($conn, 'หน่วยงานทดสอบ') . ",
                    " . q($conn, dateMinusDays(1 + ($i % 3))) . ",
                    " . q($conn, dateMinusDays(-3 + ($i % 2))) . ",
                    NULL,
                    'borrowing',
                    " . q($conn, "seed {$tag} borrowed") . "
                )
            ";
            runQuery($conn, $borrowSql);
            $summary['borrow_logs']++;
        } elseif ($stockStatus === 'Available') {
            $borrowSql = "
                INSERT INTO borrow_logs (machine_id, borrower_name, department, borrow_date, due_date, return_date, status, note)
                VALUES (
                    " . qi($machineId) . ",
                    " . q($conn, "ผู้ยืมย้อนหลัง {$i}") . ",
                    " . q($conn, 'ฝ่ายทดสอบ') . ",
                    " . q($conn, dateMinusDays(12 + $i)) . ",
                    " . q($conn, dateMinusDays(10 + $i)) . ",
                    " . q($conn, dateMinusDays(9 + $i)) . ",
                    'returned',
                    " . q($conn, "seed {$tag} returned history") . "
                )
            ";
            runQuery($conn, $borrowSql);
            $summary['borrow_logs']++;
        } elseif ($stockStatus === 'Maintenance') {
            $maintSql = "
                INSERT INTO maintenance_logs (machine_id, start_date, end_date, status, note, started_by, completed_by)
                VALUES (
                    " . qi($machineId) . ",
                    " . q($conn, dateMinusDays(4 + ($i % 5))) . ",
                    NULL,
                    'in_progress',
                    " . q($conn, "seed {$tag} maintenance in progress") . ",
                    " . qi($stockId) . ",
                    NULL
                )
            ";
            runQuery($conn, $maintSql);
            $summary['maintenance_logs']++;
        } elseif ($stockStatus === 'Broken' || $stockStatus === 'Fixed') {
            $maintSql = "
                INSERT INTO maintenance_logs (machine_id, start_date, end_date, status, note, started_by, completed_by)
                VALUES (
                    " . qi($machineId) . ",
                    " . q($conn, dateMinusDays(20 + ($i % 6))) . ",
                    " . q($conn, dateMinusDays(15 + ($i % 6))) . ",
                    'completed',
                    " . q($conn, "seed {$tag} maintenance completed") . ",
                    " . qi($stockId) . ",
                    " . qi($stockId) . "
                )
            ";
            runQuery($conn, $maintSql);
            $summary['maintenance_logs']++;
        }
    }

    // 8) Activity logs for admin activity page
    for ($i = 1; $i <= $count; $i++) {
        $entityRepairId = $repairIdsAssigned[($i - 1) % count($repairIdsAssigned)] ?? null;
        $detail = json_encode(
            ['seed_tag' => $tag, 'seq' => $i, 'source' => 'seed_real_test_data'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($detail === false) {
            $detail = '{}';
        }

        $sql = "
            INSERT INTO activity_logs (
                user_id, role, username, action, entity_type, entity_id, status, detail_json, ip_address, created_at
            ) VALUES (
                " . qi($adminId) . ",
                'admin',
                'seed_bot',
                'seed_demo_data',
                'repair',
                " . qi($entityRepairId) . ",
                'success',
                " . q($conn, $detail) . ",
                '127.0.0.1',
                NOW()
            )
        ";
        runQuery($conn, $sql);
        $summary['activity_logs']++;
    }

    $conn->commit();

    out("=== Seed Completed ===");
    out("Tag: {$tag}");
    out("Count per module: {$count}");
    out("");
    out("Inserted summary:");
    foreach ($summary as $table => $num) {
        out("- {$table}: {$num}");
    }

    out("");
    out("Sample lookup commands:");
    out("  SELECT COUNT(*) FROM customer_devices WHERE serial_number LIKE '" . $tag . "%';");
    out("  SELECT COUNT(*) FROM repairs r JOIN customer_devices cd ON cd.id=r.customer_device_id WHERE cd.serial_number LIKE '" . $tag . "%';");
    out("  SELECT COUNT(*) FROM stock_devices WHERE serial_number LIKE '" . $tag . "%';");
    exit(0);
} catch (Throwable $e) {
    if ($conn->errno) {
        // no-op, used only to avoid static analysis warning in older runtimes
    }
    if ($conn->connect_errno === 0) {
        $conn->rollback();
    }
    fail($e->getMessage());
}

