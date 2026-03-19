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

function failAndExit($message, $code = 1)
{
    fwrite(STDERR, "[ERROR] " . $message . PHP_EOL);
    exit($code);
}

function usage()
{
    out("Archive old closed jobs to archive tables.");
    out("");
    out("Usage:");
    out("  php scripts/archive_old_jobs.php [--months=6] [--batch=200] [--max-batches=0] [--dry-run]");
    out("");
    out("Options:");
    out("  --months=N        Archive jobs older than N months (default: 6)");
    out("  --batch=N         Max customer devices per batch (default: 200)");
    out("  --max-batches=N   Limit number of batches per run (default: 0 = unlimited)");
    out("  --dry-run         Preview counts only, no data changes");
    out("  --help            Show this help");
}

function tableExists(mysqli $conn, $table)
{
    $tableEsc = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$tableEsc}'");
    return $result && $result->num_rows > 0;
}

function columnExists(mysqli $conn, $table, $column)
{
    $tableEsc = $conn->real_escape_string($table);
    $columnEsc = $conn->real_escape_string($column);
    $sql = "
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = '{$tableEsc}'
          AND COLUMN_NAME = '{$columnEsc}'
        LIMIT 1
    ";
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

function indexExists(mysqli $conn, $table, $index)
{
    $tableEsc = $conn->real_escape_string($table);
    $indexEsc = $conn->real_escape_string($index);
    $sql = "
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = '{$tableEsc}'
          AND INDEX_NAME = '{$indexEsc}'
        LIMIT 1
    ";
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

function runSchemaChange(mysqli $conn, $sql, array $ignoredErrorCodes = [])
{
    if ($conn->query($sql)) {
        return;
    }

    $errno = intval($conn->errno);
    if (in_array($errno, $ignoredErrorCodes, true)) {
        return;
    }

    throw new RuntimeException("Schema change failed ({$errno}): " . $conn->error);
}

function ensureArchiveTable(mysqli $conn, $sourceTable, $archiveTable)
{
    if (!tableExists($conn, $sourceTable)) {
        throw new RuntimeException("Source table not found: {$sourceTable}");
    }

    if (!$conn->query("CREATE TABLE IF NOT EXISTS `{$archiveTable}` LIKE `{$sourceTable}`")) {
        throw new RuntimeException("Cannot create archive table {$archiveTable}: " . $conn->error);
    }

    if (!columnExists($conn, $archiveTable, 'archived_at')) {
        runSchemaChange(
            $conn,
            "ALTER TABLE `{$archiveTable}` ADD COLUMN `archived_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
            [1060]
        );
    }

    if (!columnExists($conn, $archiveTable, 'archive_batch')) {
        runSchemaChange(
            $conn,
            "ALTER TABLE `{$archiveTable}` ADD COLUMN `archive_batch` VARCHAR(50) NOT NULL DEFAULT ''",
            [1060]
        );
    }

    if (!indexExists($conn, $archiveTable, 'idx_archived_at')) {
        runSchemaChange(
            $conn,
            "ALTER TABLE `{$archiveTable}` ADD INDEX `idx_archived_at` (`archived_at`)",
            [1061]
        );
    }

    if (!indexExists($conn, $archiveTable, 'idx_archive_batch')) {
        runSchemaChange(
            $conn,
            "ALTER TABLE `{$archiveTable}` ADD INDEX `idx_archive_batch` (`archive_batch`)",
            [1061]
        );
    }
}

function fetchIdList(mysqli $conn, $sql)
{
    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException("Query failed: " . $conn->error);
    }

    $ids = [];
    while ($row = $result->fetch_row()) {
        $ids[] = intval($row[0]);
    }
    return $ids;
}

function idsToInList(array $ids)
{
    if (empty($ids)) {
        return '';
    }
    return implode(',', array_map('intval', $ids));
}

function countByIdList(mysqli $conn, $table, $idColumn, array $ids)
{
    if (empty($ids)) {
        return 0;
    }
    $inList = idsToInList($ids);
    $sql = "SELECT COUNT(*) AS c FROM `{$table}` WHERE `{$idColumn}` IN ({$inList})";
    $result = $conn->query($sql);
    if (!$result) {
        throw new RuntimeException("Count failed on {$table}: " . $conn->error);
    }
    $row = $result->fetch_assoc();
    return intval($row['c'] ?? 0);
}

function fetchCandidateDeviceIds(mysqli $conn, $cutoffDate, $limit)
{
    $sql = "
        SELECT id
        FROM customer_devices
        WHERE status = 'closed'
          AND COALESCE(customer_return_date, received_date, DATE(created_at)) < ?
        ORDER BY COALESCE(customer_return_date, received_date, DATE(created_at)) ASC, id ASC
        LIMIT ?
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException("Prepare candidate query failed: " . $conn->error);
    }

    $stmt->bind_param('si', $cutoffDate, $limit);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException("Execute candidate query failed: " . $error);
    }

    $result = $stmt->get_result();
    $ids = [];
    while ($row = $result->fetch_assoc()) {
        $ids[] = intval($row['id']);
    }
    $stmt->close();

    return $ids;
}

