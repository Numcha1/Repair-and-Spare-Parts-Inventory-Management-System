<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/activity_log_helper.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'service') {
    header('Location: service_dashboard.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: service_repairs.php');
    exit();
}

$service_id = intval($_SESSION['user_id'] ?? 0);
$repair_id = intval($_POST['repair_id'] ?? 0);
$device_id = intval($_POST['device_id'] ?? 0);
$repair_status = trim((string)($_POST['repair_status'] ?? ''));
$service_note = trim((string)($_POST['service_note'] ?? ''));
$repair_summary = trim((string)($_POST['repair_summary'] ?? ''));

function extractAdminReturnNotes($noteText)
{
    $lines = preg_split("/\r\n|\n|\r/", (string)$noteText);
    $adminLines = [];

    foreach ($lines as $line) {
        $trimmed = trim((string)$line);
        if ($trimmed !== '' && preg_match('/^\[\[ADMIN_RETURN\|[^\]]+\]\]/', $trimmed)) {
            $adminLines[] = $trimmed;
        }
    }

    return $adminLines;
}

function detectUploadedMimeType($tmpPath)
{
    $tmpPath = (string)$tmpPath;
    if ($tmpPath === '') {
        return '';
    }

    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string)@finfo_file($finfo, $tmpPath);
            @finfo_close($finfo);
            if ($mime !== '') {
                return $mime;
            }
        }
    }

    if (function_exists('mime_content_type')) {
        $mime = (string)@mime_content_type($tmpPath);
        if ($mime !== '') {
            return $mime;
        }
    }

    return '';
}

function makeUploadToken()
{
    try {
        return bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return dechex(time()) . dechex(mt_rand(1000, 9999));
    }
}

function returnWithPopup($message, $type = 'error')
{
    $_SESSION['popup_message'] = (string)$message;
    $_SESSION['popup_type'] = (string)$type;
    header('Location: service_repairs.php');
    exit();
}

$allowed_statuses = ['pending', 'in_progress', 'waiting_parts', 'completed'];
if ($repair_id <= 0 || $device_id <= 0 || !in_array($repair_status, $allowed_statuses, true)) {
    returnWithPopup('ข้อมูลไม่ถูกต้อง', 'error');
}

$repair_stmt = $conn->prepare('SELECT id, customer_device_id, service_note, repair_status FROM repairs WHERE id = ? AND service_id = ?');
if (!$repair_stmt) {
    returnWithPopup('ไม่สามารถตรวจสอบข้อมูลงานซ่อมได้', 'error');
}

$repair_stmt->bind_param('ii', $repair_id, $service_id);
$repair_stmt->execute();
$repair_result = $repair_stmt->get_result();
$repair = $repair_result ? $repair_result->fetch_assoc() : null;
$repair_stmt->close();

if (!$repair || intval($repair['customer_device_id'] ?? 0) !== $device_id) {
    returnWithPopup('ไม่พบงานซ่อมนี้', 'error');
}

$admin_notes = extractAdminReturnNotes($repair['service_note'] ?? '');
$service_note_to_save = $service_note;
if (!empty($admin_notes)) {
    $service_note_to_save = $service_note_to_save !== ''
        ? $service_note_to_save . "\n" . implode("\n", $admin_notes)
        : implode("\n", $admin_notes);
}

$update_sql = 'UPDATE repairs SET repair_status = ?, service_note = ?, repair_summary = ?';
$bind_types = 'sss';
$bind_values = [$repair_status, $service_note_to_save, $repair_summary];

if ($repair_status === 'completed') {
    $update_sql .= ', completed_date = CURDATE()';
} else {
    $update_sql .= ', completed_date = NULL';
}

$update_sql .= ' WHERE id = ? AND service_id = ?';
$bind_types .= 'ii';
$bind_values[] = $repair_id;
$bind_values[] = $service_id;

$update_stmt = $conn->prepare($update_sql);
if (!$update_stmt) {
    returnWithPopup('ไม่สามารถอัปเดตงานซ่อมได้', 'error');
}

$device_status = ($repair_status === 'completed') ? 'repaired' : 'sent_to_service';
$device_stmt = $conn->prepare('UPDATE customer_devices SET status = ? WHERE id = ?');
if (!$device_stmt) {
    $update_stmt->close();
    returnWithPopup('ไม่สามารถอัปเดตสถานะเครื่องได้', 'error');
}

