<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

function fileExistsFromRelativePath($relativePath)
{
    if (empty($relativePath)) {
        return false;
    }

    $relativePath = ltrim($relativePath, '/\\');
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);

    return file_exists($fullPath);
}

$sql = "
    SELECT
        cd.id,
        cd.customer_name,
        cd.brand,
        cd.serial_number,
        cd.received_date,
        lr.completed_date AS return_completed_date,
        cd.images_before
    FROM customer_devices cd
    LEFT JOIN (
        SELECT customer_device_id, MAX(completed_date) AS completed_date
        FROM repairs
        WHERE completed_date IS NOT NULL
        GROUP BY customer_device_id
    ) lr ON lr.customer_device_id = cd.id
    WHERE cd.status = 'closed'
    ORDER BY cd.brand ASC, cd.received_date DESC, cd.id DESC
";

$result = $conn->query($sql);
$grouped_devices = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $brand_raw = $row['brand'] ?? '';
        $brand_key = $brand_raw !== '' ? (string) $brand_raw : '-';
        $brand_name = $brand_key;

        if (is_numeric($brand_raw)) {
            $brand_id = intval($brand_raw);
            $brand_result = $conn->query("SELECT brand_name FROM device_brands WHERE id = {$brand_id} LIMIT 1");
            if ($brand_result && $brand_result->num_rows > 0) {
                $brand_row = $brand_result->fetch_assoc();
                $brand_name = $brand_row['brand_name'] ?? $brand_key;
            }
        }

        $row['brand_display'] = $brand_name ?: '-';
        $grouped_devices[$row['brand_display']][] = $row;
    }
}

ksort($grouped_devices, SORT_NATURAL | SORT_FLAG_CASE);
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<div class="container">
    <h2>ประวัติส่งคืนลูกค้าแล้ว</h2>

    <div class="card" style="margin-bottom:24px;">
        <label for="historySearch" style="display:block; font-weight:600; margin-bottom:8px;">ค้นหารายการ</label>
        <input
            id="historySearch"
            type="text"
            placeholder="ค้นหาจากชื่อลูกค้าหรือ Serial"
            style="width:100%; max-width:420px; padding:10px 12px; border:1px solid #d1d5db; border-radius:6px;"
            oninput="filterReturnHistory()"
        >
    </div>

    <?php if (count($grouped_devices) === 0): ?>
        <div class="card" style="text-align:center; color:#777; padding:30px;">
            ยังไม่มีประวัติงานที่ส่งคืนลูกค้าแล้ว
        </div>
    <?php else: ?>
        <?php foreach ($grouped_devices as $brand_name => $devices): ?>
            <div class="card brand-history-card" data-brand="<?php echo htmlspecialchars(mb_strtolower($brand_name, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>" style="margin-bottom:24px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <h3 style="margin:0;"><?php echo htmlspecialchars($brand_name, ENT_QUOTES, 'UTF-8'); ?></h3>
                    <span class="brand-count" style="color:#666; font-size:14px;"><?php echo count($devices); ?> รายการ</span>
                </div>

                <table style="width:100%; border-collapse:collapse;">
                    <tr>
                        <th style="text-align:left;">รูป</th>
                        <th style="text-align:left;">ลูกค้า</th>
                        <th style="text-align:left;">Serial</th>
                        <th style="text-align:left;">วันที่รับ</th>
                        <th style="text-align:left;">วันที่ส่งคืน</th>
                    </tr>

                    <?php foreach ($devices as $row): ?>
                        <?php
                        $device_id = intval($row['id']);
                        $images = [];
                        $images_result = $conn->query("
                            SELECT image_path
                            FROM device_images
                            WHERE device_id = {$device_id}
                            ORDER BY upload_order ASC, id ASC
                            LIMIT 1
                        ");

                        if ($images_result) {
                            while ($img = $images_result->fetch_assoc()) {
                                $img_path = $img['image_path'] ?? '';
                                if ($img_path !== '' && fileExistsFromRelativePath($img_path)) {
                                    $images[] = $img_path;
                                }
                            }
                        }

                        if (count($images) === 0 && !empty($row['images_before'])) {
                            $decoded = json_decode($row['images_before'], true);
                            if (is_array($decoded)) {
                                foreach ($decoded as $path) {
                                    if (!empty($path) && fileExistsFromRelativePath($path)) {
                                        $images[] = $path;
                                        break;
                                    }
                                }
                            }
                        }

                        $image_html = "<span style='color:#999; font-size:12px;'>ไม่มีรูป</span>";
                        if (!empty($images)) {
                            $src = htmlspecialchars($images[0], ENT_QUOTES, 'UTF-8');
                            $image_html = "<img src='{$src}' alt='Device Image' style='max-width:60px; max-height:60px; object-fit:cover; border-radius:4px; border:1px solid #ddd;'>";
                        }

                        $customer_name = htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8');
                        $serial_number = htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8');
                        $received_date = htmlspecialchars(formatAppDate($row['received_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $return_date = htmlspecialchars(formatAppDate($row['return_completed_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $search_value = mb_strtolower(trim(($row['customer_name'] ?? '') . ' ' . ($row['serial_number'] ?? '')), 'UTF-8');
                        ?>
                        <tr class="history-row" data-search="<?php echo htmlspecialchars($search_value, ENT_QUOTES, 'UTF-8'); ?>">
                            <td style="padding:10px 8px; border-bottom:1px solid #eee;"><?php echo $image_html; ?></td>
                            <td style="padding:10px 8px; border-bottom:1px solid #eee;"><?php echo $customer_name; ?></td>
                            <td style="padding:10px 8px; border-bottom:1px solid #eee;"><?php echo $serial_number; ?></td>
                            <td style="padding:10px 8px; border-bottom:1px solid #eee;"><?php echo $received_date; ?></td>
                            <td style="padding:10px 8px; border-bottom:1px solid #eee;"><?php echo $return_date; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>

                <div class="brand-empty-message" style="display:none; text-align:center; color:#888; padding-top:12px;">
                    ไม่พบรายการในแบรนด์นี้
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function filterReturnHistory() {
    var keyword = document.getElementById('historySearch').value.toLowerCase().trim();
    var cards = document.querySelectorAll('.brand-history-card');

    cards.forEach(function(card) {
        var rows = card.querySelectorAll('.history-row');
        var visibleCount = 0;

        rows.forEach(function(row) {
            var searchText = (row.getAttribute('data-search') || '').toLowerCase();
            var matched = keyword === '' || searchText.indexOf(keyword) !== -1;
            row.style.display = matched ? '' : 'none';
            if (matched) {
                visibleCount++;
            }
        });

        var emptyMessage = card.querySelector('.brand-empty-message');
        var countNode = card.querySelector('.brand-count');

        if (countNode) {
            countNode.textContent = visibleCount + ' รายการ';
        }

        if (visibleCount === 0) {
            card.style.display = 'none';
            if (emptyMessage) {
                emptyMessage.style.display = 'block';
            }
        } else {
            card.style.display = '';
            if (emptyMessage) {
                emptyMessage.style.display = 'none';
            }
        }
    });
}
</script>
