<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<style>
    .admin-repairs-page .page-title {
        margin-bottom: 18px;
    }

    .admin-repairs-page .card {
        overflow-x: auto;
    }

    .admin-repairs-page .search-wrap {
        margin-bottom: 16px;
        max-width: 460px;
    }

    .admin-repairs-page .search-wrap label {
        display: block;
        font-weight: 600;
        margin-bottom: 8px;
    }

    .admin-repairs-page #repairSearch {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        font-size: 14px;
    }

    .admin-repairs-page .repair-table {
        width: 100%;
        min-width: 980px;
        border-collapse: collapse;
    }

    .admin-repairs-page .repair-table th {
        background: #f8fafc;
        font-weight: 600;
        text-align: center;
        padding: 10px 8px;
        border-bottom: 1px solid #e5e7eb;
        white-space: nowrap;
    }

    .admin-repairs-page .repair-table td {
        text-align: center;
        vertical-align: middle;
        padding: 10px 8px;
        border-bottom: 1px solid #eef2f7;
    }

    .admin-repairs-page .repair-table td.image-cell {
        text-align: left;
        min-width: 120px;
    }

    .admin-repairs-page .repair-table td.date-col {
        white-space: nowrap;
        font-size: 0.9rem;
    }

    .admin-repairs-page .status-badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .admin-repairs-page .status-pending { color: #9a3412; background: #ffedd5; }
    .admin-repairs-page .status-in-progress { color: #1d4ed8; background: #dbeafe; }
    .admin-repairs-page .status-waiting-parts { color: #991b1b; background: #fee2e2; }
    .admin-repairs-page .status-completed { color: #166534; background: #dcfce7; }
    .admin-repairs-page .status-returned-admin { color: #374151; background: #e5e7eb; }
    .admin-repairs-page .status-unknown { color: #4b5563; background: #f3f4f6; }

    .admin-repairs-page .action-btn {
        padding: 6px 10px;
        font-size: 12px;
        cursor: pointer;
        border: none;
        border-radius: 6px;
        color: #fff;
        background: #2563eb;
        white-space: nowrap;
    }
</style>

<div class="container admin-repairs-page">
    <h2 class="page-title">รายการงานทั้งหมด</h2>

    <div class="card">
        <div class="search-wrap">
            <label for="repairSearch">ค้นหารายการ</label>
            <input
                id="repairSearch"
                type="text"
                placeholder="ค้นหาจากลูกค้า แบรนด์ รุ่น Serial หรือสถานะ"
                oninput="filterRepairTable()"
            >
        </div>
        <table class="repair-table">
            <thead>
                <tr>
                    <th>รูปภาพ</th>
                    <th>ลูกค้า</th>
                    <th>แบรนด์</th>
                    <th>รุ่น</th>
                    <th>Serial</th>
                    <th>วันที่รับ</th>
                    <th>สถานะการซ่อม</th>
                    <th>วันที่เสร็จ</th>
                    <th>รายละเอียด</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $sql = "
                SELECT
                    r.*,
                    cd.id AS device_id,
                    cd.customer_name,
                    cd.brand,
                    cd.model,
                    cd.serial_number,
                    cd.issue_description,
                    cd.received_date,
                    cd.images_before,
                    u1.username AS admin_username,
                    u2.username AS service_username
                FROM repairs r
                JOIN customer_devices cd ON r.customer_device_id = cd.id
                LEFT JOIN users u1 ON r.admin_id = u1.id
                LEFT JOIN users u2 ON r.service_id = u2.id
                ORDER BY r.sent_date DESC
            ";

            $result = $conn->query($sql);

            while ($result && $row = $result->fetch_assoc()) {
                $status_text = '';
                $status_class = 'status-unknown';
                switch ($row['repair_status']) {
                    case 'pending':
                        $status_text = 'รอซ่อม';
                        $status_class = 'status-pending';
                        break;
                    case 'in_progress':
                        $status_text = 'กำลังซ่อม';
                        $status_class = 'status-in-progress';
                        break;
                    case 'waiting_parts':
                        $status_text = 'รออะไหล่';
                        $status_class = 'status-waiting-parts';
                        break;
                    case 'completed':
                        $status_text = 'ซ่อมเสร็จ';
                        $status_class = 'status-completed';
                        break;
                    case 'returned_to_admin':
                        $status_text = 'ส่งกลับแอดมินแล้ว';
                        $status_class = 'status-returned-admin';
                        break;
                    default:
                        $status_text = htmlspecialchars($row['repair_status'] ?? '-', ENT_QUOTES, 'UTF-8');
                        $status_class = 'status-unknown';
                        break;
                }

                $images = [];
                $decoded = json_decode($row['images_before'] ?? '[]', true);
                if (is_array($decoded)) {
                    foreach ($decoded as $path) {
                        if (!empty($path) && file_exists($path)) {
                            $images[] = $path;
                        }
                    }
                }

                $image_html = "<span style='color: #999; font-size: 12px;'>ไม่มีรูป</span>";
                if (count($images) > 0) {
                    $image_paths_json = htmlspecialchars(json_encode($images), ENT_QUOTES, 'UTF-8');
                    $image_html = '<div style="display: flex; gap: 5px; flex-wrap: wrap; justify-content: flex-start;">';

                    foreach ($images as $img_path) {
                        $safe_src = htmlspecialchars($img_path, ENT_QUOTES, 'UTF-8');
                        $image_html .= "<img src='{$safe_src}' alt='Device Image'
                            style='max-width: 60px; max-height: 60px; cursor: pointer; border-radius: 4px; border: 2px solid #ddd; object-fit: cover;'
                            onclick='showImage(\"{$safe_src}\", {$image_paths_json})'>";
                    }

                    $image_html .= '</div>';

                    if (count($images) > 1) {
                        $image_html .= '<small style="color: #666; display: block; margin-top: 3px;">(' . count($images) . ' รูป)</small>';
                    }
                }

                $brand_raw = $row['brand'] ?? '';
                $brand_display = htmlspecialchars($brand_raw ?: '-', ENT_QUOTES, 'UTF-8');
                if (is_numeric($brand_raw)) {
                    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($brand_raw) . " LIMIT 1");
                    if ($bq && $brow = $bq->fetch_assoc()) {
                        $brand_display = htmlspecialchars($brow['brand_name'], ENT_QUOTES, 'UTF-8');
                    }
                }

                $completed_date_display = htmlspecialchars(formatAppDate($row['completed_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                $customer_name = htmlspecialchars($row['customer_name'] ?? '-', ENT_QUOTES, 'UTF-8');
                $model = htmlspecialchars($row['model'] ?? '-', ENT_QUOTES, 'UTF-8');
                $serial_number = htmlspecialchars($row['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8');
                $search_value = mb_strtolower(trim(
                    ($row['customer_name'] ?? '') . ' ' .
                    strip_tags($brand_display) . ' ' .
                    ($row['model'] ?? '') . ' ' .
                    ($row['serial_number'] ?? '') . ' ' .
                    strip_tags($status_text)
                ), 'UTF-8');

                echo "<tr class='repair-row' data-search='" . htmlspecialchars($search_value, ENT_QUOTES, 'UTF-8') . "'>
                    <td class='image-cell'>{$image_html}</td>
                    <td>{$customer_name}</td>
                    <td>{$brand_display}</td>
                    <td>{$model}</td>
                    <td>{$serial_number}</td>
                    <td class='date-col'>" . htmlspecialchars(formatAppDate($row['sent_date'] ?? ''), ENT_QUOTES, 'UTF-8') . "</td>
                    <td>
                        <span class='status-badge {$status_class}'>{$status_text}</span>
                    </td>
                    <td class='date-col'>{$completed_date_display}</td>
                    <td>
                        <button onclick='showRepairDetails(" . intval($row['id']) . ")' class='action-btn'>
                            ดูรายละเอียด
                        </button>
                    </td>
                </tr>";
            }
            ?>
            </tbody>
        </table>
        <div id="repairTableEmpty" style="display:none; text-align:center; color:#888; padding-top:16px;">
            ไม่พบรายการที่ค้นหา
        </div>
    </div>
</div>

<div id="repairDetailModal"
    style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7);">
    <div
        style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 10px; max-width: 800px; width: 90%; max-height: 90vh; overflow-y: auto;">
        <span onclick="closeRepairDetail()"
            style="position: absolute; top: 15px; right: 20px; color: #999; font-size: 30px; cursor: pointer; font-weight: bold;">&times;</span>
        <h2 id="detailTitle" style="margin-top: 0;">รายละเอียดการซ่อม</h2>
        <div id="repairDetailContent"></div>
    </div>
</div>

<div id="imageModal"
    style="display: none; position: fixed; z-index: 10001; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.9);">
    <span onclick="closeImage()"
        style="position: absolute; top: 20px; right: 35px; color: #f1f1f1; font-size: 40px; font-weight: bold; cursor: pointer; z-index: 10002;">&times;</span>
    <div id="modalContent"
        style="margin: auto; display: flex; align-items: center; justify-content: center; height: 100%; position: relative;">
        <img id="modalImage" style="max-width: 90%; max-height: 90%; border-radius: 8px; object-fit: contain;">

        <button id="prevBtn" onclick="changeImage(-1)"
            style="position: absolute; left: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.3); border: none; color: white; font-size: 30px; padding: 15px 20px; cursor: pointer; border-radius: 5px; display: none;">&#10094;</button>
        <button id="nextBtn" onclick="changeImage(1)"
            style="position: absolute; right: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.3); border: none; color: white; font-size: 30px; padding: 15px 20px; cursor: pointer; border-radius: 5px; display: none;">&#10095;</button>

        <div id="imageCounter"
            style="position: absolute; bottom: 20px; left: 50%; transform: translateX(-50%); color: white; font-size: 18px; background: rgba(0,0,0,0.5); padding: 10px 20px; border-radius: 5px; display: none;">
        </div>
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

        currentImages = (Array.isArray(allImages) && allImages.length > 0) ? allImages : [imagePath];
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

    function showRepairDetails(repairId) {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'admin_get_repair_details.php?id=' + repairId, true);
        xhr.onreadystatechange = function () {
            if (xhr.readyState === 4 && xhr.status === 200) {
                document.getElementById('repairDetailContent').innerHTML = xhr.responseText;
                document.getElementById('repairDetailModal').style.display = 'block';
            }
        };
        xhr.send();
    }

    function closeRepairDetail() {
        document.getElementById('repairDetailModal').style.display = 'none';
    }

    function filterRepairTable() {
        var keyword = document.getElementById('repairSearch').value.toLowerCase().trim();
        var rows = document.querySelectorAll('.repair-row');
        var visibleCount = 0;

        rows.forEach(function (row) {
            var searchText = (row.getAttribute('data-search') || '').toLowerCase();
            var matched = keyword === '' || searchText.indexOf(keyword) !== -1;
            row.style.display = matched ? '' : 'none';
            if (matched) {
                visibleCount++;
            }
        });

        var emptyNode = document.getElementById('repairTableEmpty');
        if (emptyNode) {
            emptyNode.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    document.addEventListener('keydown', function (e) {
        if (document.getElementById('imageModal').style.display === 'block') {
            if (e.key === 'Escape') {
                closeImage();
            } else if (e.key === 'ArrowLeft') {
                if (currentImages.length > 1) changeImage(-1);
            } else if (e.key === 'ArrowRight') {
                if (currentImages.length > 1) changeImage(1);
            }
        } else if (document.getElementById('repairDetailModal').style.display === 'block') {
            if (e.key === 'Escape') {
                closeRepairDetail();
            }
        }
    });
</script>
