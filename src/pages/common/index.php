<?php
require_once __DIR__ . '/../../auth/auth_check.php';

if (is_logged_in()) {
    redirect_by_role();
}

header("Location: login.php");
exit();
?>
