<?php
// admin_receive_device.php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';
require_once __DIR__ . '/../../components/head.php'; 
require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; 
?>

<?php
// แสดงแจ้งเตือน
if (isset($_SESSION['popup_message'])) {
    showPopup($_SESSION['popup_message'], $_SESSION['popup_type']);
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>

<div class="container">
    <h2>รับเครื่องลูกค้า</h2>
    
    <div class="card">
        <form action="adminReceviceDevice.php" method="POST" enctype="multipart/form-data">
            
            <label>ชื่อลูกค้า:</label>
            <input type="text" name="customer_name" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>แบรนด์:</label>
            <select name="brand" id="brand_select" onchange="toggleBrandInput()" style="width: 100%; padding: 8px; margin-bottom: 10px;">
                <?php
                echo "<option value=''>-- เลือกแบรนด์ --</option>";
                $bres = $conn->query("SELECT id, brand_name FROM device_brands ORDER BY brand_name");
                if ($bres) {
                    while ($b = $bres->fetch_assoc()) {
                        $safeName = htmlspecialchars($b['brand_name'], ENT_QUOTES);
                        echo "<option value='{$b['id']}' data-name='{$safeName}'>" . htmlspecialchars($b['brand_name']) . "</option>";
                    }
                }
                echo "<option value='other'>อื่นๆ (ระบุเอง)</option>";
                ?>
            </select>
            
            <div id="brand_custom" style="display: none; margin-bottom: 10px;">
                <label>ระบุแบรนด์:</label>
                <input type="text" name="brand_custom" id="brand_custom_input" placeholder="กรุณาระบุแบรนด์" style="width: 100%; padding: 8px;">
            </div>
            
            <label>รุ่น:</label>
            <input type="text" name="model" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>Serial Number:</label>
            <input type="text" name="serial_number" id="serial_number" required inputmode="numeric" placeholder="กรอก Serial Number" style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>รายละเอียดปัญหา:</label>
            <textarea name="issue_description" rows="4" style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>
            
            <label>รูปภาพเครื่อง (สามารถเลือกหลายรูป):</label>
            <input type="file" name="device_images[]" id="device_images" accept="image/jpeg,image/jpg,image/png,image/gif" multiple style="width: 100%; padding: 8px; margin-bottom: 10px;">
            <small style="color: #666;">รองรับไฟล์ JPG, PNG, GIF (สามารถเลือกหลายไฟล์ได้) - คลิกที่รูปเพื่อลบ</small>
            <div id="imagePreview" style="margin-top: 10px; display: flex; flex-wrap: wrap; gap: 10px;"></div>
            <input type="hidden" id="selectedFiles" name="selectedFiles">
            <br>
            
            <label>วันที่รับ:</label>
            <input type="date" name="received_date" value="<?php echo date('Y-m-d'); ?>" required style="width: 100%; padding: 8px; margin-bottom: 10px;"><br>
            
            <label>หมายเหตุ (Admin):</label>
            <textarea name="admin_note" rows="3" style="width: 100%; padding: 8px; margin-bottom: 10px;"></textarea><br>
            
            <button type="submit">บันทึก</button>
        </form>
    </div>
</div>

<script>
function toggleBrandInput() {
    var select = document.getElementById('brand_select');
    var customDiv = document.getElementById('brand_custom');
    var customInput = document.getElementById('brand_custom_input');
    
    if (select.value === 'other') {
        customDiv.style.display = 'block';
        customInput.required = true;
    } else {
        customDiv.style.display = 'none';
        customInput.required = false;
        customInput.value = '';
    }

    // อัปเดตกติกา Serial Number ตามแบรนด์ที่เลือก
    updateSerialRules();
}

function updateSerialRules() {
    var select = document.getElementById('brand_select');
    var serialInput = document.getElementById('serial_number');
    if (!select || !serialInput) return;

    var selectedVal = select.value;
    var brand = '';
    if (selectedVal !== '' && !isNaN(selectedVal)) {
        var opt = select.options[select.selectedIndex];
        brand = (opt && opt.dataset && opt.dataset.name) ? opt.dataset.name.toLowerCase() : opt.text.toLowerCase();
    } else {
        brand = selectedVal.toLowerCase();
    }

    // เคลียร์ค่าเดิมก่อน
    serialInput.removeAttribute('pattern');
    serialInput.removeAttribute('minlength');
    serialInput.removeAttribute('maxlength');

    if (brand === 'inno') {
        // INNO: ตัวเลข 11 หลัก
        serialInput.setAttribute('pattern', '\\d{11}');
        serialInput.setAttribute('minlength', '11');
        serialInput.setAttribute('maxlength', '11');
        serialInput.setAttribute('placeholder', 'INNO: ตัวเลข 11 หลัก');
        serialInput.setAttribute('inputmode', 'numeric');
    } else if (brand === 'tumtec') {
        // Tumtec: ตัวเลข 12 หลัก
        serialInput.setAttribute('pattern', '\\d{12}');
        serialInput.setAttribute('minlength', '12');
        serialInput.setAttribute('maxlength', '12');
        serialInput.setAttribute('placeholder', 'Tumtec: ตัวเลข 12 หลัก');
        serialInput.setAttribute('inputmode', 'numeric');
    } else {
        // แบรนด์อื่น: กรอกอะไรก็ได้ ความยาวเท่าไรก็ได้
        serialInput.setAttribute('placeholder', 'แบรนด์อื่น: กรอก Serial Number ได้อิสระ');
        serialInput.removeAttribute('inputmode');
    }
}

// เรียกใช้ตอนโหลดหน้า เพื่อเซ็ตค่าตามค่าเริ่มต้นของ select
document.addEventListener('DOMContentLoaded', function() {
    updateSerialRules();
});

// เก็บรายการไฟล์ที่เลือกไว้ (แต่ละ element มี file และ previewUrl)
var selectedFiles = [];

// แสดงตัวอย่างรูปภาพก่อนอัปโหลด
document.getElementById('device_images').addEventListener('change', function(e) {
    // เพิ่มไฟล์ใหม่เข้าไปในรายการ (ไม่แทนที่)
    if (this.files.length > 0) {
        for (var i = 0; i < this.files.length; i++) {
            var file = this.files[i];
            if (file.type.startsWith('image/')) {
                // ตรวจสอบว่าไฟล์นี้มีอยู่แล้วหรือไม่ (ใช้ชื่อและขนาดเป็นตัวตรวจสอบ)
                var isDuplicate = selectedFiles.some(function(item) {
                    return item.file.name === file.name && item.file.size === file.size;
                });
                
                if (!isDuplicate) {
                    // อ่านไฟล์เพื่อแสดง preview
                    var reader = new FileReader();
                    reader.onload = (function(file) {
                        return function(e) {
                            var previewUrl = e.target.result;
                            var fileItem = {
                                file: file,
                                previewUrl: previewUrl,
                                index: selectedFiles.length
                            };
                            selectedFiles.push(fileItem);
                            addImagePreview(fileItem);
                        };
                    })(file);
                    reader.readAsDataURL(file);
                }
            }
        }
    }
    
    // รีเซ็ต input file เพื่อให้สามารถเลือกไฟล์เดิมได้อีกครั้ง
    this.value = '';
    updateFileInput();
});

function addImagePreview(fileItem) {
    var preview = document.getElementById('imagePreview');
    
    var container = document.createElement('div');
    container.style.position = 'relative';
    container.style.display = 'inline-block';
    container.style.margin = '5px';
    container.id = 'preview_' + fileItem.index;
    container.dataset.index = fileItem.index;
    
    var img = document.createElement('img');
    img.src = fileItem.previewUrl;
    img.style.width = '150px';
    img.style.height = '150px';
    img.style.objectFit = 'cover';
    img.style.borderRadius = '8px';
    img.style.border = '2px solid #ddd';
    img.style.display = 'block';
    
    var removeBtn = document.createElement('button');
    removeBtn.innerHTML = '×';
    removeBtn.type = 'button';
    removeBtn.style.position = 'absolute';
    removeBtn.style.top = '5px';
    removeBtn.style.right = '5px';
    removeBtn.style.background = 'red';
    removeBtn.style.color = 'white';
    removeBtn.style.border = 'none';
    removeBtn.style.borderRadius = '50%';
    removeBtn.style.width = '30px';
    removeBtn.style.height = '30px';
    removeBtn.style.cursor = 'pointer';
    removeBtn.style.fontSize = '20px';
    removeBtn.style.fontWeight = 'bold';
    removeBtn.style.lineHeight = '1';
    removeBtn.style.boxShadow = '0 2px 5px rgba(0,0,0,0.3)';
    removeBtn.onclick = (function(item) {
        return function() {
            removeImage(item.index);
        };
    })(fileItem);
    
    container.appendChild(img);
    container.appendChild(removeBtn);
    preview.appendChild(container);
}

function removeImage(index) {
    // หา index ที่แท้จริงใน array
    var actualIndex = -1;
    for (var i = 0; i < selectedFiles.length; i++) {
        if (selectedFiles[i].index === index) {
            actualIndex = i;
            break;
        }
    }
    
    if (actualIndex !== -1) {
        // ลบไฟล์ออกจาก array
        selectedFiles.splice(actualIndex, 1);
        
        // ลบ preview element
        var previewElement = document.getElementById('preview_' + index);
        if (previewElement) {
            previewElement.remove();
        }
        
        // อัปเดต preview ทั้งหมด (reindex)
        refreshPreviews();
        updateFileInput();
    }
}

function refreshPreviews() {
    var preview = document.getElementById('imagePreview');
    preview.innerHTML = '';
    
    // Reindex และแสดง preview ใหม่
    selectedFiles.forEach(function(item, newIndex) {
        item.index = newIndex;
        addImagePreview(item);
    });
}

function updateFileInput() {
    // สร้าง DataTransfer object เพื่ออัปเดต file input
    var dataTransfer = new DataTransfer();
    
    selectedFiles.forEach(function(item) {
        dataTransfer.items.add(item.file);
    });
    
    var fileInput = document.getElementById('device_images');
    fileInput.files = dataTransfer.files;
}

// จัดการการส่งฟอร์ม
document.querySelector('form').addEventListener('submit', function(e) {
    // อัปเดต file input ก่อนส่งฟอร์ม
    updateFileInput();
    
    // จัดการแบรนด์ที่ระบุเอง
    var select = document.getElementById('brand_select');
    if (select.value === 'other') {
        var customInput = document.getElementById('brand_custom_input');
        if (customInput.value.trim() === '') {
            e.preventDefault();
            showPopupJS('กรุณาระบุแบรนด์', 'warning', false);
            return false;
        }
        // สร้าง hidden input เพื่อส่งค่าแบรนด์ที่ระบุเอง
        var hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'brand';
        hiddenInput.value = customInput.value.trim();
        this.appendChild(hiddenInput);
        // ปิดการส่งค่า select
        select.disabled = true;
    }
});
</script>
