<?php require_once __DIR__ . '/../../config/config.php'; ?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/navbar.php'; ?>

<div class="container">
<?php
$brand = $_GET['brand'];
$result = $conn->query("SELECT * FROM stock_devices WHERE brand='$brand'");

echo "<h2>Stock $brand</h2>";
echo "<table>
<tr>
<th>ID</th>
<th>Model</th>
<th>Serial</th>
<th>Status</th>
<th>Location</th>
</tr>";

while ($row = $result->fetch_assoc()) {
    echo "<tr>
        <td>{$row['id']}</td>
        <td>{$row['model']}</td>
        <td>{$row['serial_number']}</td>
        <td>{$row['status']}</td>
        <td>{$row['location']}</td>
    </tr>";
}

echo "</table>";
?>
</div>