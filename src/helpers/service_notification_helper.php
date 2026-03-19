<?php

if (!function_exists('serviceNotificationsSessionGetInt')) {
    function serviceNotificationsSessionGetInt($key, $default = 0)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return intval($default);
        }
        return intval($_SESSION[$key] ?? $default);
    }
}

if (!function_exists('serviceNotificationsSessionSetInt')) {
    function serviceNotificationsSessionSetInt($key, $value)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION[$key] = intval($value);
    }
}

if (!function_exists('serviceNotificationsDbName')) {
    function serviceNotificationsDbName(mysqli $conn)
    {
        static $db_name = null;
        if ($db_name !== null) {
            return $db_name;
        }

        $result = $conn->query('SELECT DATABASE() AS db_name');
        $row = $result ? $result->fetch_assoc() : null;
        $db_name = (string)($row['db_name'] ?? '');
        return $db_name;
    }
}

if (!function_exists('serviceNotificationsHasIndex')) {
    function serviceNotificationsHasIndex(mysqli $conn, $tableName, $indexName)
    {
        $db = $conn->real_escape_string(serviceNotificationsDbName($conn));
        $table = $conn->real_escape_string((string)$tableName);
        $index = $conn->real_escape_string((string)$indexName);

        if ($db === '' || $table === '' || $index === '') {
            return false;
        }

        $sql = "
            SELECT 1
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = '{$db}'
              AND TABLE_NAME = '{$table}'
              AND INDEX_NAME = '{$index}'
            LIMIT 1
        ";
        $result = $conn->query($sql);
        return $result && $result->num_rows > 0;
    }
}

if (!function_exists('serviceNotificationsHasForeignKey')) {
    function serviceNotificationsHasForeignKey(mysqli $conn, $tableName, $constraintName)
    {
        $db = $conn->real_escape_string(serviceNotificationsDbName($conn));
        $table = $conn->real_escape_string((string)$tableName);
        $constraint = $conn->real_escape_string((string)$constraintName);

        if ($db === '' || $table === '' || $constraint === '') {
            return false;
        }

        $sql = "
            SELECT 1
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = '{$db}'
              AND TABLE_NAME = '{$table}'
              AND CONSTRAINT_NAME = '{$constraint}'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
            LIMIT 1
        ";
        $result = $conn->query($sql);
        return $result && $result->num_rows > 0;
    }
}

if (!function_exists('serviceNotificationsEnsureIndex')) {
    function serviceNotificationsEnsureIndex(mysqli $conn, $tableName, $indexName, $alterSql)
    {
        if (!serviceNotificationsHasIndex($conn, $tableName, $indexName)) {
            $conn->query($alterSql);
        }
    }
}

if (!function_exists('serviceNotificationsEnsureForeignKey')) {
    function serviceNotificationsEnsureForeignKey(mysqli $conn, $tableName, $constraintName, $alterSql)
    {
        if (!serviceNotificationsHasForeignKey($conn, $tableName, $constraintName)) {
            $conn->query($alterSql);
        }
    }
}

