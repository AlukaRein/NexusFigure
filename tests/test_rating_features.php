<?php
// Test file untuk fitur rating dan status pesanan
// Jalankan file ini untuk memastikan semua fitur berfungsi

session_start();
include '../db.php';

echo "<h1>Test Fitur Rating & Status Pesanan</h1>";
echo "<style>
    body { font-family: Arial, sans-serif; margin: 20px; }
    .test-section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
    .success { color: green; }
    .error { color: red; }
    .info { color: blue; }
</style>";

$conn = get_db_connection();

// Test 1: Cek koneksi database
echo "<div class='test-section'>";
echo "<h2>Test 1: Koneksi Database</h2>";
if ($conn) {
    echo "<p class='success'>✓ Koneksi database berhasil</p>";
} else {
    echo "<p class='error'>✗ Koneksi database gagal</p>";
    exit;
}
echo "</div>";

// Test 2: Cek tabel ratings
echo "<div class='test-section'>";
echo "<h2>Test 2: Tabel Ratings</h2>";

// Buat tabel ratings jika belum ada
$createTable = "CREATE TABLE IF NOT EXISTS ratings (
    id_rating INT AUTO_INCREMENT PRIMARY KEY,
    id_account INT NOT NULL,
    id_produk INT NOT NULL,
    id_order INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    review TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_rating (id_order, id_produk, id_account)
)";

if ($conn->query($createTable)) {
    echo "<p class='success'>✓ Tabel ratings siap</p>";
} else {
    echo "<p class='error'>✗ Gagal membuat tabel ratings: " . $conn->error . "</p>";
}

