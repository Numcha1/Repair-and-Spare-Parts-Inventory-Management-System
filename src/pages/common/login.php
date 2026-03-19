<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../components/popup.php';



if (isset($_POST['login'])) {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = md5((string)($_POST['password'] ?? ''));
    
    $result = $conn->query("SELECT * FROM users WHERE username='$username' AND password='$password'");
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();

        // map role เก่า (serve) ไปเป็น service ให้เข้ากับระบบใหม่
        $role = $user['role'];
        if ($role === 'serve') {
            $role = 'service';
        }
        
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $role;
        
        if ($role == 'admin') {
            header("Location: admin_dashboard.php");
        } elseif ($role == 'stock') {
            header("Location: stock_dashboard.php");
        } else {
            header("Location: service_dashboard.php");
        }
        exit();
    } else {
        $error = "ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Login</title>
    <?php require_once __DIR__ . '/../../components/head.php'; ?>
</head>
<body>
    <div class="container" style="max-width: 400px; margin-top: 100px;">
        <div class="card">
            <h2>เข้าสู่ระบบ</h2>
            <?php 
            if (isset($error)) {
                showPopup($error, 'error', false);
            }
            ?>
            <form method="POST">
                <input type="text" name="username" placeholder="ชื่อผู้ใช้" required style="width: 100%; padding: 10px; margin-bottom: 10px;"><br>
                <input type="password" name="password" placeholder="รหัสผ่าน" required style="width: 100%; padding: 10px; margin-bottom: 10px;"><br>
                <button type="submit" name="login" style="width: 100%;">เข้าสู่ระบบ</button>
            </form>
            <p style="margin-top: 20px; font-size: 12px; color: #666;">
                Admin: admin / admin123<br>
                Service: service / service123
            </p>
        </div>
    </div>
</body>
</html>
