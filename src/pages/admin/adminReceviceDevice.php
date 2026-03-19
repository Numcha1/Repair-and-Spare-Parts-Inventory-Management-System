<?php
// Handle create customer device from Admin form
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin_receive_device.php');
    exit();
}

$customer_name = trim((string)($_POST['customer_name'] ?? ''));
$brand = trim((string)($_POST['brand'] ?? ''));
$model = trim((string)($_POST['model'] ?? ''));
$serial_number = trim((string)($_POST['serial_number'] ?? ''));
$issue_description = trim((string)($_POST['issue_description'] ?? ''));
$received_date = trim((string)($_POST['received_date'] ?? ''));
$admin_note = trim((string)($_POST['admin_note'] ?? ''));

if ($customer_name === '' || $model === '' || $received_date === '') {
    $_SESSION['popup_message'] = 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_receive_device.php');
    exit();
}

// Resolve brand name for serial rules
$brand_for_check = $brand;
if (is_numeric($brand)) {
    $brand_id = intval($brand);
    $brand_query = $conn->query("SELECT brand_name FROM device_brands WHERE id = {$brand_id} LIMIT 1");
    if ($brand_query && $row = $brand_query->fetch_assoc()) {
        $brand_for_check = (string)$row['brand_name'];
    }
}

$brand_lower = strtolower($brand_for_check);
if ($brand_lower === 'inno' && !preg_match('/^[0-9]{11}$/', $serial_number)) {
    $_SESSION['popup_message'] = 'Serial ของ INNO ต้องเป็นตัวเลข 11 หลักเท่านั้น';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_receive_device.php');
    exit();
}

if ($brand_lower === 'tumtec' && !preg_match('/^[0-9]{12}$/', $serial_number)) {
    $_SESSION['popup_message'] = 'Serial ของ Tumtec ต้องเป็นตัวเลข 12 หลักเท่านั้น';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_receive_device.php');
    exit();
}

if ($serial_number === '') {
    $_SESSION['popup_message'] = 'กรุณากรอก Serial Number';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_receive_device.php');
    exit();
}

// Upload images and store relative paths
$image_paths = [];
$upload_dir = 'uploads';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$allowed_mime = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
if (isset($_FILES['device_images']) && is_array($_FILES['device_images']['name'])) {
    $file_count = count($_FILES['device_images']['name']);

    for ($i = 0; $i < $file_count; $i++) {
        if (($_FILES['device_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        $tmp_name = (string)$_FILES['device_images']['tmp_name'][$i];
        $mime = function_exists('mime_content_type')
            ? (mime_content_type($tmp_name) ?: '')
            : (string)($_FILES['device_images']['type'][$i] ?? '');
        if (!in_array($mime, $allowed_mime, true)) {
            continue;
        }

        $original = (string)$_FILES['device_images']['name'][$i];
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if ($ext === '') {
            $ext = 'jpg';
        }

        $file_name = 'device_' . time() . '_' . $i . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $relative_path = $upload_dir . '/' . $file_name;

        if (move_uploaded_file($tmp_name, $relative_path)) {
            $image_paths[] = $relative_path;
        }
    }
}

$images_json = json_encode($image_paths, JSON_UNESCAPED_UNICODE);
if ($images_json === false) {
    $images_json = '[]';
}

$admin_id = intval($_SESSION['user_id'] ?? 0);
$status = 'received';

$device_stmt = $conn->prepare(
    'INSERT INTO customer_devices (customer_name, brand, model, serial_number, issue_description, received_date, admin_note, status, images_before)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

if (!$device_stmt) {
    $_SESSION['popup_message'] = 'ไม่สามารถเตรียมคำสั่งบันทึกข้อมูลเครื่องได้';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_receive_device.php');
    exit();
}

$device_stmt->bind_param(
    'sssssssss',
    $customer_name,
    $brand,
    $model,
    $serial_number,
    $issue_description,
    $received_date,
    $admin_note,
    $status,
    $images_json
);

$conn->begin_transaction();

try {
    if (!$device_stmt->execute()) {
        throw new Exception('customer_devices insert failed');
    }

    $customer_device_id = intval($device_stmt->insert_id);
    $repair_stmt = $conn->prepare(
        "INSERT INTO repairs (customer_device_id, admin_id, service_id, sent_date, repair_status)
         VALUES (?, ?, NULL, NULL, 'pending')"
    );

    if (!$repair_stmt) {
        throw new Exception('repairs prepare failed');
    }

    $repair_stmt->bind_param('ii', $customer_device_id, $admin_id);

    if (!$repair_stmt->execute()) {
        throw new Exception('repairs insert failed');
    }

    $repair_stmt->close();
    $conn->commit();

    $_SESSION['popup_message'] = 'รับเครื่องเรียบร้อยแล้ว Service สามารถเลือกงานนี้ได้';
    $_SESSION['popup_type'] = 'success';
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['popup_message'] = 'บันทึกข้อมูลไม่สำเร็จ: ' . $conn->error;
    $_SESSION['popup_type'] = 'error';
}

$device_stmt->close();
header('Location: admin_receive_device.php');
exit();
?>
