<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';
require_once __DIR__ . '/../../helpers/date_helper.php';
require_once __DIR__ . '/../../helpers/activity_log_helper.php';

// อนุญาตให้ทั้ง role 'stock' และ 'admin' จัดการเครื่องยืมได้
if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'stock' && $_SESSION['role'] != 'admin')) {
    header("Location: admin_dashboard.php");
    exit();
}

// สร้างตารางประวัติ Maintenance (ถ้ายังไม่มี)
$conn->query("
    CREATE TABLE IF NOT EXISTS maintenance_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        machine_id INT NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NULL,
        status ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
        note VARCHAR(255) NULL,
        started_by INT NULL,
        completed_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_machine_status (machine_id, status),
        INDEX idx_machine_start (machine_id, start_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// ---------------------------------------------------------
// ส่วนที่ 1: จัดการ AJAX Request สำหรับดึงประวัติรายเครื่อง (ต้องอยู่ด้านบน)
// ---------------------------------------------------------
if (isset($_GET['ajax_history_machine_id'])) {
    $machine_id = intval($_GET['ajax_history_machine_id']);
    $result = $conn->query("SELECT * FROM borrow_logs WHERE machine_id='$machine_id' ORDER BY borrow_date DESC");
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $status_color = ($row['status'] == 'returned') ? 'green' : 'orange';
            $status_text = ($row['status'] == 'returned') ? 'คืนแล้ว' : 'กำลังยืม';
            
            echo "<tr>
                <td>{$row['borrower_name']}</td>
                <td>{$row['department']}</td>
                <td>" . htmlspecialchars(formatAppDate($row['borrow_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                <td>" . htmlspecialchars(formatAppDate($row['return_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                <td>" . (!empty($row['note']) ? htmlspecialchars($row['note']) : '-') . "</td>
                <td style='color: {$status_color}; font-weight: bold;'>{$status_text}</td>
            </tr>";
        }
    } else {
        echo "<tr><td colspan='6' style='text-align: center; color: #999;'>ไม่มีประวัติการยืม-คืนสำหรับเครื่องนี้</td></tr>";
    }
    exit(); // หยุดการทำงานของ PHP แค่นี้เพื่อส่งข้อมูลกลับไปที่ Modal
}

// ---------------------------------------------------------
// ส่วนที่ 1.1: AJAX ประวัติ Maintenance แยกจากประวัติยืม-คืน
// ---------------------------------------------------------
if (isset($_GET['ajax_maintenance_history_machine_id'])) {
    $machine_id = intval($_GET['ajax_maintenance_history_machine_id']);
    $result = $conn->query("
        SELECT
            ml.*,
            us.username AS started_by_name,
            uc.username AS completed_by_name
        FROM maintenance_logs ml
        LEFT JOIN users us ON ml.started_by = us.id
        LEFT JOIN users uc ON ml.completed_by = uc.id
        WHERE ml.machine_id = '{$machine_id}'
        ORDER BY ml.start_date DESC, ml.id DESC
    ");

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $status_text = ($row['status'] === 'completed') ? 'เสร็จสิ้น' : 'กำลังซ่อมบำรุง';
            $status_color = ($row['status'] === 'completed') ? '#198754' : '#0d6efd';
            $started_by = !empty($row['started_by_name']) ? htmlspecialchars($row['started_by_name'], ENT_QUOTES, 'UTF-8') : '-';
            $completed_by = !empty($row['completed_by_name']) ? htmlspecialchars($row['completed_by_name'], ENT_QUOTES, 'UTF-8') : '-';

            echo "<tr>
                <td>" . htmlspecialchars(formatAppDate($row['start_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                <td>" . htmlspecialchars(formatAppDate($row['end_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                <td>{$started_by}</td>
                <td>{$completed_by}</td>
                <td style='color: {$status_color}; font-weight: bold;'>{$status_text}</td>
                <td>" . (!empty($row['note']) ? htmlspecialchars($row['note'], ENT_QUOTES, 'UTF-8') : '-') . "</td>
            </tr>";
        }
    } else {
        echo "<tr><td colspan='6' style='text-align: center; color: #999;'>ไม่มีประวัติ Maintenance สำหรับเครื่องนี้</td></tr>";
    }
    exit();
}

// ---------------------------------------------------------
// ส่วนที่ 2: ระบบปล่อยยืม
// ---------------------------------------------------------
if (isset($_POST['borrow_machine'])) {
    $machine_id = $_POST['machine_id'];
    $borrower_name = $conn->real_escape_string($_POST['borrower_name']);
    $department = $conn->real_escape_string($_POST['department']);
    $borrow_date = $_POST['borrow_date'];
    $due_date = $_POST['due_date'];
    $note = $conn->real_escape_string($_POST['note']);

    // บันทึกการยืม
    $conn->query("INSERT INTO borrow_logs (machine_id, borrower_name, department, borrow_date, due_date, status, note)
    VALUES ('$machine_id', '$borrower_name', '$department', '$borrow_date', '$due_date', 'borrowing', '$note')");

    // อัปเดตสถานะเครื่อง
    $conn->query("UPDATE stock_devices SET status='Borrowed' WHERE id='$machine_id'");
    activityLogWrite(
        $conn,
        'stock_borrow_machine',
        'stock_device',
        intval($machine_id),
        [
            'borrower_name' => $borrower_name,
            'department' => $department,
            'borrow_date' => $borrow_date,
            'due_date' => $due_date,
        ],
        'success'
    );

    $_SESSION['popup_message'] = 'ปล่อยยืมเครื่องเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_devices.php");
    exit();
}

// ---------------------------------------------------------
// ส่วนที่ 3: ระบบรับคืน (ปรับให้รับคืนจาก machine_id)
// ---------------------------------------------------------
if (isset($_GET['return_machine_id'])) {
    $machine_id = $_GET['return_machine_id'];

    // อัปเดตสถานะในตาราง borrow_logs อันที่กำลังยืมอยู่ให้เป็นคืนแล้ว
    $conn->query("UPDATE borrow_logs SET status='returned', return_date=CURDATE() WHERE machine_id='$machine_id' AND status='borrowing'");
    
    // อัปเดตสถานะเครื่องกลับเป็น Available
    $conn->query("UPDATE stock_devices SET status='Available' WHERE id='$machine_id'");
    activityLogWrite(
        $conn,
        'stock_return_machine',
        'stock_device',
        intval($machine_id),
        ['return_date' => date('Y-m-d')],
        'success'
    );

    $_SESSION['popup_message'] = 'รับคืนเครื่องเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_devices.php");
    exit();
}

// ---------------------------------------------------------
// ส่วนที่ 4: เปลี่ยนสถานะเป็น Maintenance
// ---------------------------------------------------------
if (isset($_GET['maintenance_machine_id'])) {
    $machine_id = (int) $_GET['maintenance_machine_id'];
    $user_id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

    $machine_result = $conn->query("SELECT status FROM stock_devices WHERE id='{$machine_id}' LIMIT 1");
    $machine_row = ($machine_result && $machine_result->num_rows > 0) ? $machine_result->fetch_assoc() : null;

    if (!$machine_row) {
        activityLogWrite(
            $conn,
            'stock_start_maintenance',
            'stock_device',
            $machine_id,
            ['result' => 'not_found'],
            'failed'
        );
        $_SESSION['popup_message'] = 'ไม่พบเครื่องที่ต้องการเปลี่ยนสถานะ';
        $_SESSION['popup_type'] = 'error';
        header("Location: stock_devices.php");
        exit();
    }

    if ($machine_row['status'] === 'Borrowed') {
        activityLogWrite(
            $conn,
            'stock_start_maintenance',
            'stock_device',
            $machine_id,
            ['result' => 'blocked_borrowed'],
            'failed'
        );
        $_SESSION['popup_message'] = 'ไม่สามารถเปลี่ยนเป็น Maintenance ได้ เพราะเครื่องยังถูกยืมอยู่';
        $_SESSION['popup_type'] = 'error';
        header("Location: stock_devices.php");
        exit();
    }

    if ($machine_row['status'] !== 'Maintenance') {
        $conn->query("UPDATE stock_devices SET status='Maintenance' WHERE id='{$machine_id}'");

        $started_by_sql = ($user_id > 0) ? (string) $user_id : "NULL";
        $conn->query("
            INSERT INTO maintenance_logs (machine_id, start_date, status, started_by, note)
            VALUES ('{$machine_id}', CURDATE(), 'in_progress', {$started_by_sql}, 'เริ่มงาน Maintenance')
        ");
        activityLogWrite(
            $conn,
            'stock_start_maintenance',
            'stock_device',
            $machine_id,
            ['result' => 'started'],
            'success'
        );
    }

    $_SESSION['popup_message'] = 'เปลี่ยนสถานะเป็น Maintenance แล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_devices.php");
    exit();
}

// ---------------------------------------------------------
// ส่วนที่ 5: จบงาน Maintenance (กลับเป็น Available)
// ---------------------------------------------------------
if (isset($_GET['complete_maintenance_id'])) {
    $machine_id = (int) $_GET['complete_maintenance_id'];
    $user_id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

    $machine_result = $conn->query("SELECT status FROM stock_devices WHERE id='{$machine_id}' LIMIT 1");
    $machine_row = ($machine_result && $machine_result->num_rows > 0) ? $machine_result->fetch_assoc() : null;

    if (!$machine_row) {
        activityLogWrite(
            $conn,
            'stock_complete_maintenance',
            'stock_device',
            $machine_id,
            ['result' => 'not_found'],
            'failed'
        );
        $_SESSION['popup_message'] = 'ไม่พบเครื่องที่ต้องการปิดงาน Maintenance';
        $_SESSION['popup_type'] = 'error';
        header("Location: stock_devices.php");
        exit();
    }

    if ($machine_row['status'] !== 'Maintenance') {
        activityLogWrite(
            $conn,
            'stock_complete_maintenance',
            'stock_device',
            $machine_id,
            ['result' => 'invalid_status', 'status' => $machine_row['status']],
            'failed'
        );
        $_SESSION['popup_message'] = 'เครื่องนี้ไม่ได้อยู่ในสถานะ Maintenance';
        $_SESSION['popup_type'] = 'error';
        header("Location: stock_devices.php");
        exit();
    }

    $conn->query("UPDATE stock_devices SET status='Available' WHERE id='{$machine_id}'");

    $completed_by_sql = ($user_id > 0) ? (string) $user_id : "NULL";
    $conn->query("
        UPDATE maintenance_logs
        SET end_date = CURDATE(),
            status = 'completed',
            completed_by = {$completed_by_sql},
            note = CASE
                WHEN note IS NULL OR note = '' THEN 'งาน Maintenance เสร็จสิ้น'
                ELSE note
            END
        WHERE machine_id = '{$machine_id}'
          AND status = 'in_progress'
        ORDER BY id DESC
        LIMIT 1
    ");
    activityLogWrite(
        $conn,
        'stock_complete_maintenance',
        'stock_device',
        $machine_id,
        ['result' => 'completed'],
        'success'
    );

    $_SESSION['popup_message'] = 'งาน Maintenance เสร็จสิ้นแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: stock_devices.php");
    exit();
}
?>

<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/stock_navbar.php'; ?>

<style>
    /* CSS สำหรับ Modal ให้อยู่ตรงกลางและสวยงาม */
    .custom-modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); }
    .custom-modal-content { background-color: #fff; margin: 5% auto; padding: 20px; border-radius: 8px; width: 90%; max-width: 600px; position: relative; max-height: 80vh; overflow-y: auto; }
    .history-modal-content { max-width: 800px; }
    .close-btn { position: absolute; top: 15px; right: 20px; font-size: 24px; font-weight: bold; cursor: pointer; color: #666; }
    .close-btn:hover { color: red; }
    .action-btn { padding: 6px 12px; border: none; border-radius: 6px; cursor: pointer; color: #fff; text-decoration: none; font-size: 14px; font-weight: 600; display: inline-block; margin: 2px; }
    .btn-status-available { background-color: #16a34a; }
    .btn-status-borrowed { background-color: #ea580c; }
    .btn-status-maintenance { background-color: #2563eb; }
    .btn-status-broken { background-color: #dc2626; }
    .btn-status-fixed { background-color: #0f766e; }
    .btn-gray { background-color: #6b7280; }
    .btn-blue { background-color: #2563eb; }
    .btn-green { background-color: #16a34a; }
    .btn-orange { background-color: #ea580c; }
    .status-badge { font-weight: 700; padding: 4px 10px; border-radius: 999px; display: inline-block; font-size: 13px; }
    .status-available { color: #166534; background: #dcfce7; }
    .status-borrowed { color: #9a3412; background: #ffedd5; }
    .status-maintenance { color: #1e40af; background: #dbeafe; }
    .status-broken { color: #991b1b; background: #fee2e2; }
    .status-fixed { color: #065f46; background: #d1fae5; }
    .status-unknown { color: #374151; background: #e5e7eb; }
    .history-mode-label { margin-top: 8px; padding: 6px 10px; border-radius: 6px; font-weight: 600; display: inline-block; }
    .history-section { margin-top: 12px; padding: 12px; border-radius: 8px; background: #f8f9fa; }
    .history-section h4 { margin: 0 0 8px 0; }
    .history-section-borrow { border-left: 4px solid #16a34a; }
    .history-section-maintenance { border-left: 4px solid #2563eb; }
    .history-mode-borrow { border-top: 4px solid #16a34a; }
    .history-mode-borrow #history_mode_label { background: #eaf9ef; color: #166534; }
    .history-mode-maintenance { border-top: 4px solid #2563eb; }
    .history-mode-maintenance #history_mode_label { background: #e9f0ff; color: #1e40af; }
</style>

<div class="container">
    <h2>จัดการเครื่องจักรและอุปกรณ์</h2>

    <div class="card">
        <h3>รายการเครื่องจักรทั้งหมด</h3>
        <table class="datatable-main display">
            <thead>
                <tr>
                    <th>เครื่อง (ยี่ห้อ - รุ่น)</th>
                    <th>Serial Number</th>
                    <th>สถานที่ / ที่เก็บ</th>
                    <th>สถานะ</th>
                    <th>จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $result = $conn->query("SELECT m.*, db.brand_name 
                FROM stock_devices m 
                LEFT JOIN device_brands db ON m.brand_id = db.id 
                ORDER BY m.id DESC");

                while ($row = $result->fetch_assoc()) {
                    $brandLabel = $row['brand_name'] ?? 'ไม่ระบุยี่ห้อ';
                    $device_name = htmlspecialchars($brandLabel) . " - " . htmlspecialchars($row['model']);
                    $current_status = (string)($row['status'] ?? '');
                    $status_js = htmlspecialchars(json_encode($current_status), ENT_QUOTES, 'UTF-8');
                    $status_class_map = [
                        'Available' => 'status-available',
                        'Borrowed' => 'status-borrowed',
                        'Maintenance' => 'status-maintenance',
                        'Broken' => 'status-broken',
                        'Fixed' => 'status-fixed',
                    ];
                    $status_class = $status_class_map[$current_status] ?? 'status-unknown';
                    $history_btn_class_map = [
                        'Available' => 'btn-status-available',
                        'Borrowed' => 'btn-status-borrowed',
                        'Maintenance' => 'btn-status-maintenance',
                        'Broken' => 'btn-status-broken',
                        'Fixed' => 'btn-status-fixed',
                    ];
                    $history_btn_class = $history_btn_class_map[$current_status] ?? 'btn-gray';
                    
                    // กำหนดสีของสถานะ
                    $status_label_map = [
                        'Available' => 'ว่าง (Available)',
                        'Borrowed' => 'ถูกยืม (Borrowed)',
                        'Maintenance' => 'ซ่อมบำรุง (Maintenance)',
                        'Broken' => 'เสีย (Broken)',
                        'Fixed' => 'ซ่อมแล้ว (Fixed)',
                    ];
                    $status_label = $status_label_map[$current_status] ?? htmlspecialchars($current_status, ENT_QUOTES, 'UTF-8');
                    $status_badge = "<span class='status-badge {$status_class}'>{$status_label}</span>";

                    echo "<tr>
                        <td>{$device_name}</td>
                        <td>{$row['serial_number']}</td>
                        <td>" . ($row['location'] ? $row['location'] : '-') . "</td>
                        <td>{$status_badge}</td>
                        <td>";
                            
                        // ปุ่มยืม (แสดงเฉพาะเมื่อว่าง)
                        if ($current_status == 'Available') {
                            echo "<button class='action-btn btn-status-available' onclick='openBorrowModal({$row['id']}, \"{$device_name} (SN: {$row['serial_number']})\")'>ปล่อยยืม</button>";
                        }

                        // ปุ่มรับคืน (แสดงเฉพาะเมื่อถูกยืม)
                        if ($current_status == 'Borrowed') {
                            echo "<a href='stock_devices.php?return_machine_id={$row['id']}' class='action-btn btn-status-borrowed' onclick=\"return confirm('ยืนยันรับคืนเครื่อง {$device_name}?')\">รับคืน</a>";
                        }

                        // ปุ่มงานซ่อมบำรุง: ถ้าอยู่สถานะ Maintenance ให้เป็นปุ่มเสร็จสิ้น
                        if ($current_status == 'Maintenance') {
                            echo "<a href='stock_devices.php?complete_maintenance_id={$row['id']}' class='action-btn btn-status-maintenance' onclick=\"return confirm('ยืนยันว่าซ่อมบำรุงเสร็จสิ้นสำหรับเครื่อง {$device_name}?')\">เสร็จสิ้น</a>";
                        } elseif ($current_status != 'Borrowed') {
                            echo "<a href='stock_devices.php?maintenance_machine_id={$row['id']}' class='action-btn btn-status-maintenance' onclick=\"return confirm('ยืนยันเปลี่ยนสถานะเครื่อง {$device_name} เป็น Maintenance?')\">Maintenance</a>";
                        }

                        // ปุ่มประวัติ (ปุ่มเดียว และเช็คสถานะก่อนเปิดข้อมูล)
                        echo "<button class='action-btn {$history_btn_class}' onclick='openHistoryModal({$row['id']}, \"{$device_name}\", {$status_js})'>ประวัติ</button>";

                    echo "</td>
                    </tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<div id="borrowModal" class="custom-modal">
    <div class="custom-modal-content">
        <span class="close-btn" onclick="closeModal('borrowModal')">&times;</span>
        <h3>ปล่อยยืม: <span id="display_machine_name" style="color: #007bff;"></span></h3>
        
        <form method="POST" style="margin-top: 15px;">
            <input type="hidden" name="machine_id" id="modal_machine_id">
            
            <label>ชื่อผู้ยืม:</label>
            <input type="text" name="borrower_name" required style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;">

            <label>แผนก:</label>
            <input type="text" name="department" required style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;">

            <label>วันที่ยืม:</label>
            <input type="date" name="borrow_date" value="<?php echo date('Y-m-d'); ?>" required style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;">

            <label>วันที่คืน (กำหนดคืน):</label>
            <input type="date" name="due_date" required style="width: 100%; padding: 8px; margin-bottom: 10px; border: 1px solid #ccc; border-radius: 4px;">

            <label>รายละเอียด / หมายเหตุ:</label>
            <textarea name="note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px;" placeholder="เช่น อุปกรณ์ที่ให้ไปด้วย, เงื่อนไขการยืม"></textarea>

            <button type="submit" name="borrow_machine" class="action-btn btn-blue" style="width: 100%; padding: 10px; font-size: 16px;">ยืนยันการปล่อยยืม</button>
        </form>
    </div>
</div>

<div id="historyModal" class="custom-modal">
    <div class="custom-modal-content history-modal-content" id="historyModalContent">
        <span class="close-btn" onclick="closeModal('historyModal')">&times;</span>
        <h3>ประวัติ: <span id="history_machine_name" style="color: #007bff;"></span></h3>
        <div id="history_mode_label" class="history-mode-label"></div>

        <div id="borrowHistorySection" class="history-section history-section-borrow">
            <h4>ประวัติการยืม-คืน</h4>
            <table id="history_table" class="display" style="width: 100%; margin-top: 10px;">
                <thead>
                    <tr>
                        <th>ผู้ยืม</th>
                        <th>แผนก</th>
                        <th>วันที่ยืม</th>
                        <th>วันที่คืนจริง</th>
                        <th>หมายเหตุ</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>
                <tbody id="history_table_body">
                    <tr><td colspan="6" style="text-align: center;">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>

        <div id="maintenanceHistorySection" class="history-section history-section-maintenance">
            <h4>ประวัติการซ่อมบำรุง</h4>
            <table id="maintenance_history_table" class="display" style="width: 100%; margin-top: 10px;">
                <thead>
                    <tr>
                        <th>วันที่เริ่ม</th>
                        <th>วันที่เสร็จ</th>
                        <th>ผู้เริ่ม</th>
                        <th>ผู้ปิดงาน</th>
                        <th>สถานะ</th>
                        <th>หมายเหตุ</th>
                    </tr>
                </thead>
                <tbody id="maintenance_history_table_body">
                    <tr><td colspan="6" style="text-align: center;">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>

<!-- DataTables and jQuery loaded via head.php -->

<script>
    $(document).ready(function () {
        $('.datatable-main').DataTable({
            pageLength: 25,
            ordering: true,
            language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
        });
    });

    // ฟังก์ชันเปิด Modal ปล่อยยืม
    function openBorrowModal(machineId, machineName) {
        document.getElementById('modal_machine_id').value = machineId;
        document.getElementById('display_machine_name').innerText = machineName;
        document.getElementById('borrowModal').style.display = 'block';
    }

    // ฟังก์ชันเปิด Modal ประวัติ (เลือกประเภทตามสถานะเครื่อง)
    function openHistoryModal(machineId, machineName, machineStatus) {
        var statusText = String(machineStatus || '').toLowerCase();
        var maintenanceStatuses = ['maintenance', 'broken', 'fixed'];
        var isMaintenanceMode = maintenanceStatuses.indexOf(statusText) !== -1;

        var modal = document.getElementById('historyModal');
        var modalContent = document.getElementById('historyModalContent');
        var machineNameNode = document.getElementById('history_machine_name');
        var modeLabelNode = document.getElementById('history_mode_label');
        var borrowSection = document.getElementById('borrowHistorySection');
        var maintenanceSection = document.getElementById('maintenanceHistorySection');

        machineNameNode.innerText = machineName;
        machineNameNode.style.color = isMaintenanceMode ? '#2563eb' : '#16a34a';
        modeLabelNode.innerText = isMaintenanceMode ? 'โหมดแสดงผล: ประวัติการซ่อมบำรุง' : 'โหมดแสดงผล: ประวัติการยืม-คืน';

        modalContent.classList.remove('history-mode-borrow', 'history-mode-maintenance');
        modalContent.classList.add(isMaintenanceMode ? 'history-mode-maintenance' : 'history-mode-borrow');

        borrowSection.style.display = isMaintenanceMode ? 'none' : 'block';
        maintenanceSection.style.display = isMaintenanceMode ? 'block' : 'none';
        modal.style.display = 'block';

        if ($.fn.DataTable.isDataTable('#history_table')) {
            $('#history_table').DataTable().destroy();
        }
        if ($.fn.DataTable.isDataTable('#maintenance_history_table')) {
            $('#maintenance_history_table').DataTable().destroy();
        }

        if (isMaintenanceMode) {
            document.getElementById('maintenance_history_table_body').innerHTML = '<tr><td colspan="6" style="text-align: center;">กำลังโหลดข้อมูล...</td></tr>';
            $.ajax({
                url: 'stock_devices.php',
                type: 'GET',
                data: { ajax_maintenance_history_machine_id: machineId },
                success: function(response) {
                    document.getElementById('maintenance_history_table_body').innerHTML = response;
                    if (response.indexOf('colspan') === -1) {
                        $('#maintenance_history_table').DataTable({
                            pageLength: 10,
                            ordering: false,
                            language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
                        });
                    }
                },
                error: function() {
                    document.getElementById('maintenance_history_table_body').innerHTML = '<tr><td colspan="6" style="text-align: center; color: red;">เกิดข้อผิดพลาดในการโหลดข้อมูล</td></tr>';
                }
            });
        } else {
            document.getElementById('history_table_body').innerHTML = '<tr><td colspan="6" style="text-align: center;">กำลังโหลดข้อมูล...</td></tr>';
            $.ajax({
                url: 'stock_devices.php',
                type: 'GET',
                data: { ajax_history_machine_id: machineId },
                success: function(response) {
                    document.getElementById('history_table_body').innerHTML = response;
                    if (response.indexOf('colspan') === -1) {
                        $('#history_table').DataTable({
                            pageLength: 10,
                            ordering: false,
                            language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
                        });
                    }
                },
                error: function() {
                    document.getElementById('history_table_body').innerHTML = '<tr><td colspan="6" style="text-align: center; color: red;">เกิดข้อผิดพลาดในการโหลดข้อมูล</td></tr>';
                }
            });
        }
    }

    // ฟังก์ชันปิด Modal ทั่วไป
    function closeModal(modalId) {
        // หากปิด history modal ให้ทำลาย DataTable เพื่อเคลียร์ state
        if (modalId === 'historyModal' && $.fn.DataTable.isDataTable('#history_table')) {
            $('#history_table').DataTable().destroy();
        }
        if (modalId === 'historyModal' && $.fn.DataTable.isDataTable('#maintenance_history_table')) {
            $('#maintenance_history_table').DataTable().destroy();
        }
        document.getElementById(modalId).style.display = 'none';
    }

    // ปิด Modal เมื่อคลิกพื้นที่สีดำด้านนอก
    window.onclick = function(event) {
        if (event.target.className === 'custom-modal') {
            event.target.style.display = "none";
        }
    }
</script>