if (!function_exists('serviceNotificationsEnsureSchema')) {
    function serviceNotificationsEnsureSchema(mysqli $conn)
    {
        static $schema_ready = false;
        if ($schema_ready) {
            return;
        }
        $schema_ready = true;

        $now = time();
        $schema_cache_seconds = 6 * 60 * 60; // 6 hours
        $last_schema_check = serviceNotificationsSessionGetInt('service_notifications_schema_checked_at', 0);
        if ($last_schema_check > 0 && ($now - $last_schema_check) < $schema_cache_seconds) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS service_notifications (
                id INT(11) NOT NULL AUTO_INCREMENT,
                repair_id INT(11) NOT NULL,
                customer_device_id INT(11) NOT NULL,
                notification_type VARCHAR(50) NOT NULL DEFAULT 'repair_queue',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_service_notifications_repair_id (repair_id),
                KEY idx_service_notifications_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS service_notification_reads (
                user_id INT(11) NOT NULL,
                notification_id INT(11) NOT NULL,
                read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, notification_id),
                KEY idx_service_notification_reads_notification_id (notification_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        // Clean up orphan rows before applying foreign keys.
        $conn->query("
            DELETE sn
            FROM service_notifications sn
            LEFT JOIN repairs r ON r.id = sn.repair_id
            LEFT JOIN customer_devices cd ON cd.id = sn.customer_device_id
            WHERE r.id IS NULL OR cd.id IS NULL
        ");
        $conn->query("
            DELETE snr
            FROM service_notification_reads snr
            LEFT JOIN service_notifications sn ON sn.id = snr.notification_id
            LEFT JOIN users u ON u.id = snr.user_id
            WHERE sn.id IS NULL OR u.id IS NULL
        ");

        // Performance indexes.
        serviceNotificationsEnsureIndex(
            $conn,
            'repairs',
            'idx_repairs_service_status',
            "ALTER TABLE repairs ADD INDEX idx_repairs_service_status (service_id, repair_status)"
        );
        serviceNotificationsEnsureIndex(
            $conn,
            'customer_devices',
            'idx_customer_devices_status',
            "ALTER TABLE customer_devices ADD INDEX idx_customer_devices_status (status)"
        );
        serviceNotificationsEnsureIndex(
            $conn,
            'service_notifications',
            'idx_service_notifications_created_repair',
            "ALTER TABLE service_notifications ADD INDEX idx_service_notifications_created_repair (created_at, repair_id)"
        );
        serviceNotificationsEnsureIndex(
            $conn,
            'service_notification_reads',
            'idx_service_notification_reads_user_read',
            "ALTER TABLE service_notification_reads ADD INDEX idx_service_notification_reads_user_read (user_id, read_at)"
        );
        serviceNotificationsEnsureIndex(
            $conn,
            'repairs',
            'idx_repairs_sent_date',
            "ALTER TABLE repairs ADD INDEX idx_repairs_sent_date (sent_date)"
        );
        serviceNotificationsEnsureIndex(
            $conn,
            'customer_devices',
            'idx_customer_devices_received_date',
            "ALTER TABLE customer_devices ADD INDEX idx_customer_devices_received_date (received_date)"
        );
        serviceNotificationsEnsureIndex(
            $conn,
            'device_images',
            'idx_device_images_device_order',
            "ALTER TABLE device_images ADD INDEX idx_device_images_device_order (device_id, upload_order)"
        );

        // Foreign keys for integrity.
        serviceNotificationsEnsureForeignKey(
            $conn,
            'service_notifications',
            'fk_service_notifications_repair',
            "ALTER TABLE service_notifications
             ADD CONSTRAINT fk_service_notifications_repair
             FOREIGN KEY (repair_id) REFERENCES repairs(id)
             ON DELETE CASCADE ON UPDATE CASCADE"
        );
        serviceNotificationsEnsureForeignKey(
            $conn,
            'service_notifications',
            'fk_service_notifications_device',
            "ALTER TABLE service_notifications
             ADD CONSTRAINT fk_service_notifications_device
             FOREIGN KEY (customer_device_id) REFERENCES customer_devices(id)
             ON DELETE CASCADE ON UPDATE CASCADE"
        );
        serviceNotificationsEnsureForeignKey(
            $conn,
            'service_notification_reads',
            'fk_service_notification_reads_user',
            "ALTER TABLE service_notification_reads
             ADD CONSTRAINT fk_service_notification_reads_user
             FOREIGN KEY (user_id) REFERENCES users(id)
             ON DELETE CASCADE ON UPDATE CASCADE"
        );
        serviceNotificationsEnsureForeignKey(
            $conn,
            'service_notification_reads',
            'fk_service_notification_reads_notification',
            "ALTER TABLE service_notification_reads
             ADD CONSTRAINT fk_service_notification_reads_notification
             FOREIGN KEY (notification_id) REFERENCES service_notifications(id)
             ON DELETE CASCADE ON UPDATE CASCADE"
        );

        serviceNotificationsSessionSetInt('service_notifications_schema_checked_at', $now);
    }
}

if (!function_exists('serviceNotificationsSync')) {
    function serviceNotificationsSync(mysqli $conn)
    {
        serviceNotificationsEnsureSchema($conn);

        static $request_last_sync_at = 0;
        $now = time();
        $sync_cache_seconds = 3; // prevent duplicate heavy syncs during rapid page changes
        if ($request_last_sync_at > 0 && ($now - $request_last_sync_at) < $sync_cache_seconds) {
            return;
        }

        $last_sync = serviceNotificationsSessionGetInt('service_notifications_synced_at', 0);
        if ($last_sync > 0 && ($now - $last_sync) < $sync_cache_seconds) {
            $request_last_sync_at = $now;
            return;
        }

        $conn->query("
            INSERT IGNORE INTO service_notifications (repair_id, customer_device_id, notification_type, created_at)
            SELECT
                r.id,
                r.customer_device_id,
                'repair_queue',
                COALESCE(cd.created_at, CURRENT_TIMESTAMP)
            FROM repairs r
            JOIN customer_devices cd ON cd.id = r.customer_device_id
            WHERE r.service_id IS NULL
              AND r.repair_status = 'pending'
              AND cd.status = 'received'
        ");

        $request_last_sync_at = $now;
        serviceNotificationsSessionSetInt('service_notifications_synced_at', $now);
    }
}

if (!function_exists('serviceNotificationsBootstrap')) {
    function serviceNotificationsBootstrap(mysqli $conn)
    {
        serviceNotificationsEnsureSchema($conn);
        serviceNotificationsSync($conn);
    }
}

if (!function_exists('serviceNotificationsShortText')) {
    function serviceNotificationsShortText($text, $maxChars = 60)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '-';
        }

        $maxChars = max(1, intval($maxChars));

        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($text, 'UTF-8') <= $maxChars) {
                return $text;
            }
            return mb_substr($text, 0, $maxChars, 'UTF-8') . '...';
        }

        if (strlen($text) <= $maxChars) {
            return $text;
        }

        return substr($text, 0, $maxChars) . '...';
    }
}

if (!function_exists('serviceNotificationsGetSummary')) {
    function serviceNotificationsGetSummary(mysqli $conn, $userId)
    {
        serviceNotificationsBootstrap($conn);

        $uid = intval($userId);
        $sql = "
            SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN snr.notification_id IS NULL THEN 1 ELSE 0 END) AS unread_count
            FROM service_notifications sn
            JOIN repairs r ON r.id = sn.repair_id
            JOIN customer_devices cd ON cd.id = sn.customer_device_id
            LEFT JOIN service_notification_reads snr
                ON snr.notification_id = sn.id
               AND snr.user_id = {$uid}
            WHERE r.service_id IS NULL
              AND r.repair_status = 'pending'
              AND cd.status = 'received'
        ";

        $result = $conn->query($sql);
        if (!$result) {
            return [
                'total_count' => 0,
                'unread_count' => 0,
            ];
        }

        $row = $result->fetch_assoc();
        return [
            'total_count' => intval($row['total_count'] ?? 0),
            'unread_count' => intval($row['unread_count'] ?? 0),
        ];
    }
}

