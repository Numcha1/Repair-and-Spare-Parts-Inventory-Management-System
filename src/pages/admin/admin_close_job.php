<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

function customerDevicesReturnDateColumnExists($conn)
{
    static $exists = null;

    if ($exists !== null) {
        return $exists;
    }

    $result = $conn->query("SHOW COLUMNS FROM customer_devices LIKE 'customer_return_date'");
    $exists = $result && $result->num_rows > 0;

    return $exists;
}

function ensureCustomerDevicesReturnDateColumn($conn)
{
    if (customerDevicesReturnDateColumnExists($conn)) {
        return true;
    }

    $altered = $conn->query("
        ALTER TABLE customer_devices
        ADD COLUMN customer_return_date DATE DEFAULT NULL AFTER received_date
    ");

    if ($altered) {
        $result = $conn->query("SHOW COLUMNS FROM customer_devices LIKE 'customer_return_date'");
        return $result && $result->num_rows > 0;
    }

    return false;
}

if (isset($_POST['close_job'])) {
    $device_id = intval($_POST['device_id'] ?? 0);
    $close_note = trim($_POST['close_note'] ?? '');
    $return_date = $_POST['return_date'] ?? '';
    $safe_close_note = $conn->real_escape_string($close_note);
    $safe_return_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $return_date) ? $return_date : date('Y-m-d');

    ensureCustomerDevicesReturnDateColumn($conn);

    if (customerDevicesReturnDateColumnExists($conn)) {
        $conn->query("
            UPDATE customer_devices
            SET status = 'closed',
                customer_return_date = '{$safe_return_date}',
                admin_note = CONCAT(COALESCE(admin_note, ''), '\n[งานเสร็จสิ้นแล้ว] ', '{$safe_close_note}')
            WHERE id = '{$device_id}'
        ");
    } else {
        $conn->query("
            UPDATE customer_devices
            SET status = 'closed',
                admin_note = CONCAT(COALESCE(admin_note, ''), '\n[งานเสร็จสิ้นแล้ว] ', '{$safe_close_note}')
            WHERE id = '{$device_id}'
        ");
    }

    $conn->query("
        UPDATE repairs
        SET repair_status = 'returned_to_admin'
        WHERE customer_device_id = '{$device_id}'
          AND repair_status != 'returned_to_admin'
    ");

    $_SESSION['popup_message'] = 'ส่งคืนลูกค้าเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: admin_close_job.php");
    exit();
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<style>
    .container.admin-close-job,
    .admin-close-job {
        max-width: none !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 10px 12px 18px !important;
        box-sizing: border-box;
    }

    .admin-close-job .card {
        overflow: hidden;
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
    }

    .admin-close-job .close-job-table {
        width: 100%;
        table-layout: fixed;
        border-collapse: separate;
        border-spacing: 0;
    }

    .admin-close-job .close-job-table th,
    .admin-close-job .close-job-table td {
        padding: 10px 8px;
        border-bottom: 1px solid #e5e7eb;
        vertical-align: top;
        font-size: 13px;
        line-height: 1.35;
        word-break: break-word;
        overflow-wrap: anywhere;
    }

    .admin-close-job .close-job-table th {
        background: #f8fafc;
        color: #334155;
        font-weight: 700;
    }

    .admin-close-job .close-job-table tr:last-child td {
        border-bottom: none;
    }

    .admin-close-job .close-job-table th:nth-child(1),
    .admin-close-job .close-job-table td:nth-child(1) { width: 8%; }
    .admin-close-job .close-job-table th:nth-child(2),
    .admin-close-job .close-job-table td:nth-child(2) { width: 14%; }
    .admin-close-job .close-job-table th:nth-child(3),
    .admin-close-job .close-job-table td:nth-child(3) { width: 11%; }
    .admin-close-job .close-job-table th:nth-child(4),
    .admin-close-job .close-job-table td:nth-child(4) { width: 11%; }
    .admin-close-job .close-job-table th:nth-child(5),
    .admin-close-job .close-job-table td:nth-child(5) { width: 13%; }
    .admin-close-job .close-job-table th:nth-child(6),
    .admin-close-job .close-job-table td:nth-child(6) { width: 10%; }
    .admin-close-job .close-job-table th:nth-child(7),
    .admin-close-job .close-job-table td:nth-child(7) { width: 11%; }
    .admin-close-job .close-job-table th:nth-child(8),
    .admin-close-job .close-job-table td:nth-child(8) { width: 22%; }

    .admin-close-job .close-job-table td img {
        width: 56px !important;
        height: 56px !important;
        object-fit: cover;
        border-radius: 6px;
    }

    .admin-close-job .close-job-table input[name='return_date'],
    .admin-close-job .close-job-table textarea[name='close_note'],
    .admin-close-job .close-job-table button[name='close_job'] {
        width: 100% !important;
        box-sizing: border-box;
    }

    .admin-close-job .close-job-table form[method='POST'] {
        display: block !important;
        width: 100%;
        margin: 0;
    }

    .admin-close-job .close-job-table textarea[name='close_note'] {
        min-height: 56px;
        resize: vertical;
    }

    @media (max-width: 1200px) {
        .admin-close-job .close-job-table th,
        .admin-close-job .close-job-table td {
            padding: 8px 6px;
            font-size: 12px;
        }
    }
</style>

<div class="container admin-close-job">
    <h2>ส่งคืนลูกค้า</h2>

    <div class="card">
        <table class="close-job-table">
            <tr>
                <th>รูปภาพ</th>
                <th>ลูกค้า</th>
                <th>แบรนด์</th>
                <th>รุ่น</th>
                <th>Serial</th>
                <th>วันที่รับ</th>
                <th>สถานะ</th>
                <th>ปิดงาน</th>
            </tr>
            <?php
            $result = $conn->query("
                SELECT cd.*, r.repair_status, r.repair_summary
                FROM customer_devices cd
                LEFT JOIN repairs r
                    ON cd.id = r.customer_device_id
                   AND r.repair_status = 'returned_to_admin'
                WHERE cd.status IN ('repaired', 'returned_to_admin')
                ORDER BY cd.received_date DESC
            ");

            while ($row = $result->fetch_assoc()) {
                if (($row['status'] ?? '') === 'closed') {
                    continue;
                }

                $images_result = $conn->query("
                    SELECT *
                    FROM device_images
                    WHERE device_id = '{$row['id']}'
                    ORDER BY upload_order ASC
                    LIMIT 1
                ");

                $image_html = '<span style="color:#999; font-size:12px;">ไม่มีรูป</span>';
                if ($images_result && ($img = $images_result->fetch_assoc())) {
                    if (!empty($img['image_path']) && file_exists($img['image_path'])) {
                        $safe_src = htmlspecialchars($img['image_path'], ENT_QUOTES, 'UTF-8');
                        $image_html = "<img src='{$safe_src}' style='max-width:60px; max-height:60px; border-radius:4px;'>";
                    }
                }

                $status_text = ($row['status'] ?? '') === 'repaired'
                    ? 'ซ่อมเสร็จแล้ว'
                    : 'รับกลับจาก Service';

                $brand_raw = $row['brand'] ?? '';
                $brand_display = htmlspecialchars($brand_raw ?: '-', ENT_QUOTES, 'UTF-8');
                if (is_numeric($brand_raw)) {
                    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id = " . intval($brand_raw));
                    if ($bq && ($brow = $bq->fetch_assoc())) {
                        $brand_display = htmlspecialchars($brow['brand_name'] ?? '-', ENT_QUOTES, 'UTF-8');
                    }
                }

                $customer_name = htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8');
                $model = htmlspecialchars($row['model'] ?? '-', ENT_QUOTES, 'UTF-8');
                $serial_number = htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8');
                $received_date = htmlspecialchars(formatAppDate($row['received_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                $row_id = intval($row['id']);

                echo "
                <tr>
                    <td>{$image_html}</td>
                    <td>{$customer_name}</td>
                    <td>{$brand_display}</td>
                    <td>{$model}</td>
                    <td>{$serial_number}</td>
                    <td>{$received_date}</td>
                    <td>{$status_text}</td>
                    <td>
                        <form method='POST' style='display:inline;'>
                            <input type='hidden' name='device_id' value='{$row_id}'>
                            <label>วันที่ส่งคืน:</label>
                            <input type='date' name='return_date' value='" . date('Y-m-d') . "' required style='padding:5px; margin-bottom:5px; width:150px;'><br>
                            <textarea name='close_note' placeholder='หมายเหตุเพิ่มเติม' rows='2' style='width:150px; padding:5px; margin-bottom:5px;'></textarea><br>
                            <button type='submit' name='close_job'>ส่งคืนลูกค้า</button>
                        </form>
                    </td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>
