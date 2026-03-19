<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

require_login();
if (($_SESSION['role'] ?? '') !== 'service') {
    redirect_by_role();
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/service_navbar.php'; ?>

<div class="container">
    <h2>แดชบอร์ด Service</h2>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:20px; margin-bottom:30px;">
        <?php
        $user_id = intval($_SESSION['user_id'] ?? 0);

        $available_jobs = 0;
        $pending_repairs = 0;
        $in_progress = 0;
        $waiting_parts = 0;
        $completed = 0;

        $available_jobs_result = $conn->query("
            SELECT COUNT(*) AS c
            FROM repairs r
            JOIN customer_devices cd ON r.customer_device_id = cd.id
            WHERE r.service_id IS NULL
              AND r.repair_status = 'pending'
              AND cd.status = 'received'
        ");
        if ($available_jobs_result && ($available_jobs_row = $available_jobs_result->fetch_assoc())) {
            $available_jobs = intval($available_jobs_row['c'] ?? 0);
        }

        $my_status_result = $conn->query("
            SELECT
                SUM(CASE WHEN repair_status = 'pending' THEN 1 ELSE 0 END) AS pending_repairs,
                SUM(CASE WHEN repair_status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
                SUM(CASE WHEN repair_status = 'waiting_parts' THEN 1 ELSE 0 END) AS waiting_parts,
                SUM(CASE WHEN repair_status = 'completed' THEN 1 ELSE 0 END) AS completed
            FROM repairs
            WHERE service_id = '{$user_id}'
        ");
        if ($my_status_result && ($my_status_row = $my_status_result->fetch_assoc())) {
            $pending_repairs = intval($my_status_row['pending_repairs'] ?? 0);
            $in_progress = intval($my_status_row['in_progress'] ?? 0);
            $waiting_parts = intval($my_status_row['waiting_parts'] ?? 0);
            $completed = intval($my_status_row['completed'] ?? 0);
        }

        echo "
        <div class='card'>
            <h3>งานรอรับ</h3>
            <p style='font-size:24px; font-weight:bold;'>{$available_jobs}</p>
        </div>
        <div class='card'>
            <h3>งานของฉัน (รอซ่อม)</h3>
            <p style='font-size:24px; font-weight:bold;'>{$pending_repairs}</p>
        </div>
        <div class='card'>
            <h3>กำลังซ่อม</h3>
            <p style='font-size:24px; font-weight:bold;'>{$in_progress}</p>
        </div>
        <div class='card'>
            <h3>รออะไหล่</h3>
            <p style='font-size:24px; font-weight:bold;'>{$waiting_parts}</p>
        </div>
        <div class='card'>
            <h3>ซ่อมเสร็จ</h3>
            <p style='font-size:24px; font-weight:bold;'>{$completed}</p>
        </div>
        ";
        ?>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>
