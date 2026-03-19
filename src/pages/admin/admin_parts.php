<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';


if (isset($_POST['add_part'])) {
    $part_name = $_POST['part_name'];
    $part_code = $_POST['part_code'];
    $brand = $_POST['brand'];
    $quantity = $_POST['quantity'];
    $unit = $_POST['unit'];
    $location = $_POST['location'];
    $note = $_POST['note'];
    
    $conn->query("INSERT INTO parts (part_name, part_code, brand, quantity, unit, location, note)
    VALUES ('$part_name', '$part_code', '$brand', '$quantity', '$unit', '$location', '$note')");
    
    $_SESSION['popup_message'] = 'เพิ่มอะไหล่เรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: admin_parts.php");
    exit();
}

if (isset($_POST['approve_request'])) {
    $request_id = $_POST['request_id'];
    $part_id = $_POST['part_id'];
    $quantity = $_POST['quantity'];
    
    // อัปเดตสถานะการเบิก
    $conn->query("UPDATE part_requests SET status='approved' WHERE id='$request_id'");
    
    // ลดจำนวนอะไหล่
    $conn->query("UPDATE parts SET quantity = quantity - $quantity WHERE id='$part_id'");
    
    $_SESSION['popup_message'] = 'อนุมัติการเบิกอะไหล่เรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: admin_parts.php");
    exit();
}

if (isset($_POST['reject_request'])) {
    $request_id = $_POST['request_id'];
    $conn->query("UPDATE part_requests SET status='rejected' WHERE id='$request_id'");
    $_SESSION['popup_message'] = 'ปฏิเสธการเบิกอะไหล่แล้ว';
    $_SESSION['popup_type'] = 'warning';
    header("Location: admin_parts.php");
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
    <h2>จัดการอะไหล่</h2>
    
    <div class="card">
        <h3>เพิ่มอะไหล่ใหม่</h3>
        <form method="POST">
            <label>ชื่ออะไหล่:</label>
            <input type="text" name="part_name" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>รหัสอะไหล่:</label>
            <input type="text" name="part_code" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>แบรนด์:</label>
            <select name="brand" required style="width: 100%; padding: 8px; margin-bottom: 10px;">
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
            <input type="number" name="quantity" value="0" min="0" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>หน่วย:</label>
            <input type="text" name="unit" placeholder="เช่น ชิ้น, กล่อง" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>ที่เก็บ:</label>
            <input type="text" name="location" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>หมายเหตุ:</label>
            <textarea name="note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>
            
            <button type="submit" name="add_part">เพิ่มอะไหล่</button>
        </form>
    </div>
    
    <div class="card" style="margin-top: 20px;">
        <h3>อะไหล่ทั้งหมด</h3>
        <table>
            <tr>
                <th>ชื่ออะไหล่</th>
                <th>รหัส</th>
                <th>แบรนด์</th>
                <th>จำนวน</th>
                <th>หน่วย</th>
                <th>ที่เก็บ</th>
            </tr>
            <?php
            $result = $conn->query("SELECT * FROM parts ORDER BY brand, part_name");
            while ($row = $result->fetch_assoc()) {
                $qty_color = $row['quantity'] > 0 ? 'black' : 'red';
                $brand_raw = $row['brand'];
                $brand_display = htmlspecialchars($brand_raw);
                if (is_numeric($brand_raw)) {
                    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($brand_raw));
                    if ($bq && $brow = $bq->fetch_assoc()) {
                        $brand_display = htmlspecialchars($brow['brand_name']);
                    }
                }

                echo "<tr>
                    <td>{$row['part_name']}</td>
                    <td>{$row['part_code']}</td>
                    <td>{$brand_display}</td>
                    <td style='color: $qty_color; font-weight: bold;'>{$row['quantity']}</td>
                    <td>{$row['unit']}</td>
                    <td>{$row['location']}</td>
                </tr>";
            }
            ?>
        </table>
    </div>
    
    <div class="card" style="margin-top: 20px;">
        <h3>คำขอเบิกอะไหล่ (รออนุมัติ)</h3>
        <table>
            <tr>
                <th>งานซ่อม</th>
                <th>อะไหล่</th>
                <th>จำนวน</th>
                <th>วันที่เบิก</th>
                <th>หมายเหตุ</th>
                <th>จัดการ</th>
            </tr>
            <?php
            $result = $conn->query("SELECT pr.*, cd.customer_name, cd.brand, cd.model, p.part_name, p.brand as part_brand, p.id as part_id
            FROM part_requests pr
            JOIN repairs r ON pr.repair_id = r.id
            JOIN customer_devices cd ON r.customer_device_id = cd.id
            JOIN parts p ON pr.part_id = p.id
            WHERE pr.status='pending'
            ORDER BY pr.request_date DESC");
            
            while ($row = $result->fetch_assoc()) {
                $part_available = $conn->query("SELECT quantity FROM parts WHERE id='{$row['part_id']}'")->fetch_assoc()['quantity'];
                $can_approve = $part_available >= $row['quantity'];
                
                // map customer device brand and part brand
                $cust_brand_raw = $row['brand'];
                $cust_brand_display = htmlspecialchars($cust_brand_raw);
                if (is_numeric($cust_brand_raw)) {
                    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($cust_brand_raw));
                    if ($bq && $brow = $bq->fetch_assoc()) {
                        $cust_brand_display = htmlspecialchars($brow['brand_name']);
                    }
                }
                $part_brand_raw = $row['part_brand'];
                $part_brand_display = htmlspecialchars($part_brand_raw);
                if (is_numeric($part_brand_raw)) {
                    $bq2 = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($part_brand_raw));
                    if ($bq2 && $brow2 = $bq2->fetch_assoc()) {
                        $part_brand_display = htmlspecialchars($brow2['brand_name']);
                    }
                }

                echo "<tr>
                    <td>{$row['customer_name']} - {$cust_brand_display} {$row['model']}</td>
                    <td>{$row['part_name']} ({$part_brand_display})</td>
                    <td>{$row['quantity']}</td>
                    <td>{$row['request_date']}</td>
                    <td>" . ($row['note'] ? substr($row['note'], 0, 30) : '-') . "</td>
                    <td>";
                
                if ($can_approve) {
                    echo "<form method='POST' style='display: inline-block;'>
                        <input type='hidden' name='request_id' value='{$row['id']}'>
                        <input type='hidden' name='part_id' value='{$row['part_id']}'>
                        <input type='hidden' name='quantity' value='{$row['quantity']}'>
                        <button type='submit' name='approve_request' style='background: green;'>อนุมัติ</button>
                    </form>
                    <form method='POST' style='display: inline-block;'>
                        <input type='hidden' name='request_id' value='{$row['id']}'>
                        <button type='submit' name='reject_request' style='background: red;'>ปฏิเสธ</button>
                    </form>";
                } else {
                    echo "<span style='color: red;'>สต็อกไม่พอ (มี: $part_available)</span>";
                }
                
                echo "</td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>
