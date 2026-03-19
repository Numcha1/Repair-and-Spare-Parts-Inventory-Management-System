<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/../src/config/config.php';
require_once __DIR__ . '/../src/helpers/service_notification_helper.php';
require_once __DIR__ . '/../src/helpers/activity_log_helper.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    fwrite(STDERR, "Database connection is not available.\n");
    exit(1);
}

$passCount = 0;
$failCount = 0;
$failDetails = [];

$context = [
    'tag' => 'smoke_' . date('Ymd_His') . '_' . mt_rand(1000, 9999),
    'admin_id' => 0,
    'service_id' => 0,
    'service_username' => '',
    'created_user_ids' => [],
    'device_id' => 0,
    'repair_id' => 0,
    'notification_id' => 0,
];

function printLine($message)
{
    fwrite(STDOUT, $message . PHP_EOL);
}

function recordResult($ok, $message, $fatal = false)
{
    global $passCount, $failCount, $failDetails;

    if ($ok) {
        $passCount++;
        printLine("[PASS] " . $message);
        return true;
    }

    $failCount++;
    $failDetails[] = $message;
    printLine("[FAIL] " . $message);

    if ($fatal) {
        throw new RuntimeException($message);
    }

    return false;
}

function bindParams(mysqli_stmt $stmt, $types, array &$params)
{
    if ($types === '') {
        return;
    }

    $bind = [$types];
    foreach ($params as $index => $value) {
        $bind[] = &$params[$index];
    }

    if (!call_user_func_array([$stmt, 'bind_param'], $bind)) {
        throw new RuntimeException('bind_param failed: ' . $stmt->error);
    }
}

function fetchAssoc(mysqli $conn, $sql, $types = '', array $params = [])
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Prepare failed: ' . $conn->error);
    }

    bindParams($stmt, $types, $params);

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Execute failed: ' . $error);
    }

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

function fetchScalar(mysqli $conn, $sql, $types = '', array $params = [])
{
    $row = fetchAssoc($conn, $sql, $types, $params);
    if (!$row) {
        return null;
    }

    foreach ($row as $value) {
        return $value;
    }

    return null;
}

function execSql(mysqli $conn, $sql, $types = '', array $params = [])
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Prepare failed: ' . $conn->error);
    }

    bindParams($stmt, $types, $params);

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Execute failed: ' . $error);
    }

    $meta = [
        'affected_rows' => $stmt->affected_rows,
        'insert_id' => $stmt->insert_id,
    ];

    $stmt->close();
    return $meta;
}

function ensureUserByRole(mysqli $conn, $role, $tag)
{
    $row = fetchAssoc(
        $conn,
        'SELECT id, username FROM users WHERE role = ? ORDER BY id ASC LIMIT 1',
        's',
        [$role]
    );

    if ($row) {
        return [
            'id' => intval($row['id']),
            'username' => (string)$row['username'],
            'created' => false,
        ];
    }

    $username = strtolower($role) . '_smoke_' . substr(md5($tag . $role), 0, 8);
    $password = md5('smoke123');
    $fullName = 'Smoke ' . ucfirst($role);

    $meta = execSql(
        $conn,
        'INSERT INTO users (username, password, role, full_name) VALUES (?, ?, ?, ?)',
        'ssss',
        [$username, $password, $role, $fullName]
    );

    return [
        'id' => intval($meta['insert_id']),
        'username' => $username,
        'created' => true,
    ];
}

