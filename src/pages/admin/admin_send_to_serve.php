<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['assign_service'])) {
    header('Location: admin_send_to_service.php');
    exit();
}

$repair_id = intval($_POST['repair_id'] ?? 0);
$service_id = intval($_POST['service_id'] ?? 0);

if ($repair_id <= 0 || $service_id <= 0) {
    $_SESSION['popup_message'] = 'กรุณาเลือกงานและช่างให้ถูกต้อง';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_send_to_service.php');
    exit();
}

$service_stmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'service' LIMIT 1");
if (!$service_stmt) {
    $_SESSION['popup_message'] = 'ไม่สามารถตรวจสอบข้อมูลช่างได้';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_send_to_service.php');
    exit();
}

$service_stmt->bind_param('i', $service_id);
$service_stmt->execute();
$service_result = $service_stmt->get_result();
$valid_service = $service_result && $service_result->num_rows === 1;
$service_stmt->close();

if (!$valid_service) {
    $_SESSION['popup_message'] = 'ไม่พบช่าง Service ที่เลือก';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_send_to_service.php');
    exit();
}

$job_stmt = $conn->prepare("SELECT r.id, cd.id AS device_id
                           FROM repairs r
                           JOIN customer_devices cd ON cd.id = r.customer_device_id
                           WHERE r.id = ?
                             AND r.service_id IS NULL
                             AND r.repair_status = 'pending'
                             AND cd.status = 'received'
                             AND cd.received_date <= DATE_SUB(CURDATE(), INTERVAL 3 DAY)
                           LIMIT 1");
if (!$job_stmt) {
    $_SESSION['popup_message'] = 'ไม่สามารถตรวจสอบสถานะงานได้';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_send_to_service.php');
    exit();
}

$job_stmt->bind_param('i', $repair_id);
$job_stmt->execute();
$job_result = $job_stmt->get_result();
$job_row = $job_result ? $job_result->fetch_assoc() : null;
$job_stmt->close();

if (!$job_row) {
    $_SESSION['popup_message'] = 'งานนี้ยังไม่เข้าเงื่อนไขมอบหมายเอง (ต้องเกิน 3 วันและยังไม่มีผู้รับงาน)';
    $_SESSION['popup_type'] = 'error';
    header('Location: admin_send_to_service.php');
    exit();
}

$device_id = intval($job_row['device_id']);

$conn->begin_transaction();

try {
    $assign_stmt = $conn->prepare("UPDATE repairs
                                  SET service_id = ?, sent_date = CURDATE()
                                  WHERE id = ? AND service_id IS NULL");
    if (!$assign_stmt) {
        throw new Exception('prepare assign failed');
    }

    $assign_stmt->bind_param('ii', $service_id, $repair_id);
    if (!$assign_stmt->execute()) {
        throw new Exception('execute assign failed');
    }

    if ($assign_stmt->affected_rows !== 1) {
        throw new Exception('assign failed affected rows');
    }
    $assign_stmt->close();

    $device_stmt = $conn->prepare("UPDATE customer_devices
                                  SET status = 'sent_to_service'
                                  WHERE id = ? AND status = 'received'");
    if (!$device_stmt) {
        throw new Exception('prepare device update failed');
    }

    $device_stmt->bind_param('i', $device_id);
    if (!$device_stmt->execute()) {
        throw new Exception('execute device update failed');
    }
    $device_stmt->close();

    $conn->commit();
    $_SESSION['popup_message'] = 'มอบหมายช่างเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['popup_message'] = 'ไม่สามารถมอบหมายช่างได้';
    $_SESSION['popup_type'] = 'error';
}

header('Location: admin_send_to_service.php');
exit();
?>
