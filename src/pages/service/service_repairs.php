<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

if (($_SESSION['role'] ?? '') !== 'service') {
    header('Location: admin_dashboard.php');
    exit();
}

function statusLabel($status)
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
            return '-';
    }
}

function statusClass($status)
{
    switch ($status) {
        case 'pending':
            return 'status-pending';
        case 'in_progress':
            return 'status-progress';
        case 'waiting_parts':
            return 'status-waiting';
        case 'completed':
            return 'status-completed';
        default:
            return '';
    }
}

$user_id = intval($_SESSION['user_id'] ?? 0);

$my_sql = "
    SELECT
        r.id AS repair_id,
        r.repair_status,
        r.sent_date,
        cd.customer_name,
        COALESCE(NULLIF(db.brand_name, ''), NULLIF(cd.brand, ''), '-') AS brand_display,
        cd.model,
        cd.serial_number,
        cd.issue_description
    FROM repairs r
    JOIN customer_devices cd ON r.customer_device_id = cd.id
    LEFT JOIN device_brands db ON db.id = CAST(cd.brand AS UNSIGNED)
    WHERE r.service_id = '{$user_id}'
    ORDER BY r.sent_date DESC, r.id DESC
";
$my_result = $conn->query($my_sql);
?>

<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/service_navbar.php'; ?>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>

<style>
    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 12px;
        background: white;
    }

    th, td {
        padding: 10px 12px;
        border-bottom: 1px solid #eee;
        text-align: left;
        vertical-align: middle;
    }

    th {
        background-color: #f8f9fa;
        color: #333;
        font-weight: 600;
    }

    .status-pending { color: #d97706; font-weight: 700; }
    .status-progress { color: #2563eb; font-weight: 700; }
    .status-waiting { color: #dc2626; font-weight: 700; }
    .status-completed { color: #16a34a; font-weight: 700; }

    .btn-detail {
        border: none;
        color: white;
        padding: 6px 12px;
        border-radius: 6px;
        cursor: pointer;
        font-size: 13px;
        background: #0ea5e9;
    }

    .empty-text {
        color: #888;
        text-align: center;
        padding: 16px;
    }
</style>

<div class="container" style="padding: 20px;">
    <h2>งานซ่อมของฉัน</h2>

    <div class="card" style="overflow-x: auto; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <table id="serviceRepairsTable" class="display" style="width:100%;">
            <thead>
                <tr>
                    <th>ลูกค้า</th>
                    <th>แบรนด์/รุ่น</th>
                    <th>Serial</th>
                    <th>อาการ</th>
                    <th>วันที่รับงาน</th>
                    <th>สถานะ</th>
                    <th>จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($my_result && $my_result->num_rows > 0): ?>
                    <?php while ($row = $my_result->fetch_assoc()): ?>
                        <?php
                        $brand_display = $row['brand_display'] ?? '-';

                        $issue = trim((string)($row['issue_description'] ?? ''));
                        $issue_short = mb_substr($issue, 0, 50, 'UTF-8');
                        if (mb_strlen($issue, 'UTF-8') > 50) {
                            $issue_short .= '...';
                        }
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($brand_display ?? '-') . ' ' . ($row['model'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($issue_short ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(formatAppDate($row['sent_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="<?= statusClass($row['repair_status'] ?? '') ?>">
                                <?= htmlspecialchars(statusLabel($row['repair_status'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <button class="btn-detail" onclick="showRepairDetails(<?= intval($row['repair_id']) ?>)">ดูรายละเอียด</button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="repairDetailModal" style="display:none; position:fixed; z-index:10000; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.7);">
    <div style="position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:24px; border-radius:10px; max-width:900px; width:90%; max-height:90vh; overflow-y:auto;">
        <span onclick="closeRepairDetail()" style="position:absolute; top:12px; right:16px; color:#888; font-size:30px; cursor:pointer; font-weight:bold;">&times;</span>
        <h2 style="margin-top:0;">รายละเอียดงานซ่อม</h2>
        <div id="repairDetailContent"></div>
    </div>
</div>

<div id="imageModal" style="display:none; position:fixed; z-index:10001; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.9);">
    <span onclick="closeImage()" style="position:absolute; top:20px; right:35px; color:#f1f1f1; font-size:40px; font-weight:bold; cursor:pointer;">&times;</span>
    <div style="margin:auto; display:flex; align-items:center; justify-content:center; height:100%; position:relative;">
        <img id="modalImage" style="max-width:90%; max-height:90%; border-radius:8px;">
    </div>
</div>

<script>
$(document).ready(function () {
    $('#serviceRepairsTable').DataTable({
        pageLength: 25,
        ordering: true,
        language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
    });
});

function showRepairDetails(repairId) {
    var modal = document.getElementById('repairDetailModal');
    var content = document.getElementById('repairDetailContent');

    modal.style.display = 'block';
    content.innerHTML = '<p>กำลังโหลด...</p>';

    fetch('service_get_repair_details.php?id=' + repairId)
        .then(function(response) { return response.text(); })
        .then(function(html) { content.innerHTML = html; })
        .catch(function() { content.innerHTML = '<p style="color:red;">โหลดรายละเอียดงานไม่สำเร็จ</p>'; });
}

function closeRepairDetail() {
    document.getElementById('repairDetailModal').style.display = 'none';
}

function showImage(imagePath) {
    var modal = document.getElementById('imageModal');
    var modalImg = document.getElementById('modalImage');
    modal.style.display = 'block';
    modalImg.src = imagePath;
}

function closeImage() {
    document.getElementById('imageModal').style.display = 'none';
    document.getElementById('modalImage').src = '';
}

window.addEventListener('click', function(e) {
    if (e.target === document.getElementById('repairDetailModal')) {
        closeRepairDetail();
    }
    if (e.target === document.getElementById('imageModal')) {
        closeImage();
    }
});
</script>
