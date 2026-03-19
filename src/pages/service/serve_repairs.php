<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';


if (isset($_POST['update_status'])) {
    $repair_id = $_POST['repair_id'];
    $new_status = $_POST['repair_status'];
    $serve_note = $_POST['service_note'] ?? '';
    $serve_id = $_SESSION['user_id'];
    
    $update_query = "UPDATE repairs SET repair_status='$new_status', service_note='$serve_note', service_id='$serve_id'";
    
    if ($new_status == 'completed') {
        $update_query .= ", completed_date=CURDATE()";
        $conn->query("UPDATE customer_devices SET status='repaired' WHERE id=(SELECT customer_device_id FROM repairs WHERE id='$repair_id')");
    }
    
    $update_query .= " WHERE id='$repair_id'";
    $conn->query($update_query);
    
    $_SESSION['popup_message'] = 'อัปเดตสถานะเรียบร้อยแล้ว';
    $_SESSION['popup_type'] = 'success';
    header("Location: serve_repairs.php");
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
    <h2>งานซ่อม</h2>
    
    <div class="card">
        <table>
            <tr>
                <th>รูปภาพ</th>
                <th>ลูกค้า</th>
                <th>แบรนด์</th>
                <th>รุ่น</th>
                <th>Serial</th>
                <th>ปัญหา</th>
                <th>วันที่ส่งมา</th>
                <th>สถานะ</th>
                <th>จัดการ</th>
            </tr>
            <?php
            $result = $conn->query("SELECT r.*, cd.id as device_id, cd.customer_name, cd.brand, cd.model, cd.serial_number, cd.issue_description
            FROM repairs r
            JOIN customer_devices cd ON r.customer_device_id = cd.id
            ORDER BY r.sent_date DESC");
            
            while ($row = $result->fetch_assoc()) {
                $serve_note_value = htmlspecialchars($row['service_note'] ?? '');
                $status_color = '';
                switch($row['repair_status']) {
                    case 'pending': $status_color = 'orange'; break;
                    case 'in_progress': $status_color = 'blue'; break;
                    case 'waiting_parts': $status_color = 'red'; break;
                    case 'completed': $status_color = 'green'; break;
                }
                
                // ดึงรูปภาพทั้งหมดของเครื่องนี้
                $images_result = $conn->query("SELECT * FROM device_images WHERE device_id='{$row['device_id']}' ORDER BY upload_order ASC");
                $images = [];
                while ($img = $images_result->fetch_assoc()) {
                    $images[] = $img;
                }
                
                $image_html = '';
                if (count($images) > 0) {
                    $image_paths = array_map(function($img) { return $img['image_path']; }, array_filter($images, function($img) { return file_exists($img['image_path']); }));
                    $image_paths_json = json_encode($image_paths);
                    
                    $image_html = '<div style="display: flex; gap: 5px; flex-wrap: wrap;">';
                    foreach ($images as $img) {
                        if (file_exists($img['image_path'])) {
                            $image_html .= "<img src='{$img['image_path']}' alt='Device Image' 
                                style='max-width: 60px; max-height: 60px; cursor: pointer; border-radius: 4px; border: 2px solid #ddd;' 
                                onclick='showImage(\"{$img['image_path']}\", {$image_paths_json})'>";
                        }
                    }
                    $image_html .= '</div>';
                    if (count($images) > 1) {
                        $image_html .= '<small style="color: #666; display: block; margin-top: 3px;">(' . count($images) . ' รูป)</small>';
                    }
                } else {
                    $image_html = "<span style='color: #999; font-size: 12px;'>ไม่มีรูป</span>";
                }
                
                echo "<tr>
                    <td>{$image_html}</td>
                    <td>{$row['customer_name']}</td>
                    <td>{$row['brand']}</td>
                    <td>{$row['model']}</td>
                    <td>{$row['serial_number']}</td>
                    <td>" . substr($row['issue_description'], 0, 50) . "...</td>
                    <td>{$row['sent_date']}</td>
                    <td style='color: $status_color;'>{$row['repair_status']}</td>
                    <td>
                        <form method='POST' style='display: inline-block;'>
                            <input type='hidden' name='repair_id' value='{$row['id']}'>
                            <select name='repair_status' required style='padding: 5px; margin-bottom: 5px;'>
                                <option value='pending'" . ($row['repair_status']=='pending'?' selected':'') . ">รอซ่อม</option>
                                <option value='in_progress'" . ($row['repair_status']=='in_progress'?' selected':'') . ">กำลังซ่อม</option>
                                <option value='waiting_parts'" . ($row['repair_status']=='waiting_parts'?' selected':'') . ">รออะไหล่</option>
                                <option value='completed'" . ($row['repair_status']=='completed'?' selected':'') . ">ซ่อมเสร็จ</option>
                            </select><br>
                            <textarea name='service_note' placeholder='หมายเหตุ' rows='2' style='width: 200px; padding: 5px; margin-bottom: 5px;'>{$serve_note_value}</textarea><br>
                            <button type='submit' name='update_status'>อัปเดต</button>
                        </form>
                    </td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>

<!-- Modal สำหรับแสดงรูปภาพขนาดใหญ่ -->
<div id="imageModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.9);">
    <span onclick="closeImage()" style="position: absolute; top: 20px; right: 35px; color: #f1f1f1; font-size: 40px; font-weight: bold; cursor: pointer; z-index: 1001;">&times;</span>
    <div id="modalContent" style="margin: auto; display: flex; align-items: center; justify-content: center; height: 100%; position: relative;">
        <img id="modalImage" style="max-width: 90%; max-height: 90%; border-radius: 8px;">
        <button id="prevBtn" onclick="changeImage(-1)" style="position: absolute; left: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.3); border: none; color: white; font-size: 30px; padding: 15px 20px; cursor: pointer; border-radius: 5px; display: none;">&#10094;</button>
        <button id="nextBtn" onclick="changeImage(1)" style="position: absolute; right: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.3); border: none; color: white; font-size: 30px; padding: 15px 20px; cursor: pointer; border-radius: 5px; display: none;">&#10095;</button>
        <div id="imageCounter" style="position: absolute; bottom: 20px; left: 50%; transform: translateX(-50%); color: white; font-size: 18px; background: rgba(0,0,0,0.5); padding: 10px 20px; border-radius: 5px; display: none;"></div>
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
</script>
