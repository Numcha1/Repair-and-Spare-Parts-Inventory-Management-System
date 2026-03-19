<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/date_helper.php';

// อนุญาตให้ทั้ง role 'stock' และ 'admin' ดูรายงานสต๊อกได้
if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'stock' && $_SESSION['role'] != 'admin')) {
    header("Location: admin_dashboard.php");
    exit();
}

$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$filter_brand_id = isset($_GET['brand_id']) ? (int) $_GET['brand_id'] : 0;

function ensureIndex(mysqli $conn, string $table, string $indexName, string $ddl): void
{
    $tableSafe = $conn->real_escape_string($table);
    $indexSafe = $conn->real_escape_string($indexName);

    $checkSql = "
        SELECT 1
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = '{$tableSafe}'
          AND index_name = '{$indexSafe}'
        LIMIT 1
    ";

    $checkResult = $conn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        // ไม่หยุดโปรแกรมหากไม่มีสิทธิ์ ALTER TABLE
        @$conn->query($ddl);
    }
}

function jsonResponse(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit();
}

function isValidDate(string $date): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
}

// ดัชนีสำคัญสำหรับข้อมูลจำนวนมาก
ensureIndex($conn, 'parts', 'idx_parts_brand_part', 'ALTER TABLE parts ADD INDEX idx_parts_brand_part (brand_id, part_name)');
ensureIndex($conn, 'part_transactions', 'idx_pt_created_at', 'ALTER TABLE part_transactions ADD INDEX idx_pt_created_at (created_at)');
ensureIndex($conn, 'part_transactions', 'idx_pt_part_created', 'ALTER TABLE part_transactions ADD INDEX idx_pt_part_created (part_id, created_at)');

$brands = [];
$brandsQuery = $conn->query('SELECT id, brand_name FROM device_brands ORDER BY brand_name ASC');
while ($brandsQuery && $row = $brandsQuery->fetch_assoc()) {
    $brands[] = [
        'id' => (int) ($row['id'] ?? 0),
        'brand_name' => (string) ($row['brand_name'] ?? '-'),
    ];
}

