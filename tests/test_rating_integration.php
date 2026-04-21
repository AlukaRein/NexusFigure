<?php
/**
 * Test Rating Integration
 * Test untuk memverifikasi integrasi rating di kelola-pesanan dan product page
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
    <title>Test Rating Integration</title>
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

        .rating-stars {
            display: inline-flex;
            gap: 3px;
        }

        .star {
            color: #ffc107;
            font-size: 16px;
        }

        .star.empty {
            color: #e0e0e0;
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
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-star"></i> Test Rating Integration</h1>
            <p>Verifikasi integrasi rating di Kelola Pesanan & Product Page</p>
        </div>

        <!-- Test 1: Check Ratings Table -->
        <div class="test-section">
            <h2><i class="fas fa-database"></i> Test 1: Cek Tabel Ratings</h2>
            
            <?php
            $tableExists = $conn->query("SHOW TABLES LIKE 'ratings'");
            if ($tableExists && $tableExists->num_rows > 0) {
                echo "<p class='success'><i class='fas fa-check-circle'></i> ✓ Tabel <code>ratings</code> ditemukan</p>";
                
                // Check structure
                $structure = $conn->query("DESCRIBE ratings");
                echo "<table>";
                echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
                while ($row = $structure->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>{$row['Field']}</td>";
                    echo "<td>{$row['Type']}</td>";
                    echo "<td>{$row['Null']}</td>";
                    echo "<td>{$row['Key']}</td>";
                    echo "</tr>";
                }
                echo "</table>";
                
                // Count ratings
                $count = $conn->query("SELECT COUNT(*) as total FROM ratings")->fetch_assoc()['total'];
                echo "<p class='info'><i class='fas fa-info-circle'></i> Total ratings di database: <strong>{$count}</strong></p>";
                
            } else {
                echo "<p class='error'><i class='fas fa-times-circle'></i> ✗ Tabel <code>ratings</code> tidak ditemukan</p>";
            }
            ?>
        </div>

        <!-- Test 2: Check Orders with Ratings -->
        <div class="test-section">
            <h2><i class="fas fa-shopping-cart"></i> Test 2: Pesanan dengan Rating</h2>
            
            <?php
            $ordersWithRatings = $conn->query("
                SELECT 
                    o.id_order,
                    o.order_number,
                    o.order_status,
                    r.rating,
                    r.review,
                    r.created_at as rating_date,
                    p.nama_produk,
                    a.username
                FROM orders o
                INNER JOIN ratings r ON o.id_order = r.id_order
                LEFT JOIN produk p ON r.id_produk = p.id_produk
                LEFT JOIN account a ON o.id_account = a.id_account
                WHERE o.order_status IN ('delivered', 'completed')
                ORDER BY r.created_at DESC
                LIMIT 10
            ");
            
            if ($ordersWithRatings && $ordersWithRatings->num_rows > 0) {
                echo "<p class='success'><i class='fas fa-check-circle'></i> Ditemukan {$ordersWithRatings->num_rows} pesanan dengan rating</p>";
                
                echo "<table>";
                echo "<tr><th>Order</th><th>Customer</th><th>Produk</th><th>Rating</th><th>Review</th><th>Tanggal</th></tr>";
                
                while ($row = $ordersWithRatings->fetch_assoc()) {
                    $stars = '';
                    for ($i = 1; $i <= 5; $i++) {
                        $stars .= $i <= $row['rating'] ? '⭐' : '☆';
                    }
                    
                    echo "<tr>";
                    echo "<td>#{$row['id_order']}<br><small>{$row['order_number']}</small></td>";
                    echo "<td>{$row['username']}</td>";
                    echo "<td>" . htmlspecialchars($row['nama_produk'] ?? 'N/A') . "</td>";
                    echo "<td>{$stars}<br><strong>{$row['rating']}/5</strong></td>";
                    echo "<td>" . (strlen($row['review']) > 50 ? substr(htmlspecialchars($row['review']), 0, 50) . '...' : htmlspecialchars($row['review'])) . "</td>";
                    echo "<td>" . date('d M Y', strtotime($row['rating_date'])) . "</td>";
                    echo "</tr>";
                }
                
                echo "</table>";
            } else {
                echo "<p class='warning'><i class='fas fa-exclamation-triangle'></i> Belum ada pesanan dengan rating</p>";
                echo "<p class='info'><i class='fas fa-info-circle'></i> Untuk test ini, customer perlu memberikan rating pada pesanan yang sudah selesai</p>";
            }
            ?>
        </div>

        <!-- Test 3: Check Products with Ratings -->
        <div class="test-section">
            <h2><i class="fas fa-box"></i> Test 3: Produk dengan Rating</h2>
            
            <?php
            $productsWithRatings = $conn->query("
                SELECT 
                    p.id_produk,
                    p.nama_produk,
                    COUNT(r.id_rating) as total_reviews,
                    AVG(r.rating) as avg_rating,
                    SUM(CASE WHEN r.rating = 5 THEN 1 ELSE 0 END) as five_star,
                    SUM(CASE WHEN r.rating = 4 THEN 1 ELSE 0 END) as four_star,
                    SUM(CASE WHEN r.rating = 3 THEN 1 ELSE 0 END) as three_star,
                    SUM(CASE WHEN r.rating = 2 THEN 1 ELSE 0 END) as two_star,
                    SUM(CASE WHEN r.rating = 1 THEN 1 ELSE 0 END) as one_star
                FROM produk p
                LEFT JOIN ratings r ON p.id_produk = r.id_produk
                GROUP BY p.id_produk
                HAVING total_reviews > 0
                ORDER BY avg_rating DESC, total_reviews DESC
                LIMIT 10
            ");
            
            if ($productsWithRatings && $productsWithRatings->num_rows > 0) {
                echo "<p class='success'><i class='fas fa-check-circle'></i> Ditemukan {$productsWithRatings->num_rows} produk dengan rating</p>";
                
                echo "<table>";
                echo "<tr><th>ID</th><th>Produk</th><th>Avg Rating</th><th>Total Reviews</th><th>Distribusi</th><th>Action</th></tr>";
                
                while ($row = $productsWithRatings->fetch_assoc()) {
                    $avgRating = round($row['avg_rating'], 1);
                    $stars = '';
                    for ($i = 1; $i <= 5; $i++) {
                        $stars .= $i <= round($avgRating) ? '⭐' : '☆';
                    }
                    
                    echo "<tr>";
                    echo "<td>{$row['id_produk']}</td>";
                    echo "<td>" . htmlspecialchars($row['nama_produk']) . "</td>";
                    echo "<td>{$stars}<br><strong>{$avgRating}/5</strong></td>";
                    echo "<td><strong>{$row['total_reviews']}</strong> ulasan</td>";
                    echo "<td style='font-size: 12px;'>";
                    echo "5⭐: {$row['five_star']}<br>";
                    echo "4⭐: {$row['four_star']}<br>";
                    echo "3⭐: {$row['three_star']}<br>";
                    echo "2⭐: {$row['two_star']}<br>";
                    echo "1⭐: {$row['one_star']}";
                    echo "</td>";
                    echo "<td><a href='/NexusFigure/pages/product.php?id={$row['id_produk']}' class='btn btn-success' target='_blank'><i class='fas fa-eye'></i> Lihat</a></td>";
                    echo "</tr>";
                }
                
                echo "</table>";
            } else {
                echo "<p class='warning'><i class='fas fa-exclamation-triangle'></i> Belum ada produk dengan rating</p>";
            }
            ?>
        </div>

        <!-- Test 4: API Endpoint Test -->
        <div class="test-section">
            <h2><i class="fas fa-code"></i> Test 4: API Endpoint</h2>
            
            <?php
            $apiFile = '../API/get_product_ratings.php';
            if (file_exists($apiFile)) {
                echo "<p class='success'><i class='fas fa-check-circle'></i> ✓ File API <code>get_product_ratings.php</code> ditemukan</p>";
                
                // Get a product with ratings to test
                $testProduct = $conn->query("
                    SELECT p.id_produk 
                    FROM produk p
                    INNER JOIN ratings r ON p.id_produk = r.id_produk
                    GROUP BY p.id_produk
                    LIMIT 1
                ");
                
                if ($testProduct && $testProduct->num_rows > 0) {
                    $productId = $testProduct->fetch_assoc()['id_produk'];
                    echo "<p class='info'><i class='fas fa-info-circle'></i> Test dengan Product ID: <strong>{$productId}</strong></p>";
                    echo "<p class='info'><i class='fas fa-link'></i> URL: <code>/NexusFigure/API/get_product_ratings.php?product_id={$productId}</code></p>";
                    echo "<a href='/NexusFigure/API/get_product_ratings.php?product_id={$productId}' class='btn' target='_blank'><i class='fas fa-external-link-alt'></i> Test API</a>";
                } else {
                    echo "<p class='warning'><i class='fas fa-exclamation-triangle'></i> Tidak ada produk dengan rating untuk test API</p>";
                }
            } else {
                echo "<p class='error'><i class='fas fa-times-circle'></i> ✗ File API tidak ditemukan</p>";
            }
            ?>
        </div>

        <!-- Test 5: File Integration Check -->
        <div class="test-section">
            <h2><i class="fas fa-file-code"></i> Test 5: Cek File Integration</h2>
            
            <?php
            $files = [
                'admin/kelola-pesanan.php' => 'Kelola Pesanan (Admin)',
                'pages/product.php' => 'Product Page',
                'API/get_product_ratings.php' => 'API Ratings'
            ];
            
            foreach ($files as $file => $name) {
                if (file_exists('../' . $file)) {
                    echo "<p class='success'><i class='fas fa-check-circle'></i> ✓ <strong>{$name}</strong> - File ditemukan</p>";
                    
                    // Check for rating-related code
                    $content = file_get_contents('../' . $file);
                    if (strpos($content, 'rating') !== false || strpos($content, 'review') !== false) {
                        echo "<p class='info' style='margin-left: 30px;'><i class='fas fa-code'></i> Kode rating ditemukan di file</p>";
                    }
                } else {
                    echo "<p class='error'><i class='fas fa-times-circle'></i> ✗ <strong>{$name}</strong> - File tidak ditemukan</p>";
                }
            }
            ?>
        </div>

        <!-- Test Summary & Links -->
        <div class="test-section">
            <h2><i class="fas fa-link"></i> Quick Links</h2>
            
            <div class="links">
                <a href="/NexusFigure/admin/kelola-pesanan.php" class="btn" target="_blank">
                    <i class="fas fa-shopping-cart"></i> Kelola Pesanan
                </a>
                <a href="/NexusFigure/admin/reviews.php" class="btn" target="_blank">
                    <i class="fas fa-star"></i> Reviews Admin
                </a>
                <a href="/NexusFigure/pages/marketplace.php" class="btn" target="_blank">
                    <i class="fas fa-store"></i> Marketplace
                </a>
                <a href="/NexusFigure/pages/purchase-history.php" class="btn" target="_blank">
                    <i class="fas fa-history"></i> Purchase History
                </a>
            </div>
            
            <div style="margin-top: 30px; padding: 20px; background: #f8f9fa; border-radius: 10px;">
                <h3 style="color: #2c3e50; margin-bottom: 15px;"><i class="fas fa-clipboard-check"></i> Cara Test Manual:</h3>
                <ol style="color: #495057; line-height: 2;">
                    <li>Login sebagai <strong>customer</strong></li>
                    <li>Beli produk dan selesaikan transaksi</li>
                    <li>Buka <strong>Purchase History</strong> dan berikan rating</li>
                    <li>Login sebagai <strong>admin</strong></li>
                    <li>Buka <strong>Kelola Pesanan</strong> - rating akan tampil di order card</li>
                    <li>Buka <strong>Product Page</strong> - rating akan tampil di section Rating & Ulasan</li>
                </ol>
            </div>
        </div>
    </div>
</body>
</html>

<?php $conn->close(); ?>
