<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'service') {
    header("Location: service_dashboard.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);

function getRepairStatusThai($status)
{
    switch ($status) {
        case 'pending':
            return 'รอซ่อม';
        case 'in_progress':
            return 'กำลังซ่อม';
        case 'waiting_parts':
            return 'รออะไหล่';
        case 'completed':
            return 'ซ่อมเสร็จ';
        case 'returned_to_admin':
            return 'ส่งกลับแอดมิน';
        default:
            return $status;
    }
}

function getPartRequestStatusThai($status)
{
    switch ($status) {
        case 'pending':
            return 'รออนุมัติ';
        case 'approved':
            return 'อนุมัติแล้ว';
        case 'rejected':
            return 'ไม่อนุมัติ';
        default:
            return $status;
    }
}

function resolveBrandId($conn, $brandValue)
{
    if ($brandValue === null || $brandValue === '') {
        return 0;
    }

    if (is_numeric($brandValue)) {
        return intval($brandValue);
    }

    $brandName = $conn->real_escape_string(trim((string) $brandValue));
    $result = $conn->query("SELECT id FROM device_brands WHERE brand_name = '{$brandName}' LIMIT 1");
    if ($result && ($row = $result->fetch_assoc())) {
        return intval($row['id']);
    }

    return 0;
}

function partsCompatibleModelColumnExists($conn)
{
    static $exists = null;

    if ($exists !== null) {
        return $exists;
    }

    $result = $conn->query("SHOW COLUMNS FROM parts LIKE 'compatible_model'");
    $exists = $result && $result->num_rows > 0;

    return $exists;
}

function isPartCompatibleWithRepairModel($partModel, $repairModel)
{
    $partModel = trim((string) $partModel);
    $repairModel = trim((string) $repairModel);

    if ($repairModel === '' || $partModel === '') {
        return true;
    }

    return mb_strtolower($partModel, 'UTF-8') === mb_strtolower($repairModel, 'UTF-8');
}

if (isset($_POST['request_part'])) {
    $repair_id = intval($_POST['repair_id'] ?? 0);
    $part_id = intval($_POST['part_id'] ?? 0);
    $quantity = intval($_POST['quantity'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $request_date = $_POST['request_date'] ?? date('Y-m-d');

    $repair_check = $conn->query("
        SELECT
            r.id,
            cd.brand,
            cd.model
        FROM repairs r
        JOIN customer_devices cd ON r.customer_device_id = cd.id
        WHERE r.id = '{$repair_id}' AND r.service_id = '{$user_id}'
        LIMIT 1
    ");

    if (!$repair_check || $repair_check->num_rows === 0) {
        $_SESSION['popup_message'] = 'ไม่พบงานซ่อมนี้';
        $_SESSION['popup_type'] = 'error';
        header("Location: service_request_parts.php");
        exit();
    }

    if ($part_id <= 0 || $quantity <= 0) {
        $_SESSION['popup_message'] = 'กรุณาเลือกอะไหล่และจำนวนให้ถูกต้อง';
        $_SESSION['popup_type'] = 'error';
        header("Location: service_request_parts.php");
        exit();
    }

    $repair_row = $repair_check->fetch_assoc();
    $repair_brand_id = resolveBrandId($conn, $repair_row['brand'] ?? '');
    $repair_model = trim((string) ($repair_row['model'] ?? ''));
    $compatible_model_select = partsCompatibleModelColumnExists($conn)
        ? 'compatible_model'
        : "'' AS compatible_model";

    $part_check = $conn->query("
        SELECT id, brand_id, {$compatible_model_select}
        FROM parts
        WHERE id = '{$part_id}'
        LIMIT 1
    ");

    $part_row = $part_check ? $part_check->fetch_assoc() : null;
    if (!$part_row) {
        $_SESSION['popup_message'] = 'ไม่พบอะไหล่ที่เลือก';
        $_SESSION['popup_type'] = 'error';
        header("Location: service_request_parts.php");
        exit();
    }

    $part_brand_id = intval($part_row['brand_id'] ?? 0);
    $part_model = trim((string) ($part_row['compatible_model'] ?? ''));

    if ($repair_brand_id <= 0 || $part_brand_id !== $repair_brand_id || !isPartCompatibleWithRepairModel($part_model, $repair_model)) {
        $_SESSION['popup_message'] = 'เลือกอะไหล่ได้เฉพาะแบรนด์/รุ่นที่ตรงกับงานซ่อม';
        $_SESSION['popup_type'] = 'error';
        header("Location: service_request_parts.php");
        exit();
    }

    $note_escaped = $conn->real_escape_string($note);
    $conn->query("
        INSERT INTO part_requests (repair_id, part_id, quantity, request_date, note, status, requested_by)
        VALUES ('{$repair_id}', '{$part_id}', '{$quantity}', '{$request_date}', '{$note_escaped}', 'pending', '{$user_id}')
    ");

    $_SESSION['popup_message'] = 'ขอเบิกอะไหล่เรียบร้อยแล้ว (รออนุมัติจาก Stock)';
    $_SESSION['popup_type'] = 'success';
    header("Location: service_request_parts.php");
    exit();
}

$repairs = $conn->query("
    SELECT r.*, cd.customer_name, cd.brand, cd.model
    FROM repairs r
    JOIN customer_devices cd ON r.customer_device_id = cd.id
    WHERE r.service_id = '{$user_id}' AND r.repair_status IN ('pending', 'in_progress', 'waiting_parts')
    ORDER BY r.sent_date DESC, r.id DESC
");

$repairs_for_js = [];
if ($repairs) {
    while ($row = $repairs->fetch_assoc()) {
        $row['brand_id'] = resolveBrandId($conn, $row['brand'] ?? '');
        $repairs_for_js[] = $row;
    }
}

$partsCompatibleModelSelect = partsCompatibleModelColumnExists($conn)
    ? 'p.compatible_model'
    : "'' AS compatible_model";
$parts = $conn->query("
    SELECT p.*, db.brand_name, {$partsCompatibleModelSelect}
    FROM parts p
    LEFT JOIN device_brands db ON p.brand_id = db.id
    ORDER BY db.brand_name ASC, p.part_name ASC
");
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/service_navbar.php'; ?>

<div class="container">
    <h2>ขอเบิกอะไหล่</h2>

    <div class="card">
        <h3>ขอเบิกอะไหล่ใหม่</h3>
        <form method="POST">
            <label>เลือกงานซ่อม:</label>
            <select
                name="repair_id"
                id="repair_id"
                required
                style="width: 100%; padding: 8px; margin-bottom: 10px;"
                onchange="filterPartsByRepair()"
            >
                <option value="">-- เลือกงานซ่อม --</option>
                <?php foreach ($repairs_for_js as $row): ?>
                    <?php $repair_status_label = htmlspecialchars(getRepairStatusThai($row['repair_status']), ENT_QUOTES, 'UTF-8'); ?>
                    <option value="<?php echo intval($row['id']); ?>">
                        <?php echo htmlspecialchars(($row['customer_name'] ?? '-') . ' - ' . ($row['brand'] ?? '-') . ' ' . ($row['model'] ?? '-') . ' (' . $repair_status_label . ')', ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select><br>

            <label>เลือกอะไหล่:</label>
            <select name="part_id" id="part_id" required disabled style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <option value="">-- เลือกงานซ่อมก่อน --</option>
                <?php if ($parts): ?>
                    <?php while ($row = $parts->fetch_assoc()): ?>
                        <?php
                        $brand_label = $row['brand_name'] ?? '-';
                        $available = intval($row['quantity']) > 0 ? " (มี: {$row['quantity']})" : " (ไม่มีสต็อก)";
                        $compatible_model = trim((string) ($row['compatible_model'] ?? ''));
                        ?>
                        <option
                            value="<?php echo intval($row['id']); ?>"
                            data-brand-id="<?php echo intval($row['brand_id'] ?? 0); ?>"
                            data-compatible-model="<?php echo htmlspecialchars($compatible_model, ENT_QUOTES, 'UTF-8'); ?>"
                            data-default-label="<?php echo htmlspecialchars(($row['part_name'] ?? '-') . ' - ' . $brand_label . $available, ENT_QUOTES, 'UTF-8'); ?>"
                            style="display:none;"
                        >
                            <?php echo htmlspecialchars(($row['part_name'] ?? '-') . ' - ' . $brand_label . $available, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endwhile; ?>
                <?php endif; ?>
            </select><br>
            <div id="partFilterHint" style="margin-top: -2px; margin-bottom: 10px; color: #6b7280; font-size: 13px;">
                ระบบจะแสดงเฉพาะอะไหล่ที่ตรงกับแบรนด์ของงานซ่อมที่เลือก และถ้าอะไหล่มีการกำหนดรุ่นไว้ก็จะกรองรุ่นให้ด้วย
            </div>

            <label>จำนวน:</label>
            <input type="number" name="quantity" min="1" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>

            <label>วันที่เบิก:</label>
            <input type="date" name="request_date" value="<?php echo date('Y-m-d'); ?>" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>

            <label>หมายเหตุ:</label>
            <textarea name="note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 10px;" placeholder="ระบุเหตุผลในการเบิก"></textarea><br>

            <button type="submit" name="request_part">ขอเบิกอะไหล่</button>
        </form>
    </div>

    <div class="card" style="margin-top: 20px;">
        <h3>รายการขอเบิกอะไหล่ของฉัน</h3>
        <table id="myPartRequestsTable" class="display" style="width:100%;">
            <thead>
            <tr>
                <th>งานซ่อม</th>
                <th>อะไหล่</th>
                <th>จำนวน</th>
                <th>วันที่เบิก</th>
                <th>สถานะ</th>
                <th>หมายเหตุ</th>
            </tr>
            </thead>
            <tbody>
            <?php
            $result = $conn->query("
                SELECT pr.*, cd.customer_name, cd.brand, cd.model, p.part_name, db.brand_name AS part_brand
                FROM part_requests pr
                JOIN repairs r ON pr.repair_id = r.id
                JOIN customer_devices cd ON r.customer_device_id = cd.id
                JOIN parts p ON pr.part_id = p.id
                LEFT JOIN device_brands db ON p.brand_id = db.id
                WHERE pr.requested_by = '{$user_id}'
                ORDER BY pr.request_date DESC, pr.id DESC
            ");

            while ($result && $row = $result->fetch_assoc()) {
                $status_color = '';
                switch ($row['status']) {
                    case 'pending':
                        $status_color = 'orange';
                        break;
                    case 'approved':
                        $status_color = 'green';
                        break;
                    case 'rejected':
                        $status_color = 'red';
                        break;
                }

                $part_brand = $row['part_brand'] ?: '-';
                $status_label = htmlspecialchars(getPartRequestStatusThai($row['status']), ENT_QUOTES, 'UTF-8');
                echo "<tr>
                    <td>" . htmlspecialchars(($row['customer_name'] ?? '-') . ' - ' . ($row['brand'] ?? '-') . ' ' . ($row['model'] ?? '-'), ENT_QUOTES, 'UTF-8') . "</td>
                    <td>" . htmlspecialchars(($row['part_name'] ?? '-') . ' (' . $part_brand . ')', ENT_QUOTES, 'UTF-8') . "</td>
                    <td>" . intval($row['quantity'] ?? 0) . "</td>
                    <td>" . htmlspecialchars(formatAppDate($row['request_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                    <td style='color: {$status_color}; font-weight: bold;'>{$status_label}</td>
                    <td>" . (!empty($row['note']) ? htmlspecialchars(mb_substr($row['note'], 0, 30, 'UTF-8'), ENT_QUOTES, 'UTF-8') : '-') . "</td>
                </tr>";
            }
            ?>
            </tbody>
        </table>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>

<script>
const repairsForParts = <?php echo json_encode(array_map(function ($row) {
    return [
        'id' => intval($row['id']),
        'brand_id' => intval($row['brand_id'] ?? 0),
        'model' => trim((string) ($row['model'] ?? '')),
    ];
}, $repairs_for_js), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

function filterPartsByRepair() {
    var repairSelect = document.getElementById('repair_id');
    var partSelect = document.getElementById('part_id');
    var hintNode = document.getElementById('partFilterHint');
    var selectedRepairId = parseInt(repairSelect.value || '0', 10);
    var selectedRepair = repairsForParts.find(function (repair) {
        return repair.id === selectedRepairId;
    });

    Array.from(partSelect.options).forEach(function (option, index) {
        if (index === 0) {
            option.hidden = false;
            return;
        }

        var optionBrandId = parseInt(option.getAttribute('data-brand-id') || '0', 10);
        var optionModel = (option.getAttribute('data-compatible-model') || '').trim().toLowerCase();
        var repairModel = selectedRepair ? (selectedRepair.model || '').trim().toLowerCase() : '';
        var brandMatched = selectedRepair && selectedRepair.brand_id > 0 && optionBrandId === selectedRepair.brand_id;
        var modelMatched = optionModel === '' || repairModel === '' || optionModel === repairModel;
        var shouldShow = !!brandMatched && modelMatched;

        option.hidden = !shouldShow;
        option.style.display = shouldShow ? '' : 'none';
    });

    if (!selectedRepair) {
        partSelect.disabled = true;
        partSelect.selectedIndex = 0;
        partSelect.options[0].text = '-- เลือกงานซ่อมก่อน --';
        if (hintNode) {
            hintNode.textContent = 'ระบบจะแสดงเฉพาะอะไหล่ที่ตรงกับแบรนด์ของงานซ่อมที่เลือก และถ้าอะไหล่มีการกำหนดรุ่นไว้ก็จะกรองรุ่นให้ด้วย';
        }
        return;
    }

    partSelect.disabled = false;
    partSelect.selectedIndex = 0;
    partSelect.options[0].text = '-- เลือกอะไหล่ที่ตรงกับงานซ่อม --';

    var visibleOptions = Array.from(partSelect.options).filter(function (option, index) {
        return index > 0 && !option.hidden;
    });

    if (hintNode) {
        hintNode.textContent = visibleOptions.length > 0
            ? 'พบอะไหล่ที่เลือกได้ ' + visibleOptions.length + ' รายการ'
            : 'ไม่พบอะไหล่ที่ตรงกับแบรนด์/รุ่นของงานซ่อมนี้';
    }
}

$(document).ready(function () {
    $('#myPartRequestsTable').DataTable({
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ordering: false,
        language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
    });
});
</script>