function cleanupSmokeData(mysqli $conn, array $context)
{
    $tag = (string)$context['tag'];

    try {
        $likePattern = '%' . $tag . '%';
        execSql(
            $conn,
            "DELETE FROM activity_logs WHERE action = 'smoke_test_action' AND detail_json LIKE ?",
            's',
            [$likePattern]
        );
    } catch (Throwable $e) {
        printLine('[WARN] cleanup activity_logs: ' . $e->getMessage());
    }

    if (!empty($context['repair_id'])) {
        try {
            execSql(
                $conn,
                'DELETE FROM service_notification_reads WHERE notification_id IN (SELECT id FROM service_notifications WHERE repair_id = ?)',
                'i',
                [intval($context['repair_id'])]
            );
        } catch (Throwable $e) {
            printLine('[WARN] cleanup service_notification_reads: ' . $e->getMessage());
        }
    }

    if (!empty($context['notification_id'])) {
        try {
            execSql($conn, 'DELETE FROM service_notification_reads WHERE notification_id = ?', 'i', [intval($context['notification_id'])]);
        } catch (Throwable $e) {
            printLine('[WARN] cleanup service_notification_reads by id: ' . $e->getMessage());
        }
    }

    if (!empty($context['repair_id'])) {
        try {
            execSql($conn, 'DELETE FROM service_notifications WHERE repair_id = ?', 'i', [intval($context['repair_id'])]);
        } catch (Throwable $e) {
            printLine('[WARN] cleanup service_notifications: ' . $e->getMessage());
        }
    }

    if (!empty($context['repair_id'])) {
        try {
            execSql($conn, 'DELETE FROM repairs WHERE id = ?', 'i', [intval($context['repair_id'])]);
        } catch (Throwable $e) {
            printLine('[WARN] cleanup repairs: ' . $e->getMessage());
        }
    }

    if (!empty($context['device_id'])) {
        try {
            execSql($conn, 'DELETE FROM customer_devices WHERE id = ?', 'i', [intval($context['device_id'])]);
        } catch (Throwable $e) {
            printLine('[WARN] cleanup customer_devices: ' . $e->getMessage());
        }
    }

    if (!empty($context['created_user_ids']) && is_array($context['created_user_ids'])) {
        foreach ($context['created_user_ids'] as $userId) {
            try {
                execSql($conn, 'DELETE FROM users WHERE id = ?', 'i', [intval($userId)]);
            } catch (Throwable $e) {
                printLine('[WARN] cleanup users: ' . $e->getMessage());
            }
        }
    }
}

printLine('=== Fusion Stock Smoke Test ===');
printLine('Tag: ' . $context['tag']);

