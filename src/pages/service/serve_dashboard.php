<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';

?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/serve_navbar.php'; ?>

<div class="container">
    <h2>แดชบอร์ด Serve</h2>
    
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <?php
        $pending_repairs = $conn->query("SELECT COUNT(*) as c FROM repairs WHERE repair_status='pending'")->fetch_assoc()['c'];
        $in_progress = $conn->query("SELECT COUNT(*) as c FROM repairs WHERE repair_status='in_progress'")->fetch_assoc()['c'];
        $waiting_parts = $conn->query("SELECT COUNT(*) as c FROM repairs WHERE repair_status='waiting_parts'")->fetch_assoc()['c'];
        $completed = $conn->query("SELECT COUNT(*) as c FROM repairs WHERE repair_status='completed'")->fetch_assoc()['c'];
        
        echo "
        <div class='card'>
            <h3>รอซ่อม</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$pending_repairs}</p>
        </div>
        <div class='card'>
            <h3>กำลังซ่อม</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$in_progress}</p>
        </div>
        <div class='card'>
            <h3>รออะไหล่</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$waiting_parts}</p>
        </div>
        <div class='card'>
            <h3>ซ่อมเสร็จแล้ว</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$completed}</p>
        </div>
        ";
        ?>
    </div>
</div>
