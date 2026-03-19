<?php
// ฟังก์ชันสำหรับแสดง PopUp
function showPopup($message, $type = 'success', $autoClose = true, $duration = 3000) {
    $icon = '';
    $title = '';
    $bgColor = '';
    
    switch($type) {
        case 'success':
            $icon = '✓';
            $title = 'สำเร็จ';
            $bgColor = '#4CAF50';
            break;
        case 'error':
            $icon = '✕';
            $title = 'เกิดข้อผิดพลาด';
            $bgColor = '#f44336';
            break;
        case 'warning':
            $icon = '⚠';
            $title = 'คำเตือน';
            $bgColor = '#ff9800';
            break;
        case 'info':
            $icon = 'ℹ';
            $title = 'ข้อมูล';
            $bgColor = '#2196F3';
            break;
    }
    
    $autoCloseScript = $autoClose ? "setTimeout(function() { closePopup(); }, $duration);" : '';
    
    echo "
    <div id='popupOverlay' style='
        display: block;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        z-index: 10000;
        animation: fadeIn 0.3s ease;
    ' onclick='closePopup()'>
        <div id='popupContent' style='
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            max-width: 400px;
            width: 90%;
            text-align: center;
            animation: slideDown 0.3s ease;
        ' onclick='event.stopPropagation()'>
            <div style='
                width: 60px;
                height: 60px;
                border-radius: 50%;
                background-color: $bgColor;
                color: white;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 30px;
                margin: 0 auto 20px;
                font-weight: bold;
            '>$icon</div>
            <h3 style='margin: 0 0 15px; color: #333; font-size: 20px;'>$title</h3>
            <p style='margin: 0 0 25px; color: #666; font-size: 16px; line-height: 1.5;'>$message</p>
            <button onclick='closePopup()' style='
                background-color: $bgColor;
                color: white;
                border: none;
                padding: 10px 30px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                font-weight: bold;
            '>ตกลง</button>
        </div>
    </div>
    <style>
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes slideDown {
            from {
                transform: translate(-50%, -60%);
                opacity: 0;
            }
            to {
                transform: translate(-50%, -50%);
                opacity: 1;
            }
        }
    </style>
    <script>
        function closePopup() {
            var overlay = document.getElementById('popupOverlay');
            if (overlay) {
                overlay.style.animation = 'fadeOut 0.3s ease';
                overlay.style.opacity = '0';
                setTimeout(function() {
                    overlay.remove();
                }, 300);
            }
        }
        $autoCloseScript
    </script>
    ";
}

// ฟังก์ชันสำหรับแสดง PopUp แบบยืนยัน
function showConfirmPopup($message, $onConfirm, $onCancel = null) {
    echo "
    <div id='confirmPopupOverlay' style='
        display: block;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        z-index: 10000;
        animation: fadeIn 0.3s ease;
    ' onclick='closeConfirmPopup()'>
        <div id='confirmPopupContent' style='
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            max-width: 400px;
            width: 90%;
            text-align: center;
            animation: slideDown 0.3s ease;
        ' onclick='event.stopPropagation()'>
            <div style='
                width: 60px;
                height: 60px;
                border-radius: 50%;
                background-color: #ff9800;
                color: white;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 30px;
                margin: 0 auto 20px;
                font-weight: bold;
            '>?</div>
            <h3 style='margin: 0 0 15px; color: #333; font-size: 20px;'>ยืนยันการดำเนินการ</h3>
            <p style='margin: 0 0 25px; color: #666; font-size: 16px; line-height: 1.5;'>$message</p>
            <div style='display: flex; gap: 10px; justify-content: center;'>
                <button onclick='closeConfirmPopup(); $onConfirm' style='
                    background-color: #4CAF50;
                    color: white;
                    border: none;
                    padding: 10px 30px;
                    border-radius: 5px;
                    cursor: pointer;
                    font-size: 16px;
                    font-weight: bold;
                '>ยืนยัน</button>
                <button onclick='closeConfirmPopup(); " . ($onCancel ?: '') . "' style='
                    background-color: #999;
                    color: white;
                    border: none;
                    padding: 10px 30px;
                    border-radius: 5px;
                    cursor: pointer;
                    font-size: 16px;
                    font-weight: bold;
                '>ยกเลิก</button>
            </div>
        </div>
    </div>
    <script>
        function closeConfirmPopup() {
            var overlay = document.getElementById('confirmPopupOverlay');
            if (overlay) {
                overlay.style.animation = 'fadeOut 0.3s ease';
                overlay.style.opacity = '0';
                setTimeout(function() {
                    overlay.remove();
                }, 300);
            }
        }
    </script>
    ";
}
?>

