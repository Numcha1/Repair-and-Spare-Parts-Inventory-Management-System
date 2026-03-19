<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/date_helper.php';
require_once __DIR__ . '/../../helpers/service_notification_helper.php';
require_once __DIR__ . '/../../helpers/activity_log_helper.php';

if (!function_exists('serviceNotificationsApiJson')) {
    function serviceNotificationsApiJson($payload, $statusCode = 200)
    {
        http_response_code(intval($statusCode));
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    }
}

if (!function_exists('serviceNotificationsApiBuildPayload')) {
    function serviceNotificationsApiBuildPayload(mysqli $conn, $serviceUserId, $limit)
    {
        $summary = serviceNotificationsGetSummary($conn, $serviceUserId);
        $rawItems = serviceNotificationsGetUnreadItems($conn, $serviceUserId, $limit);
        $items = [];

        foreach ($rawItems as $row) {
            $notificationId = intval($row['notification_id'] ?? 0);
            $repairId = intval($row['repair_id'] ?? 0);
            $notifyUrl = 'service_queue.php';
            if ($repairId > 0) {
                $notifyUrl .= '?read_notify_id=' . $repairId;
            }

            $items[] = [
                'id' => $notificationId,
                'repair_id' => $repairId,
                'title' => 'มีงานซ่อมใหม่เข้ามา',
                'subtitle' => (string)($row['subtitle'] ?? '-'),
                'time' => formatAppDateTime($row['notify_at'] ?? ''),
                'is_unread' => true,
                'url' => $notifyUrl,
            ];
        }

        return [
            'ok' => true,
            'total_count' => intval($summary['total_count'] ?? 0),
            'unread_count' => intval($summary['unread_count'] ?? 0),
            'items' => $items,
        ];
    }
}

if (($_SESSION['role'] ?? '') !== 'service') {
    serviceNotificationsApiJson([
        'ok' => false,
        'message' => 'ไม่มีสิทธิ์ใช้งาน',
    ], 403);
}

if (!($conn instanceof mysqli)) {
    serviceNotificationsApiJson([
        'ok' => false,
        'message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้',
    ], 500);
}

$service_user_id = intval($_SESSION['user_id'] ?? 0);
$action = strtolower(trim((string)($_POST['action'] ?? $_GET['action'] ?? 'list')));
$limit = intval($_GET['limit'] ?? 6);
if ($limit <= 0) {
    $limit = 6;
}
if ($limit > 20) {
    $limit = 20;
}

// ปลดล็อก session เร็วที่สุด เพื่อไม่ให้คำขอหน้าอื่นต้องรอ (สำคัญกับ SSE)
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($action === 'mark_all') {
    $markedCount = serviceNotificationsMarkAllRead($conn, $service_user_id);
    $summary = serviceNotificationsGetSummary($conn, $service_user_id);

    activityLogWrite(
        $conn,
        'service_notification_mark_all',
        'notification',
        null,
        ['marked_count' => intval($markedCount)],
        'success'
    );

    serviceNotificationsApiJson([
        'ok' => true,
        'unread_count' => intval($summary['unread_count'] ?? 0),
    ]);
}

if ($action === 'stream') {
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Accel-Buffering: no');

    @ini_set('output_buffering', 'off');
    @ini_set('zlib.output_compression', '0');
    if (function_exists('apache_setenv')) {
        @apache_setenv('no-gzip', '1');
    }

    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    @ob_implicit_flush(true);

    ignore_user_abort(true);
    set_time_limit(0);

    $startedAt = time();
    $maxStreamSeconds = 25;
    $sleepSeconds = 2;
    $lastHash = '';

    do {
        if (connection_aborted()) {
            break;
        }

        $payload = serviceNotificationsApiBuildPayload($conn, $service_user_id, $limit);
        $encodedPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $payloadHash = md5((string)$encodedPayload);

        if ($payloadHash !== $lastHash) {
            echo "event: notifications\n";
            echo 'data: ' . $encodedPayload . "\n\n";
            $lastHash = $payloadHash;
        } else {
            echo "event: ping\n";
            echo "data: {\"ok\":true}\n\n";
        }

        @flush();
        if (time() - $startedAt >= $maxStreamSeconds) {
            break;
        }

        sleep($sleepSeconds);
    } while (true);

    exit();
}

if ($action !== 'list') {
    serviceNotificationsApiJson([
        'ok' => false,
        'message' => 'คำสั่งไม่ถูกต้อง',
    ], 400);
}

$payload = serviceNotificationsApiBuildPayload($conn, $service_user_id, $limit);
serviceNotificationsApiJson($payload);
