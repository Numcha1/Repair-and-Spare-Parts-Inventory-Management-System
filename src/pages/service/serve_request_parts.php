<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

if (isset($_POST['request_part'])) {
    $repair_id = $_POST['repair_id'];
    $part_id = $_POST['part_id'];
    $quantity = $_POST['quantity'];
    $note = $_POST['note'];
    $request_date = $_POST['request_date'];
    
    $conn->query("INSERT INTO part_requests (repair_id, part_id, quantity, request_date, note, status)
    VALUES ('$repair_id', '$part_id', '$quantity', '$request_date', '$note', 'pending')");
    
    $_SESSION['popup_message'] = 'เบิกอะไหล่เรียบร้อยแล้ว (รออนุมัติ)';
    $_SESSION['popup_type'] = 'success';
    header("Location: serve_request_parts.php");
    exit();
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/serve_navbar.php'; ?>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>

<div class="container">
    <h2>เบิกอะไหล่</h2>
    
    <div class="card">
        <h3>เบิกอะไหล่ใหม่</h3>
        <form method="POST">
            <label>เลือกงานซ่อม:</label>
            <select name="repair_id" required style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <option value="">-- เลือกงานซ่อม --</option>
                <?php
                $repairs = $conn->query("SELECT r.*, cd.customer_name, cd.brand, cd.model 
                FROM repairs r
                JOIN customer_devices cd ON r.customer_device_id = cd.id
                WHERE r.repair_status IN ('pending', 'in_progress', 'waiting_parts')");
                
                while ($row = $repairs->fetch_assoc()) {
                    echo "<option value='{$row['id']}'>
                    {$row['customer_name']} - {$row['brand']} {$row['model']} ({$row['repair_status']})
                    </option>";
                }
                ?>
            </select><br>
            
            <label>เลือกอะไหล่:</label>
            <select name="part_id" required style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <option value="">-- เลือกอะไหล่ --</option>
                <?php
                $parts = $conn->query("SELECT * FROM parts ORDER BY brand, part_name");
                while ($row = $parts->fetch_assoc()) {
                    $available = $row['quantity'] > 0 ? " (มี: {$row['quantity']})" : " (ไม่มีสต็อก)";
                    echo "<option value='{$row['id']}'>
                    {$row['part_name']} - {$row['brand']}{$available}
                    </option>";
                }
                ?>
            </select><br>
            
            <label>จำนวน:</label>
            <input type="number" name="quantity" min="1" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>วันที่เบิก:</label>
            <input type="date" name="request_date" value="<?php echo date('Y-m-d'); ?>" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>หมายเหตุ:</label>
            <textarea name="note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>
            
            <button type="submit" name="request_part">เบิกอะไหล่</button>
        </form>
    </div>
    
    <div class="card" style="margin-top: 20px;">
        <h3>รายการเบิกอะไหล่</h3>
        <table>
            <tr>
                <th>งานซ่อม</th>
                <th>อะไหล่</th>
                <th>จำนวน</th>
                <th>วันที่เบิก</th>
                <th>สถานะ</th>
                <th>หมายเหตุ</th>
            </tr>
            <?php
            $result = $conn->query("SELECT pr.*, cd.customer_name, cd.brand, cd.model, p.part_name, p.brand as part_brand
            FROM part_requests pr
            JOIN repairs r ON pr.repair_id = r.id
            JOIN customer_devices cd ON r.customer_device_id = cd.id
            JOIN parts p ON pr.part_id = p.id
            ORDER BY pr.request_date DESC");
            
            while ($row = $result->fetch_assoc()) {
                $status_color = '';
                switch($row['status']) {
                    case 'pending': $status_color = 'orange'; break;
                    case 'approved': $status_color = 'green'; break;
                    case 'rejected': $status_color = 'red'; break;
                }
                echo "<tr>
                    <td>{$row['customer_name']} - {$row['brand']} {$row['model']}</td>
                    <td>{$row['part_name']} ({$row['part_brand']})</td>
                    <td>{$row['quantity']}</td>
                    <td>{$row['request_date']}</td>
                    <td style='color: $status_color;'>{$row['status']}</td>
                    <td>" . ($row['note'] ? substr($row['note'], 0, 30) : '-') . "</td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>
