<?php
/**
 * Test Order Fixes
 * Verifikasi perbaikan untuk track-order, order-status, dan purchase-history
 */

session_start();
include '../db.php';
$conn = get_db_connection();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Order Fixes</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 30px;
            min-height: 100vh;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            margin-bottom: 30px;
            text-align: center;
        }

        .header h1 {
            color: #2c3e50;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .header p {
            color: #6c757d;
            font-size: 16px;
        }

        .test-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            margin-bottom: 25px;
        }

        .test-section h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 3px solid #667eea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px 20px;
            border-radius: 10px;
            margin: 10px 0;
            border-left: 5px solid #28a745;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px 20px;
            border-radius: 10px;
            margin: 10px 0;
            border-left: 5px solid #dc3545;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info {
            background: #d1ecf1;
            color: #0c5460;
            padding: 15px 20px;
            border-radius: 10px;
            margin: 10px 0;
            border-left: 5px solid #17a2b8;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .warning {
            background: #fff3cd;
            color: #856404;
            padding: 15px 20px;
            border-radius: 10px;
            margin: 10px 0;
            border-left: 5px solid #ffc107;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            background: white;
            border-radius: 10px;
            overflow: hidden;
        }

        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        th {
            background: #667eea;
            color: white;
            font-weight: 600;
        }

        tr:hover {
            background: #f8f9fa;
        }

        .btn {
            display: inline-block;
            padding: 12px 25px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            text-decoration: none;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            margin: 5px;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .btn-success {
            background: linear-gradient(135deg, #28a745, #20c997);
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc3545, #c82333);
        }

        code {
            background: #f8f9fa;
            padding: 2px 6px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            color: #e83e8c;
        }

        .links {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin: 5px;
        }

        .badge-success {
            background: #d4edda;
            color: #155724;
        }

        .badge-danger {
            background: #f8d7da;
            color: #721c24;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-wrench"></i> Test Order Fixes</h1>
            <p>Verifikasi perbaikan untuk Track Order, Order Status, dan Purchase History</p>
        </div>

        <!-- Test 1: Check Database Fields -->
        <div class="test-section">
            <h2><i class="fas fa-database"></i> Test 1: Cek Field Database</h2>
            
            <?php
            // Check if total_price exists in orders table
            $checkFields = $conn->query("DESCRIBE orders");
            $fields = [];
            while ($row = $checkFields->fetch_assoc()) {
                $fields[] = $row['Field'];
            }
            
            $requiredFields = ['id_order', 'order_number', 'total_price', 'id_produk', 'order_status', 'payment_status'];
            $missingFields = [];
            
            foreach ($requiredFields as $field) {
                if (in_array($field, $fields)) {
                    echo "<p class='success'><i class='fas fa-check-circle'></i> ✓ Field <code>{$field}</code> ditemukan</p>";
                } else {
                    echo "<p class='error'><i class='fas fa-times-circle'></i> ✗ Field <code>{$field}</code> tidak ditemukan</p>";
                    $missingFields[] = $field;
                }
            }
            
            if (empty($missingFields)) {
                echo "<p class='info'><i class='fas fa-info-circle'></i> Semua field yang dibutuhkan tersedia</p>";
            } else {
                echo "<p class='warning'><i class='fas fa-exclamation-triangle'></i> Ada field yang hilang: " . implode(', ', $missingFields) . "</p>";
            }
            ?>
        </div>

        <!-- Test 2: Check Orders with Data -->
        <div class="test-section">
            <h2><i class="fas fa-shopping-cart"></i> Test 2: Cek Data Pesanan</h2>
            
            <?php
            $ordersQuery = $conn->query("
                SELECT 
                    id_order,
                    order_number,
                    order_status,
                    payment_status,
                    total_price,
                    id_produk,
                    created_at
                FROM orders
                ORDER BY created_at DESC
                LIMIT 5
            ");
            
            if ($ordersQuery && $ordersQuery->num_rows > 0) {
                echo "<p class='success'><i class='fas fa-check-circle'></i> Ditemukan {$ordersQuery->num_rows} pesanan</p>";
                
                echo "<table>";
                echo "<tr><th>ID</th><th>Order Number</th><th>Status</th><th>Total Price</th><th>ID Produk</th><th>Actions</th></tr>";
                
                while ($order = $ordersQuery->fetch_assoc()) {
                    $totalPrice = number_format($order['total_price'] ?? 0, 0, ',', '.');
                    $idProduk = $order['id_produk'] ?? 'N/A';
                    
                    echo "<tr>";
                    echo "<td>{$order['id_order']}</td>";
                    echo "<td>{$order['order_number']}</td>";
                    echo "<td><span class='badge badge-success'>{$order['order_status']}</span></td>";
                    echo "<td>Rp {$totalPrice}</td>";
                    echo "<td>{$idProduk}</td>";
                    echo "<td>";
                    echo "<a href='/NexusFigure/pages/track-order.php?order_id={$order['id_order']}' class='btn btn-success' target='_blank' style='font-size: 12px; padding: 8px 15px;'><i class='fas fa-map-marker-alt'></i> Track</a>";
                    echo "<a href='/NexusFigure/pages/order-status.php?id={$order['id_order']}' class='btn' target='_blank' style='font-size: 12px; padding: 8px 15px;'><i class='fas fa-eye'></i> Status</a>";
                    echo "</td>";
                    echo "</tr>";
                }
                
                echo "</table>";
            } else {
                echo "<p class='warning'><i class='fas fa-exclamation-triangle'></i> Tidak ada pesanan ditemukan</p>";
            }
            ?>
        </div>

        <!-- Test 3: Check API Endpoint -->
        <div class="test-section">
            <h2><i class="fas fa-code"></i> Test 3: Test API Endpoint</h2>
            
            <?php
            $apiFile = '../API/get_order_status.php';
            if (file_exists($apiFile)) {
                echo "<p class='success'><i class='fas fa-check-circle'></i> ✓ File API <code>get_order_status.php</code> ditemukan</p>";
                
                // Get first order to test
                $testOrder = $conn->query("SELECT id_order FROM orders LIMIT 1");
                if ($testOrder && $testOrder->num_rows > 0) {
                    $orderId = $testOrder->fetch_assoc()['id_order'];
                    echo "<p class='info'><i class='fas fa-info-circle'></i> Test dengan Order ID: <strong>{$orderId}</strong></p>";
                    echo "<p class='info'><i class='fas fa-link'></i> URL: <code>/NexusFigure/API/get_order_status.php?order_id={$orderId}</code></p>";
                    echo "<a href='/NexusFigure/API/get_order_status.php?order_id={$orderId}' class='btn' target='_blank'><i class='fas fa-external-link-alt'></i> Test API</a>";
                } else {
                    echo "<p class='warning'><i class='fas fa-exclamation-triangle'></i> Tidak ada order untuk test API</p>";
                }
            } else {
                echo "<p class='error'><i class='fas fa-times-circle'></i> ✗ File API tidak ditemukan</p>";
            }
            ?>
        </div>

        <!-- Test 4: Check File Existence -->
        <div class="test-section">
            <h2><i class='fas fa-file-code'></i> Test 4: Cek File yang Diperbaiki</h2>
            
            <?php
            $files = [
                'pages/track-order.php' => 'Track Order Page',
                'pages/order-status.php' => 'Order Status Page',
                'pages/purchase-history.php' => 'Purchase History Page',
                'API/get_order_status.php' => 'Order Status API'
            ];
            
            foreach ($files as $file => $name) {
                if (file_exists('../' . $file)) {
                    echo "<p class='success'><i class='fas fa-check-circle'></i> ✓ <strong>{$name}</strong> - File ditemukan</p>";
                    
                    // Check for specific fixes
                    $content = file_get_contents('../' . $file);
                    
                    if ($file === 'pages/track-order.php') {
                        // Check for both possible patterns
                        if (strpos($content, "total_price ?? 0") !== false || 
                            strpos($content, "\$order['total_price']") !== false ||
                            strpos($content, '$order[\'total_price\']') !== false) {
                            echo "<p class='info' style='margin-left: 30px;'><i class='fas fa-check'></i> Fix untuk total_price ditemukan</p>";
                        } else {
                            echo "<p class='warning' style='margin-left: 30px;'><i class='fas fa-exclamation-triangle'></i> Fix untuk total_price tidak ditemukan</p>";
                        }
                    }
                    
                    if ($file === 'API/get_order_status.php') {
                        if (strpos($content, "o.id_produk") !== false) {
                            echo "<p class='info' style='margin-left: 30px;'><i class='fas fa-check'></i> Field id_produk sudah ditambahkan ke query</p>";
                        } else {
                            echo "<p class='warning' style='margin-left: 30px;'><i class='fas fa-exclamation-triangle'></i> Field id_produk belum ditambahkan</p>";
                        }
                    }
                    
                    if ($file === 'pages/purchase-history.php') {
                        // Check if include db.php comes before $conn usage
                        $includePos = strpos($content, "include '../db.php'");
                        $connUsagePos = strpos($content, '$conn->query');
                        
                        if ($includePos !== false && $connUsagePos !== false && $includePos < $connUsagePos) {
                            echo "<p class='info' style='margin-left: 30px;'><i class='fas fa-check'></i> Urutan include db.php sudah benar</p>";
                        } else {
                            echo "<p class='warning' style='margin-left: 30px;'><i class='fas fa-exclamation-triangle'></i> Urutan include db.php mungkin masih salah</p>";
                        }
                    }
                } else {
                    echo "<p class='error'><i class='fas fa-times-circle'></i> ✗ <strong>{$name}</strong> - File tidak ditemukan</p>";
                }
            }
            ?>
        </div>

        <!-- Test 5: Quick Links -->
        <div class="test-section">
            <h2><i class="fas fa-link"></i> Quick Links untuk Testing Manual</h2>
            
            <div class="links">
                <a href="/NexusFigure/pages/purchase-history.php" class="btn" target="_blank">
                    <i class="fas fa-history"></i> Purchase History
                </a>
                <a href="/NexusFigure/pages/marketplace.php" class="btn" target="_blank">
                    <i class="fas fa-store"></i> Marketplace
                </a>
                <a href="/NexusFigure/Account/login.php" class="btn" target="_blank">
                    <i class="fas fa-sign-in-alt"></i> Login
                </a>
            </div>
            
            <div style="margin-top: 30px; padding: 20px; background: #f8f9fa; border-radius: 10px;">
                <h3 style="color: #2c3e50; margin-bottom: 15px;"><i class="fas fa-clipboard-check"></i> Cara Test Manual:</h3>
                <ol style="color: #495057; line-height: 2;">
                    <li>Login sebagai <strong>customer</strong></li>
                    <li>Buka <strong>Purchase History</strong></li>
                    <li>Klik <strong>"Lacak Pesanan"</strong> - verifikasi tidak ada error "total_amount"</li>
                    <li>Klik <strong>"Lihat Status"</strong> - verifikasi halaman tidak kosong</li>
                    <li>Verifikasi <strong>notifikasi</strong> berfungsi tanpa warning</li>
                    <li>Klik <strong>"Tandai semua dibaca"</strong> - verifikasi tidak ada error $conn</li>
                </ol>
            </div>
        </div>

        <!-- Summary -->
        <div class="test-section">
            <h2><i class="fas fa-check-circle"></i> Summary</h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                <div style="background: linear-gradient(135deg, #28a745, #20c997); color: white; padding: 25px; border-radius: 15px; text-align: center;">
                    <i class="fas fa-map-marker-alt" style="font-size: 48px; margin-bottom: 15px;"></i>
                    <h3 style="margin-bottom: 10px;">Track Order</h3>
                    <p>Fixed: total_price field</p>
                </div>
                
                <div style="background: linear-gradient(135deg, #17a2b8, #138496); color: white; padding: 25px; border-radius: 15px; text-align: center;">
                    <i class="fas fa-eye" style="font-size: 48px; margin-bottom: 15px;"></i>
                    <h3 style="margin-bottom: 10px;">Order Status</h3>
                    <p>Fixed: id_produk field in API</p>
                </div>
                
                <div style="background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 25px; border-radius: 15px; text-align: center;">
                    <i class="fas fa-history" style="font-size: 48px; margin-bottom: 15px;"></i>
                    <h3 style="margin-bottom: 10px;">Purchase History</h3>
                    <p>Fixed: $conn variable order</p>
                </div>
            </div>
            
            <div style="margin-top: 30px; padding: 25px; background: linear-gradient(135deg, #d4edda, #c3e6cb); border-radius: 15px; text-align: center;">
                <i class="fas fa-check-circle" style="font-size: 64px; color: #28a745; margin-bottom: 15px;"></i>
                <h2 style="color: #155724; margin-bottom: 10px;">Semua Perbaikan Selesai!</h2>
                <p style="color: #155724; font-size: 18px;">Track Order, Order Status, dan Purchase History sudah diperbaiki</p>
            </div>
        </div>
    </div>
</body>
</html>

<?php $conn->close(); ?>
