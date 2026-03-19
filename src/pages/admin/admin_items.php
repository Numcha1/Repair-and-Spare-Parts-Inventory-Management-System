<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';


if (isset($_POST['add_item'])) {
    $item_name = $_POST['item_name'];
    $item_type = $_POST['item_type'];
    $brand = $_POST['brand'];
    $quantity = $_POST['quantity'];
    $unit = $_POST['unit'];
    $location = $_POST['location'];
    $note = $_POST['note'];
    $added_by = $_SESSION['user_id'];
    
    $conn->query("INSERT INTO items (item_name, item_type, brand, quantity, unit, location, added_by, role_added, note)
    VALUES ('$item_name', '$item_type', '$brand', '$quantity', '$unit', '$location', '$added_by', 'admin', '$note')");
    
    $_SESSION['popup_message'] = 'เพิ่มรายการเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: admin_items.php");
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
    <h2>รายการอื่นๆ (Admin)</h2>
    
    <div class="card">
        <h3>เพิ่มรายการใหม่</h3>
        <form method="POST">
            <label>ชื่อรายการ:</label>
            <input type="text" name="item_name" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>ประเภท:</label>
            <input type="text" name="item_type" placeholder="เช่น อะไหล่, เครื่องมือ, อื่นๆ" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>แบรนด์:</label>
            <select name="brand" style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <option value="">ไม่ระบุ</option>
                <?php
                $bres = $conn->query("SELECT id, brand_name FROM device_brands ORDER BY brand_name");
                if ($bres) {
                    while ($b = $bres->fetch_assoc()) {
                        echo "<option value='{$b['id']}'>" . htmlspecialchars($b['brand_name']) . "</option>";
                    }
                }
                ?>
                <option value="อื่นๆ">อื่นๆ</option>
            </select><br>
            
            <label>จำนวน:</label>
            <input type="number" name="quantity" value="0" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>หน่วย:</label>
            <input type="text" name="unit" placeholder="เช่น ชิ้น, กล่อง, แพ็ค" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>ที่เก็บ:</label>
            <input type="text" name="location" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>หมายเหตุ:</label>
            <textarea name="note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>
            
            <button type="submit" name="add_item">เพิ่มรายการ</button>
        </form>
    </div>
    
    <div class="card" style="margin-top: 20px;">
        <h3>รายการทั้งหมด</h3>
        <table>
            <tr>
                <th>ชื่อรายการ</th>
                <th>ประเภท</th>
                <th>แบรนด์</th>
                <th>จำนวน</th>
                <th>หน่วย</th>
                <th>ที่เก็บ</th>
                <th>เพิ่มโดย</th>
            </tr>
            <?php
            $result = $conn->query("SELECT i.*, u.username FROM items i LEFT JOIN users u ON i.added_by=u.id ORDER BY i.created_at DESC");
            while ($row = $result->fetch_assoc()) {
                $brand_raw = $row['brand'];
                $brand_display = htmlspecialchars($brand_raw ?? '-');
                if (is_numeric($brand_raw)) {
                    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($brand_raw));
                    if ($bq && $brow = $bq->fetch_assoc()) {
                        $brand_display = htmlspecialchars($brow['brand_name']);
                    }
                }

                echo "<tr>
                    <td>{$row['item_name']}</td>
                    <td>{$row['item_type']}</td>
                    <td>{$brand_display}</td>
                    <td>{$row['quantity']}</td>
                    <td>{$row['unit']}</td>
                    <td>{$row['location']}</td>
                    <td>{$row['username']} ({$row['role_added']})</td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>