try {
    recordResult($conn->ping(), 'Database connection is healthy', true);

    serviceNotificationsEnsureSchema($conn);
    activityLogEnsureSchema($conn);

    $requiredTables = [
        'users',
        'customer_devices',
        'repairs',
        'service_notifications',
        'service_notification_reads',
        'activity_logs',
    ];
    foreach ($requiredTables as $tableName) {
        $tableEsc = $conn->real_escape_string($tableName);
        $exists = $conn->query("SHOW TABLES LIKE '{$tableEsc}'");
        recordResult($exists && $exists->num_rows === 1, "Table exists: {$tableName}", true);
    }

    $adminUser = ensureUserByRole($conn, 'admin', $context['tag']);
    $serviceUser = ensureUserByRole($conn, 'service', $context['tag']);

    $context['admin_id'] = intval($adminUser['id']);
    $context['service_id'] = intval($serviceUser['id']);
    $context['service_username'] = (string)$serviceUser['username'];

    if (!empty($adminUser['created'])) {
        $context['created_user_ids'][] = $context['admin_id'];
    }
    if (!empty($serviceUser['created'])) {
        $context['created_user_ids'][] = $context['service_id'];
    }

    recordResult($context['admin_id'] > 0, 'Admin user is available', true);
    recordResult($context['service_id'] > 0, 'Service user is available', true);

    $serialNumber = 'SMK-' . strtoupper(substr(md5($context['tag']), 0, 10));
    $adminNote = 'smoke test: receive device';
    $imagesBefore = '[]';

    $deviceInsert = execSql(
        $conn,
        "INSERT INTO customer_devices (
            customer_name, brand, model, serial_number, issue_description,
            received_date, status, admin_note, images_before
        ) VALUES (?, ?, ?, ?, ?, CURDATE(), 'received', ?, ?)",
        'sssssss',
        ['Smoke Customer', 'SMOKE_BRAND', 'Model-X', $serialNumber, 'Boot loop', $adminNote, $imagesBefore]
    );

    $context['device_id'] = intval($deviceInsert['insert_id']);
    recordResult($context['device_id'] > 0, 'Create test customer device', true);

    $repairInsert = execSql(
        $conn,
        "INSERT INTO repairs (
            customer_device_id, admin_id, service_id, sent_date, repair_status,
            service_note, repair_summary, completed_date, returned_to_admin_date
        ) VALUES (?, ?, NULL, NULL, 'pending', NULL, NULL, NULL, NULL)",
        'ii',
        [$context['device_id'], $context['admin_id']]
    );
    $context['repair_id'] = intval($repairInsert['insert_id']);
    recordResult($context['repair_id'] > 0, 'Create test repair (pending)', true);

    serviceNotificationsSync($conn);
    $notificationRow = fetchAssoc(
        $conn,
        'SELECT id FROM service_notifications WHERE repair_id = ? LIMIT 1',
        'i',
        [$context['repair_id']]
    );
    $context['notification_id'] = intval($notificationRow['id'] ?? 0);
    recordResult($context['notification_id'] > 0, 'Notification created for pending queue', true);

    $unreadItems = serviceNotificationsGetUnreadItems($conn, $context['service_id'], 20);
    $foundInUnread = false;
    foreach ($unreadItems as $item) {
        if (intval($item['repair_id'] ?? 0) === $context['repair_id']) {
            $foundInUnread = true;
            break;
        }
    }
    recordResult($foundInUnread, 'Unread notification list includes new repair', true);

    $markedRead = serviceNotificationsMarkReadByRepairId($conn, $context['service_id'], $context['repair_id']);
    recordResult($markedRead === true, 'Mark notification as read by repair_id', true);

    $markedReadAgain = serviceNotificationsMarkReadByRepairId($conn, $context['service_id'], $context['repair_id']);
    recordResult($markedReadAgain === false, 'Marking same notification again does not duplicate', true);

    $readCount = intval(fetchScalar(
        $conn,
        'SELECT COUNT(*) AS c FROM service_notification_reads WHERE user_id = ? AND notification_id = ?',
        'ii',
        [$context['service_id'], $context['notification_id']]
    ));
    recordResult($readCount === 1, 'Read state stored exactly once', true);

    $conn->begin_transaction();
    try {
        $lockRow = fetchAssoc(
            $conn,
            "SELECT r.service_id, r.repair_status, cd.id AS device_id, cd.status AS device_status
             FROM repairs r
             JOIN customer_devices cd ON cd.id = r.customer_device_id
             WHERE r.id = ?
             FOR UPDATE",
            'i',
            [$context['repair_id']]
        );

        if (!$lockRow) {
            throw new RuntimeException('Repair row not found during claim.');
        }

        if (
            intval($lockRow['service_id'] ?? 0) !== 0 ||
            (string)($lockRow['repair_status'] ?? '') !== 'pending' ||
            (string)($lockRow['device_status'] ?? '') !== 'received'
        ) {
            throw new RuntimeException('Repair/device status mismatch before claim.');
        }

        $claimMeta = execSql(
            $conn,
            "UPDATE repairs
             SET service_id = ?, sent_date = CURDATE()
             WHERE id = ? AND service_id IS NULL AND repair_status = 'pending'",
            'ii',
            [$context['service_id'], $context['repair_id']]
        );
        if (intval($claimMeta['affected_rows']) !== 1) {
            throw new RuntimeException('Claim repair update affected unexpected rows.');
        }

        $deviceMeta = execSql(
            $conn,
            "UPDATE customer_devices
             SET status = 'sent_to_service'
             WHERE id = ? AND status = 'received'",
            'i',
            [$context['device_id']]
        );
        if (intval($deviceMeta['affected_rows']) !== 1) {
            throw new RuntimeException('Device status update affected unexpected rows.');
        }

        execSql(
            $conn,
            "INSERT IGNORE INTO service_notification_reads (user_id, notification_id, read_at)
             SELECT ?, sn.id, NOW()
             FROM service_notifications sn
             WHERE sn.repair_id = ?
             LIMIT 1",
            'ii',
            [$context['service_id'], $context['repair_id']]
        );

        $conn->commit();
        recordResult(true, 'Service claim flow updates repair and device status', true);
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    $repairAfterClaim = fetchAssoc(
        $conn,
        'SELECT service_id, repair_status, sent_date FROM repairs WHERE id = ?',
        'i',
        [$context['repair_id']]
    );
    $deviceAfterClaim = fetchAssoc(
        $conn,
        'SELECT status FROM customer_devices WHERE id = ?',
        'i',
        [$context['device_id']]
    );

    recordResult(
        intval($repairAfterClaim['service_id'] ?? 0) === $context['service_id'] &&
        (string)($repairAfterClaim['repair_status'] ?? '') === 'pending' &&
        !empty($repairAfterClaim['sent_date']),
        'Claimed repair saved with service_id and sent_date',
        true
    );
    recordResult(
        (string)($deviceAfterClaim['status'] ?? '') === 'sent_to_service',
        'Device status changed to sent_to_service after claim',
        true
    );

    $conn->begin_transaction();
    try {
        $completeMeta = execSql(
            $conn,
            "UPDATE repairs
             SET repair_status = ?, service_note = ?, repair_summary = ?, completed_date = CURDATE()
             WHERE id = ? AND service_id = ?",
            'sssii',
            ['completed', 'smoke service note', 'smoke repair summary', $context['repair_id'], $context['service_id']]
        );
        if (intval($completeMeta['affected_rows']) !== 1) {
            throw new RuntimeException('Complete repair update affected unexpected rows.');
        }

        $deviceDoneMeta = execSql(
            $conn,
            "UPDATE customer_devices
             SET status = 'repaired'
             WHERE id = ?",
            'i',
            [$context['device_id']]
        );
        if (intval($deviceDoneMeta['affected_rows']) !== 1) {
            throw new RuntimeException('Set repaired status affected unexpected rows.');
        }

        $conn->commit();
        recordResult(true, 'Complete repair flow updates repair and device', true);
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    $repairAfterDone = fetchAssoc(
        $conn,
        'SELECT repair_status, completed_date FROM repairs WHERE id = ?',
        'i',
        [$context['repair_id']]
    );
    $deviceAfterDone = fetchAssoc(
        $conn,
        'SELECT status FROM customer_devices WHERE id = ?',
        'i',
        [$context['device_id']]
    );

    recordResult(
        (string)($repairAfterDone['repair_status'] ?? '') === 'completed' &&
        !empty($repairAfterDone['completed_date']),
        'Repair status is completed with completed_date',
        true
    );
    recordResult(
        (string)($deviceAfterDone['status'] ?? '') === 'repaired',
        'Device status is repaired after completion',
        true
    );

    $GLOBALS['_SESSION'] = [
        'user_id' => $context['service_id'],
        'role' => 'service',
        'username' => $context['service_username'],
    ];
    $_SERVER['REQUEST_URI'] = '/tests/run_smoke.php';

    $logOk = activityLogWrite(
        $conn,
        'smoke_test_action',
        'repair',
        $context['repair_id'],
        ['tag' => $context['tag'], 'step' => 'activity_log_check'],
        'success'
    );
    recordResult($logOk === true, 'Activity log insert works', true);

    $activityCount = intval(fetchScalar(
        $conn,
        "SELECT COUNT(*) AS c
         FROM activity_logs
         WHERE action = 'smoke_test_action'
           AND entity_type = 'repair'
           AND entity_id = ?
           AND detail_json LIKE ?",
        'is',
        [$context['repair_id'], '%' . $context['tag'] . '%']
    ));
    recordResult($activityCount >= 1, 'Activity log row can be queried back', true);
} catch (Throwable $e) {
    recordResult(false, 'Smoke test aborted: ' . $e->getMessage());
} finally {
    cleanupSmokeData($conn, $context);
}

printLine('');
printLine('=== Summary ===');
printLine('PASS: ' . $passCount);
printLine('FAIL: ' . $failCount);

if ($failCount > 0) {
    printLine('Failed checks:');
    foreach ($failDetails as $detail) {
        printLine('- ' . $detail);
    }
    exit(1);
}

printLine('All smoke tests passed.');
exit(0);

