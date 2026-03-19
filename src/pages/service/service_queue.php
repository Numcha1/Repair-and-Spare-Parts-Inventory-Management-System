<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';
require_once __DIR__ . '/../../helpers/service_notification_helper.php';
require_once __DIR__ . '/../../helpers/activity_log_helper.php';

if (($_SESSION['role'] ?? '') !== 'service') {
    header('Location: admin_dashboard.php');
    exit();
}

$user_id = intval($_SESSION['user_id'] ?? 0);

// เมื่อกดรายการแจ้งเตือน ให้ถือว่าอ่านรายการนั้นแล้ว
$read_notify_id = intval($_GET['read_notify_id'] ?? 0);
if ($read_notify_id > 0) {
    $marked = serviceNotificationsMarkReadByRepairId($conn, $user_id, $read_notify_id);
    activityLogWrite(
        $conn,
        'service_notification_read_one',
        'repair',
        $read_notify_id,
        ['marked' => (bool)$marked],
        'success'
    );

    header('Location: service_queue.php');
    exit();
}

// รองรับข้อมูลเก่า: รันไม่ถี่ เพื่อไม่ให้โหลดหนักทุกครั้งที่รีเฟรชหน้า
$legacy_sync_interval = 180; // seconds
$last_legacy_sync = intval($_SESSION['service_queue_legacy_sync_at'] ?? 0);
if ($last_legacy_sync <= 0 || (time() - $last_legacy_sync) >= $legacy_sync_interval) {
    $conn->query("INSERT INTO repairs (customer_device_id, admin_id, service_id, sent_date, repair_status)
                  SELECT cd.id, NULL, NULL, NULL, 'pending'
                  FROM customer_devices cd
                  LEFT JOIN repairs r ON r.customer_device_id = cd.id
                  WHERE cd.status = 'received' AND r.id IS NULL");
    $_SESSION['service_queue_legacy_sync_at'] = time();
}

if (isset($_POST['claim_repair'])) {
    $repair_id = intval($_POST['repair_id'] ?? 0);

    if ($repair_id <= 0) {
        $_SESSION['popup_message'] = 'รหัสงานซ่อมไม่ถูกต้อง';
        $_SESSION['popup_type'] = 'error';
        header('Location: service_queue.php');
        exit();
    }

    $conn->begin_transaction();

    $lock_stmt = null;
    $claim_stmt = null;
    $device_stmt = null;
    $read_stmt = null;

    try {
        $lock_stmt = $conn->prepare(
            "SELECT
                r.id,
                r.service_id,
                r.repair_status,
                cd.id AS device_id,
                cd.status AS device_status
             FROM repairs r
             JOIN customer_devices cd ON cd.id = r.customer_device_id
             WHERE r.id = ?
             LIMIT 1
             FOR UPDATE"
        );

        if (!$lock_stmt) {
            throw new Exception('เตรียมคำสั่งล็อกงานไม่สำเร็จ');
        }

        $lock_stmt->bind_param('i', $repair_id);
        if (!$lock_stmt->execute()) {
            throw new Exception('ล็อกงานไม่สำเร็จ');
        }

        $lock_result = $lock_stmt->get_result();
        $lock_row = $lock_result ? $lock_result->fetch_assoc() : null;
        $lock_stmt->close();
        $lock_stmt = null;

        if (!$lock_row) {
            throw new Exception('ไม่พบงานซ่อม');
        }

        $repair_service_id = intval($lock_row['service_id'] ?? 0);
        $repair_status_current = (string)($lock_row['repair_status'] ?? '');
        $device_status_current = (string)($lock_row['device_status'] ?? '');
        $device_id_current = intval($lock_row['device_id'] ?? 0);

        if ($repair_service_id > 0 || $repair_status_current !== 'pending' || $device_status_current !== 'received' || $device_id_current <= 0) {
            throw new Exception('งานถูกผู้อื่นรับไปแล้ว');
        }

        $claim_stmt = $conn->prepare(
            "UPDATE repairs
             SET service_id = ?, sent_date = CURDATE()
             WHERE id = ? AND service_id IS NULL AND repair_status = 'pending'"
        );

        if (!$claim_stmt) {
            throw new Exception('เตรียมคำสั่งรับงานไม่สำเร็จ');
        }

        $claim_stmt->bind_param('ii', $user_id, $repair_id);
        if (!$claim_stmt->execute()) {
            throw new Exception('รับงานไม่สำเร็จ');
        }
        if ($claim_stmt->affected_rows !== 1) {
            throw new Exception('ไม่สามารถรับงานได้');
        }
        $claim_stmt->close();
        $claim_stmt = null;

        $device_stmt = $conn->prepare(
            "UPDATE customer_devices
             SET status = 'sent_to_service'
             WHERE id = ? AND status = 'received'"
        );

        if (!$device_stmt) {
            throw new Exception('เตรียมคำสั่งอัปเดตสถานะเครื่องไม่สำเร็จ');
        }

        $device_stmt->bind_param('i', $device_id_current);
        if (!$device_stmt->execute()) {
            throw new Exception('อัปเดตสถานะเครื่องไม่สำเร็จ');
        }
        if ($device_stmt->affected_rows !== 1) {
            throw new Exception('สถานะเครื่องไม่พร้อมสำหรับรับงาน');
        }
        $device_stmt->close();
        $device_stmt = null;

        $read_stmt = $conn->prepare(
            "INSERT IGNORE INTO service_notification_reads (user_id, notification_id, read_at)
             SELECT ?, sn.id, NOW()
             FROM service_notifications sn
             WHERE sn.repair_id = ?
             LIMIT 1"
        );
        if ($read_stmt) {
            $read_stmt->bind_param('ii', $user_id, $repair_id);
            $read_stmt->execute();
            $read_stmt->close();
            $read_stmt = null;
        }

        $conn->commit();

        activityLogWrite(
            $conn,
            'service_claim_repair',
            'repair',
            $repair_id,
            ['result' => 'claimed'],
            'success'
        );

        $_SESSION['popup_message'] = 'รับงานเรียบร้อยแล้ว';
        $_SESSION['popup_type'] = 'success';
    } catch (Exception $e) {
        $conn->rollback();

        activityLogWrite(
            $conn,
            'service_claim_repair',
            'repair',
            $repair_id,
            ['result' => 'failed', 'reason' => $e->getMessage()],
            'failed'
        );

        $_SESSION['popup_message'] = 'ไม่สามารถรับงานนี้ได้ (อาจมีผู้ใช้อื่นรับไปแล้ว)';
        $_SESSION['popup_type'] = 'error';
    } finally {
        if ($lock_stmt instanceof mysqli_stmt) {
            $lock_stmt->close();
        }
        if ($claim_stmt instanceof mysqli_stmt) {
            $claim_stmt->close();
        }
        if ($device_stmt instanceof mysqli_stmt) {
            $device_stmt->close();
        }
        if ($read_stmt instanceof mysqli_stmt) {
            $read_stmt->close();
        }
    }

    header('Location: service_queue.php');
    exit();
}

$queue_sql = "
    SELECT
        r.id AS repair_id,
        cd.customer_name,
        COALESCE(NULLIF(db.brand_name, ''), NULLIF(cd.brand, ''), '-') AS brand_display,
        cd.model,
        cd.serial_number,
        cd.issue_description,
        cd.received_date
    FROM repairs r
    JOIN customer_devices cd ON r.customer_device_id = cd.id
    LEFT JOIN device_brands db ON db.id = CAST(cd.brand AS UNSIGNED)
    WHERE r.service_id IS NULL
      AND r.repair_status = 'pending'
      AND cd.status = 'received'
    ORDER BY cd.received_date DESC, r.id DESC
";
$queue_result = $conn->query($queue_sql);
?>

<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/service_navbar.php'; ?>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>

<style>
    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 12px;
        background: white;
    }

    th, td {
        padding: 10px 12px;
        border-bottom: 1px solid #eee;
        text-align: left;
        vertical-align: middle;
    }

    th {
        background-color: #f8f9fa;
        color: #333;
        font-weight: 600;
    }

    .btn-claim {
        border: none;
        color: white;
        padding: 6px 12px;
        border-radius: 6px;
        cursor: pointer;
        font-size: 13px;
        background: #0f766e;
    }

    .empty-text {
        color: #888;
        text-align: center;
        padding: 16px;
    }
