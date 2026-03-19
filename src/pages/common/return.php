<?php require_once __DIR__ . '/../../config/config.php'; ?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/navbar.php'; ?>

<div class="container">
<h2>Return Machine</h2>

<?php
$result = $conn->query("SELECT b.id as borrow_id, m.model, m.serial_number 
FROM borrow_logs b
JOIN stock_devices m ON b.machine_id=m.id
WHERE b.status='borrowing'");

echo "<table>
<tr><th>Model</th><th>Serial</th><th>Action</th></tr>";

while ($row = $result->fetch_assoc()) {
    echo "<tr>
    <td>{$row['model']}</td>
    <td>{$row['serial_number']}</td>
    <td>
    <a href='return.php?return_id={$row['borrow_id']}'>Return</a>
    </td>
    </tr>";
}

echo "</table>";

if (isset($_GET['return_id'])) {
    $id = $_GET['return_id'];

    $conn->query("UPDATE borrow_logs SET status='returned', return_date=CURDATE() WHERE id='$id'");

    $machine = $conn->query("SELECT machine_id FROM borrow_logs WHERE id='$id'")->fetch_assoc();
    $conn->query("UPDATE stock_devices SET status='Available' WHERE id='{$machine['machine_id']}'");

    header("Location: return.php");
}
?>
</div>