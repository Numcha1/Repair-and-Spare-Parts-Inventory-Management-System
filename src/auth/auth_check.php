<?php
if (!function_exists('appSessionCookiePath')) {
    function appSessionCookiePath()
    {
        $projectRoot = realpath(dirname(__DIR__, 2));
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

        if (!$projectRoot || !$docRoot) {
            return '/';
        }

        $projectRoot = str_replace('\\', '/', $projectRoot);
        $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');

        if (strpos($projectRoot, $docRoot) !== 0) {
            return '/';
        }

        $relative = trim(substr($projectRoot, strlen($docRoot)), '/');
        return $relative === '' ? '/' : '/' . $relative . '/';
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isSecure = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_name('FUSION_STOCK_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => appSessionCookiePath(),
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// If the client has a stale session cookie, clear it and route to login.
if (isset($_COOKIE[session_name()]) && empty($_SESSION)) {
    $cookieParams = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 3600,
        $cookieParams['path'] ?? '/',
        $cookieParams['domain'] ?? '',
        !empty($cookieParams['secure']),
        !empty($cookieParams['httponly'])
    );

    $script = basename($_SERVER['PHP_SELF'] ?? '');
    if (!in_array($script, ['login.php', 'logout.php'], true)) {
        header('Location: login.php');
        exit();
    }
}

function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['role']);
}

function require_login() {
    if (!is_logged_in()) {
        $return = urlencode($_SERVER['REQUEST_URI'] ?? '/');
        header("Location: login.php?return={$return}");
        exit();
    }
}

function redirect_by_role() {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit();
    }
    $role = $_SESSION['role'] ?? '';
    switch ($role) {
        case 'admin':
            header('Location: admin_dashboard.php');
            break;
        case 'stock':
            header('Location: stock_dashboard.php');
            break;
        case 'service':
            header('Location: service_dashboard.php');
            break;
        default:
            header('Location: login.php');
            break;
    }
    exit();
}

// set convenience vars when logged in
if (is_logged_in()) {
    $current_user_id = $_SESSION['user_id'];
    $current_username = $_SESSION['username'] ?? null;
    $current_role = $_SESSION['role'] ?? null;

    // If a logged-in user lands on login or index, forward them to their dashboard
    $script = basename($_SERVER['PHP_SELF'] ?? '');
    if (in_array($script, ['login.php', 'index.php'])) {
        redirect_by_role();
    }
}
?>
