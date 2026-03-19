<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

require_login();
if (($_SESSION['role'] ?? '') !== 'admin') {
    redirect_by_role();
}

?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h2 style="margin: 0;">แดชบอร์ด Admin</h2>
        <button type="button" onclick="openModePopup()" style="padding: 8px 16px; border-radius: 5px; border: none; background: #007bff; color: #fff; cursor: pointer;">
            เลือกโหมด Admin / Stock
        </button>
    </div>
    
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <?php
        $customer_devices = $conn->query("SELECT COUNT(*) as c FROM customer_devices WHERE status='received'")->fetch_assoc()['c'];
        $sent_to_service = $conn->query("SELECT COUNT(*) as c FROM customer_devices WHERE status='sent_to_service'")->fetch_assoc()['c'];
        $repaired = $conn->query("SELECT COUNT(*) as c FROM customer_devices WHERE status='repaired'")->fetch_assoc()['c'];
        $closed = $conn->query("SELECT COUNT(*) as c FROM customer_devices WHERE status='closed'")->fetch_assoc()['c'];
        
        echo "
        <div class='card'>
            <h3>เครื่องลูกค้าที่รับเข้า</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$customer_devices}</p>
        </div>
        <div class='card'>
            <h3>ส่งไปซ่อมที่ Service</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$sent_to_service}</p>
        </div>
        <div class='card'>
            <h3>ซ่อมเสร็จแล้ว</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$repaired}</p>
        </div>
        <div class='card'>
            <h3>ปิดงานแล้ว</h3>
            <p style='font-size: 24px; font-weight: bold;'>{$closed}</p>
        </div>
        ";
        ?>
    </div>
</div>

<!-- PopUp เลือกโหมด Admin / Stock -->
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

// เปิด popup อัตโนมัติครั้งแรกหลัง login (ต่อ session browser)
document.addEventListener('DOMContentLoaded', function() {
    if (!sessionStorage.getItem('adminModePopupShown')) {
        openModePopup();
        sessionStorage.setItem('adminModePopupShown', '1');
    }
});
</script>