</style>

<div class="container" style="padding: 20px;">
    <h2>งานที่รอรับ</h2>

    <div class="card" style="overflow-x: auto; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <table id="queueTable" class="display" style="width:100%;">
            <thead>
                <tr>
                    <th>ลูกค้า</th>
                    <th>แบรนด์/รุ่น</th>
                    <th>Serial</th>
                    <th>อาการ</th>
                    <th>วันที่รับเครื่อง</th>
                    <th>จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($queue_result && $queue_result->num_rows > 0): ?>
                    <?php while ($queue = $queue_result->fetch_assoc()): ?>
                        <?php
                        $brand_display = $queue['brand_display'] ?? '-';

                        $issue = trim((string)($queue['issue_description'] ?? ''));
                        $issue_short = mb_substr($issue, 0, 50, 'UTF-8');
                        if (mb_strlen($issue, 'UTF-8') > 50) {
                            $issue_short .= '...';
                        }
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($queue['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($brand_display ?? '-') . ' ' . ($queue['model'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($queue['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($issue_short ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(formatAppDate($queue['received_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="repair_id" value="<?= intval($queue['repair_id']) ?>">
                                    <button type="submit" name="claim_repair" class="btn-claim">รับงานนี้</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="6" class="empty-text">ไม่มีงานรอรับ</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
$(document).ready(function () {
    $('#queueTable').DataTable({
        pageLength: 25,
        ordering: true,
        language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
    });
});
</script>
