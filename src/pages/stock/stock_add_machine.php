<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

// อนุญาตให้ทั้ง role 'stock' และ 'admin' เพิ่มเครื่องได้


if (isset($_POST['add_machine'])) {
    $brand_id = $_POST['brand_id'] ?? null;
    $model = $_POST['model'];
    $serial_number = $_POST['serial_number'];
    $location = $_POST['location'];
    $note = $_POST['note'];

    // บันทึกเข้า table stock_devices เพื่อใช้กับระบบยืมเครื่อง (ใช้ brand_id อ้างถึง device_brands)
    $conn->query("INSERT INTO stock_devices (brand_id, model, serial_number, status, location, note)
    VALUES ('{$brand_id}', '{$model}', '{$serial_number}', 'Available', '{$location}', '{$note}')");

    $_SESSION['popup_message'] = 'เพิ่มเครื่อง Fusion Splicer เรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_add_machine.php");
    exit();
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/stock_navbar.php'; ?>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>

<div class="container">
    <div class="header_content">
        <h2>เพิ่มเครื่อง Fusion Splicer สำหรับปล่อยยืม</h2>
    </div>
 

    <div class="card">
        <form method="POST">
            <label>แบรนด์:</label>
            <select name="brand_id" style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <option value="">-- เลือกยี่ห้อ --</option>
                <?php
                $bres = $conn->query("SELECT id, brand_name FROM device_brands ORDER BY brand_name");
                while ($b = $bres->fetch_assoc()) {
                    echo "<option value='{$b['id']}'>" . htmlspecialchars($b['brand_name']) . "</option>";
                }
                ?>
            </select><br>

            <label>รุ่น (Model):</label>
            <input type="text" name="model" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>

            <label>Serial Number:</label>
            <input type="text" name="serial_number" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>

            <label>ที่เก็บ / ตำแหน่งเครื่อง:</label>
            <input type="text" name="location" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>

            <label>หมายเหตุ:</label>
            <textarea name="note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>

            <button type="submit" name="add_machine">บันทึกเครื่อง</button>
        </form>
    </div>
</div>

