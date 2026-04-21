<?php
// Script untuk update payment status untuk testing
include 'db.php';

$conn = get_db_connection();

// Update semua pesanan yang masih pending/waiting_payment menjadi success
$updateQuery = "
UPDATE orders 
SET payment_status = 'success', 
    order_status = 'processing',
    updated_at = NOW() 
WHERE payment_status IN ('pending', 'waiting_payment', 'paid', 'settlement', 'capture')
";

if ($conn->query($updateQuery) === TRUE) {
    $affectedRows = $conn->affected_rows;
    echo "✅ Berhasil mengupdate $affectedRows pesanan menjadi status 'success'<br>";
    
    // Tampilkan pesanan yang diupdate
    $result = $conn->query("SELECT id_order, order_number, payment_status, order_status, created_at FROM orders WHERE payment_status = 'success' ORDER BY updated_at DESC LIMIT 10");
    
    if ($result->num_rows > 0) {
        echo "<h3>📋 Pesanan Terbaru dengan Status Success:</h3>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr style='background: #f0f0f0;'><th>Order ID</th><th>Order Number</th><th>Payment Status</th><th>Order Status</th><th>Created At</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_order'] . "</td>";
            echo "<td>" . $row['order_number'] . "</td>";
            echo "<td><span style='color: green; font-weight: bold;'>" . $row['payment_status'] . "</span></td>";
            echo "<td>" . $row['order_status'] . "</td>";
            echo "<td>" . $row['created_at'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
} else {
    echo "❌ Error: " . $conn->error;
}

$conn->close();

echo "<br><br>";
echo "<a href='pages/purchase-history.php' style='background: #8b6f47; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>🔙 Kembali ke Purchase History</a>";
echo " ";
echo "<a href='admin/reviews.php' style='background: #2196f3; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>⭐ Lihat Reviews</a>";
?>

<style>
body { 
    font-family: Arial, sans-serif; 
    margin: 40px; 
    background: linear-gradient(135deg, #bfe9e7 0%, #f5d5e0 100%);
    min-height: 100vh;
}
h3 { color: #2c3e50; margin-top: 20px; }
table { margin-top: 15px; }
th, td { padding: 10px; text-align: left; }
th { background: #8b6f47; color: white; }
tr:nth-child(even) { background: #f9f9f9; }
</style>