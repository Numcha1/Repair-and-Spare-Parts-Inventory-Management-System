<?php require_once __DIR__ . '/../../config/config.php'; ?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/navbar.php'; ?>

<div class="container">
<h2>Borrow History</h2>

<table>
<tr>
<th>Machine</th>
<th>Borrower</th>
<th>Borrow Date</th>
<th>Return Date</th>
<th>Status</th>
</tr>

<?php
$result = $conn->query("SELECT b.*, m.model, db.brand_name 
FROM borrow_logs b
JOIN stock_devices m ON b.machine_id=m.id
LEFT JOIN device_brands db ON m.brand_id = db.id");

while ($row = $result->fetch_assoc()) {
    $brand = !empty($row['brand_name']) ? $row['brand_name'] . ' ' : '';
    $machine_label = $brand . $row['model'];
    $borrow_date = htmlspecialchars(formatAppDate($row['borrow_date'] ?? ''), ENT_QUOTES, 'UTF-8');
    $return_date = htmlspecialchars(formatAppDate($row['return_date'] ?? ''), ENT_QUOTES, 'UTF-8');
    echo "<tr>
    <td>{$machine_label}</td>
    <td>{$row['borrower_name']}</td>
    <td>{$borrow_date}</td>
    <td>{$return_date}</td>
    <td>{$row['status']}</td>
    </tr>";
}
?>

</table>
</div>
