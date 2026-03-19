<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

// อนุญาตให้ทั้ง role 'stock' และ 'admin' ใช้หน้าจัดการอะไหล่ได้
if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'stock' && $_SESSION['role'] != 'admin')) {
    header("Location: admin_dashboard.php");
    exit();
}

// ---------------------------------------------------------
// ระบบเพิ่มอะไหล่ (Prepared Statements)
// ---------------------------------------------------------
if (isset($_POST['add_part'])) {
    $part_name = trim($_POST['part_name']);
    $part_code = trim($_POST['part_code']);
    $quantity = (int) $_POST['quantity']; // บังคับเป็นตัวเลข
    $location = trim($_POST['location']);
    $note = trim($_POST['note']);
    $unit = ''; // ไม่ใช้ "หน่วย"

    // --- จัดการระบบแบรนด์ (เลือก หรือ พิมพ์ใหม่) ---
    $brand_selection = $_POST['brand'];
    $brand_id = null;

    if ($brand_selection === 'other') {
        $brand_custom = trim($_POST['brand_custom']);

        // เช็คชื่อแบรนด์
        $stmt_check = $conn->prepare("SELECT id FROM device_brands WHERE brand_name = ?");
        $stmt_check->bind_param("s", $brand_custom);
        $stmt_check->execute();
        $res_check = $stmt_check->get_result();

        if ($res_check->num_rows > 0) {
            $b_row = $res_check->fetch_assoc();
            $brand_id = $b_row['id'];
        } else {
            $stmt_insert = $conn->prepare("INSERT INTO device_brands (brand_name) VALUES (?)");
            $stmt_insert->bind_param("s", $brand_custom);
            $stmt_insert->execute();
            $brand_id = $stmt_insert->insert_id;
        }
    } else {
        $brand_id = (int) $brand_selection;
    }
    // ------------------------------------------

    // เช็คอะไหล่เดิม
    $stmt_exist = $conn->prepare("SELECT id FROM parts WHERE part_name = ? AND part_code = ? AND brand_id = ? AND location = ? LIMIT 1");
    $stmt_exist->bind_param("ssis", $part_name, $part_code, $brand_id, $location);
    $stmt_exist->execute();
    $existing = $stmt_exist->get_result();

    if ($existing->num_rows > 0) {
        // มีรายการเดิม -> บวกเพิ่ม
        $row = $existing->fetch_assoc();
        $part_id = $row['id'];

        $stmt_update = $conn->prepare("UPDATE parts SET quantity = quantity + ? WHERE id = ?");
        $stmt_update->bind_param("ii", $quantity, $part_id);
        $stmt_update->execute();

        // บันทึกประวัติ (รับเข้า)
        $tx_note = ($note !== '') ? $note : 'เพิ่มสต๊อก';
        $stmt_log = $conn->prepare("INSERT INTO part_transactions (part_id, transaction_type, quantity, reference_type, reference_id, note, created_by) VALUES (?, 'in', ?, 'stock_add', ?, ?, ?)");
        $stmt_log->bind_param("iiiss", $part_id, $quantity, $part_id, $tx_note, $_SESSION['user_id']);
        $stmt_log->execute();

        $_SESSION['popup_message'] = 'มีรายการอะไหล่เดิมอยู่แล้ว ระบบบวกเพิ่มจำนวนให้เรียบร้อย';
    } else {
        // ไม่มีรายการเดิม -> สร้างใหม่
        $stmt_insert_part = $conn->prepare("INSERT INTO parts (part_name, part_code, brand_id, quantity, unit, location, note) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt_insert_part->bind_param("ssiisss", $part_name, $part_code, $brand_id, $quantity, $unit, $location, $note);
        $stmt_insert_part->execute();

        $part_id = $stmt_insert_part->insert_id;

        $stmt_log_new = $conn->prepare("INSERT INTO part_transactions (part_id, transaction_type, quantity, reference_type, reference_id, note, created_by) VALUES (?, 'in', ?, 'initial', ?, 'เพิ่มอะไหล่ใหม่', ?)");
        $stmt_log_new->bind_param("iiis", $part_id, $quantity, $part_id, $_SESSION['user_id']);
        $stmt_log_new->execute();

        $_SESSION['popup_message'] = 'เพิ่มอะไหล่เรียบร้อยแล้ว';
    }

    $_SESSION['popup_type'] = 'success';
    header("Location: stock_parts.php");
    exit();
}

// ---------------------------------------------------------
// ระบบปรับจำนวนอะไหล่ (Prepared Statements)
// ---------------------------------------------------------
if (isset($_POST['update_quantity'])) {
    $part_id = (int) $_POST['part_id'];
    $new_quantity = (int) $_POST['new_quantity'];
    $adjustment_note = trim($_POST['adjustment_note']);

    // ดึงจำนวนเดิม
    $stmt_old = $conn->prepare("SELECT quantity FROM parts WHERE id = ?");
    $stmt_old->bind_param("i", $part_id);
    $stmt_old->execute();
    $old_part = $stmt_old->get_result()->fetch_assoc();
    $old_quantity = (int) $old_part['quantity'];

    $difference = $new_quantity - $old_quantity;

    if ($difference != 0) {
        $stmt_upd_qty = $conn->prepare("UPDATE parts SET quantity = ? WHERE id = ?");
        $stmt_upd_qty->bind_param("ii", $new_quantity, $part_id);
        $stmt_upd_qty->execute();

        $transaction_type = $difference > 0 ? 'in' : 'out';
        $abs_diff = abs($difference);

        $stmt_log_adj = $conn->prepare("INSERT INTO part_transactions (part_id, transaction_type, quantity, reference_type, reference_id, note, created_by) VALUES (?, ?, ?, 'adjustment', ?, ?, ?)");
        $stmt_log_adj->bind_param("isissi", $part_id, $transaction_type, $abs_diff, $part_id, $adjustment_note, $_SESSION['user_id']);
        $stmt_log_adj->execute();
    }

    $_SESSION['popup_message'] = 'ปรับจำนวนอะไหล่เรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_parts.php");
    exit();
}

?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/stock_navbar.php'; ?>

<style>
    .header_content h2 {
        font-size: 30px;
        font-weight: 700;
        line-height: 1.2;
    }

    .card > h3 {
        font-size: 21px;
        font-weight: 600;
        margin-bottom: 12px;
    }

    .datatable thead th {
        font-size: 14px;
        font-weight: 600;
    }

    .datatable tbody td {
        font-size: 14px;
    }

    .datatable tbody td button {
        font-size: 13px;
        font-weight: 600;
    }

    #addModal h3,
    #adjustModal h3 {
        font-size: 22px;
        font-weight: 600;
    }

    #addModal label,
    #adjustModal label {
        font-size: 14px;
        font-weight: 600;
    }
