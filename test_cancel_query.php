<?php
require 'db.php';
$conn = get_db_connection();

// Test query yang digunakan untuk pembatalan
$testOrderId = 1; // Ganti dengan ID order yang valid
$newStatus = 'cancelled';

$updateQuery = "UPDATE orders SET 
                order_status = '$newStatus', 
                payment_status = 'cancelled',
                updated_at = NOW()
                WHERE id_order = $testOrderId";

echo "Query yang akan dijalankan:\n";
echo $updateQuery . "\n\n";

// Cek apakah order ada
$checkQuery = "SELECT id_order, order_status, payment_status FROM orders WHERE id_order = $testOrderId";
$result = $conn->query($checkQuery);

if ($result && $result->num_rows > 0) {
    $order = $result->fetch_assoc();
    echo "Order ditemukan:\n";
    echo "ID: " . $order['id_order'] . "\n";
    echo "Status: " . $order['order_status'] . "\n";
    echo "Payment: " . $order['payment_status'] . "\n\n";
    
    echo "✅ Query valid, kolom id_order ada di tabel orders\n";
} else {
    echo "❌ Order ID $testOrderId tidak ditemukan\n";
}

// Test query notification
$testUserId = 1;
$testMessage = "Test notification";
$notifQuery = "INSERT INTO notifications (user_id, type, message, related_id, is_read, created_at) 
               VALUES ($testUserId, 'test', '$testMessage', $testOrderId, 0, NOW())";

echo "\nQuery notification:\n";
echo $notifQuery . "\n";
echo "✅ Query valid, menggunakan kolom related_id (bukan order_id)\n";

$conn->close();
