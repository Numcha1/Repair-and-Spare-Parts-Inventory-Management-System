<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/activity_log_helper.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

activityLogEnsureSchema($conn);

$logs = [];
$sql = "
    SELECT
        al.*,
        COALESCE(NULLIF(u.full_name, ''), NULLIF(u.username, ''), al.username, '-') AS actor_name
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    ORDER BY al.id DESC
    LIMIT 5000
";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
}
?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/admin_navbar.php'; ?>

<style>
    .log-status {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
    }

    .log-status-success {
        background: #dcfce7;
        color: #166534;
    }

    .log-status-failed {
        background: #fee2e2;
        color: #991b1b;
    }

    .log-status-other {
        background: #e5e7eb;
        color: #374151;
    }

    .log-detail {
        max-width: 360px;
        white-space: normal;
        word-break: break-word;
    }

    .log-detail pre {
        margin: 6px 0 0 0;
        font-size: 12px;
        white-space: pre-wrap;
        word-break: break-word;
    }
</style>

<div class="container" style="padding: 20px;">
    <h2>ประวัติการใช้งานระบบ (Activity Logs)</h2>
    <div class="card">
        <table id="activityLogsTable" class="display" style="width:100%;">
            <thead>
                <tr>
                    <th>เวลา</th>
                    <th>ผู้ใช้</th>
                    <th>บทบาท</th>
                    <th>การกระทำ</th>
                    <th>ประเภท</th>
                    <th>เลขอ้างอิง</th>
                    <th>สถานะ</th>
                    <th>รายละเอียด</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $row): ?>
                    <?php
                    $statusRaw = trim((string)($row['status'] ?? ''));
                    $statusClass = 'log-status-other';
                    if ($statusRaw === 'success') {
                        $statusClass = 'log-status-success';
                    } elseif ($statusRaw === 'failed') {
                        $statusClass = 'log-status-failed';
                    }

                    $detailRaw = trim((string)($row['detail_json'] ?? ''));
                    $detailPretty = '';
                    if ($detailRaw !== '') {
                        $decoded = json_decode($detailRaw, true);
                        if (is_array($decoded)) {
                            $detailPretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        } else {
                            $detailPretty = $detailRaw;
                        }
                    }
                    ?>
                    <tr>
                        <td><?= htmlspecialchars(formatAppDateTime($row['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['actor_name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['role'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['action'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['entity_type'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= intval($row['entity_id'] ?? 0) ?: '-' ?></td>
                        <td><span class="log-status <?= $statusClass ?>"><?= htmlspecialchars($statusRaw !== '' ? $statusRaw : '-', ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td class="log-detail">
                            <?php if ($detailPretty !== ''): ?>
                                <details>
                                    <summary>ดูรายละเอียด</summary>
                                    <pre><?= htmlspecialchars($detailPretty, ENT_QUOTES, 'UTF-8') ?></pre>
                                </details>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($row['ip_address'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
$(document).ready(function () {
    $('#activityLogsTable').DataTable({
        pageLength: 50,
        ordering: true,
        order: [[0, 'desc']],
        language: { url: (window.DATATABLES_LANG_TH_URL || 'assets/vendor/datatables/th.json') }
    });
});
</script>