function totalCandidateCount(mysqli $conn, $cutoffDate)
{
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS c
        FROM customer_devices
        WHERE status = 'closed'
          AND COALESCE(customer_return_date, received_date, DATE(created_at)) < ?
    ");
    if (!$stmt) {
        throw new RuntimeException("Prepare total candidate query failed: " . $conn->error);
    }

    $stmt->bind_param('s', $cutoffDate);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException("Execute total candidate query failed: " . $error);
    }

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return intval($row['c'] ?? 0);
}

function archiveOneBatch(mysqli $conn, array $deviceIds, $batchTag, $includePartRequests = true, $dryRun = false)
{
    if (empty($deviceIds)) {
        return [
            'devices' => 0,
            'repairs' => 0,
            'images' => 0,
            'part_requests' => 0,
            'deleted_devices' => 0,
            'deleted_repairs' => 0,
            'deleted_images' => 0,
            'deleted_part_requests' => 0,
        ];
    }

    $deviceInList = idsToInList($deviceIds);
    $repairIds = fetchIdList($conn, "SELECT id FROM repairs WHERE customer_device_id IN ({$deviceInList})");
    $imageIds = fetchIdList($conn, "SELECT id FROM device_images WHERE device_id IN ({$deviceInList})");
    $partRequestIds = [];
    if ($includePartRequests && !empty($repairIds)) {
        $repairInList = idsToInList($repairIds);
        $partRequestIds = fetchIdList($conn, "SELECT id FROM part_requests WHERE repair_id IN ({$repairInList})");
    }

    $sourceCounts = [
        'devices' => count($deviceIds),
        'repairs' => count($repairIds),
        'images' => count($imageIds),
        'part_requests' => count($partRequestIds),
    ];

    if ($dryRun) {
        return $sourceCounts + [
            'deleted_devices' => 0,
            'deleted_repairs' => 0,
            'deleted_images' => 0,
            'deleted_part_requests' => 0,
        ];
    }

    $batchEsc = $conn->real_escape_string($batchTag);
    $deletedCounts = [
        'deleted_devices' => 0,
        'deleted_repairs' => 0,
        'deleted_images' => 0,
        'deleted_part_requests' => 0,
    ];

    $conn->begin_transaction();
    try {
        if (!$conn->query("
            INSERT IGNORE INTO customer_devices_archive
            SELECT cd.*, NOW() AS archived_at, '{$batchEsc}' AS archive_batch
            FROM customer_devices cd
            WHERE cd.id IN ({$deviceInList})
        ")) {
            throw new RuntimeException('Archive customer_devices failed: ' . $conn->error);
        }

        if (!empty($repairIds)) {
            if (!$conn->query("
                INSERT IGNORE INTO repairs_archive
                SELECT r.*, NOW() AS archived_at, '{$batchEsc}' AS archive_batch
                FROM repairs r
                WHERE r.id IN (" . idsToInList($repairIds) . ")
            ")) {
                throw new RuntimeException('Archive repairs failed: ' . $conn->error);
            }
        }

        if (!empty($imageIds)) {
            if (!$conn->query("
                INSERT IGNORE INTO device_images_archive
                SELECT di.*, NOW() AS archived_at, '{$batchEsc}' AS archive_batch
                FROM device_images di
                WHERE di.id IN (" . idsToInList($imageIds) . ")
            ")) {
                throw new RuntimeException('Archive device_images failed: ' . $conn->error);
            }
        }

        if ($includePartRequests && !empty($partRequestIds)) {
            if (!$conn->query("
                INSERT IGNORE INTO part_requests_archive
                SELECT pr.*, NOW() AS archived_at, '{$batchEsc}' AS archive_batch
                FROM part_requests pr
                WHERE pr.id IN (" . idsToInList($partRequestIds) . ")
            ")) {
                throw new RuntimeException('Archive part_requests failed: ' . $conn->error);
            }
        }

        $archivedDeviceCount = countByIdList($conn, 'customer_devices_archive', 'id', $deviceIds);
        if ($archivedDeviceCount < $sourceCounts['devices']) {
            throw new RuntimeException("Archive verify failed for customer_devices ({$archivedDeviceCount}/{$sourceCounts['devices']}).");
        }

        if (!empty($repairIds)) {
            $archivedRepairCount = countByIdList($conn, 'repairs_archive', 'id', $repairIds);
            if ($archivedRepairCount < $sourceCounts['repairs']) {
                throw new RuntimeException("Archive verify failed for repairs ({$archivedRepairCount}/{$sourceCounts['repairs']}).");
            }
        }

        if (!empty($imageIds)) {
            $archivedImageCount = countByIdList($conn, 'device_images_archive', 'id', $imageIds);
            if ($archivedImageCount < $sourceCounts['images']) {
                throw new RuntimeException("Archive verify failed for device_images ({$archivedImageCount}/{$sourceCounts['images']}).");
            }
        }

        if ($includePartRequests && !empty($partRequestIds)) {
            $archivedPartRequestCount = countByIdList($conn, 'part_requests_archive', 'id', $partRequestIds);
            if ($archivedPartRequestCount < $sourceCounts['part_requests']) {
                throw new RuntimeException("Archive verify failed for part_requests ({$archivedPartRequestCount}/{$sourceCounts['part_requests']}).");
            }
        }

        if ($includePartRequests && !empty($partRequestIds)) {
            if (!$conn->query("DELETE FROM part_requests WHERE id IN (" . idsToInList($partRequestIds) . ")")) {
                throw new RuntimeException('Delete part_requests failed: ' . $conn->error);
            }
            $deletedCounts['deleted_part_requests'] = max(0, intval($conn->affected_rows));
        }

        if (!empty($imageIds)) {
            if (!$conn->query("DELETE FROM device_images WHERE id IN (" . idsToInList($imageIds) . ")")) {
                throw new RuntimeException('Delete device_images failed: ' . $conn->error);
            }
            $deletedCounts['deleted_images'] = max(0, intval($conn->affected_rows));
        }

        if (!empty($repairIds)) {
            if (!$conn->query("DELETE FROM repairs WHERE id IN (" . idsToInList($repairIds) . ")")) {
                throw new RuntimeException('Delete repairs failed: ' . $conn->error);
            }
            $deletedCounts['deleted_repairs'] = max(0, intval($conn->affected_rows));
        }

        if (!$conn->query("DELETE FROM customer_devices WHERE id IN ({$deviceInList})")) {
            throw new RuntimeException('Delete customer_devices failed: ' . $conn->error);
        }
        $deletedCounts['deleted_devices'] = max(0, intval($conn->affected_rows));

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return $sourceCounts + $deletedCounts;
}

$options = [
    'months' => 6,
    'batch' => 200,
    'max_batches' => 0,
    'dry_run' => false,
];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        usage();
        exit(0);
    }
    if ($arg === '--dry-run') {
        $options['dry_run'] = true;
        continue;
    }
    if (preg_match('/^--months=(\d+)$/', $arg, $m)) {
        $options['months'] = intval($m[1]);
        continue;
    }
    if (preg_match('/^--batch=(\d+)$/', $arg, $m)) {
        $options['batch'] = intval($m[1]);
        continue;
    }
    if (preg_match('/^--max-batches=(\d+)$/', $arg, $m)) {
        $options['max_batches'] = intval($m[1]);
        continue;
    }

    failAndExit("Unknown option: {$arg}");
}

if ($options['months'] < 1 || $options['months'] > 120) {
    failAndExit('--months must be between 1 and 120.');
}
if ($options['batch'] < 1 || $options['batch'] > 2000) {
    failAndExit('--batch must be between 1 and 2000.');
}
if ($options['max_batches'] < 0) {
    failAndExit('--max-batches must be >= 0.');
}

$cutoffDate = (new DateTimeImmutable('today'))->modify('-' . $options['months'] . ' months')->format('Y-m-d');
$supportsPartRequests = tableExists($conn, 'part_requests');

try {
    ensureArchiveTable($conn, 'customer_devices', 'customer_devices_archive');
    ensureArchiveTable($conn, 'repairs', 'repairs_archive');
    ensureArchiveTable($conn, 'device_images', 'device_images_archive');
    if ($supportsPartRequests) {
        ensureArchiveTable($conn, 'part_requests', 'part_requests_archive');
    }
} catch (Throwable $e) {
    failAndExit($e->getMessage());
}

out('=== Archive Old Jobs ===');
out('Cutoff date: ' . $cutoffDate);
out('Months: ' . $options['months']);
out('Batch size: ' . $options['batch']);
out('Dry run: ' . ($options['dry_run'] ? 'yes' : 'no'));
out('Part requests archive: ' . ($supportsPartRequests ? 'enabled' : 'skipped'));
out('');

try {
    $candidateTotal = totalCandidateCount($conn, $cutoffDate);
} catch (Throwable $e) {
    failAndExit($e->getMessage());
}

out('Total candidate customer devices: ' . $candidateTotal);
if ($candidateTotal === 0) {
    out('No data to archive.');
    exit(0);
}

if ($options['dry_run']) {
    try {
        $previewIds = fetchCandidateDeviceIds($conn, $cutoffDate, $options['batch']);
        $previewStats = archiveOneBatch($conn, $previewIds, 'DRYRUN', $supportsPartRequests, true);
    } catch (Throwable $e) {
        failAndExit($e->getMessage());
    }

    out('Preview batch size: ' . count($previewIds));
    out('Would archive devices: ' . intval($previewStats['devices']));
    out('Would archive repairs: ' . intval($previewStats['repairs']));
    out('Would archive images: ' . intval($previewStats['images']));
    out('Would archive part requests: ' . intval($previewStats['part_requests']));
    out('Dry-run complete. No data changed.');
    exit(0);
}

$batchNo = 0;
$totals = [
    'devices' => 0,
    'repairs' => 0,
    'images' => 0,
    'part_requests' => 0,
    'deleted_devices' => 0,
    'deleted_repairs' => 0,
    'deleted_images' => 0,
    'deleted_part_requests' => 0,
];

while (true) {
    if ($options['max_batches'] > 0 && $batchNo >= $options['max_batches']) {
        out('Reached max batches limit: ' . $options['max_batches']);
        break;
    }

    try {
        $deviceIds = fetchCandidateDeviceIds($conn, $cutoffDate, $options['batch']);
    } catch (Throwable $e) {
        failAndExit($e->getMessage());
    }

    if (empty($deviceIds)) {
        break;
    }

    $batchNo++;
    $batchTag = 'ARC' . date('Ymd_His') . '_' . str_pad((string)$batchNo, 4, '0', STR_PAD_LEFT);

    try {
        $stats = archiveOneBatch($conn, $deviceIds, $batchTag, $supportsPartRequests, false);
    } catch (Throwable $e) {
        failAndExit('Batch ' . $batchNo . ' failed: ' . $e->getMessage());
    }

    foreach ($totals as $key => $value) {
        if (isset($stats[$key])) {
            $totals[$key] += intval($stats[$key]);
        }
    }

    out("Batch {$batchNo} ({$batchTag})");
    out('  archived devices: ' . intval($stats['devices']) . ' | deleted: ' . intval($stats['deleted_devices']));
    out('  archived repairs: ' . intval($stats['repairs']) . ' | deleted: ' . intval($stats['deleted_repairs']));
    out('  archived images: ' . intval($stats['images']) . ' | deleted: ' . intval($stats['deleted_images']));
    out('  archived part requests: ' . intval($stats['part_requests']) . ' | deleted: ' . intval($stats['deleted_part_requests']));
}

$remaining = 0;
try {
    $remaining = totalCandidateCount($conn, $cutoffDate);
} catch (Throwable $e) {
    out('[WARN] Could not calculate remaining candidates: ' . $e->getMessage());
}

out('');
out('=== Archive Summary ===');
out('Batches processed: ' . $batchNo);
out('Total archived devices: ' . $totals['devices']);
out('Total archived repairs: ' . $totals['repairs']);
out('Total archived images: ' . $totals['images']);
out('Total archived part requests: ' . $totals['part_requests']);
out('Remaining candidates: ' . $remaining);

exit(0);
