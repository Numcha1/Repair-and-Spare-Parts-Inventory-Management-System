<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

function fileExistsFromRelativePath($relativePath)
{
    if (empty($relativePath)) {
        return false;
    }

    $relativePath = ltrim($relativePath, '/\\');
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);

    return file_exists($fullPath);
}

function buildAdminReturnNote($note)
{
    $timestamp = date('Y-m-d H:i:s');
    return "[[ADMIN_RETURN|{$timestamp}]] " . $note;
}

if (isset($_POST['receive_from_service'])) {
    $repair_id = intval($_POST['repair_id'] ?? 0);
    $receive_note = trim((string)($_POST['receive_note'] ?? ''));

    if ($repair_id <= 0) {
        $_SESSION['popup_message'] = 'ไม่พบงานซ่อมที่ต้องการส่งกลับ';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }

    $repair_stmt = $conn->prepare("
        SELECT id, customer_device_id, service_id, service_note
        FROM repairs
        WHERE id = ? AND repair_status = 'completed'
        LIMIT 1
    ");

    if (!$repair_stmt) {
        $_SESSION['popup_message'] = 'ไม่สามารถตรวจสอบข้อมูลงานซ่อมได้';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }

    $repair_stmt->bind_param('i', $repair_id);
    $repair_stmt->execute();
    $repair_result = $repair_stmt->get_result();
    $repair_row = $repair_result ? $repair_result->fetch_assoc() : null;
    $repair_stmt->close();

    if (!$repair_row || empty($repair_row['service_id'])) {
        $_SESSION['popup_message'] = 'ไม่พบช่างผู้รับผิดชอบงานนี้';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }

    $updated_service_note = trim((string)($repair_row['service_note'] ?? ''));
    if ($receive_note !== '') {
        $admin_feedback = buildAdminReturnNote($receive_note);
        $updated_service_note = $updated_service_note !== ''
            ? $updated_service_note . "\n" . $admin_feedback
            : $admin_feedback;
    }

    $conn->begin_transaction();

    try {
        $update_repair_stmt = $conn->prepare("
            UPDATE repairs
            SET repair_status = 'pending',
                service_note = ?,
                completed_date = NULL,
                returned_to_admin_date = CURDATE()
            WHERE id = ?
        ");

        if (!$update_repair_stmt) {
            throw new Exception('prepare repair update failed');
        }

        $update_repair_stmt->bind_param('si', $updated_service_note, $repair_id);
        if (!$update_repair_stmt->execute()) {
            throw new Exception('execute repair update failed');
        }
        $update_repair_stmt->close();

        $device_id = intval($repair_row['customer_device_id']);
        $update_device_stmt = $conn->prepare("
            UPDATE customer_devices
            SET status = 'sent_to_service'
            WHERE id = ?
        ");

        if (!$update_device_stmt) {
            throw new Exception('prepare device update failed');
        }

        $update_device_stmt->bind_param('i', $device_id);
        if (!$update_device_stmt->execute()) {
            throw new Exception('execute device update failed');
        }
        $update_device_stmt->close();

        $conn->commit();

        $_SESSION['popup_message'] = 'ส่งงานกลับให้ช่างแก้ไขแล้ว สถานะถูกตั้งเป็นรอซ่อม';
        $_SESSION['popup_type'] = 'error';
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['popup_message'] = 'ไม่สามารถส่งงานกลับให้ Service ได้';
        $_SESSION['popup_type'] = 'error';
    }

    header('Location: admin_receive_from_service.php');
    exit();
}

if (isset($_POST['accept_completed_job'])) {
    $repair_id = intval($_POST['repair_id'] ?? 0);

    if ($repair_id <= 0) {
        $_SESSION['popup_message'] = 'ไม่พบงานซ่อมที่ต้องการเตรียมส่งลูกค้า';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }

    $repair_stmt = $conn->prepare("
        SELECT id, customer_device_id
        FROM repairs
        WHERE id = ? AND repair_status = 'completed'
        LIMIT 1
    ");

    if (!$repair_stmt) {
        $_SESSION['popup_message'] = 'ไม่สามารถตรวจสอบข้อมูลงานซ่อมได้';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }

    $repair_stmt->bind_param('i', $repair_id);
    $repair_stmt->execute();
    $repair_result = $repair_stmt->get_result();
    $repair_row = $repair_result ? $repair_result->fetch_assoc() : null;
    $repair_stmt->close();

    if (!$repair_row) {
        $_SESSION['popup_message'] = 'ไม่พบงานซ่อมที่พร้อมรับกลับ';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }

    $conn->begin_transaction();

    try {
        $update_repair_stmt = $conn->prepare("
            UPDATE repairs
            SET repair_status = 'returned_to_admin',
                returned_to_admin_date = CURDATE()
            WHERE id = ?
        ");

        if (!$update_repair_stmt) {
            throw new Exception('prepare accept repair failed');
        }

        $update_repair_stmt->bind_param('i', $repair_id);
        if (!$update_repair_stmt->execute()) {
            throw new Exception('execute accept repair failed');
        }
        $update_repair_stmt->close();

        $device_id = intval($repair_row['customer_device_id']);
        $update_device_stmt = $conn->prepare("
            UPDATE customer_devices
            SET status = 'repaired'
            WHERE id = ?
        ");

        if (!$update_device_stmt) {
            throw new Exception('prepare accept device failed');
        }

        $update_device_stmt->bind_param('i', $device_id);
        if (!$update_device_stmt->execute()) {
            throw new Exception('execute accept device failed');
        }
        $update_device_stmt->close();

        $conn->commit();

        $_SESSION['popup_message'] = 'เตรียมส่งลูกค้าเรียบร้อยแล้ว สามารถส่งคืนลูกค้าได้';
        $_SESSION['popup_type'] = 'success';
        header('Location: admin_close_job.php?device_id=' . $device_id);
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['popup_message'] = 'ไม่สามารถเตรียมส่งลูกค้าได้';
        $_SESSION['popup_type'] = 'error';
        header('Location: admin_receive_from_service.php');
        exit();
    }
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<style>
    .container.admin-receive-from-service,
    .admin-receive-from-service {
        max-width: none !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 10px 12px 18px !important;
        box-sizing: border-box;
    }

    .admin-receive-from-service .card {
        overflow: hidden;
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
    }

    .admin-receive-from-service table {
        width: 100%;
        table-layout: fixed;
        border-collapse: separate;
        border-spacing: 0;
        text-align: center;
    }

    .admin-receive-from-service th,
    .admin-receive-from-service td {
        padding: 10px 8px;
        border-bottom: 1px solid #e5e7eb;
        vertical-align: middle;
        font-size: 13px;
        line-height: 1.35;
        white-space: nowrap;
        overflow: hidden;
        word-break: normal;
        overflow-wrap: normal;
    }

    .admin-receive-from-service th {
        background: #f8fafc;
        color: #334155;
        font-weight: 700;
    }

    .admin-receive-from-service tr:last-child td {
        border-bottom: none;
    }

    .admin-receive-from-service th:nth-child(1),
    .admin-receive-from-service td:nth-child(1) { width: 7%; }
    .admin-receive-from-service th:nth-child(2),
    .admin-receive-from-service td:nth-child(2) { width: 10%; }
    .admin-receive-from-service th:nth-child(3),
    .admin-receive-from-service td:nth-child(3) { width: 10%; }
    .admin-receive-from-service th:nth-child(4),
    .admin-receive-from-service td:nth-child(4) { width: 8%; }
    .admin-receive-from-service th:nth-child(5),
    .admin-receive-from-service td:nth-child(5) { width: 9%; }
    .admin-receive-from-service th:nth-child(6),
    .admin-receive-from-service td:nth-child(6) { width: 12%; }
    .admin-receive-from-service th:nth-child(7),
    .admin-receive-from-service td:nth-child(7) { width: 8%; }
    .admin-receive-from-service th:nth-child(8),
    .admin-receive-from-service td:nth-child(8) { width: 8%; }
    .admin-receive-from-service th:nth-child(9),
    .admin-receive-from-service td:nth-child(9) { width: 8%; }
    .admin-receive-from-service th:nth-child(10),
    .admin-receive-from-service td:nth-child(10) { width: 11%; }
    .admin-receive-from-service th:nth-child(11),
    .admin-receive-from-service td:nth-child(11) { width: 9%; }

    .admin-receive-from-service th:nth-child(2),
    .admin-receive-from-service td:nth-child(2),
    .admin-receive-from-service th:nth-child(7),
    .admin-receive-from-service td:nth-child(7),
    .admin-receive-from-service th:nth-child(8),
    .admin-receive-from-service td:nth-child(8),
    .admin-receive-from-service th:nth-child(9),
    .admin-receive-from-service td:nth-child(9) {
        white-space: nowrap;
        overflow: hidden;
        overflow-wrap: normal;
    }

    .admin-receive-from-service td img {
        width: 56px !important;
        height: 56px !important;
        object-fit: cover !important;
        border-radius: 6px !important;
    }

    .admin-receive-from-service td div[style*='width:240px'] {
        width: 100% !important;
    }

    .admin-receive-from-service td form[method='POST'] {
        width: 100%;
    }

    .admin-receive-from-service td form textarea[name='receive_note'] {
        width: 100% !important;
        min-height: 56px;
        resize: vertical !important;
        line-height: 1.35;
    }

    .admin-receive-from-service td form button[name='receive_from_service'],
    .admin-receive-from-service td form button[name='accept_completed_job'] {
        white-space: nowrap !important;
        overflow: hidden;
        padding: 7px 8px !important;
        font-size: 12px;
        line-height: 1.25;
    }

    .admin-receive-from-service td div[style*='max-width:200px'] {
        max-width: 100% !important;
        white-space: nowrap;
        overflow: hidden;
    }

    @media (max-width: 1200px) {
        .admin-receive-from-service {
            padding: 12px;
        }

        .admin-receive-from-service th,
        .admin-receive-from-service td {
            padding: 8px 6px;
            font-size: 12px;
        }
    }
</style>

<div class="container admin-receive-from-service">
    <h2>เตรียมส่งลูกค้าจากงาน Service</h2>

    <div class="card">
        <table class="receive-table">
            <tr>
                <th style="text-align: center;">รูปภาพ</th>
                <th style="text-align: center;">ชื่อลูกค้า</th>
                <th style="text-align: center;">Serial</th>
                <th style="text-align: center;">แบรนด์</th>
                <th style="text-align: center;">รุ่น</th>
                <th style="text-align: center;">ปัญหา</th>
                <th style="text-align: center;">วันที่ส่ง</th>
                <th style="text-align: center;">วันที่เสร็จ</th>
                <th style="text-align: center;">ช่าง</th>
                <th style="text-align: center;">สรุปผลซ่อม</th>
                <th style="text-align: center;">จัดการ</th>
            </tr>
            <?php
            $result = $conn->query("
                SELECT
                    r.*, 
                    cd.id AS device_id,
                    cd.customer_name,
                    cd.brand,
                    cd.model,
                    cd.serial_number,
                    cd.issue_description,
                    cd.images_before,
                    u.username AS service_username,
                    u.full_name AS service_full_name
                FROM repairs r
                JOIN customer_devices cd ON r.customer_device_id = cd.id
                LEFT JOIN users u ON r.service_id = u.id
                WHERE r.repair_status = 'completed'
                ORDER BY r.completed_date DESC, r.id DESC
            ");

            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $images = [];
                    $device_id = intval($row['device_id']);
                    $images_result = $conn->query("
                        SELECT image_path
                        FROM device_images
                        WHERE device_id = {$device_id}
                        ORDER BY upload_order ASC, id ASC
                        LIMIT 1
                    ");

                    if ($images_result) {
                        while ($img = $images_result->fetch_assoc()) {
                            $img_path = $img['image_path'] ?? '';
                            if ($img_path !== '' && fileExistsFromRelativePath($img_path)) {
                                $images[] = $img_path;
                            }
                        }
                    }

                    if (count($images) === 0 && !empty($row['images_before'])) {
                        $decoded = json_decode($row['images_before'], true);
                        if (is_array($decoded)) {
                            foreach ($decoded as $path) {
                                if (!empty($path) && fileExistsFromRelativePath($path)) {
                                    $images[] = $path;
                                    break;
                                }
                            }
                        }
                    }

                    $image_html = '<span style="color:#999; font-size:12px;">ไม่มีรูป</span>';
                    if (!empty($images)) {
                        $src = htmlspecialchars($images[0], ENT_QUOTES, 'UTF-8');
                        $image_html = "<img src='{$src}' style='max-width:60px; max-height:60px; object-fit:cover; border-radius:4px;'>";
                    }

                    $brand_raw = $row['brand'] ?? '';
                    $brand_display = htmlspecialchars($brand_raw ?: '-', ENT_QUOTES, 'UTF-8');
                    if (is_numeric($brand_raw)) {
                        $brand_q = $conn->query('SELECT brand_name FROM device_brands WHERE id = ' . intval($brand_raw) . ' LIMIT 1');
                        if ($brand_q && $brand_q->num_rows > 0) {
                            $brand_row = $brand_q->fetch_assoc();
                            $brand_display = htmlspecialchars($brand_row['brand_name'], ENT_QUOTES, 'UTF-8');
                        }
                    }

                    $customer_name = htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $model = htmlspecialchars($row['model'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $serial_number = htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $sent_date = htmlspecialchars(formatAppDate($row['sent_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $completed_date = htmlspecialchars(formatAppDate($row['completed_date'] ?? ''), ENT_QUOTES, 'UTF-8');

                    $issue_description = trim((string)($row['issue_description'] ?? ''));
                    $issue_short = mb_substr($issue_description, 0, 80, 'UTF-8');
                    $issue_short = htmlspecialchars($issue_short ?: '-', ENT_QUOTES, 'UTF-8');

                    $repair_summary = trim((string)($row['repair_summary'] ?? ''));
                    $repair_summary_html = '<span style="color:#999;">-</span>';
                    if ($repair_summary !== '') {
                        $summary_short = mb_substr($repair_summary, 0, 140, 'UTF-8');
                        $repair_summary_html = "<div style='max-width:200px; line-height:1.45; margin:0 auto; text-align:left;'>" . nl2br(htmlspecialchars($summary_short, ENT_QUOTES, 'UTF-8')) . '</div>';
                    }

                    $service_name_raw = trim((string)($row['service_full_name'] ?? ''));
                    if ($service_name_raw === '') {
                        $service_name_raw = trim((string)($row['service_username'] ?? ''));
                    }
                    $service_name = htmlspecialchars($service_name_raw ?: '-', ENT_QUOTES, 'UTF-8');

                    echo "
                    <tr>
                        <td style='text-align:center;'>{$image_html}</td>
                        <td style='text-align:center;'>{$customer_name}</td>
                        <td style='text-align:center;'>{$serial_number}</td>
                        <td style='text-align:center;'>{$brand_display}</td>
                        <td style='text-align:center;'>{$model}</td>
                        <td style='text-align:center;'>{$issue_short}</td>
                        <td style='text-align:center;'>{$sent_date}</td>
                        <td style='text-align:center;'>{$completed_date}</td>
                        <td style='text-align:center;'>{$service_name}</td>
                        <td style='text-align:center;'>{$repair_summary_html}</td>
                        <td style='text-align:center;'>
                            <div style='width:240px;'>
                                <form method='POST' style='display:block; margin:0;'>
                                    <input type='hidden' name='repair_id' value='" . intval($row['id']) . "'>
                                    <div style='display:flex; align-items:stretch; gap:8px; margin-bottom:8px;'>
                                        <button type='submit' name='receive_from_service' style='flex:1; background:#f44336; color:#fff; border:none; padding:8px 10px; border-radius:5px; cursor:pointer; white-space:nowrap; font-weight:bold;'>
                                            ส่งกลับไปแก้
                                        </button>
                                        <button type='submit' name='accept_completed_job' formaction='admin_receive_from_service.php' style='flex:1; background:#28a745; color:#fff; border:none; padding:8px 10px; border-radius:5px; cursor:pointer; white-space:nowrap; font-weight:bold;'>
                                            เตรียมส่งลูกค้า
                                        </button>
                                    </div>
                                    <textarea name='receive_note' placeholder='เหตุผลที่ส่งกลับไปแก้' rows='2' style='width:100%; box-sizing:border-box; padding:8px; margin-bottom:0; border:1px solid #f44336; border-radius:5px; resize:none;'></textarea>
                                </form>
                            </div>
                        </td>
                    </tr>";
                }
            } else {
                echo "
                <tr>
                    <td colspan='11' style='text-align:center; color:#888; padding:20px;'>
                        ยังไม่มีงานที่รอรับกลับจาก Service
                    </td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type'], false);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>
