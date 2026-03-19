<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/date_helper.php';

function fileExistsFromRelativePath($relativePath)
{
    if (empty($relativePath)) {
        return false;
    }

    $relativePath = ltrim($relativePath, '/\\');
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);

    return file_exists($fullPath);
}

$repair_id = intval($_GET['id'] ?? 0);

$result = $conn->query("
    SELECT
        r.*,
        cd.id AS device_id,
        cd.customer_name,
        cd.brand,
        cd.model,
        cd.serial_number,
        cd.issue_description,
        cd.received_date,
        cd.admin_note,
        cd.images_before,
        cd.status AS device_status,
        u1.username AS admin_username,
        u2.username AS service_username
    FROM repairs r
    JOIN customer_devices cd ON r.customer_device_id = cd.id
    LEFT JOIN users u1 ON r.admin_id = u1.id
    LEFT JOIN users u2 ON r.service_id = u2.id
    WHERE r.id = {$repair_id}
    LIMIT 1
");

if (!$result || $result->num_rows === 0) {
    echo "<p>ไม่พบข้อมูลการซ่อม</p>";
    exit();
}

$row = $result->fetch_assoc();

$status_color = '#6b7280';
$status_text = $row['repair_status'] ?? '-';
switch ($row['repair_status']) {
    case 'pending':
        $status_color = 'orange';
        $status_text = 'รอซ่อม';
        break;
    case 'in_progress':
        $status_color = 'blue';
        $status_text = 'กำลังซ่อม';
        break;
    case 'waiting_parts':
        $status_color = 'red';
        $status_text = 'รออะไหล่';
        break;
    case 'completed':
        $status_color = 'green';
        $status_text = 'ซ่อมเสร็จ';
        break;
    case 'returned_to_admin':
        $status_color = 'gray';
        $status_text = 'ส่งกลับแอดมิน';
        break;
}

$images = [];
$images_result = $conn->query("
    SELECT image_path
    FROM device_images
    WHERE device_id = " . intval($row['device_id']) . "
    ORDER BY upload_order ASC, id ASC
");

while ($images_result && $img = $images_result->fetch_assoc()) {
    $img_path = $img['image_path'] ?? '';
    if ($img_path !== '' && fileExistsFromRelativePath($img_path)) {
        $images[] = ['image_path' => $img_path];
    }
}

if (count($images) === 0 && !empty($row['images_before'])) {
    $decoded = json_decode($row['images_before'], true);
    if (is_array($decoded)) {
        foreach ($decoded as $img_path) {
            if (!empty($img_path) && fileExistsFromRelativePath($img_path)) {
                $images[] = ['image_path' => $img_path];
            }
        }
    }
}

$parts_result = $conn->query("
    SELECT pr.*, pr.quantity AS requested_quantity, p.*
    FROM part_requests pr
    JOIN parts p ON pr.part_id = p.id
    WHERE pr.repair_id = {$repair_id}
    ORDER BY pr.request_date DESC
");

$device_brand_raw = $row['brand'] ?? '';
$device_brand_display = htmlspecialchars($device_brand_raw ?: '-', ENT_QUOTES, 'UTF-8');
if (is_numeric($device_brand_raw)) {
    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($device_brand_raw) . " LIMIT 1");
    if ($bq && $brow = $bq->fetch_assoc()) {
        $device_brand_display = htmlspecialchars($brow['brand_name'], ENT_QUOTES, 'UTF-8');
    }
}

$device_status_line = '';
if (($row['device_status'] ?? '') !== 'sent_to_service') {
    $device_status_map = [
        'received' => 'รับเครื่องแล้ว',
        'sent_to_service' => 'ส่งให้ช่างแล้ว',
        'repaired' => 'ซ่อมเสร็จแล้ว',
        'returned_to_admin' => 'ส่งกลับแอดมินแล้ว',
        'closed' => 'งานเสร็จสิ้นแล้ว',
    ];
    $device_status_raw = (string)($row['device_status'] ?? '');
    $device_status_text = $device_status_map[$device_status_raw] ?? ($device_status_raw !== '' ? $device_status_raw : '-');
    $device_status_line = "<strong>สถานะเครื่อง:</strong> " . htmlspecialchars($device_status_text, ENT_QUOTES, 'UTF-8');
}

echo "
<div style='line-height:1.8;'>
    <h3 style='color:#333; border-bottom:2px solid #ddd; padding-bottom:10px; margin-bottom:20px;'>ข้อมูลเครื่องลูกค้า</h3>

    <div style='display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px;'>
        <div>
            <strong>ลูกค้า:</strong> " . htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8') . "<br>
            <strong>แบรนด์:</strong> {$device_brand_display}<br>
            <strong>รุ่น:</strong> " . htmlspecialchars($row['model'] ?? '-', ENT_QUOTES, 'UTF-8') . "<br>
            <strong>Serial Number:</strong> " . htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8') . "<br>
        </div>
        <div>
            <strong>วันที่รับ:</strong> " . htmlspecialchars(formatAppDate($row['received_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "<br>
            <strong>วันที่ส่งซ่อม:</strong> " . htmlspecialchars(formatAppDate($row['sent_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "<br>
            <strong>วันที่ซ่อมเสร็จ:</strong> " . htmlspecialchars(formatAppDate($row['completed_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "<br>
            <strong>ส่งโดย:</strong> " . htmlspecialchars($row['admin_username'] ?? '-', ENT_QUOTES, 'UTF-8') . "<br>
        </div>
    </div>

    <div style='margin-bottom:20px;'>
        <strong>รายละเอียดปัญหา:</strong><br>
        <div style='background:#f5f5f5; padding:15px; border-radius:5px; margin-top:5px;'>
            " . nl2br(htmlspecialchars($row['issue_description'] ?? '-', ENT_QUOTES, 'UTF-8')) . "
        </div>
    </div>

    " . (count($images) > 0 ? "
    <div style='margin-bottom:20px;'>
        <strong>รูปภาพเครื่อง:</strong><br>
        <div style='display:flex; gap:10px; flex-wrap:wrap; margin-top:10px;'>
            " . implode('', array_map(function ($img) {
                $src = htmlspecialchars($img['image_path'], ENT_QUOTES, 'UTF-8');
                $json = htmlspecialchars(json_encode($img['image_path']), ENT_QUOTES, 'UTF-8');
                return "<img src='{$src}' style='max-width:150px; max-height:150px; border-radius:5px; border:2px solid #ddd; cursor:pointer;' onclick='showImage({$json})'>";
            }, $images)) . "
        </div>
    </div>
    " : "") . "

    <h3 style='color:#333; border-bottom:2px solid #ddd; padding-bottom:10px; margin-bottom:20px; margin-top:30px;'>สถานะการซ่อม</h3>

    <div style='margin-bottom:20px;'>
        <strong>สถานะปัจจุบัน:</strong>
        <span style='color:{$status_color}; font-weight:bold; font-size:18px;'>{$status_text}</span><br>
        " . (!empty($row['service_username']) ? "<strong>ผู้ซ่อม:</strong> " . htmlspecialchars($row['service_username'], ENT_QUOTES, 'UTF-8') . "<br>" : "") . "
        {$device_status_line}
    </div>


    " . (!empty($row['service_note']) ? "
    <div style='margin-bottom:20px;'>
        <strong>หมายเหตุจาก Service:</strong><br>
        <div style='background:#e3f2fd; padding:15px; border-radius:5px; margin-top:5px; border-left:4px solid #2196F3;'>
            " . nl2br(htmlspecialchars($row['service_note'], ENT_QUOTES, 'UTF-8')) . "
        </div>
    </div>
    " : "") . "

    " . (!empty($row['repair_summary']) ? "
    <div style='margin-bottom:20px;'>
        <strong>สรุปผลซ่อม/อาการ:</strong><br>
        <div style='background:#e8f5e9; padding:15px; border-radius:5px; margin-top:5px; border-left:4px solid #4CAF50;'>
            " . nl2br(htmlspecialchars($row['repair_summary'], ENT_QUOTES, 'UTF-8')) . "
        </div>
    </div>
    " : "") . "

    <h3 style='color:#333; border-bottom:2px solid #ddd; padding-bottom:10px; margin-bottom:20px;'>รายการอะไหล่ที่เบิก</h3>

    <table style='width:100%; border-collapse:collapse;'>
        <tr style='background:#f5f5f5;'>
            <th style='padding:10px; text-align:left; border-bottom:2px solid #ddd;'>ชื่ออะไหล่</th>
            <th style='padding:10px; text-align:left; border-bottom:2px solid #ddd;'>แบรนด์</th>
            <th style='padding:10px; text-align:center; border-bottom:2px solid #ddd;'>จำนวน</th>
            <th style='padding:10px; text-align:center; border-bottom:2px solid #ddd;'>วันที่เบิก</th>
            <th style='padding:10px; text-align:center; border-bottom:2px solid #ddd;'>สถานะ</th>
            <th style='padding:10px; text-align:left; border-bottom:2px solid #ddd;'>หมายเหตุ</th>
        </tr>
