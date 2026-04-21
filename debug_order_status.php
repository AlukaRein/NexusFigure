<?php
/**
 * DEBUG ORDER STATUS
 * Tool untuk menganalisis masalah status order di kelola-pesanan
 */

session_start();
require_once 'db.php';
$conn = get_db_connection();

// Ambil parameter
$action = $_GET['action'] ?? 'view';
$orderId = $_GET['order_id'] ?? null;

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Debug Order Status</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Arial; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            min-height: 100vh;
        }
        .container { 
            max-width: 1400px; 
            margin: 0 auto; 
            background: white; 
            padding: 40px; 
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 { color: #2c3e50; margin-bottom: 10px; }
        h2 { color: #34495e; margin: 30px 0 15px; border-bottom: 3px solid #667eea; padding-bottom: 10px; }
        h3 { color: #495057; margin: 20px 0 10px; }
        .section { 
            background: #f8f9fa; 
            padding: 20px; 
            border-radius: 10px; 
            margin: 20px 0;
            border-left: 5px solid #667eea;
        }
        .alert { 
            padding: 15px 20px; 
            border-radius: 10px; 
            margin: 15px 0;
            font-weight: 600;
        }
        .alert-success { background: #d4edda; color: #155724; border: 2px solid #28a745; }
        .alert-warning { background: #fff3cd; color: #856404; border: 2px solid #ffc107; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 2px solid #dc3545; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 2px solid #17a2b8; }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 15px 0;
            background: white;
        }
        th, td { 
            padding: 12px; 
            text-align: left; 
            border: 1px solid #dee2e6;
        }
        th { 
            background: #667eea; 
            color: white;
            font-weight: bold;
        }
        tr:nth-child(even) { background: #f8f9fa; }
        tr:hover { background: #e9ecef; }
        .badge { 
            padding: 5px 12px; 
            border-radius: 20px; 
            font-size: 12px; 
            font-weight: bold;
            display: inline-block;
        }
        .badge-paid { background: #28a745; color: white; }
        .badge-waiting { background: #ffc107; color: #333; }
        .badge-pending { background: #17a2b8; color: white; }
        .badge-processing { background: #007bff; color: white; }
        .badge-completed { background: #6f42c1; color: white; }
        .badge-cancelled { background: #dc3545; color: white; }
        .code { 
            background: #2d2d2d; 
            color: #f8f8f2; 
            padding: 15px; 
            border-radius: 8px; 
            overflow-x: auto;
            font-family: 'Courier New', monospace;
            margin: 10px 0;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
            margin: 5px;
            transition: all 0.3s;
        }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5568d3; }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-danger:hover { background: #c82333; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 15px;
            text-align: center;
        }
        .stat-number { font-size: 3em; font-weight: bold; margin: 10px 0; }
        .stat-label { font-size: 1.1em; opacity: 0.9; }
    </style>
</head>
<body>
<div class="container">
    <h1><i class="fas fa-bug"></i> Debug Order Status</h1>
    <p style="color: #6c757d; margin-bottom: 30px;">
        Tool untuk menganalisis dan memperbaiki masalah status order
    </p>

    <?php
    // ============================================
    // SECTION 1: OVERVIEW STATISTIK
    // ============================================
    echo "<h2><i class='fas fa-chart-bar'></i> Overview Statistik Order</h2>";
    
    $stats = [];
    
    // Total semua order
    $result = $conn->query("SELECT COUNT(*) as count FROM orders");
    $stats['total'] = $result->fetch_assoc()['count'];
    
    // Order waiting payment
    $result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE payment_status IN ('waiting_payment', 'pending')");
    $stats['waiting'] = $result->fetch_assoc()['count'];
    
    // Order paid
    $result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'paid'");
    $stats['paid'] = $result->fetch_assoc()['count'];
    
    // Order dengan status pending
    $result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE order_status = 'pending'");
    $stats['pending'] = $result->fetch_assoc()['count'];
    
    // Order completed
    $result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE order_status IN ('completed', 'delivered')");
    $stats['completed'] = $result->fetch_assoc()['count'];
    
    echo "<div class='stats-grid'>";
    echo "<div class='stat-card'><div class='stat-number'>{$stats['total']}</div><div class='stat-label'>Total Orders</div></div>";
    echo "<div class='stat-card' style='background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);'><div class='stat-number'>{$stats['waiting']}</div><div class='stat-label'>Waiting Payment</div></div>";
    echo "<div class='stat-card' style='background: linear-gradient(135deg, #28a745 0%, #20c997 100%);'><div class='stat-number'>{$stats['paid']}</div><div class='stat-label'>Paid</div></div>";
    echo "<div class='stat-card' style='background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);'><div class='stat-number'>{$stats['pending']}</div><div class='stat-label'>Status Pending</div></div>";
    echo "<div class='stat-card' style='background: linear-gradient(135deg, #6f42c1 0%, #5a32a3 100%);'><div class='stat-number'>{$stats['completed']}</div><div class='stat-label'>Completed</div></div>";
    echo "</div>";
    
    // ============================================
    // SECTION 2: MASALAH YANG TERDETEKSI
    // ============================================
    echo "<h2><i class='fas fa-exclamation-triangle'></i> Masalah yang Terdeteksi</h2>";
    
    $issues = [];
    
    // Issue 1: Order paid tapi status masih pending
    $query1 = $conn->query("
        SELECT COUNT(*) as count 
        FROM orders 
        WHERE payment_status = 'paid' AND order_status = 'pending'
    ");
    $issue1Count = $query1->fetch_assoc()['count'];
    if ($issue1Count > 0) {
        $issues[] = [
            'type' => 'warning',
            'title' => 'Order Paid tapi Status Pending',
            'count' => $issue1Count,
            'description' => 'Order sudah dibayar tapi masih berstatus pending. Ini NORMAL jika order baru masuk dan belum diproses admin.',
            'action' => 'Admin perlu mengubah status ke processing/shipped/delivered'
        ];
    }
    
    // Issue 2: Order waiting payment
    $query2 = $conn->query("
        SELECT COUNT(*) as count 
        FROM orders 
        WHERE payment_status IN ('waiting_payment', 'pending')
    ");
    $issue2Count = $query2->fetch_assoc()['count'];
    if ($issue2Count > 0) {
        $issues[] = [
            'type' => 'info',
            'title' => 'Order Belum Dibayar',
            'count' => $issue2Count,
            'description' => 'Order ini belum dibayar oleh customer. Order ini TIDAK BOLEH muncul di kelola-pesanan.',
            'action' => 'Tunggu customer melakukan pembayaran'
        ];
    }
    
    // Issue 3: Inkonsistensi status
    $query3 = $conn->query("
        SELECT COUNT(*) as count 
        FROM orders 
        WHERE (order_status = 'completed' AND payment_status != 'paid')
           OR (order_status = 'delivered' AND payment_status != 'paid')
    ");
    $issue3Count = $query3->fetch_assoc()['count'];
    if ($issue3Count > 0) {
        $issues[] = [
            'type' => 'danger',
            'title' => 'Inkonsistensi Status',
            'count' => $issue3Count,
            'description' => 'Order completed/delivered tapi payment_status bukan paid. Ini BUG!',
            'action' => 'Perlu diperbaiki segera'
        ];
    }
    
    if (empty($issues)) {
        echo "<div class='alert alert-success'>";
        echo "<i class='fas fa-check-circle'></i> Tidak ada masalah terdeteksi! Semua order dalam kondisi normal.";
        echo "</div>";
    } else {
        foreach ($issues as $issue) {
            $alertClass = 'alert-' . $issue['type'];
            echo "<div class='alert $alertClass'>";
            echo "<h3><i class='fas fa-exclamation-circle'></i> {$issue['title']} ({$issue['count']} orders)</h3>";
            echo "<p><strong>Deskripsi:</strong> {$issue['description']}</p>";
            echo "<p><strong>Action:</strong> {$issue['action']}</p>";
            echo "</div>";
        }
    }

    
    // ============================================
    // SECTION 3: DETAIL SEMUA ORDER
    // ============================================
    echo "<h2><i class='fas fa-list'></i> Detail Semua Order</h2>";
    
    $allOrders = $conn->query("
        SELECT o.id_order, o.order_number, o.payment_status, o.order_status, 
               o.created_at, o.updated_at, o.total_price,
               a.username, a.email
        FROM orders o
        LEFT JOIN account a ON o.id_account = a.id_account
        ORDER BY o.created_at DESC
        LIMIT 20
    ");
    
    if ($allOrders && $allOrders->num_rows > 0) {
        echo "<div class='section'>";
        echo "<p><strong>Menampilkan 20 order terbaru</strong></p>";
        echo "<table>";
        echo "<tr>";
        echo "<th>ID</th>";
        echo "<th>Order Number</th>";
        echo "<th>Customer</th>";
        echo "<th>Payment Status</th>";
        echo "<th>Order Status</th>";
        echo "<th>Total</th>";
        echo "<th>Created</th>";
        echo "<th>Action</th>";
        echo "</tr>";
        
        while ($order = $allOrders->fetch_assoc()) {
            // Tentukan badge class
            $paymentBadge = 'badge-waiting';
            if ($order['payment_status'] === 'paid') $paymentBadge = 'badge-paid';
            
            $orderBadge = 'badge-pending';
            if ($order['order_status'] === 'processing') $orderBadge = 'badge-processing';
            if ($order['order_status'] === 'completed' || $order['order_status'] === 'delivered') $orderBadge = 'badge-completed';
            if ($order['order_status'] === 'cancelled') $orderBadge = 'badge-cancelled';
            
            // Highlight jika ada masalah
            $rowStyle = '';
            if ($order['payment_status'] !== 'paid' && in_array($order['order_status'], ['completed', 'delivered'])) {
                $rowStyle = "style='background: #f8d7da !important;'";
            }
            
            echo "<tr $rowStyle>";
            echo "<td>{$order['id_order']}</td>";
            echo "<td>{$order['order_number']}</td>";
            echo "<td>{$order['username']}<br><small>{$order['email']}</small></td>";
            echo "<td><span class='badge $paymentBadge'>{$order['payment_status']}</span></td>";
            echo "<td><span class='badge $orderBadge'>{$order['order_status']}</span></td>";
            echo "<td>Rp " . number_format($order['total_price'], 0, ',', '.') . "</td>";
            echo "<td>" . date('d/m/Y H:i', strtotime($order['created_at'])) . "</td>";
            echo "<td><a href='?action=detail&order_id={$order['id_order']}' class='btn btn-primary btn-sm'>Detail</a></td>";
            echo "</tr>";
        }
        
        echo "</table>";
        echo "</div>";
    } else {
        echo "<div class='alert alert-info'>Tidak ada order ditemukan.</div>";
    }
    
    // ============================================
    // SECTION 4: QUERY KELOLA PESANAN
    // ============================================
    echo "<h2><i class='fas fa-code'></i> Query Kelola Pesanan</h2>";
    
    echo "<div class='section'>";
    echo "<h3>Query yang Digunakan di Kelola Pesanan (SETELAH PERBAIKAN)</h3>";
    
    $kelolaQuery = "SELECT o.*, a.username, a.email, a.full_name as customer_name
FROM orders o
LEFT JOIN account a ON o.id_account = a.id_account
WHERE o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled')
ORDER BY 
    CASE 
        WHEN o.order_status = 'cancel_requested' THEN 0
        WHEN o.order_status = 'pending' THEN 1
        ELSE 2
    END,
    o.created_at DESC";
    
    echo "<div class='code'>" . htmlspecialchars($kelolaQuery) . "</div>";
    
    echo "<h3>Hasil Query (Order yang Muncul di Kelola Pesanan)</h3>";
    
    $kelolaResult = $conn->query($kelolaQuery);
    
    if ($kelolaResult && $kelolaResult->num_rows > 0) {
        echo "<div class='alert alert-success'>";
        echo "<i class='fas fa-check-circle'></i> Ditemukan {$kelolaResult->num_rows} order yang akan muncul di kelola-pesanan";
        echo "</div>";
        
        echo "<table>";
        echo "<tr><th>Order Number</th><th>Customer</th><th>Payment</th><th>Status</th><th>Created</th></tr>";
        while ($order = $kelolaResult->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$order['order_number']}</td>";
            echo "<td>{$order['username']}</td>";
            echo "<td><span class='badge badge-paid'>{$order['payment_status']}</span></td>";
            echo "<td><span class='badge badge-pending'>{$order['order_status']}</span></td>";
            echo "<td>" . date('d/m/Y H:i', strtotime($order['created_at'])) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div class='alert alert-warning'>";
        echo "<i class='fas fa-exclamation-triangle'></i> Tidak ada order yang muncul di kelola-pesanan (semua order belum dibayar atau sudah dibatalkan)";
        echo "</div>";
    }
    echo "</div>";

    
    // ============================================
    // SECTION 5: ALUR STATUS YANG BENAR
    // ============================================
    echo "<h2><i class='fas fa-route'></i> Alur Status Order yang Benar</h2>";
    
    echo "<div class='section'>";
    echo "<h3>1. Customer Checkout</h3>";
    echo "<div class='code'>";
    echo "payment_status: 'waiting_payment'\n";
    echo "order_status: 'pending'\n";
    echo "❌ TIDAK MUNCUL di kelola-pesanan";
    echo "</div>";
    
    echo "<h3>2. Customer Bayar (via Midtrans)</h3>";
    echo "<div class='code'>";
    echo "payment_status: 'paid' ✅\n";
    echo "order_status: 'pending' ✅\n";
    echo "✅ MUNCUL di kelola-pesanan dengan status 'Pending'";
    echo "</div>";
    
    echo "<h3>3. Admin Proses Order</h3>";
    echo "<div class='code'>";
    echo "payment_status: 'paid' (tetap)\n";
    echo "order_status: 'pending' → 'processing' → 'shipped' → 'delivered'";
    echo "</div>";
    
    echo "<div class='alert alert-info'>";
    echo "<strong>Catatan Penting:</strong><br>";
    echo "• payment_status dikelola oleh Midtrans webhook (otomatis)<br>";
    echo "• order_status dikelola oleh admin di kelola-pesanan (manual)<br>";
    echo "• Order hanya muncul di kelola-pesanan jika payment_status = 'paid'";
    echo "</div>";
    echo "</div>";
    
    // ============================================
    // SECTION 6: TOOLS PERBAIKAN
    // ============================================
    echo "<h2><i class='fas fa-tools'></i> Tools Perbaikan</h2>";
    
    echo "<div class='section'>";
    echo "<h3>Perbaiki Inkonsistensi Status</h3>";
    echo "<p>Jika ada order dengan status completed/delivered tapi payment_status bukan 'paid', gunakan tool ini:</p>";
    
    if (isset($_GET['fix_inconsistency'])) {
        $fixQuery = "UPDATE orders 
                     SET payment_status = 'paid' 
                     WHERE order_status IN ('completed', 'delivered') 
                     AND payment_status != 'paid'";
        
        if ($conn->query($fixQuery)) {
            $affected = $conn->affected_rows;
            echo "<div class='alert alert-success'>";
            echo "<i class='fas fa-check-circle'></i> Berhasil memperbaiki $affected order!";
            echo "</div>";
            echo "<script>setTimeout(function(){ window.location.href = 'debug_order_status.php'; }, 2000);</script>";
        } else {
            echo "<div class='alert alert-danger'>";
            echo "<i class='fas fa-times-circle'></i> Gagal memperbaiki: " . $conn->error;
            echo "</div>";
        }
    } else {
        echo "<a href='?fix_inconsistency=1' class='btn btn-danger' onclick='return confirm(\"Yakin ingin memperbaiki inkonsistensi status?\")'>
                <i class='fas fa-wrench'></i> Perbaiki Inkonsistensi
              </a>";
    }
    
    echo "<hr style='margin: 30px 0;'>";
    
    echo "<h3>Simulasi Pembayaran (Testing)</h3>";
    echo "<p>Ubah status order dari 'waiting_payment' menjadi 'paid' untuk testing:</p>";
    
    // Ambil order yang waiting payment
    $waitingOrders = $conn->query("
        SELECT id_order, order_number, payment_status 
        FROM orders 
        WHERE payment_status IN ('waiting_payment', 'pending')
        LIMIT 5
    ");
    
    if ($waitingOrders && $waitingOrders->num_rows > 0) {
        if (isset($_GET['simulate_payment'])) {
            $orderId = intval($_GET['simulate_payment']);
            $updateQuery = "UPDATE orders 
                           SET payment_status = 'paid', 
                               order_status = 'pending',
                               updated_at = NOW() 
                           WHERE id_order = $orderId";
            
            if ($conn->query($updateQuery)) {
                echo "<div class='alert alert-success'>";
                echo "<i class='fas fa-check-circle'></i> Berhasil mensimulasikan pembayaran untuk order #$orderId!";
                echo "</div>";
                echo "<script>setTimeout(function(){ window.location.href = 'debug_order_status.php'; }, 2000);</script>";
            }
        }
        
        echo "<table>";
        echo "<tr><th>Order Number</th><th>Status</th><th>Action</th></tr>";
        while ($order = $waitingOrders->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$order['order_number']}</td>";
            echo "<td><span class='badge badge-waiting'>{$order['payment_status']}</span></td>";
            echo "<td><a href='?simulate_payment={$order['id_order']}' class='btn btn-success btn-sm'>
                    <i class='fas fa-money-bill-wave'></i> Simulasi Bayar
                  </a></td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div class='alert alert-info'>Tidak ada order yang menunggu pembayaran.</div>";
    }
    
    echo "</div>";
    
    // ============================================
    // SECTION 7: REKOMENDASI
    // ============================================
    echo "<h2><i class='fas fa-lightbulb'></i> Rekomendasi</h2>";
    
    echo "<div class='section'>";
    echo "<div class='alert alert-info'>";
    echo "<h3>✅ Yang Sudah Benar:</h3>";
    echo "<ul style='line-height: 2; margin-left: 20px;'>";
    echo "<li>Kelola-pesanan hanya menampilkan order dengan payment_status = 'paid'</li>";
    echo "<li>Order waiting_payment tidak muncul di kelola-pesanan</li>";
    echo "<li>Midtrans webhook mengupdate payment_status menjadi 'paid' setelah pembayaran berhasil</li>";
    echo "</ul>";
    
    echo "<h3>📋 Yang Perlu Diperhatikan:</h3>";
    echo "<ul style='line-height: 2; margin-left: 20px;'>";
    echo "<li>Order dengan status 'paid' + 'pending' adalah NORMAL (order baru masuk, belum diproses)</li>";
    echo "<li>Admin perlu mengubah order_status dari 'pending' ke 'processing', 'shipped', 'delivered'</li>";
    echo "<li>Jangan ubah payment_status secara manual kecuali untuk testing</li>";
    echo "</ul>";
    echo "</div>";
    echo "</div>";
    
    ?>
    
    <div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #dee2e6; text-align: center; color: #6c757d;">
        <p><strong>Debug Tool v1.0</strong> - Created: <?php echo date('d F Y H:i:s'); ?></p>
        <p>
            <a href="admin/kelola-pesanan.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Kembali ke Kelola Pesanan
            </a>
            <a href="?" class="btn btn-success">
                <i class="fas fa-sync"></i> Refresh
            </a>
        </p>
    </div>
    
</div>
</body>
</html>

<?php
$conn->close();
?>
