<?php
require_once __DIR__ . '/../../auth/auth_check.php';
require_once __DIR__ . '/../../config/config.php';

?>
<?php require_once __DIR__ . '/../../components/head.php'; ?>
<?php require_once __DIR__ . '/../../components/navbars/serve_navbar.php'; ?>

<div class="container">
    <h2>อะไหล่</h2>
    
    <div class="card">
        <h3>อะไหล่ทั้งหมด</h3>
        <table>
            <tr>
                <th>ชื่ออะไหล่</th>
                <th>รหัส</th>
                <th>แบรนด์</th>
                <th>จำนวน</th>
                <th>หน่วย</th>
                <th>ที่เก็บ</th>
            </tr>
            <?php
            $result = $conn->query("SELECT * FROM parts ORDER BY brand, part_name");
            while ($row = $result->fetch_assoc()) {
                $qty_color = $row['quantity'] > 0 ? 'black' : 'red';
                $brand_raw = $row['brand'];
                $brand_display = htmlspecialchars($brand_raw);
                if (is_numeric($brand_raw)) {
                    $bq = $conn->query("SELECT brand_name FROM device_brands WHERE id=" . intval($brand_raw));
                    if ($bq && $brow = $bq->fetch_assoc()) {
                        $brand_display = htmlspecialchars($brow['brand_name']);
                    }
                }
                echo "<tr>
                    <td>{$row['part_name']}</td>
                    <td>{$row['part_code']}</td>
                    <td>{$brand_display}</td>
                    <td style='color: $qty_color; font-weight: bold;'>{$row['quantity']}</td>
                    <td>{$row['unit']}</td>
                    <td>{$row['location']}</td>
                </tr>";
            }
            ?>
        </table>
    </div>
</div>