if (!function_exists('serviceNotificationsGetUnreadItems')) {
    function serviceNotificationsGetUnreadItems(mysqli $conn, $userId, $limit = 6)
    {
        serviceNotificationsBootstrap($conn);

        $uid = intval($userId);
        $limit = intval($limit);
        if ($limit <= 0) {
            $limit = 6;
        }
        if ($limit > 20) {
            $limit = 20;
        }

        $items = [];
        $sql = "
            SELECT
                sn.id AS notification_id,
                sn.repair_id,
                sn.created_at AS notify_at,
                cd.customer_name,
                COALESCE(NULLIF(db.brand_name, ''), NULLIF(cd.brand, ''), '-') AS brand_name,
                COALESCE(NULLIF(cd.model, ''), '-') AS model
            FROM service_notifications sn
            JOIN repairs r ON r.id = sn.repair_id
            JOIN customer_devices cd ON cd.id = sn.customer_device_id
            LEFT JOIN device_brands db ON db.id = CAST(cd.brand AS UNSIGNED)
            LEFT JOIN service_notification_reads snr
                ON snr.notification_id = sn.id
               AND snr.user_id = {$uid}
            WHERE r.service_id IS NULL
              AND r.repair_status = 'pending'
              AND cd.status = 'received'
              AND snr.notification_id IS NULL
            ORDER BY sn.created_at DESC, sn.id DESC
            LIMIT {$limit}
        ";

        $result = $conn->query($sql);
        if (!$result) {
            return $items;
        }

        while ($row = $result->fetch_assoc()) {
            $subtitle = trim((string) ($row['customer_name'] ?? '-') . ' ' . (string) ($row['brand_name'] ?? '-') . ' ' . (string) ($row['model'] ?? '-'));
            $items[] = [
                'notification_id' => intval($row['notification_id'] ?? 0),
                'repair_id' => intval($row['repair_id'] ?? 0),
                'notify_at' => (string) ($row['notify_at'] ?? ''),
                'subtitle' => serviceNotificationsShortText($subtitle, 60),
                'is_unread' => true,
            ];
        }

        return $items;
    }
}

