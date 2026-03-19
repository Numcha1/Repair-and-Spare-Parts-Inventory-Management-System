<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';


if (isset($_POST['submit'])) {
    $machine_id = $_POST['machine_id'];
    $name = $_POST['borrower_name'];
    $dept = $_POST['department'];
    $bdate = $_POST['borrow_date'];
    $ddate = $_POST['due_date'];

    $conn->query("INSERT INTO borrow_logs (machine_id, borrower_name, department, borrow_date, due_date)
    VALUES ('$machine_id','$name','$dept','$bdate','$ddate')");

    $conn->query("UPDATE stock_devices SET status='Borrowed' WHERE id='$machine_id'");

    $_SESSION['popup_message'] = 'ยืมเครื่องเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: admin_borrow.php");
    exit();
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
    <h2>จัดการยืมเครื่อง</h2>
    
    <div class="card">
        <h3>ยืมเครื่อง</h3>
        <form method="POST">
            <label>เลือกเครื่อง:</label>
            <select name="machine_id" required style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <?php
                $result = $conn->query("SELECT m.*, db.brand_name FROM stock_devices m LEFT JOIN device_brands db ON m.brand_id = db.id WHERE m.status='Available'");
                while ($row = $result->fetch_assoc()) {
                    $brandLabel = $row['brand_name'] ?? 'ไม่ระบุยี่ห้อ';
                    echo "<option value='{$row['id']}'>" . htmlspecialchars($brandLabel) . " - {$row['model']} ({$row['serial_number']})</option>";
                }
                ?>
            </select><br>

            <label>ชื่อผู้ยืม:</label>
            <input type="text" name="borrower_name" placeholder="ชื่อผู้ยืม" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>แผนก:</label>
            <input type="text" name="department" placeholder="แผนก" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>วันที่ยืม:</label>
            <input type="date" name="borrow_date" value="<?php echo date('Y-m-d'); ?>" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>วันที่คืน:</label>
            <input type="date" name="due_date" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>

            <button type="submit" name="submit">ยืมเครื่อง</button>
        </form>
    </div>
    
    <div class="card" style="margin-top: 20px;">
        <h3>รายการที่ยืมอยู่</h3>
        <table>
            <tr>
                <th>เครื่อง</th>
                <th>ผู้ยืม</th>
                <th>แผนก</th>
                <th>วันที่ยืม</th>
                <th>วันที่คืน</th>
                <th>สถานะ</th>
            </tr>
            <?php
            $result = $conn->query("SELECT b.*, m.model, db.brand_name 
            FROM borrow_logs b
            JOIN stock_devices m ON b.machine_id=m.id
            LEFT JOIN device_brands db ON m.brand_id = db.id
            WHERE b.status='borrowing'");
            
            while ($row = $result->fetch_assoc()) {
                $brandLabel = $row['brand_name'] ?? 'ไม่ระบุยี่ห้อ';
                echo "<tr>
                    <td>" . htmlspecialchars($brandLabel) . " - {$row['model']}</td>
                    <td>{$row['borrower_name']}</td>
                    <td>{$row['department']}</td>
                    <td>{$row['borrow_date']}</td>
                    <td>{$row['due_date']}</td>
                    <td>{$row['status']}</td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>