";

$parts_count = 0;
while ($part = $parts_result->fetch_assoc()) {
    $parts_count++;
    $part_status_color = '#6b7280';
    $part_status_text = $part['status'] ?? '-';
    switch ($part['status']) {
        case 'pending':
            $part_status_color = 'orange';
            $part_status_text = 'รออนุมัติ';
            break;
        case 'approved':
            $part_status_color = 'green';
            $part_status_text = 'อนุมัติแล้ว';
            break;
        case 'rejected':
            $part_status_color = 'red';
            $part_status_text = 'ปฏิเสธ';
            break;
    }

    $part_brand_raw = $part['brand_id'] ?? ($part['brand'] ?? '');
    $part_brand_display = htmlspecialchars($part_brand_raw ?: '-', ENT_QUOTES, 'UTF-8');
    if (is_numeric($part_brand_raw) && $part_brand_raw !== '') {
        $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($part_brand_raw) . " LIMIT 1");
        if ($bq && $bb = $bq->fetch_assoc()) {
            $part_brand_display = htmlspecialchars($bb['brand_name'], ENT_QUOTES, 'UTF-8');
        }
    }

    echo "
        <tr>
            <td style='padding:10px; border-bottom:1px solid #eee;'>" . htmlspecialchars($part['part_name'] ?? '-', ENT_QUOTES, 'UTF-8') . "</td>
            <td style='padding:10px; border-bottom:1px solid #eee;'>{$part_brand_display}</td>
            <td style='padding:10px; text-align:center; border-bottom:1px solid #eee;'>" . htmlspecialchars($part['requested_quantity'] ?? '-', ENT_QUOTES, 'UTF-8') . "</td>
            <td style='padding:10px; text-align:center; border-bottom:1px solid #eee;'>" . htmlspecialchars(formatAppDate($part['request_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
            <td style='padding:10px; text-align:center; border-bottom:1px solid #eee;'>
                <span style='color:{$part_status_color}; font-weight:bold;'>{$part_status_text}</span>
            </td>
            <td style='padding:10px; border-bottom:1px solid #eee;'>" . (!empty($part['note']) ? htmlspecialchars($part['note'], ENT_QUOTES, 'UTF-8') : '-') . "</td>
        </tr>
    ";
}

if ($parts_count === 0) {
    echo "
        <tr>
            <td colspan='6' style='padding:20px; text-align:center; color:#999;'>ยังไม่มีการเบิกอะไหล่</td>
        </tr>
    ";
}

echo "
    </table>

    " . (!empty($row['admin_note']) ? "
    <div style='margin-top:20px;'>
        <strong>หมายเหตุ Admin:</strong><br>
        <div style='background:#fff3cd; padding:15px; border-radius:5px; margin-top:5px; border-left:4px solid #ffc107;'>
            " . nl2br(htmlspecialchars($row['admin_note'], ENT_QUOTES, 'UTF-8')) . "
        </div>
    </div>
    " : "") . "
</div>
";
