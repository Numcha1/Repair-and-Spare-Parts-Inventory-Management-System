<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

function projectRootPath()
{
    return dirname(__DIR__, 3);
}

function fileExistsFromRelativePath($relativePath)
{
    if (empty($relativePath)) {
        return false;
    }

    $relativePath = ltrim((string)$relativePath, '/\\');
    $fullPath = projectRootPath() . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
    return file_exists($fullPath);
}

function toWebPath($relativePath)
{
    $relativePath = ltrim((string)$relativePath, '/\\');
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if (strpos($scriptName, '/public/') !== false) {
        return '../' . $relativePath;
    }

    return $relativePath;
}

// เติมข้อมูล repairs ให้เครื่องที่รับเข้าแล้ว แต่ยังไม่มีรายการงานซ่อม (รองรับข้อมูลเก่า)
$conn->query("INSERT INTO repairs (customer_device_id, admin_id, service_id, sent_date, repair_status)
              SELECT cd.id, NULL, NULL, NULL, 'pending'
              FROM customer_devices cd
              LEFT JOIN repairs r ON r.customer_device_id = cd.id
              WHERE cd.status = 'received' AND r.id IS NULL");

$service_users = [];
$service_result = $conn->query("SELECT id, username, full_name
                                FROM users
                                WHERE role = 'service'
                                ORDER BY
                                  CASE WHEN full_name IS NULL OR full_name = '' THEN 1 ELSE 0 END,
                                  full_name ASC,
                                  username ASC");

if ($service_result) {
    while ($service_row = $service_result->fetch_assoc()) {
        $service_users[] = $service_row;
    }
}

$sql = "SELECT
            cd.id AS device_id,
            cd.customer_name,
            cd.brand,
            cd.model,
            cd.serial_number,
            cd.issue_description,
            cd.received_date,
            cd.images_before,
            r.id AS repair_id,
            r.service_id,
            COALESCE(NULLIF(u.full_name, ''), u.username) AS service_name,
            DATEDIFF(CURDATE(), cd.received_date) AS waiting_days
        FROM customer_devices cd
        LEFT JOIN repairs r ON r.customer_device_id = cd.id
        LEFT JOIN users u ON u.id = r.service_id
        WHERE cd.status = 'received'
        ORDER BY cd.received_date DESC, cd.id DESC";
$result = $conn->query($sql);
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<?php
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message'], $_SESSION['popup_type']);
}
?>

<style>
    .container.admin-send-to-service,
    .admin-send-to-service {
        max-width: none !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 10px 12px 18px !important;
        box-sizing: border-box;
    }

    .admin-send-to-service h2 {
        margin: 0 0 14px;
        line-height: 1.25;
    }

    .admin-send-to-service .card {
        overflow: hidden;
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
    }

    .admin-send-to-service table,
    .admin-send-to-service .queue-table {
        width: 100%;
        table-layout: fixed;
        border-collapse: separate;
        border-spacing: 0;
    }

    .admin-send-to-service table th,
    .admin-send-to-service table td,
    .admin-send-to-service .queue-table th,
    .admin-send-to-service .queue-table td {
        vertical-align: middle;
        word-break: normal;
        overflow-wrap: break-word;
        border-bottom: 1px solid #e5e7eb;
        padding: 12px 10px;
        font-size: 14px;
        line-height: 1.35;
    }

    .admin-send-to-service table th,
    .admin-send-to-service .queue-table th {
        background: #f8fafc;
        color: #334155;
        font-weight: 700;
        font-size: 13px;
        letter-spacing: 0.2px;
    }

    .admin-send-to-service table tr:last-child td,
    .admin-send-to-service .queue-table tr:last-child td {
        border-bottom: none;
    }

    .admin-send-to-service table th:nth-child(1),
    .admin-send-to-service table td:nth-child(1) {
        width: 10%;
    }

    .admin-send-to-service table th:nth-child(2),
    .admin-send-to-service table td:nth-child(2) {
        width: 14%;
    }

    .admin-send-to-service table th:nth-child(3),
    .admin-send-to-service table td:nth-child(3) {
        width: 12%;
    }

    .admin-send-to-service table th:nth-child(4),
    .admin-send-to-service table td:nth-child(4) {
        width: 9%;
    }

    .admin-send-to-service table th:nth-child(5),
    .admin-send-to-service table td:nth-child(5) {
        width: 10%;
    }

    .admin-send-to-service table th:nth-child(6),
    .admin-send-to-service table td:nth-child(6) {
        width: 18%;
    }

    .admin-send-to-service table th:nth-child(7),
    .admin-send-to-service table td:nth-child(7) {
        width: 10%;
    }

    .admin-send-to-service table th:nth-child(8),
    .admin-send-to-service table td:nth-child(8) {
        width: 7%;
    }

    .admin-send-to-service table th:nth-child(9),
    .admin-send-to-service table td:nth-child(9) {
        width: 10%;
    }

    .admin-send-to-service table th:nth-child(2),
    .admin-send-to-service table td:nth-child(2),
    .admin-send-to-service table th:nth-child(7),
    .admin-send-to-service table td:nth-child(7),
    .admin-send-to-service table th:nth-child(8),
    .admin-send-to-service table td:nth-child(8) {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        word-break: normal;
        overflow-wrap: normal;
    }

    .admin-send-to-service table th:nth-child(3),
    .admin-send-to-service table td:nth-child(3),
    .admin-send-to-service table th:nth-child(4),
    .admin-send-to-service table td:nth-child(4),
    .admin-send-to-service table th:nth-child(5),
    .admin-send-to-service table td:nth-child(5),
    .admin-send-to-service table th:nth-child(6),
    .admin-send-to-service table td:nth-child(6) {
        white-space: normal;
        word-break: normal;
        overflow-wrap: break-word;
        line-height: 1.35;
    }

    .admin-send-to-service table td:nth-child(8) {
        font-weight: 700;
        color: #1e293b;
    }

    .admin-send-to-service table img {
        width: 56px !important;
        height: 56px !important;
        object-fit: cover !important;
        border-radius: 6px !important;
    }

    .admin-send-to-service table form[action="admin_send_to_serve.php"] {
        margin: 0 !important;
        min-width: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 6px !important;
    }

    .admin-send-to-service table select[name="service_id"] {
        width: 100%;
        padding: 6px 8px !important;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        background: #fff;
    }

    .admin-send-to-service table button[name="assign_service"] {
        width: 100%;
        padding: 7px 10px !important;
        background: #0f766e !important;
        color: #fff !important;
        border: none !important;
        border-radius: 6px !important;
        font-weight: 600;
        cursor: pointer;
    }

    .admin-send-to-service table span[style*="font-size:12px"] {
        color: #64748b !important;
    }

    @media (max-width: 1200px) {
        .admin-send-to-service {
            padding: 12px;
        }

        .admin-send-to-service table th,
        .admin-send-to-service table td {
            padding: 10px 8px;
            font-size: 13px;
        }
    }
</style>

<div class="container admin-send-to-service">
    <h2>คิวงานรอรับ</h2>

    <div class="card">
        <table class="queue-table">
            <tr>
                <th>รูปภาพ</th>
                <th>ชื่อลูกค้า</th>
                <th>Serial</th>
                <th>แบรนด์</th>
                <th>รุ่น</th>
                <th>อาการ</th>
                <th>วันที่รับเครื่อง</th>
                <th>สถานะ</th>
                <th>มอบหมายช่าง</th>
            </tr>

            <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <?php
                    $device_id = intval($row['device_id']);
                    $repair_id = intval($row['repair_id'] ?? 0);
                    $service_id = intval($row['service_id'] ?? 0);
                    $waiting_days = max(0, intval($row['waiting_days'] ?? 0));

                    $brand_raw = $row['brand'] ?? '';
                    $brand_display = htmlspecialchars($brand_raw ?: '-', ENT_QUOTES, 'UTF-8');
                    if (is_numeric($brand_raw)) {
                        $brand_id = intval($brand_raw);
                        $brand_q = $conn->query("SELECT brand_name FROM device_brands WHERE id = {$brand_id} LIMIT 1");
                        if ($brand_q && $brand_q->num_rows > 0) {
                            $brand_row = $brand_q->fetch_assoc();
                            $brand_display = htmlspecialchars($brand_row['brand_name'], ENT_QUOTES, 'UTF-8');
                        }
                    }

                    $images = [];
                    $images_result = $conn->query("SELECT image_path, upload_order
                                                   FROM device_images
                                                   WHERE device_id = {$device_id}
                                                   ORDER BY upload_order ASC, id ASC");

                    if ($images_result) {
                        while ($img = $images_result->fetch_assoc()) {
                            $img_path = $img['image_path'] ?? '';
                            if (!empty($img_path) && fileExistsFromRelativePath($img_path)) {
                                $images[] = ['image_path' => $img_path];
                            }
                        }
                    }

                    if (count($images) === 0 && !empty($row['images_before'])) {
                        $decoded = json_decode((string)$row['images_before'], true);
                        if (is_array($decoded)) {
                            foreach ($decoded as $path) {
                                if (!empty($path) && fileExistsFromRelativePath($path)) {
                                    $images[] = ['image_path' => $path];
                                }
                            }
                        }
                    }

                    $image_html = "<span style='color:#999; font-size:12px;'>ไม่มีรูป</span>";
                    if (count($images) > 0) {
                        $image_paths = array_map(function ($img) {
                            return toWebPath($img['image_path']);
                        }, $images);

                        $image_paths_json = htmlspecialchars(json_encode($image_paths), ENT_QUOTES, 'UTF-8');
                        $image_html = '<div style="display:flex; gap:5px; flex-wrap:wrap;">';

                        foreach ($image_paths as $src_path) {
                            $src = htmlspecialchars($src_path, ENT_QUOTES, 'UTF-8');
                            $img_json = htmlspecialchars(json_encode($src_path), ENT_QUOTES, 'UTF-8');
                            $image_html .= "<img src=\"{$src}\" alt=\"Device Image\"
                                style=\"max-width:60px; max-height:60px; object-fit:cover; cursor:pointer; border-radius:4px; border:2px solid #ddd;\"
                                onclick=\"showImage({$img_json}, {$image_paths_json})\">";
                        }

                        $image_html .= '</div>';
                    }

                    $customer_name = htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $model = htmlspecialchars($row['model'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $serial_number = htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $received_date = htmlspecialchars(formatAppDate($row['received_date'] ?? ''), ENT_QUOTES, 'UTF-8');

                    $issue_description = trim((string)($row['issue_description'] ?? ''));
                    $issue_short = mb_substr($issue_description, 0, 50, 'UTF-8');
                    if (mb_strlen($issue_description, 'UTF-8') > 50) {
                        $issue_short .= '...';
                    }
                    $issue_short = htmlspecialchars($issue_short ?: '-', ENT_QUOTES, 'UTF-8');

                    $can_assign = ($service_id === 0 && $repair_id > 0 && $waiting_days >= 3);
                    ?>

                    <tr>
                        <td><?= $image_html ?></td>
                        <td><?= $customer_name ?></td>
                        <td><?= $serial_number ?></td>
                        <td><?= $brand_display ?></td>
                        <td><?= $model ?></td>
                        <td><?= $issue_short ?></td>
                        <td><?= $received_date ?></td>
                        <td style="font-weight:bold;">รอรับงาน</td>
                        <td>
                            <?php if ($can_assign): ?>
                                <form method="POST" action="admin_send_to_serve.php" style="margin:0; display:flex; flex-direction:column; gap:6px; min-width:180px;">
                                    <input type="hidden" name="repair_id" value="<?= $repair_id ?>">
                                    <select name="service_id" required style="padding:4px 6px;">
                                        <option value="">เลือกช่าง Service</option>
                                        <?php foreach ($service_users as $service_user): ?>
                                            <?php
                                            $sid = intval($service_user['id']);
                                            $sname = trim((string)($service_user['full_name'] ?? ''));
                                            if ($sname === '') {
                                                $sname = trim((string)($service_user['username'] ?? ''));
                                            }
                                            if ($sname === '') {
                                                $sname = 'Service #' . $sid;
                                            }
                                            ?>
                                            <option value="<?= $sid ?>"><?= htmlspecialchars($sname, ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="assign_service" style="padding:6px 10px; background:#0f766e; color:#fff; border:none; border-radius:5px; cursor:pointer;">
                                        มอบหมายช่าง
                                    </button>
                                </form>
                            <?php else: ?>
                                <span style="color:#666; font-size:12px;">
                                    <?php if ($service_id > 0): ?>
                                        มีช่างรับงานแล้ว
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" style="text-align:center; color:#888; padding:20px;">ยังไม่มีงานในคิว</td>
                </tr>
            <?php endif; ?>
        </table>
    </div>
</div>

<div id="imageModal" style="display:none; position:fixed; z-index:10001; left:0; top:0; width:100%; height:100%; background-color:rgba(0,0,0,0.9);">
    <span onclick="closeImage()" style="position:absolute; top:20px; right:35px; color:#f1f1f1; font-size:40px; font-weight:bold; cursor:pointer; z-index:10002;">&times;</span>

    <div style="margin:auto; display:flex; align-items:center; justify-content:center; height:100%; position:relative;">
        <img id="modalImage" style="max-width:90%; max-height:90%; border-radius:8px;">

        <button id="prevBtn" onclick="changeImage(-1)" style="position:absolute; left:20px; top:50%; transform:translateY(-50%); background:rgba(255,255,255,0.3); border:none; color:white; font-size:30px; padding:15px 20px; cursor:pointer; border-radius:5px; display:none;">&#10094;</button>
        <button id="nextBtn" onclick="changeImage(1)" style="position:absolute; right:20px; top:50%; transform:translateY(-50%); background:rgba(255,255,255,0.3); border:none; color:white; font-size:30px; padding:15px 20px; cursor:pointer; border-radius:5px; display:none;">&#10095;</button>
        <div id="imageCounter" style="position:absolute; bottom:20px; left:50%; transform:translateX(-50%); color:white; font-size:18px; background:rgba(0,0,0,0.5); padding:10px 20px; border-radius:5px; display:none;"></div>
    </div>
</div>

<script>
var currentImages = [];
var currentImageIndex = 0;

function showImage(imagePath, allImages) {
    var modal = document.getElementById('imageModal');
    var modalImg = document.getElementById('modalImage');
    var prevBtn = document.getElementById('prevBtn');
    var nextBtn = document.getElementById('nextBtn');
    var counter = document.getElementById('imageCounter');

    currentImages = allImages || [imagePath];
    currentImageIndex = currentImages.indexOf(imagePath);
    if (currentImageIndex === -1) currentImageIndex = 0;

    modal.style.display = 'block';
    modalImg.src = currentImages[currentImageIndex];

    if (currentImages.length > 1) {
        prevBtn.style.display = 'block';
        nextBtn.style.display = 'block';
        counter.style.display = 'block';
        updateCounter();
    } else {
        prevBtn.style.display = 'none';
        nextBtn.style.display = 'none';
        counter.style.display = 'none';
    }
}

function changeImage(direction) {
    currentImageIndex += direction;

    if (currentImageIndex < 0) {
        currentImageIndex = currentImages.length - 1;
    } else if (currentImageIndex >= currentImages.length) {
        currentImageIndex = 0;
    }

    document.getElementById('modalImage').src = currentImages[currentImageIndex];
    updateCounter();
}

function updateCounter() {
    document.getElementById('imageCounter').textContent = (currentImageIndex + 1) + ' / ' + currentImages.length;
}

function closeImage() {
    document.getElementById('imageModal').style.display = 'none';
    currentImages = [];
    currentImageIndex = 0;
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeImage();
    } else if (e.key === 'ArrowLeft') {
        if (currentImages.length > 1) changeImage(-1);
    } else if (e.key === 'ArrowRight') {
        if (currentImages.length > 1) changeImage(1);
    }
});

window.addEventListener('click', function(e) {
    var modal = document.getElementById('imageModal');
    if (e.target === modal) {
        closeImage();
    }
});
</script>