$ajaxMode = $_GET['ajax'] ?? '';
if ($ajaxMode === 'stock_summary') {
    $draw = (int) ($_GET['draw'] ?? 1);
    $start = max(0, (int) ($_GET['start'] ?? 0));
    $length = (int) ($_GET['length'] ?? 25);
    if ($length <= 0 || $length > 500) {
        $length = 25;
    }

    $brandId = isset($_GET['brand_id']) ? (int) $_GET['brand_id'] : 0;
    $searchValue = trim((string) ($_GET['search']['value'] ?? ''));

    $orderColumnMap = [
        0 => 't.part_name',
        1 => 't.codes',
        2 => 't.brand_name',
        3 => 't.total_qty',
        4 => 't.locations',
        5 => 't.total_qty',
    ];
    $orderColumnIndex = (int) ($_GET['order'][0]['column'] ?? 2);
    $orderColumn = $orderColumnMap[$orderColumnIndex] ?? 't.brand_name';
    $orderDir = strtolower((string) ($_GET['order'][0]['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';

    $subWhere = [];
    if ($brandId > 0) {
        $subWhere[] = "p.brand_id = {$brandId}";
    }
    $subWhereSql = count($subWhere) > 0 ? ('WHERE ' . implode(' AND ', $subWhere)) : '';

    $baseSubQuery = "
        SELECT
            p.part_name,
            GROUP_CONCAT(DISTINCT p.part_code ORDER BY p.part_code SEPARATOR ', ') AS codes,
            COALESCE(db.brand_name, 'ไม่ระบุแบรนด์') AS brand_name,
            SUM(p.quantity) AS total_qty,
            GROUP_CONCAT(DISTINCT p.location ORDER BY p.location SEPARATOR ', ') AS locations
        FROM parts p
        LEFT JOIN device_brands db ON p.brand_id = db.id
        {$subWhereSql}
        GROUP BY p.brand_id, db.brand_name, p.part_name
    ";

    $totalRes = $conn->query("SELECT COUNT(*) AS c FROM ({$baseSubQuery}) t");
    $recordsTotal = (int) (($totalRes && ($r = $totalRes->fetch_assoc())) ? ($r['c'] ?? 0) : 0);

    $searchWhereSql = '';
    if ($searchValue !== '') {
        $s = $conn->real_escape_string($searchValue);
        $searchWhereSql = "
            WHERE (
                t.part_name LIKE '%{$s}%'
                OR t.codes LIKE '%{$s}%'
                OR t.brand_name LIKE '%{$s}%'
                OR t.locations LIKE '%{$s}%'
                OR CAST(t.total_qty AS CHAR) LIKE '%{$s}%'
            )
        ";
    }

    $filteredRes = $conn->query("SELECT COUNT(*) AS c FROM ({$baseSubQuery}) t {$searchWhereSql}");
    $recordsFiltered = (int) (($filteredRes && ($rf = $filteredRes->fetch_assoc())) ? ($rf['c'] ?? 0) : 0);

    $dataQuery = "
        SELECT t.*
        FROM ({$baseSubQuery}) t
        {$searchWhereSql}
        ORDER BY {$orderColumn} {$orderDir}
        LIMIT {$start}, {$length}
    ";
    $dataRes = $conn->query($dataQuery);

    $data = [];
    while ($dataRes && $row = $dataRes->fetch_assoc()) {
        $qty = (int) ($row['total_qty'] ?? 0);
        if ($qty === 0) {
            $statusText = 'หมด';
            $statusClass = 'status-empty';
        } elseif ($qty <= 5) {
            $statusText = 'ใกล้หมด';
            $statusClass = 'status-low';
        } else {
            $statusText = 'ปกติ';
            $statusClass = 'status-normal';
        }

        $partName = htmlspecialchars((string) ($row['part_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
        $codes = htmlspecialchars((string) ($row['codes'] ?? '-'), ENT_QUOTES, 'UTF-8');
        $brandName = htmlspecialchars((string) ($row['brand_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
        $locations = htmlspecialchars((string) ($row['locations'] ?? '-'), ENT_QUOTES, 'UTF-8');

        $data[] = [
            $partName,
            $codes,
            $brandName,
            '<strong>' . $qty . '</strong>',
            $locations,
            "<span class='status-badge {$statusClass}'>{$statusText}</span>",
        ];
    }

    jsonResponse([
        'draw' => $draw,
        'recordsTotal' => $recordsTotal,
        'recordsFiltered' => $recordsFiltered,
        'data' => $data,
    ]);
}

if ($ajaxMode === 'transactions') {
    $draw = (int) ($_GET['draw'] ?? 1);
    $start = max(0, (int) ($_GET['start'] ?? 0));
    $length = (int) ($_GET['length'] ?? 25);
    if ($length <= 0 || $length > 500) {
        $length = 25;
    }

    $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
    $dateTo = trim((string) ($_GET['date_to'] ?? ''));
    $searchValue = trim((string) ($_GET['search']['value'] ?? ''));

    $orderColumnMap = [
        0 => 'pt.created_at',
        1 => 'p.part_name',
        2 => 'pt.transaction_type',
        3 => 'pt.quantity',
        4 => 'pt.note',
        5 => 'u.username',
    ];
    $orderColumnIndex = (int) ($_GET['order'][0]['column'] ?? 0);
    $orderColumn = $orderColumnMap[$orderColumnIndex] ?? 'pt.created_at';
    $orderDir = strtolower((string) ($_GET['order'][0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

    $where = [];
    if ($dateFrom !== '' && isValidDate($dateFrom)) {
        $safeDateFrom = $conn->real_escape_string($dateFrom);
        $where[] = "pt.created_at >= '{$safeDateFrom} 00:00:00'";
    }
    if ($dateTo !== '' && isValidDate($dateTo)) {
        $safeDateTo = $conn->real_escape_string($dateTo);
        $where[] = "pt.created_at <= '{$safeDateTo} 23:59:59'";
    }

    $baseFrom = "
        FROM part_transactions pt
        JOIN parts p ON pt.part_id = p.id
        LEFT JOIN device_brands db ON p.brand_id = db.id
        LEFT JOIN users u ON pt.created_by = u.id
    ";

    $baseWhereSql = count($where) > 0 ? ('WHERE ' . implode(' AND ', $where)) : '';

    $recordsTotalRes = $conn->query("SELECT COUNT(*) AS c {$baseFrom} {$baseWhereSql}");
    $recordsTotal = (int) (($recordsTotalRes && ($r = $recordsTotalRes->fetch_assoc())) ? ($r['c'] ?? 0) : 0);

    $searchWhereSql = '';
    if ($searchValue !== '') {
        $s = $conn->real_escape_string($searchValue);
        $searchWhereSql = "
            " . ($baseWhereSql === '' ? 'WHERE' : 'AND') . "
            (
                p.part_name LIKE '%{$s}%'
                OR db.brand_name LIKE '%{$s}%'
                OR pt.note LIKE '%{$s}%'
                OR u.username LIKE '%{$s}%'
                OR pt.transaction_type LIKE '%{$s}%'
                OR CAST(pt.quantity AS CHAR) LIKE '%{$s}%'
            )
        ";
    }

    $recordsFilteredRes = $conn->query("SELECT COUNT(*) AS c {$baseFrom} {$baseWhereSql} {$searchWhereSql}");
    $recordsFiltered = (int) (($recordsFilteredRes && ($rf = $recordsFilteredRes->fetch_assoc())) ? ($rf['c'] ?? 0) : 0);

    $dataSql = "
        SELECT
            pt.created_at,
            pt.transaction_type,
            pt.quantity,
            pt.note,
            p.part_name,
            db.brand_name,
            u.username
        {$baseFrom}
        {$baseWhereSql}
        {$searchWhereSql}
        ORDER BY {$orderColumn} {$orderDir}
        LIMIT {$start}, {$length}
    ";
    $dataRes = $conn->query($dataSql);

    $data = [];
    while ($dataRes && $row = $dataRes->fetch_assoc()) {
        $typeIn = (($row['transaction_type'] ?? '') === 'in');
        $typeClass = $typeIn ? 'tx-in' : 'tx-out';
        $typeText = $typeIn ? 'รับเข้า' : 'เบิกออก';

        $brandDisplay = !empty($row['brand_name']) ? $row['brand_name'] : 'ไม่ระบุแบรนด์';
        $partName = htmlspecialchars((string) ($row['part_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
        $brandDisplaySafe = htmlspecialchars((string) $brandDisplay, ENT_QUOTES, 'UTF-8');
        $username = htmlspecialchars((string) ($row['username'] ?? '-'), ENT_QUOTES, 'UTF-8');

        $rawNote = (string) ($row['note'] ?? '');
        $noteTrimmed = function_exists('mb_substr') ? mb_substr($rawNote, 0, 80, 'UTF-8') : substr($rawNote, 0, 80);
        $note = $rawNote !== '' ? htmlspecialchars($noteTrimmed, ENT_QUOTES, 'UTF-8') : '-';

        $createdAt = htmlspecialchars(formatAppDateTime($row['created_at'] ?? ''), ENT_QUOTES, 'UTF-8');

        $data[] = [
            $createdAt,
            $partName . ' <br><small>(' . $brandDisplaySafe . ')</small>',
            "<span class='status-badge {$typeClass}'>{$typeText}</span>",
            (int) ($row['quantity'] ?? 0),
            $note,
            $username,
        ];
    }

    jsonResponse([
        'draw' => $draw,
        'recordsTotal' => $recordsTotal,
        'recordsFiltered' => $recordsFiltered,
        'data' => $data,
    ]);
}
?>

<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/stock_navbar.php'; ?>

<style>
    .stock-reports-page .page-title {
        margin-bottom: 18px;
    }

    .stock-reports-page .card {
        overflow-x: auto;
        margin-bottom: 18px;
    }

    .stock-reports-page .card h3 {
        margin-top: 0;
        margin-bottom: 14px;
    }

    .stock-reports-page .datatable-summary,
    .stock-reports-page .datatable-transactions {
        width: 100% !important;
    }

    .stock-reports-page .col-location {
        white-space: nowrap;
        min-width: 84px;
    }

    .stock-reports-page .col-qty {
        white-space: nowrap;
        min-width: 110px;
    }

    .stock-reports-page .status-badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .stock-reports-page .status-normal { color: #166534; background: #dcfce7; }
    .stock-reports-page .status-low { color: #9a3412; background: #ffedd5; }
    .stock-reports-page .status-empty { color: #991b1b; background: #fee2e2; }
    .stock-reports-page .tx-in { color: #166534; background: #dcfce7; }
    .stock-reports-page .tx-out { color: #991b1b; background: #fee2e2; }

    .stock-reports-page .summary-filter-form,
    .stock-reports-page .filter-form {
        margin-bottom: 18px;
        display: flex;
        align-items: flex-end;
        flex-wrap: wrap;
        gap: 10px;
    }

    .stock-reports-page .summary-filter-form label,
    .stock-reports-page .filter-form label {
        font-weight: 600;
        font-size: 13px;
    }

    .stock-reports-page .filter-input,
    .stock-reports-page .filter-select {
        padding: 8px 10px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        font-size: 14px;
        min-width: 170px;
    }

    .stock-reports-page .filter-btn,
    .stock-reports-page .reset-btn {
        padding: 8px 14px;
        border: none;
        border-radius: 8px;
        color: #fff;
        font-weight: 600;
        cursor: pointer;
    }

    .stock-reports-page .filter-btn { background: #2563eb; }
    .stock-reports-page .reset-btn { background: #6b7280; }
</style>

<div class="container stock-reports-page">
    <h2 class="page-title">รายงานสต๊อก</h2>

    <div class="card">
        <h3>สต๊อกคงเหลือ - แยกตามแบรนด์</h3>

        <form id="summaryFilterForm" class="summary-filter-form">
            <label for="brand_id">แบรนด์</label>
            <select id="brand_id" name="brand_id" class="filter-select">
                <option value="0">ทุกแบรนด์</option>
                <?php foreach ($brands as $b): ?>
                    <option value="<?php echo (int) $b['id']; ?>" <?php echo ((int) $b['id'] === $filter_brand_id) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($b['brand_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <table id="summaryTable" class="datatable-summary display">
            <thead>
                <tr>
                    <th>ชื่ออะไหล่</th>
                    <th>รหัส</th>
                    <th>แบรนด์</th>
                    <th class="col-qty">จำนวนคงเหลือ</th>
                    <th class="col-location">ที่เก็บ</th>
                    <th>สถานะ</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>

    <div class="card">
        <h3>ประวัติการเบิก/รับอะไหล่</h3>
        <form method="GET" id="txFilterForm" class="filter-form">
            <label for="date_from">จากวันที่</label>
            <input id="date_from" type="date" name="date_from" value="<?php echo htmlspecialchars($filter_date_from, ENT_QUOTES, 'UTF-8'); ?>" class="filter-input">
            <label for="date_to">ถึงวันที่</label>
            <input id="date_to" type="date" name="date_to" value="<?php echo htmlspecialchars($filter_date_to, ENT_QUOTES, 'UTF-8'); ?>" class="filter-input">
            <button type="submit" class="filter-btn">กรอง</button>
            <button type="button" id="resetDateFilter" class="reset-btn">ล้างช่วงวันที่</button>
        </form>

        <table id="transactionsTable" class="datatable-transactions display">
            <thead>
                <tr>
                    <th>วันที่</th>
                    <th>อะไหล่ (แบรนด์)</th>
                    <th>ประเภท</th>
                    <th>จำนวน</th>
                    <th>หมายเหตุ</th>
                    <th>ผู้ทำรายการ</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<?php
if (isset($_SESSION['popup_message'])) {
    echo "<script>alert('" . $_SESSION['popup_message'] . "');</script>";
    unset($_SESSION['popup_message']);
    unset($_SESSION['popup_type']);
}
?>


<script>
    $(document).ready(function () {
        var summaryTable = $('#summaryTable').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            ordering: true,
            deferRender: true,
            ajax: {
                url: 'stock_reports.php',
                type: 'GET',
                data: function (d) {
                    d.ajax = 'stock_summary';
                    d.brand_id = $('#brand_id').val();
                }
            },
            language: {
                url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json')
            }
        });

        var txTable = $('#transactionsTable').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            ordering: true,
            order: [[0, 'desc']],
            deferRender: true,
            ajax: {
                url: 'stock_reports.php',
                type: 'GET',
                data: function (d) {
                    d.ajax = 'transactions';
                    d.date_from = $('#date_from').val();
                    d.date_to = $('#date_to').val();
                }
            },
            language: {
                url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json')
            }
        });

        $('#summaryFilterForm').on('change', '#brand_id', function () {
            summaryTable.ajax.reload();
        });

        $('#txFilterForm').on('submit', function (e) {
            e.preventDefault();
            txTable.ajax.reload();
        });

        $('#resetDateFilter').on('click', function () {
            $('#date_from').val('');
            $('#date_to').val('');
            txTable.ajax.reload();
        });
    });
</script>