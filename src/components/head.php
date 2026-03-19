<?php
include_once __DIR__ . '/../helpers/date_helper.php';

function find_css_path() {
    $script = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
    $dir = dirname($script);
    $docRoot = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\'));

    while (true) {
        $candidate_assets = $dir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'style.css';
        if (file_exists($candidate_assets)) {
            $webpath = str_replace('\\', '/', $dir);
            if ($docRoot !== '' && strpos($webpath, $docRoot) === 0) {
                $webpath = substr($webpath, strlen($docRoot));
            }
            $webpath = rtrim($webpath, '/');
            return ($webpath === '' ? '' : $webpath) . '/assets/css/style.css';
        }

        $candidate_legacy = $dir . DIRECTORY_SEPARATOR . 'style.css';
        if (file_exists($candidate_legacy)) {
            $webpath = str_replace('\\', '/', $dir);
            if ($docRoot !== '' && strpos($webpath, $docRoot) === 0) {
                $webpath = substr($webpath, strlen($docRoot));
            }
            return rtrim($webpath, '/') . '/style.css';
        }

        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }

    return '/assets/css/style.css';
}

function find_asset_path($relativePath) {
    $relativePath = ltrim(str_replace('\\', '/', (string)$relativePath), '/');
    $script = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
    $dir = dirname($script);
    $docRoot = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\'));

    while (true) {
        $candidate = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (file_exists($candidate)) {
            $webpath = str_replace('\\', '/', $dir);
            if ($docRoot !== '' && strpos($webpath, $docRoot) === 0) {
                $webpath = substr($webpath, strlen($docRoot));
            }
            $webpath = rtrim($webpath, '/');
            return ($webpath === '' ? '' : $webpath) . '/' . $relativePath;
        }

        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }

    return '/' . $relativePath;
}

$css_path = find_css_path();
$jquery_path = find_asset_path('assets/vendor/jquery/jquery-3.6.0.min.js');
$datatable_css_path = find_asset_path('assets/vendor/datatables/jquery.dataTables.min.css');
$datatable_js_path = find_asset_path('assets/vendor/datatables/jquery.dataTables.min.js');
$datatable_th_path = find_asset_path('assets/vendor/datatables/th.json');
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?php echo $css_path; ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($datatable_css_path, ENT_QUOTES, 'UTF-8'); ?>">
<script src="<?php echo htmlspecialchars($jquery_path, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars($datatable_js_path, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
window.DATATABLES_LANG_TH_URL = <?php echo json_encode($datatable_th_path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
</script>
