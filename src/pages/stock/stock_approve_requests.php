<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

// 1. เพิ่มการตรวจสอบสิทธิ์ (Role Check) ที่หายไป
if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'stock' && $_SESSION['role'] != 'admin')) {
    header("Location: admin_dashboard.php");
    exit();
}

if (isset($_POST['approve_request'])) {
    $request_id = $_POST['request_id'];
    $part_id = $_POST['part_id'];
    $quantity = $_POST['quantity'];

    // ตรวจสอบสต๊อก
    $part = $conn->query("SELECT quantity FROM parts WHERE id='$part_id'")->fetch_assoc();
    if ($part['quantity'] < $quantity) {
        $_SESSION['popup_message'] = 'สต็อกไม่พอ (มี: ' . $part['quantity'] . ')';
        $_SESSION['popup_type'] = 'error';
        header("Location: stock_approve_requests.php");
        exit();
    }

    // อัปเดตสถานะการเบิก
    $conn->query("UPDATE part_requests SET status='approved', approved_by='{$_SESSION['user_id']}' WHERE id='$request_id'");

    // ลดจำนวนอะไหล่
    $conn->query("UPDATE parts SET quantity = quantity - $quantity WHERE id='$part_id'");

    // บันทึกประวัติ
    $conn->query("INSERT INTO part_transactions (part_id, transaction_type, quantity, reference_type, reference_id, note, created_by)
    VALUES ('$part_id', 'out', '$quantity', 'part_request', '$request_id', 'อนุมัติการเบิกอะไหล่', '{$_SESSION['user_id']}')");

    $_SESSION['popup_message'] = 'อนุมัติการเบิกอะไหล่เรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_approve_requests.php");
    exit();
}

if (isset($_POST['reject_request'])) {
    $request_id = $_POST['request_id'];
    $reject_note = $conn->real_escape_string($_POST['reject_note'] ?? '');

    // เพิ่ม reject_note ลงไปในตาราง part_requests ด้วย (ถ้ามีคอลัมน์รองรับ)
    $conn->query("UPDATE part_requests SET status='rejected', approved_by='{$_SESSION['user_id']}' WHERE id='$request_id'");

    $_SESSION['popup_message'] = 'ปฏิเสธการเบิกอะไหล่แล้ว';
    $_SESSION['popup_type'] = 'warning';
    header("Location: stock_approve_requests.php");
    exit();
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/stock_navbar.php'; ?>

<div class="container">
    <div class="header_content">
        <h2>อนุมัติการเบิกอะไหล่</h2>
    </div>


    <div class="card">
        <h3>คำขอเบิกอะไหล่ (รออนุมัติ)</h3>
        <table class="datatable display">
            <thead>
                <tr>
                    <th>งานซ่อม</th>
                    <th>อะไหล่</th>
                    <th>จำนวน</th>
                    <th>สต็อกคงเหลือ</th>
                    <th>วันที่เบิก</th>
                    <th>ผู้ขอ</th>
                    <th>หมายเหตุ</th>
                    <th>จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // 3. ปรับ Query ให้ JOIN ตาราง device_brands เพื่อแสดงชื่อแบรนด์อะไหล่
                $result = $conn->query("SELECT pr.*, cd.customer_name, cd.brand as cd_brand, cd.model, 
                    p.part_name, db.brand_name as part_brand, p.id as part_id, p.quantity as stock_qty,
                    u.username as requester_name
                FROM part_requests pr
                JOIN repairs r ON pr.repair_id = r.id
                JOIN customer_devices cd ON r.customer_device_id = cd.id
                JOIN parts p ON pr.part_id = p.id
                LEFT JOIN device_brands db ON p.brand_id = db.id
                LEFT JOIN users u ON pr.requested_by = u.id
                WHERE pr.status='pending'
                ORDER BY pr.request_date DESC");

                while ($row = $result->fetch_assoc()) {
                    $can_approve = $row['stock_qty'] >= $row['quantity'];
                    $stock_color = $can_approve ? 'green' : 'red';
                    $brand_display = !empty($row['part_brand']) ? $row['part_brand'] : 'ไม่ระบุ';

                    echo "<tr>
                        <td>{$row['customer_name']}<br><small>({$row['cd_brand']} {$row['model']})</small></td>
                        <td>{$row['part_name']} <br><small>({$brand_display})</small></td>
                        <td style='font-weight: bold;'>{$row['quantity']}</td>
                        <td style='color: $stock_color; font-weight: bold;'>{$row['stock_qty']}</td>
                        <td>" . htmlspecialchars(formatAppDateTime($row['request_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                        <td>{$row['requester_name']}</td>
                        <td>" . ($row['note'] ? htmlspecialchars(substr($row['note'], 0, 30)) : '-') . "</td>
                        <td>";

                    if ($can_approve) {
                        echo "<form method='POST' style='display: inline-block; margin-right: 5px;'>
                            <input type='hidden' name='request_id' value='{$row['id']}'>
                            <input type='hidden' name='part_id' value='{$row['part_id']}'>
                            <input type='hidden' name='quantity' value='{$row['quantity']}'>
                            <button type='submit' name='approve_request' onclick=\"return confirm('ยืนยันการอนุมัติ?')\" style='background: green; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer;'>อนุมัติ</button>
                        </form>
                        <button type='button' onclick='showRejectModal({$row['id']})' style='background: red; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer;'>ปฏิเสธ</button>";
                    } else {
                        echo "<span style='color: red; font-weight:bold;'>สต็อกไม่พอ</span>";
                    }

                    echo "</td>
                    </tr>";
                }
                ?>
            </tbody>
        </table>
    </div>

    <div class="card" style="margin-top: 20px;">
        <h3>ประวัติการอนุมัติ/ปฏิเสธ</h3>
        <table class="datatable display">
            <thead>
                <tr>
                    <th>งานซ่อม</th>
                    <th>อะไหล่</th>
                    <th>จำนวน</th>
                    <th>วันที่เบิก</th>
                    <th>สถานะ</th>
                    <th>อนุมัติโดย</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // ปรับ Query ของประวัติ ให้ JOIN ตาราง device_brands ด้วยเช่นกัน
                $result = $conn->query("SELECT pr.*, cd.customer_name, cd.brand as cd_brand, cd.model, 
                    p.part_name, db.brand_name as part_brand,
                    u1.username as requester_name, u2.username as approver_name
                FROM part_requests pr
                JOIN repairs r ON pr.repair_id = r.id
                JOIN customer_devices cd ON r.customer_device_id = cd.id
                JOIN parts p ON pr.part_id = p.id
                LEFT JOIN device_brands db ON p.brand_id = db.id
                LEFT JOIN users u1 ON pr.requested_by = u1.id
                LEFT JOIN users u2 ON pr.approved_by = u2.id
                WHERE pr.status IN ('approved', 'rejected')
                ORDER BY pr.request_date DESC
                LIMIT 50");

                while ($row = $result->fetch_assoc()) {
                    $status_color = $row['status'] == 'approved' ? 'green' : 'red';
                    $status_text = $row['status'] == 'approved' ? 'อนุมัติ' : 'ปฏิเสธ';
                    $brand_display = !empty($row['part_brand']) ? $row['part_brand'] : 'ไม่ระบุ';

                    echo "<tr>
                        <td>{$row['customer_name']}<br><small>({$row['cd_brand']} {$row['model']})</small></td>
                        <td>{$row['part_name']} <br><small>({$brand_display})</small></td>
                        <td>{$row['quantity']}</td>
                        <td>" . htmlspecialchars(formatAppDateTime($row['request_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                        <td style='color: $status_color; font-weight: bold;'>{$status_text}</td>
                        <td>" . ($row['approver_name'] ?? '-') . "</td>
                    </tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<div id="rejectModal"
    style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7);">
    <div
        style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 10px; max-width: 500px; width: 90%;">
        <span onclick="closeRejectModal()"
            style="position: absolute; top: 15px; right: 20px; color: #999; font-size: 30px; cursor: pointer;">&times;</span>
        <h3>ปฏิเสธการเบิกอะไหล่</h3>
        <form method="POST" id="rejectForm">
            <input type="hidden" name="request_id" id="reject_request_id">
            <label>เหตุผลในการปฏิเสธ:</label>
            <textarea name="reject_note" rows="3" required
                style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>
            <button type="submit" name="reject_request"
                style="background: red; color: white; border: none; padding: 8px 15px; border-radius: 3px; cursor: pointer;">ยืนยันการปฏิเสธ</button>
            <button type="button" onclick="closeRejectModal()"
                style="background: #999; color: white; border: none; padding: 8px 15px; border-radius: 3px; cursor: pointer;">ยกเลิก</button>
        </form>
    </div>
</div>

<script>
    function showRejectModal(requestId) {
        document.getElementById('reject_request_id').value = requestId;
        document.getElementById('rejectModal').style.display = 'block';
    }

    function closeRejectModal() {
        document.getElementById('rejectModal').style.display = 'none';
    }
</script>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>


<script>
    $(document).ready(function () {
        $('.datatable').DataTable({
            pageLength: 25,
            ordering: true,
            language: {
                url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json')
            }
        });
    });
</script>