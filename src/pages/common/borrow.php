<?php require_once __DIR__ . '/../../config/config.php'; ?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/navbar.php'; ?>

<div class="container">
<h2>Borrow Machine</h2>

<form method="POST">
<select name="machine_id">
<?php
$result = $conn->query("SELECT m.*, db.brand_name FROM stock_devices m LEFT JOIN device_brands db ON m.brand_id = db.id WHERE m.status='Available'");
while ($row = $result->fetch_assoc()) {
    $brandLabel = $row['brand_name'] ?? 'ไม่ระบุยี่ห้อ';
    echo "<option value='{$row['id']}'>" . htmlspecialchars($brandLabel) . " - {$row['model']} ({$row['serial_number']})</option>";
}
?>
</select><br><br>

<input type="text" name="borrower_name" placeholder="Borrower Name"><br><br>
<input type="text" name="department" placeholder="Department"><br><br>
<input type="date" name="borrow_date"><br><br>
<input type="date" name="due_date"><br><br>

<button type="submit" name="submit">Borrow</button>
</form>

<?php
if (isset($_POST['submit'])) {
    $machine_id = $_POST['machine_id'];
    $name = $_POST['borrower_name'];
    $dept = $_POST['department'];
    $bdate = $_POST['borrow_date'];
    $ddate = $_POST['due_date'];

    $conn->query("INSERT INTO borrow_logs (machine_id, borrower_name, department, borrow_date, due_date)
    VALUES ('$machine_id','$name','$dept','$bdate','$ddate')");

    $conn->query("UPDATE stock_devices SET status='Borrowed' WHERE id='$machine_id'");

    echo "<p>Success!</p>";
}
?>
</div>