</style>

<div class="container">
    <div class="header_content">
        <h2 style="margin: 0;">จัดการอะไหล่</h2>
        <button onclick="showAddModal()"
            style="padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px;">
            + เพิ่มอะไหล่ใหม่
        </button>
    </div>

    <div class="card">
        <h3>อะไหล่ทั้งหมด</h3>
        <table class="datatable display" style="width:100%">
            <thead>
                <tr>
                    <th>ชื่ออะไหล่</th>
                    <th>รหัส</th>
                    <th>แบรนด์</th>
                    <th>จำนวนคงเหลือ</th>
                    <th>ที่เก็บ</th>
                    <th>จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $result = $conn->query("SELECT p.*, db.brand_name 
                                        FROM parts p 
                                        LEFT JOIN device_brands db ON p.brand_id = db.id 
                                        ORDER BY db.brand_name ASC, p.part_name ASC");

                while ($row = $result->fetch_assoc()) {
                    $qty_color = $row['quantity'] > 5 ? 'green' : ($row['quantity'] > 0 ? 'orange' : 'red');

                    // ป้องกัน XSS
                    $part_name_safe = htmlspecialchars($row['part_name'], ENT_QUOTES, 'UTF-8');
                    $part_code_safe = $row['part_code'] ? htmlspecialchars($row['part_code'], ENT_QUOTES, 'UTF-8') : '-';
                    $location_safe = $row['location'] ? htmlspecialchars($row['location'], ENT_QUOTES, 'UTF-8') : '-';
                    $brand_display = !empty($row['brand_name']) ? htmlspecialchars($row['brand_name'], ENT_QUOTES, 'UTF-8') : 'ไม่ระบุ';

                    // ป้องกันบั๊ก JavaScript
                    $part_name_js = htmlspecialchars(json_encode($row['part_name']), ENT_QUOTES, 'UTF-8');

                    echo "<tr>
                        <td>{$part_name_safe}</td>
                        <td>{$part_code_safe}</td>
                        <td>{$brand_display}</td>
                        <td style='color: {$qty_color}; font-weight: bold;'>{$row['quantity']}</td>
                        <td>{$location_safe}</td>
                        <td>
                            <button onclick='showAdjustQuantity({$row['id']}, {$row['quantity']}, {$part_name_js})' style='padding: 5px 10px; font-size: 12px; background: #ffc107; border: none; border-radius: 3px; cursor: pointer;'>ปรับจำนวน</button>
                        </td>
                    </tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<div id="addModal"
    style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7);">
    <div
        style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 10px; max-width: 500px; width: 90%; max-height: 90vh; overflow-y: auto;">
        <span onclick="closeAddModal()"
            style="position: absolute; top: 15px; right: 20px; color: #999; font-size: 30px; cursor: pointer;">&times;</span>
        <div class="header-content">
            <h3>เพิ่มอะไหล่ใหม่</h3>
        </div>
        <form method="POST">
            <label>ชื่ออะไหล่:</label>
            <input type="text" name="part_name" required
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;"><br>

            <label>รหัสอะไหล่:</label>
            <input type="text" name="part_code"
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;"><br>

            <label>แบรนด์:</label>
            <select name="brand" id="brand_select" onchange="toggleBrandInput()" required
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;">
                <?php
                echo "<option value=''>-- เลือกแบรนด์ --</option>";
                $bres = $conn->query("SELECT id, brand_name FROM device_brands ORDER BY brand_name");
                if ($bres) {
                    while ($b = $bres->fetch_assoc()) {
                        $safeName = htmlspecialchars($b['brand_name'], ENT_QUOTES, 'UTF-8');
                        echo "<option value='{$b['id']}' data-name='{$safeName}'>{$safeName}</option>";
                    }
                }
                echo "<option value='other' style='font-weight: bold; color: blue;'>+ อื่นๆ (ระบุเอง)</option>";
                ?>
            </select>

            <div id="brand_custom" style="display: none; margin-bottom: 10px;">
                <label style="color: blue;">ระบุแบรนด์ใหม่:</label>
                <input type="text" name="brand_custom" id="brand_custom_input" placeholder="กรุณาระบุชื่อแบรนด์"
                    style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
            </div>

            <label>จำนวนเริ่มต้น:</label>
            <input type="number" name="quantity" value="0" min="0" required
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;"><br>

            <label>ที่เก็บ:</label>
            <input type="text" name="location"
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;"><br>

            <label>หมายเหตุ:</label>
            <textarea name="note" rows="3"
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;"></textarea><br>

            <button type="submit" name="add_part"
                style="padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; width: 100%;">บันทึกอะไหล่ใหม่</button>
        </form>
    </div>
</div>

<div id="adjustModal"
    style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7);">
    <div
        style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 10px; max-width: 500px; width: 90%;">
        <span onclick="closeAdjustModal()"
            style="position: absolute; top: 15px; right: 20px; color: #999; font-size: 30px; cursor: pointer;">&times;</span>
        <h3 id="adjustTitle">ปรับจำนวนอะไหล่</h3>
        <form method="POST" id="adjustForm">
            <input type="hidden" name="part_id" id="adjust_part_id">
            <label>จำนวนปัจจุบัน:</label>
            <input type="number" id="current_quantity" readonly
                style="width: 100%; padding: 8px; margin-bottom: 10px; background: #f5f5f5; border: 1px solid #ddd;"><br>

            <label>จำนวนใหม่:</label>
            <input type="number" name="new_quantity" id="new_quantity" min="0" required
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc;"><br>

            <label>เหตุผลในการปรับ:</label>
            <textarea name="adjustment_note" rows="3" required
                style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc;"
                placeholder="เช่น นับสต๊อกใหม่, รับของเข้า, ปรับปรุง"></textarea><br>

            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" onclick="closeAdjustModal()"
                    style="padding: 8px 15px; background: #6c757d; color: white; border: none; border-radius: 3px; cursor: pointer;">ยกเลิก</button>
                <button type="submit" name="update_quantity"
                    style="padding: 8px 15px; background: #28a745; color: white; border: none; border-radius: 3px; cursor: pointer;">บันทึก</button>
            </div>
        </form>
    </div>
