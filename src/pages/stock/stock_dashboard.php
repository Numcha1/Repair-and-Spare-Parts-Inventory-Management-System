<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

// อนุญาตให้เฉพาะ role 'stock' และ 'admin' เข้าหน้า Stock dashboard
// ถ้าเป็น role อื่น (เช่น service) ให้เด้งไป dashboard ตามสิทธิ์ของตัวเอง
if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'stock' && $_SESSION['role'] != 'admin')) {
    if (function_exists('redirect_by_role')) {
        redirect_by_role();
    } else {
        header("Location: admin_dashboard.php");
    }
    exit();
}

?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/stock_navbar.php'; ?>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h2 style="margin: 0;">แดชบอร์ด Stock</h2>
        <?php if ($_SESSION['role'] == 'admin') { ?>
            <button type="button" onclick="openModePopup()" style="padding: 8px 16px; border-radius: 5px; border: none; background: #ff9800; color: #fff; cursor: pointer;">
                เลือกโหมด Admin / Stock
            </button>
        <?php } ?>
    </div>
    
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <?php
        $parts_total = $conn->query("SELECT COUNT(*) as c FROM parts")->fetch_assoc()['c'];
        $parts_low_stock = $conn->query("SELECT COUNT(*) as c FROM parts WHERE quantity <= 5")->fetch_assoc()['c'];
        // นับจากตาราง borrow_logs ที่ใช้จริงในระบบ
        $borrowed_machines = $conn->query("SELECT COUNT(*) as c FROM borrow_logs WHERE status='borrowing'")->fetch_assoc()['c'];
        $pending_requests = $conn->query("SELECT COUNT(*) as c FROM part_requests WHERE status='pending'")->fetch_assoc()['c'];
        
        echo "
        <div class='card'>
            <h3>อะไหล่ทั้งหมด</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$parts_total}</p>
        </div>
        <div class='card'>
            <h3>อะไหล่ใกล้หมด</h3>
            <p style='font-size: 24px; font-weight: bold; color: red;'>{$parts_low_stock}</p>
        </div>
        <div class='card'>
            <h3>เครื่องที่ยืมออก</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$borrowed_machines}</p>
        </div>
        <div class='card'>
            <h3>คำขอเบิกอะไหล่ (รออนุมัติ)</h3>
            <p style='font-size: 24px; font-weight: bold; color: orange;'>{$pending_requests}</p>
        </div>
        ";
        ?>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>

<?php if ($_SESSION['role'] == 'admin') { ?>
<!-- PopUp เลือกโหมด Admin / Stock (สำหรับ Admin ที่อยู่ในหน้า Stock) -->
<div id="modePopupOverlay" style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.6);">
    <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #fff; padding: 30px; border-radius: 12px; max-width: 600px; width: 90%; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <h3 style="margin-top: 0; margin-bottom: 20px; text-align: center;">เลือกโหมดการทำงาน</h3>
        <p style="text-align: center; color: #666; margin-bottom: 25px;">เลือกโหมดที่ต้องการใช้งานสำหรับผู้ใช้ Admin</p>
        <div style="display: flex; gap: 20px; flex-wrap: wrap; justify-content: center;">
            <div onclick="goAdminMode()" style="flex: 1 1 220px; cursor: pointer; border-radius: 10px; border: 1px solid #ddd; padding: 20px; text-align: center; background: #f5f9ff;">
                <h4 style="margin: 0 0 10px; color: #007bff;">โหมด Admin</h4>
                <p style="margin: 0; color: #555; font-size: 14px;">
                    รับเครื่องลูกค้า, ส่งงานให้ Service, รับงานกลับ, ส่งคืนลูกค้า และดูสถานะทุกงาน
                </p>
            </div>
            <div onclick="goStockMode()" style="flex: 1 1 220px; cursor: pointer; border-radius: 10px; border: 1px solid #ddd; padding: 20px; text-align: center; background: #fffaf5;">
                <h4 style="margin: 0 0 10px; color: #ff9800;">โหมด Stock</h4>
                <p style="margin: 0; color: #555; font-size: 14px;">
                    จัดการอะไหล่, อนุมัติเบิกอะไหล่, จัดการเครื่องยืม และดูรายงานสต๊อก
                </p>
            </div>
        </div>
        <div style="text-align: center; margin-top: 25px;">
            <button type="button" onclick="closeModePopup()" style="padding: 8px 20px; border-radius: 5px; border: none; background: #999; color: #fff; cursor: pointer;">
                ปิด
            </button>
        </div>
    </div>
</div>

<script>
function openModePopup() {
    document.getElementById('modePopupOverlay').style.display = 'block';
}

function closeModePopup() {
    document.getElementById('modePopupOverlay').style.display = 'none';
}

function goAdminMode() {
    window.location.href = 'admin_dashboard.php';
}

function goStockMode() {
    window.location.href = 'stock_dashboard.php';
}
</script>
<?php } ?>