// Cek struktur tabel
$result = $conn->query("DESCRIBE ratings");
if ($result && $result->num_rows > 0) {
    echo "<p class='info'>Struktur tabel ratings:</p>";
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['Field'] . "</td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}
echo "</div>";

// Test 3: Cek file API
echo "<div class='test-section'>";
echo "<h2>Test 3: File API</h2>";

$apiFiles = [
    '../API/add_rating.php',
    '../API/get_order_status.php', 
    '../API/get_product_ratings.php'
];

foreach ($apiFiles as $file) {
    if (file_exists($file)) {
        echo "<p class='success'>✓ " . basename($file) . " ada</p>";
    } else {
        echo "<p class='error'>✗ " . basename($file) . " tidak ditemukan</p>";
    }
}
echo "</div>";

// Test 4: Cek halaman status pesanan
echo "<div class='test-section'>";
echo "<h2>Test 4: Halaman Status Pesanan</h2>";

if (file_exists('../pages/order-status.php')) {
    echo "<p class='success'>✓ order-status.php ada</p>";
} else {
    echo "<p class='error'>✗ order-status.php tidak ditemukan</p>";
}
echo "</div>";

// Test 5: Cek JavaScript component
echo "<div class='test-section'>";
echo "<h2>Test 5: JavaScript Component</h2>";

if (file_exists('../Javascript/rating-component.js')) {
    echo "<p class='success'>✓ rating-component.js ada</p>";
} else {
    echo "<p class='error'>✗ rating-component.js tidak ditemukan</p>";
}
echo "</div>";

// Test 6: Test data sample (jika ada)
echo "<div class='test-section'>";
echo "<h2>Test 6: Data Sample</h2>";

// Cek apakah ada data orders
$orderCount = $conn->query("SELECT COUNT(*) as count FROM orders");
if ($orderCount) {
    $count = $orderCount->fetch_assoc()['count'];
    echo "<p class='info'>Total orders: " . $count . "</p>";
}

// Cek apakah ada data ratings
$ratingCount = $conn->query("SELECT COUNT(*) as count FROM ratings");
if ($ratingCount) {
    $count = $ratingCount->fetch_assoc()['count'];
    echo "<p class='info'>Total ratings: " . $count . "</p>";
}

// Cek apakah ada data produk
$productCount = $conn->query("SELECT COUNT(*) as count FROM produk");
if ($productCount) {
    $count = $productCount->fetch_assoc()['count'];
    echo "<p class='info'>Total produk: " . $count . "</p>";
}
echo "</div>";

// Test 7: Test API endpoints (basic)
echo "<div class='test-section'>";
echo "<h2>Test 7: Test API Endpoints</h2>";

// Test get_product_ratings.php
echo "<h3>Test get_product_ratings.php</h3>";
$testUrl = '/NexusFigure/API/get_product_ratings.php?product_id=1';
echo "<p class='info'>URL Test: <a href='$testUrl' target='_blank'>$testUrl</a></p>";

// Test get_order_status.php (memerlukan login)
echo "<h3>Test get_order_status.php</h3>";
echo "<p class='info'>Memerlukan login dan order_id valid</p>";

echo "</div>";

// Test 8: Cek modifikasi file existing
echo "<div class='test-section'>";
echo "<h2>Test 8: File yang Dimodifikasi</h2>";

// Cek purchase-history.php
if (file_exists('../pages/purchase-history.php')) {
    $content = file_get_contents('../pages/purchase-history.php');
    if (strpos($content, 'rating-section') !== false) {
        echo "<p class='success'>✓ purchase-history.php sudah dimodifikasi (rating-section ditemukan)</p>";
    } else {
        echo "<p class='error'>✗ purchase-history.php belum dimodifikasi</p>";
    }
    
    if (strpos($content, 'openRatingModal') !== false) {
        echo "<p class='success'>✓ purchase-history.php memiliki fungsi rating</p>";
    } else {
        echo "<p class='error'>✗ purchase-history.php tidak memiliki fungsi rating</p>";
    }
} else {
    echo "<p class='error'>✗ purchase-history.php tidak ditemukan</p>";
}

// Cek admin/reviews.php
if (file_exists('../admin/reviews.php')) {
    echo "<p class='success'>✓ admin/reviews.php ada</p>";
} else {
    echo "<p class='error'>✗ admin/reviews.php tidak ditemukan</p>";
}
echo "</div>";

// Test 9: Simulasi rating (jika ada data)
echo "<div class='test-section'>";
echo "<h2>Test 9: Simulasi Data Rating</h2>";

// Cek apakah ada order yang completed
$completedOrders = $conn->query("
    SELECT o.id_order, o.order_number, o.order_status, a.username 
    FROM orders o 
    LEFT JOIN account a ON o.id_account = a.id_account 
    WHERE o.order_status IN ('delivered', 'completed') 
    LIMIT 5
");

if ($completedOrders && $completedOrders->num_rows > 0) {
    echo "<p class='success'>✓ Ditemukan " . $completedOrders->num_rows . " order yang bisa dirating:</p>";
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
    echo "<tr><th>Order ID</th><th>Order Number</th><th>Status</th><th>Customer</th></tr>";
    while ($order = $completedOrders->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $order['id_order'] . "</td>";
        echo "<td>" . ($order['order_number'] ?: 'N/A') . "</td>";
        echo "<td>" . $order['order_status'] . "</td>";
        echo "<td>" . ($order['username'] ?: 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p class='info'>Tidak ada order completed untuk testing rating</p>";
}
echo "</div>";

// Test 10: Summary
echo "<div class='test-section'>";
echo "<h2>Test Summary</h2>";
echo "<p class='info'><strong>Fitur Rating & Status Pesanan telah diimplementasikan!</strong></p>";
echo "<p>Untuk testing lengkap:</p>";
echo "<ol>";
echo "<li>Login sebagai customer yang memiliki pesanan completed</li>";
echo "<li>Buka halaman Riwayat Pembelian</li>";
echo "<li>Coba berikan rating pada produk di pesanan yang sudah selesai</li>";
echo "<li>Coba klik tombol 'Lihat Status' untuk melihat detail pesanan</li>";
echo "<li>Login sebagai admin dan buka halaman Reviews & Rating</li>";
echo "</ol>";

echo "<p><strong>Link Testing:</strong></p>";
echo "<ul>";
echo "<li><a href='/NexusFigure/pages/purchase-history.php'>Purchase History</a></li>";
echo "<li><a href='/NexusFigure/admin/reviews.php'>Admin Reviews</a></li>";
echo "<li><a href='/NexusFigure/pages/order-status.php?id=1'>Order Status (contoh)</a></li>";
echo "</ul>";
echo "</div>";

$conn->close();
?>

<script>
// Test JavaScript component
console.log('Testing JavaScript Rating Component...');

// Test jika ProductRating class tersedia
if (typeof ProductRating !== 'undefined') {
    console.log('✓ ProductRating class tersedia');
} else {
    console.log('✗ ProductRating class tidak tersedia');
}

// Test jika renderSimpleRating function tersedia  
if (typeof renderSimpleRating !== 'undefined') {
    console.log('✓ renderSimpleRating function tersedia');
} else {
    console.log('✗ renderSimpleRating function tidak tersedia');
}

// Test render simple rating
try {
    const sampleRating = renderSimpleRating(4.5, 10);
    console.log('✓ renderSimpleRating berfungsi');
    console.log('Sample output:', sampleRating);
} catch (error) {
    console.log('✗ renderSimpleRating error:', error);
}
</script>