</div>

<script>
    // จัดการ Modal เพิ่มอะไหล่
    function showAddModal() {
        document.getElementById('addModal').style.display = 'block';
    }

    function closeAddModal() {
        document.getElementById('addModal').style.display = 'none';
    }

    // โชว์/ซ่อน ช่องกรอกแบรนด์
    function toggleBrandInput() {
        var select = document.getElementById('brand_select');
        var customDiv = document.getElementById('brand_custom');
        var customInput = document.getElementById('brand_custom_input');

        if (select.value === 'other') {
            customDiv.style.display = 'block';
            customInput.required = true;
            customInput.focus();
        } else {
            customDiv.style.display = 'none';
            customInput.required = false;
            customInput.value = '';
        }
    }

    // จัดการ Modal ปรับจำนวน
    function showAdjustQuantity(partId, currentQty, partName) {
        document.getElementById('adjustTitle').textContent = 'ปรับจำนวน: ' + partName;
        document.getElementById('adjust_part_id').value = partId;
        document.getElementById('current_quantity').value = currentQty;
        document.getElementById('new_quantity').value = currentQty;
        document.getElementById('adjustModal').style.display = 'block';
    }

    function closeAdjustModal() {
        document.getElementById('adjustModal').style.display = 'none';
    }

    // ปิด Modal เมื่อคลิกพื้นที่สีดำ (นอกกล่อง)
    window.onclick = function (event) {
        var addModal = document.getElementById('addModal');
        var adjustModal = document.getElementById('adjustModal');
        if (event.target == addModal) {
            addModal.style.display = "none";
        }
        if (event.target == adjustModal) {
            adjustModal.style.display = "none";
        }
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
