<?php
/**
 * CEK QUERY KELOLA PESANAN REAL-TIME
 * Untuk memastikan query yang digunakan sudah benar
 */

require_once 'db.php';
$conn = get_db_connection();

echo "<!DOCTYPE html>
<html lang='id'>
<head>
    <meta charset='UTF-8'>
    <title>Cek Query Kelola Pesanan</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; }
        h1 { color: #2c3e50; }
        .section { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .code { background: #2d2d2d; color: #f8f8f2; padding: 15px; border-radius: 5px; overflow-x: auto; font-family: monospace; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { padding: 12px; text-align: left; border: 1px solid #ddd; }
        th { background: #667eea; color: white; }
        .badge { padding: 5px 10px; border-radius: 5px; font-size: 12px; font-weight: bold; }
        .badge-paid { background: #28a745; color: white; }
        .badge-waiting { background: #ffc107; color: #333; }
        .badge-pending { background: #17a2b8; color: white; }
        .alert { padding: 15px; border-radius: 8px; margin: 15px 0; }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-danger { background: #f8d7da; color: #721c24; }
        .alert-warning { background: #fff3cd; color: #856404; }
    </style>
</head>
<body>
<div class='container'>
<h1>🔍 Cek Query Kelola Pesanan Real-Time</h1>
<p style='color: #6c757d;'>Tanggal: " . date('d F Y H:i:s') . "</p>
<hr>";

// Simulasi kondisi di kelola-pesanan.php
$filterStatus = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

$whereConditions = [];

echo "<div class='section'>";
echo "<h2>1. Parameter yang Digunakan</h2>";
echo "<p><strong>Filter Status:</strong> " . ($filterStatus ? $filterStatus : "(tidak ada - default)") . "</p>";
echo "<p><strong>Search:</strong> " . ($search ? $search : "(tidak ada)") . "</p>";
echo "</div>";

// PERBAIKAN: Hanya tampilkan order yang sudah dibayar (payment_status = 'paid')
if ($filterStatus) {
    $filterStatus = $conn->real_escape_string($filterStatus);
    if ($filterStatus === 'pending') {
        $whereConditions[] = "o.payment_status = 'paid' AND o.order_status = 'pending'";
    } elseif ($filterStatus === 'paid') {
        $whereConditions[] = "o.payment_status = 'paid' AND o.order_status = 'processing'";
    } elseif ($filterStatus === 'completed') {
        $whereConditions[] = "o.payment_status = 'paid' AND o.order_status = 'delivered'";
    } elseif ($filterStatus === 'cancelled') {
        $whereConditions[] = "o.order_status = 'cancelled'";
    } elseif ($filterStatus === 'cancel_requested') {
        $whereConditions[] = "o.order_status = 'cancel_requested' AND o.cancel_request = 1";
    } elseif ($filterStatus === 'waiting_payment') {
        $whereConditions[] = "o.payment_status IN ('waiting_payment', 'pending')";
    }
} else {
    // Default: HANYA tampilkan order yang sudah dibayar
    $whereConditions[] = "o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled')";
}

if ($search) {
    $search = $conn->real_escape_string($search);
    $whereConditions[] = "(a.username LIKE '%$search%' OR a.email LIKE '%$search%' OR o.id_order LIKE '%$search%' OR o.order_number LIKE '%$search%')";
}

$whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

$query = "SELECT o.id_order, o.order_number, o.payment_status, o.order_status, 
                 o.created_at, o.total_price,
                 a.username, a.email, a.full_name as customer_name
          FROM orders o
          LEFT JOIN account a ON o.id_account = a.id_account
          $whereClause
          ORDER BY 
            CASE 
                WHEN o.order_status = 'cancel_requested' THEN 0
                WHEN o.order_status = 'pending' THEN 1
                ELSE 2
            END,
            o.created_at DESC";

echo "<div class='section'>";
echo "<h2>2. Query yang Digunakan</h2>";
echo "<div class='code'>" . htmlspecialchars($query) . "</div>";
echo "</div>";

echo "<div class='section'>";
echo "<h2>3. WHERE Clause</h2>";
echo "<div class='code'>" . htmlspecialchars($whereClause) . "</div>";
echo "</div>";

// Jalankan query
$result = $conn->query($query);

echo "<div class='section'>";
echo "<h2>4. Hasil Query</h2>";

if ($result && $result->num_rows > 0) {
    echo "<div class='alert alert-success'>";
    echo "✅ Ditemukan <strong>{$result->num_rows}</strong> order yang akan ditampilkan di kelola-pesanan";
    echo "</div>";
    
    echo "<table>";
    echo "<tr>";
    echo "<th>ID</th>";
    echo "<th>Order Number</th>";
    echo "<th>Customer</th>";
    echo "<th>Payment Status</th>";
    echo "<th>Order Status</th>";
    echo "<th>Total</th>";
    echo "<th>Created</th>";
    echo "</tr>";
    
    while ($order = $result->fetch_assoc()) {
        $paymentBadge = $order['payment_status'] === 'paid' ? 'badge-paid' : 'badge-waiting';
        $orderBadge = 'badge-pending';
        
        echo "<tr>";
        echo "<td>{$order['id_order']}</td>";
        echo "<td>{$order['order_number']}</td>";
        echo "<td>{$order['username']}<br><small>{$order['email']}</small></td>";
        echo "<td><span class='badge $paymentBadge'>{$order['payment_status']}</span></td>";
        echo "<td><span class='badge $orderBadge'>{$order['order_status']}</span></td>";
        echo "<td>Rp " . number_format($order['total_price'], 0, ',', '.') . "</td>";
        echo "<td>" . date('d/m/Y H:i', strtotime($order['created_at'])) . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
} else {
    echo "<div class='alert alert-warning'>";
    echo "⚠️ Tidak ada order yang ditampilkan (semua order belum dibayar atau sudah dibatalkan)";
    echo "</div>";
}
echo "</div>";

// Cek semua order untuk perbandingan
echo "<div class='section'>";
echo "<h2>5. Perbandingan: Semua Order di Database</h2>";

$allOrders = $conn->query("
    SELECT id_order, order_number, payment_status, order_status, created_at
    FROM orders
    ORDER BY created_at DESC
    LIMIT 10
");

if ($allOrders && $allOrders->num_rows > 0) {
    echo "<p><strong>Menampilkan 10 order terbaru (tanpa filter)</strong></p>";
    echo "<table>";
    echo "<tr><th>Order Number</th><th>Payment Status</th><th>Order Status</th><th>Muncul di Kelola?</th></tr>";
    
    while ($order = $allOrders->fetch_assoc()) {
        $paymentBadge = $order['payment_status'] === 'paid' ? 'badge-paid' : 'badge-waiting';
        $orderBadge = 'badge-pending';
        
        // Cek apakah order ini akan muncul di kelola-pesanan
        $willShow = ($order['payment_status'] === 'paid' && $order['order_status'] !== 'cancelled');
        $showBadge = $willShow ? "<span style='color: green;'>✅ YA</span>" : "<span style='color: red;'>❌ TIDAK</span>";
        
        echo "<tr>";
        echo "<td>{$order['order_number']}</td>";
        echo "<td><span class='badge $paymentBadge'>{$order['payment_status']}</span></td>";
        echo "<td><span class='badge $orderBadge'>{$order['order_status']}</span></td>";
        echo "<td>$showBadge</td>";
        echo "</tr>";
    }
    
    echo "</table>";
}
echo "</div>";

// Statistik
echo "<div class='section'>";
echo "<h2>6. Statistik</h2>";

$stats = [];
$stats['total'] = $conn->query("SELECT COUNT(*) as c FROM orders")->fetch_assoc()['c'];
$stats['waiting'] = $conn->query("SELECT COUNT(*) as c FROM orders WHERE payment_status IN ('waiting_payment', 'pending')")->fetch_assoc()['c'];
$stats['paid'] = $conn->query("SELECT COUNT(*) as c FROM orders WHERE payment_status = 'paid'")->fetch_assoc()['c'];
$stats['will_show'] = $conn->query("SELECT COUNT(*) as c FROM orders WHERE payment_status = 'paid' AND order_status NOT IN ('cancelled')")->fetch_assoc()['c'];

echo "<table>";
echo "<tr><th>Kategori</th><th>Jumlah</th></tr>";
echo "<tr><td>Total Orders</td><td>{$stats['total']}</td></tr>";
echo "<tr><td>Waiting Payment</td><td>{$stats['waiting']}</td></tr>";
echo "<tr><td>Paid</td><td>{$stats['paid']}</td></tr>";
echo "<tr style='background: #d4edda;'><td><strong>Yang Muncul di Kelola Pesanan</strong></td><td><strong>{$stats['will_show']}</strong></td></tr>";
echo "</table>";
echo "</div>";

// Kesimpulan
echo "<div class='section'>";
echo "<h2>7. Kesimpulan</h2>";

if ($stats['will_show'] > 0) {
    echo "<div class='alert alert-success'>";
    echo "<strong>✅ Query Bekerja dengan Benar!</strong><br>";
    echo "Kelola-pesanan akan menampilkan <strong>{$stats['will_show']}</strong> order yang sudah dibayar.<br>";
    echo "Order yang belum dibayar (<strong>{$stats['waiting']}</strong> order) TIDAK akan ditampilkan.";
    echo "</div>";
} else {
    echo "<div class='alert alert-warning'>";
    echo "<strong>⚠️ Tidak Ada Order yang Ditampilkan</strong><br>";
    echo "Semua order masih dalam status waiting_payment atau sudah dibatalkan.<br>";
    echo "Gunakan 'Simulasi Pembayaran' di debug tool untuk testing.";
    echo "</div>";
}

echo "</div>";

echo "<div style='margin-top: 30px; text-align: center;'>";
echo "<a href='admin/kelola-pesanan.php' style='padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 8px; margin: 5px;'>Buka Kelola Pesanan</a>";
echo "<a href='debug_order_status.php' style='padding: 10px 20px; background: #28a745; color: white; text-decoration: none; border-radius: 8px; margin: 5px;'>Buka Debug Tool</a>";
echo "<a href='?' style='padding: 10px 20px; background: #17a2b8; color: white; text-decoration: none; border-radius: 8px; margin: 5px;'>Refresh</a>";
echo "</div>";

echo "</div></body></html>";

$conn->close();
?>