<style>
@keyframes fadeOut {
    from { opacity: 1; }
    to { opacity: 0; }
}
</style>

<script>
// ฟังก์ชัน JavaScript สำหรับแสดง PopUp (ใช้ใน client-side)
function showPopupJS(message, type = 'success', autoClose = true, duration = 3000) {
    var icon = '';
    var title = '';
    var bgColor = '';
    
    switch(type) {
        case 'success':
            icon = '✓';
            title = 'สำเร็จ';
            bgColor = '#4CAF50';
            break;
        case 'error':
            icon = '✕';
            title = 'เกิดข้อผิดพลาด';
            bgColor = '#f44336';
            break;
        case 'warning':
            icon = '⚠';
            title = 'คำเตือน';
            bgColor = '#ff9800';
            break;
        case 'info':
            icon = 'ℹ';
            title = 'ข้อมูล';
            bgColor = '#2196F3';
            break;
    }
    
    var overlay = document.createElement('div');
    overlay.id = 'popupOverlay';
    overlay.style.cssText = 'display: block; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.5); z-index: 10000; animation: fadeIn 0.3s ease;';
    overlay.onclick = function() { closePopupJS(); };
    
    var content = document.createElement('div');
    content.id = 'popupContent';
    content.style.cssText = 'position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.3); max-width: 400px; width: 90%; text-align: center; animation: slideDown 0.3s ease;';
    content.onclick = function(e) { e.stopPropagation(); };
    
    var iconDiv = document.createElement('div');
    iconDiv.style.cssText = 'width: 60px; height: 60px; border-radius: 50%; background-color: ' + bgColor + '; color: white; display: flex; align-items: center; justify-content: center; font-size: 30px; margin: 0 auto 20px; font-weight: bold;';
    iconDiv.textContent = icon;
    
    var titleH3 = document.createElement('h3');
    titleH3.style.cssText = 'margin: 0 0 15px; color: #333; font-size: 20px;';
    titleH3.textContent = title;
    
    var messageP = document.createElement('p');
    messageP.style.cssText = 'margin: 0 0 25px; color: #666; font-size: 16px; line-height: 1.5;';
    messageP.textContent = message;
    
    var button = document.createElement('button');
    button.textContent = 'ตกลง';
    button.style.cssText = 'background-color: ' + bgColor + '; color: white; border: none; padding: 10px 30px; border-radius: 5px; cursor: pointer; font-size: 16px; font-weight: bold;';
    button.onclick = function() { closePopupJS(); };
    
    content.appendChild(iconDiv);
    content.appendChild(titleH3);
    content.appendChild(messageP);
    content.appendChild(button);
    overlay.appendChild(content);
    document.body.appendChild(overlay);
    
    if (autoClose) {
        setTimeout(function() { closePopupJS(); }, duration);
    }
}

function closePopupJS() {
    var overlay = document.getElementById('popupOverlay');
    if (overlay) {
        overlay.style.animation = 'fadeOut 0.3s ease';
        overlay.style.opacity = '0';
        setTimeout(function() {
            overlay.remove();
        }, 300);
    }
}
</script>