$conn->begin_transaction();
try {
    $update_stmt->bind_param($bind_types, ...$bind_values);
    if (!$update_stmt->execute()) {
        throw new Exception('อัปเดตงานซ่อมไม่สำเร็จ');
    }

    $device_stmt->bind_param('si', $device_status, $device_id);
    if (!$device_stmt->execute()) {
        throw new Exception('อัปเดตสถานะเครื่องไม่สำเร็จ');
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    $update_stmt->close();
    $device_stmt->close();

    activityLogWrite(
        $conn,
        'service_update_repair_detail',
        'repair',
        $repair_id,
        [
            'result' => 'failed',
            'reason' => $e->getMessage(),
            'device_id' => $device_id,
        ],
        'failed'
    );

    returnWithPopup('ไม่สามารถบันทึกข้อมูลงานซ่อมได้', 'error');
}

$update_stmt->close();
$device_stmt->close();

$uploadStats = [
    'field' => null,
    'uploaded' => 0,
    'skipped' => 0,
    'warnings' => [],
];

$upload_field = null;
if (isset($_FILES['detail_images'])) {
    $upload_field = 'detail_images';
} elseif (isset($_FILES['device_images'])) {
    $upload_field = 'device_images';
}

if ($upload_field !== null && isset($_FILES[$upload_field]['name']) && is_array($_FILES[$upload_field]['name'])) {
    $uploadStats['field'] = $upload_field;

    $maxFiles = 8;
    $maxFileSize = 5 * 1024 * 1024;
    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    $projectRoot = dirname(__DIR__, 3);
    $uploadDir = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'device_images' . DIRECTORY_SEPARATOR;

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        $uploadStats['warnings'][] = 'ไม่สามารถสร้างโฟลเดอร์อัปโหลดได้';
    } else {
        $order_result = $conn->query('SELECT COALESCE(MAX(upload_order), 0) AS mx FROM device_images WHERE device_id = ' . intval($device_id));
        $current_order = 0;
        if ($order_result && ($order_row = $order_result->fetch_assoc())) {
            $current_order = intval($order_row['mx'] ?? 0);
        }

        $image_stmt = $conn->prepare('INSERT INTO device_images (device_id, image_path, upload_order) VALUES (?, ?, ?)');
        if (!$image_stmt) {
            $uploadStats['warnings'][] = 'ไม่สามารถบันทึกข้อมูลรูปภาพลงฐานข้อมูลได้';
        } else {
            $totalFiles = count($_FILES[$upload_field]['name']);
            if ($totalFiles > $maxFiles) {
                $uploadStats['warnings'][] = 'อัปโหลดได้สูงสุด ' . $maxFiles . ' ไฟล์ต่อครั้ง';
            }

            for ($index = 0; $index < $totalFiles && $index < $maxFiles; $index++) {
                $errorCode = intval($_FILES[$upload_field]['error'][$index] ?? UPLOAD_ERR_NO_FILE);
                if ($errorCode === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                if ($errorCode !== UPLOAD_ERR_OK) {
                    $uploadStats['skipped']++;
                    continue;
                }

                $tmpName = (string)($_FILES[$upload_field]['tmp_name'][$index] ?? '');
                if ($tmpName === '' || !is_uploaded_file($tmpName)) {
                    $uploadStats['skipped']++;
                    continue;
                }

                $fileSize = intval($_FILES[$upload_field]['size'][$index] ?? 0);
                if ($fileSize <= 0 || $fileSize > $maxFileSize) {
                    $uploadStats['skipped']++;
                    continue;
                }

                $mimeType = detectUploadedMimeType($tmpName);
                if (!isset($allowedMimeToExt[$mimeType])) {
                    $uploadStats['skipped']++;
                    continue;
                }

                if (@getimagesize($tmpName) === false) {
                    $uploadStats['skipped']++;
                    continue;
                }

                $extension = $allowedMimeToExt[$mimeType];
                $fileName = 'device_' . $device_id . '_' . makeUploadToken() . '_' . $index . '.' . $extension;
                $targetPath = $uploadDir . $fileName;
                $publicPath = 'uploads/device_images/' . $fileName;

                if (!move_uploaded_file($tmpName, $targetPath)) {
                    $uploadStats['skipped']++;
                    continue;
                }

                $current_order++;
                $image_stmt->bind_param('isi', $device_id, $publicPath, $current_order);
                if ($image_stmt->execute()) {
                    $uploadStats['uploaded']++;
                } else {
                    @unlink($targetPath);
                    $uploadStats['skipped']++;
                }
            }

            $image_stmt->close();
        }
    }
}

activityLogWrite(
    $conn,
    'service_update_repair_detail',
    'repair',
    $repair_id,
    [
        'from_status' => (string)($repair['repair_status'] ?? ''),
        'to_status' => $repair_status,
        'device_id' => $device_id,
        'device_status' => $device_status,
        'upload_field' => $uploadStats['field'],
        'uploaded_images' => intval($uploadStats['uploaded']),
        'skipped_images' => intval($uploadStats['skipped']),
        'upload_warnings' => $uploadStats['warnings'],
    ],
    'success'
);

$popupMessage = 'บันทึกข้อมูลงานซ่อมเรียบร้อยแล้ว';
if ($uploadStats['uploaded'] > 0) {
    $popupMessage .= ' (อัปโหลดรูปเพิ่ม ' . intval($uploadStats['uploaded']) . ' ไฟล์)';
}
if ($uploadStats['skipped'] > 0 || !empty($uploadStats['warnings'])) {
    $popupMessage .= ' บางไฟล์ไม่ผ่านเงื่อนไข';
}

$_SESSION['popup_message'] = $popupMessage;
$_SESSION['popup_type'] = 'success';

header('Location: service_repairs.php');
exit();
?>
