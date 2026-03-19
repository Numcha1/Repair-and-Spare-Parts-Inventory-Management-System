<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';


?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายการเครื่องลูกค้า</title>
    <?php require_once __DIR__ . '/../../components/head.php'; ?>
   
</head>
<body>

<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<div class="page-wrapper">
    <div class="page-title">รายการเครื่องลูกค้า</div>

    <div class="table-card">
        <table class="device-table">
            <thead>
                <tr>
                    <th class="col-image">รูปภาพ</th>
                    <th class="col-customer">ลูกค้า</th>
                    <th class="col-brand">แบรนด์</th>
                    <th class="col-model">รุ่น</th>
                    <th class="col-serial">Serial</th>
                    <th class="col-issue">ปัญหา</th>
                    <th class="col-date">วันที่รับ</th>
                    <th class="col-status">สถานะ</th>
                    <th class="col-note">หมายเหตุ</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $result = $conn->query("SELECT * FROM customer_devices ORDER BY received_date DESC");

                if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {

                        $status_class = '';
                        $status_text = $row['status'];

                        switch ($row['status']) {
                            case 'received':
                                $status_class = 'status-received';
                                $status_text = 'รับเครื่อง';
                                break;
                            case 'sent_to_serve':
                                $status_class = 'status-sent_to_serve';
                                $status_text = 'ส่งไป Service';
                                break;
                            case 'repaired':
                                $status_class = 'status-repaired';
                                $status_text = 'ซ่อมเสร็จ';
                                break;
                            case 'returned':
                                $status_class = 'status-returned';
                                $status_text = 'คืนลูกค้าแล้ว';
                                break;
                            default:
                                $status_class = 'status-returned';
                                break;
                        }

                        $device_id = (int)$row['id'];
                        $images_result = $conn->query("SELECT * FROM device_images WHERE device_id = $device_id ORDER BY upload_order ASC");

                        $images = [];
                        if ($images_result) {
                            while ($img = $images_result->fetch_assoc()) {
                                $images[] = $img;
                            }
                        }

                        $valid_image_paths = [];
                        foreach ($images as $img) {
                            if (!empty($img['image_path']) && file_exists($img['image_path'])) {
                                $valid_image_paths[] = $img['image_path'];
                            }
                        }

                        $image_html = '';
                        if (count($valid_image_paths) > 0) {
                            $image_paths_json = htmlspecialchars(json_encode($valid_image_paths), ENT_QUOTES, 'UTF-8');

                            $image_html .= '<div class="image-group">';
                            foreach ($valid_image_paths as $img_path) {
                                $safe_img = htmlspecialchars($img_path, ENT_QUOTES, 'UTF-8');
                                $image_html .= "
                                    <img 
                                        src='{$safe_img}' 
                                        alt='Device Image'
                                        class='device-thumb'
                                        onclick='showImage(\"{$safe_img}\", {$image_paths_json})'
                                    >
                                ";
                            }
                            $image_html .= '</div>';

                            if (count($valid_image_paths) > 1) {
                                $image_html .= '<span class="image-count">(' . count($valid_image_paths) . ' รูป)</span>';
                            }
                        } else {
                            $image_html = "<span class='no-image'>ไม่มีรูป</span>";
                        }

                        $customer_name = htmlspecialchars($row['customer_name'] ?? '-');
                        $brand_raw = $row['brand'] ?? '';
                        $brand = htmlspecialchars($brand_raw ?: '-');
                        if (is_numeric($brand_raw)) {
                            $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($brand_raw));
                            if ($bq && $brow = $bq->fetch_assoc()) {
                                $brand = htmlspecialchars($brow['brand_name']);
                            }
                        }
                        $model = htmlspecialchars($row['model'] ?? '-');
                        $serial_number = htmlspecialchars($row['serial_number'] ?? '-');
                        $issue_description = htmlspecialchars($row['issue_description'] ?? '-');
                        $received_date = htmlspecialchars($row['received_date'] ?? '-');
                        $admin_note = !empty($row['admin_note']) ? htmlspecialchars($row['admin_note']) : '-';

                        echo "
                        <tr>
                            <td class='col-image'>{$image_html}</td>
                            <td class='col-customer text-wrap'>{$customer_name}</td>
                            <td class='col-brand text-wrap'>{$brand}</td>
                            <td class='col-model text-wrap'>{$model}</td>
                            <td class='col-serial serial-text'>{$serial_number}</td>
                            <td class='col-issue text-wrap'>{$issue_description}</td>
                            <td class='col-date'>{$received_date}</td>
                            <td class='col-status'>
                                <span class='status-badge {$status_class}'>{$status_text}</span>
                            </td>
                            <td class='col-note text-wrap'>{$admin_note}</td>
                        </tr>
                        ";
                    }
                } else {
                    echo "
                    <tr>
                        <td colspan='9' style='text-align:center; padding:30px; color:#777;'>
                            ยังไม่มีข้อมูลเครื่องลูกค้า
                        </td>
                    </tr>
                    ";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal แสดงรูป -->
<div id="imageModal">
    <span class="modal-close" onclick="closeImage()">&times;</span>
    <div id="modalContent">
        <img id="modalImage" src="" alt="Large Image">
        <button id="prevBtn" class="modal-nav" onclick="changeImage(-1)" style="display:none;">&#10094;</button>
        <button id="nextBtn" class="modal-nav" onclick="changeImage(1)" style="display:none;">&#10095;</button>
        <div id="imageCounter" style="display:none;"></div>
    </div>
</div>

<script>
    let currentImages = [];
    let currentImageIndex = 0;

    function showImage(imagePath, allImages) {
        const modal = document.getElementById('imageModal');
        const modalImg = document.getElementById('modalImage');
        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        const counter = document.getElementById('imageCounter');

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

    window.onclick = function(event) {
        const modal = document.getElementById('imageModal');
        if (event.target === modal) {
            closeImage();
        }
    }

    document.addEventListener('keydown', function(e) {
        const modal = document.getElementById('imageModal');

        if (modal.style.display === 'block') {
            if (e.key === 'Escape') {
                closeImage();
            } else if (e.key === 'ArrowLeft' && currentImages.length > 1) {
                changeImage(-1);
            } else if (e.key === 'ArrowRight' && currentImages.length > 1) {
                changeImage(1);
            }
        }
    });
</script>

</body>
</html> 