<?php

if (!function_exists('activityLogEnsureSchema')) {
    function activityLogEnsureSchema(mysqli $conn)
    {
        static $schema_ready = false;
        if ($schema_ready) {
            return;
        }
        $schema_ready = true;

        $conn->query("
            CREATE TABLE IF NOT EXISTS activity_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT(11) DEFAULT NULL,
                role VARCHAR(30) DEFAULT NULL,
                username VARCHAR(100) DEFAULT NULL,
                action VARCHAR(80) NOT NULL,
                entity_type VARCHAR(50) DEFAULT NULL,
                entity_id INT(11) DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'success',
                detail_json LONGTEXT DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_activity_user_time (user_id, created_at),
                KEY idx_activity_action_time (action, created_at),
                KEY idx_activity_entity_time (entity_type, entity_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }
}

if (!function_exists('activityLogWrite')) {
    function activityLogWrite(
        mysqli $conn,
        $action,
        $entityType = '',
        $entityId = null,
        array $details = [],
        $status = 'success'
    ) {
        activityLogEnsureSchema($conn);

        $action = trim((string)$action);
        if ($action === '') {
            return false;
        }

        $userId = intval($_SESSION['user_id'] ?? 0);
        $role = trim((string)($_SESSION['role'] ?? ''));
        $username = trim((string)($_SESSION['username'] ?? ''));
        $ipAddress = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        $entityType = trim((string)$entityType);
        $status = trim((string)$status);
        if ($status === '') {
            $status = 'success';
        }

        $payload = $details;
        if (!isset($payload['request_uri']) && isset($_SERVER['REQUEST_URI'])) {
            $payload['request_uri'] = (string)$_SERVER['REQUEST_URI'];
        }
        $detailJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($detailJson === false) {
            $detailJson = '{}';
        }

        $entityIdValue = ($entityId === null) ? null : intval($entityId);
        $userIdValue = ($userId > 0) ? $userId : null;
        $roleValue = ($role !== '') ? $role : null;
        $usernameValue = ($username !== '') ? $username : null;
        $entityTypeValue = ($entityType !== '') ? $entityType : null;
        $ipValue = ($ipAddress !== '') ? $ipAddress : null;

        $stmt = $conn->prepare("
            INSERT INTO activity_logs (
                user_id, role, username, action, entity_type, entity_id, status, detail_json, ip_address, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param(
            'issssisss',
            $userIdValue,
            $roleValue,
            $usernameValue,
            $action,
            $entityTypeValue,
            $entityIdValue,
            $status,
            $detailJson,
            $ipValue
        );

        $ok = $stmt->execute();
        $stmt->close();

        return (bool)$ok;
    }
}