if (!function_exists('serviceNotificationsMarkReadByRepairId')) {
    function serviceNotificationsMarkReadByRepairId(mysqli $conn, $userId, $repairId)
    {
        $uid = intval($userId);
        $rid = intval($repairId);
        if ($uid <= 0 || $rid <= 0) {
            return false;
        }

        serviceNotificationsBootstrap($conn);

        $sql = "
            INSERT IGNORE INTO service_notification_reads (user_id, notification_id, read_at)
            SELECT {$uid}, sn.id, NOW()
            FROM service_notifications sn
            JOIN repairs r ON r.id = sn.repair_id
            JOIN customer_devices cd ON cd.id = sn.customer_device_id
            LEFT JOIN service_notification_reads snr
                ON snr.notification_id = sn.id
               AND snr.user_id = {$uid}
            WHERE sn.repair_id = {$rid}
              AND r.service_id IS NULL
              AND r.repair_status = 'pending'
              AND cd.status = 'received'
              AND snr.notification_id IS NULL
            LIMIT 1
        ";

        $ok = $conn->query($sql);
        if (!$ok) {
            return false;
        }

        return $conn->affected_rows > 0;
    }
}

if (!function_exists('serviceNotificationsMarkAllRead')) {
    function serviceNotificationsMarkAllRead(mysqli $conn, $userId)
    {
        $uid = intval($userId);
        if ($uid <= 0) {
            return 0;
        }

        serviceNotificationsBootstrap($conn);

        $sql = "
            INSERT IGNORE INTO service_notification_reads (user_id, notification_id, read_at)
            SELECT {$uid}, sn.id, NOW()
            FROM service_notifications sn
            JOIN repairs r ON r.id = sn.repair_id
            JOIN customer_devices cd ON cd.id = sn.customer_device_id
            LEFT JOIN service_notification_reads snr
                ON snr.notification_id = sn.id
               AND snr.user_id = {$uid}
            WHERE r.service_id IS NULL
              AND r.repair_status = 'pending'
              AND cd.status = 'received'
              AND snr.notification_id IS NULL
        ";

        $ok = $conn->query($sql);
        if (!$ok) {
            return 0;
        }

        return max(0, intval($conn->affected_rows));
    }
}
