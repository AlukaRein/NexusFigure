<?php
/**
 * FUNCTIONAL TEST SUITE
 * Testing fokus pada functionality, bukan security
 * Untuk localhost development only
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../db.php';
$conn = get_db_connection();

$testResults = [
    'passed' => [],
    'failed' => [],
    'warnings' => []
];

echo "<!DOCTYPE html>
<html lang='id'>
<head>
    <meta charset='UTF-8'>
    <title>Functional Test Results</title>
    <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'>
    <style>
        body { font-family: Arial; padding: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; }
        .test-section { margin: 20px 0; padding: 20px; border-radius: 8px; }
        .pass { background: #d4edda; border-left: 5px solid #28a745; }
        .fail { background: #f8d7da; border-left: 5px solid #dc3545; }
        .warn { background: #fff3cd; border-left: 5px solid #ffc107; }
        h1 { color: #2c3e50; }
        h2 { color: #34495e; margin-top: 30px; }
    </style>
</head>
<body>
<div class='container'>
<h1><i class='fas fa-vial'></i> Functional Test Suite - Nexus Figura</h1>
<p>Testing Date: " . date('d F Y H:i:s') . "</p>
<hr>";

// TEST 1: Database Connection & Tables
echo "<h2>Test 1: Database Structure</h2>";

$requiredTables = ['account', 'produk', 'kategori', 'orders', 'order_items', 'cart', 'wishlist', 'ratings'];
foreach ($requiredTables as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result && $result->num_rows > 0) {
        echo "<div class='test-section pass'><i class='fas fa-check'></i> Table '$table' exists</div>";
        $testResults['passed'][] = "Table $table exists";
    } else {
        echo "<div class='test-section fail'><i class='fas fa-times'></i> Table '$table' MISSING</div>";
        $testResults['failed'][] = "Table $table missing";
    }
}

// TEST 2: Order Status Consistency
echo "<h2>Test 2: Order Status Consistency</h2>";

$inconsistentOrders = $conn->query("
    SELECT id_order, order_number, order_status, payment_status 
    FROM orders 
    WHERE (order_status = 'completed' AND payment_status != 'paid')
       OR (order_status = 'delivered' AND payment_status != 'paid')
       OR (payment_status = 'paid' AND order_status = 'pending')
");

if ($inconsistentOrders && $inconsistentOrders->num_rows > 0) {
    echo "<div class='test-section fail'>";
    echo "<i class='fas fa-times'></i> Found " . $inconsistentOrders->num_rows . " orders with inconsistent status<br>";
    while ($order = $inconsistentOrders->fetch_assoc()) {
        echo "Order #{$order['order_number']}: status={$order['order_status']}, payment={$order['payment_status']}<br>";
    }
    echo "</div>";
    $testResults['failed'][] = "Inconsistent order status found";
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> All orders have consistent status</div>";
    $testResults['passed'][] = "Order status consistent";
}

// TEST 3: Stock Integrity
echo "<h2>Test 3: Stock Integrity</h2>";

$negativeStock = $conn->query("SELECT id_produk, nama_produk, stok FROM produk WHERE stok < 0");
if ($negativeStock && $negativeStock->num_rows > 0) {
    echo "<div class='test-section fail'>";
    echo "<i class='fas fa-times'></i> Found products with negative stock:<br>";
    while ($product = $negativeStock->fetch_assoc()) {
        echo "Product #{$product['id_produk']} '{$product['nama_produk']}': stock = {$product['stok']}<br>";
    }
    echo "</div>";
    $testResults['failed'][] = "Negative stock found";
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> All products have valid stock</div>";
    $testResults['passed'][] = "Stock integrity OK";
}

// TEST 4: Orphaned Records
echo "<h2>Test 4: Data Integrity</h2>";

// Check order_items without orders
$orphanedItems = $conn->query("
    SELECT COUNT(*) as count 
    FROM order_items oi 
    LEFT JOIN orders o ON oi.id_order = o.id_order 
    WHERE o.id_order IS NULL
");
$orphanCount = $orphanedItems->fetch_assoc()['count'];

if ($orphanCount > 0) {
    echo "<div class='test-section warn'><i class='fas fa-exclamation-triangle'></i> Found $orphanCount orphaned order items</div>";
    $testResults['warnings'][] = "Orphaned order items: $orphanCount";
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> No orphaned order items</div>";
    $testResults['passed'][] = "No orphaned records";
}

// TEST 5: Product Categories
echo "<h2>Test 5: Product Categories</h2>";

$productsWithoutCategory = $conn->query("
    SELECT COUNT(*) as count 
    FROM produk 
    WHERE id_kategori IS NULL OR id_kategori = 0
");
$noCategory = $productsWithoutCategory->fetch_assoc()['count'];

if ($noCategory > 0) {
    echo "<div class='test-section warn'><i class='fas fa-exclamation-triangle'></i> Found $noCategory products without category</div>";
    $testResults['warnings'][] = "Products without category: $noCategory";
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> All products have categories</div>";
    $testResults['passed'][] = "All products categorized";
}

// TEST 6: Rating Duplicates
echo "<h2>Test 6: Rating Duplicates</h2>";

$duplicateRatings = $conn->query("
    SELECT id_order, id_produk, id_account, COUNT(*) as count 
    FROM ratings 
    GROUP BY id_order, id_produk, id_account 
    HAVING count > 1
");

if ($duplicateRatings && $duplicateRatings->num_rows > 0) {
    echo "<div class='test-section fail'><i class='fas fa-times'></i> Found duplicate ratings</div>";
    $testResults['failed'][] = "Duplicate ratings found";
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> No duplicate ratings</div>";
    $testResults['passed'][] = "No duplicate ratings";
}

// TEST 7: Image Paths
echo "<h2>Test 7: Image Path Consistency</h2>";

$products = $conn->query("SELECT id_produk, nama_produk, gambar FROM produk LIMIT 10");
$brokenImages = 0;

while ($product = $products->fetch_assoc()) {
    if (!empty($product['gambar'])) {
        $imagePath = __DIR__ . '/../' . ltrim($product['gambar'], '/');
        if (!file_exists($imagePath) && !filter_var($product['gambar'], FILTER_VALIDATE_URL)) {
            $brokenImages++;
        }
    }
}

if ($brokenImages > 0) {
    echo "<div class='test-section warn'><i class='fas fa-exclamation-triangle'></i> Found $brokenImages products with broken image paths</div>";
    $testResults['warnings'][] = "Broken images: $brokenImages";
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> Image paths are valid</div>";
    $testResults['passed'][] = "Image paths OK";
}

// TEST 8: Required Files
echo "<h2>Test 8: Required Files</h2>";

$requiredFiles = [
    'pages/marketplace.php',
    'pages/product.php',
    'pages/cart.php',
    'pages/checkout.php',
    'pages/purchase-history.php',
    'pages/track-order.php',
    'pages/order-status.php',
    'admin/dashboard.php',
    'admin/kelola-pesanan.php',
    'admin/kelola-product.php',
    'API/create_order.php',
    'API/add_to_cart.php',
    'API/add_rating.php'
];

$missingFiles = [];
foreach ($requiredFiles as $file) {
    $filePath = __DIR__ . '/../' . $file;
    if (!file_exists($filePath)) {
        $missingFiles[] = $file;
    }
}

if (count($missingFiles) > 0) {
    echo "<div class='test-section fail'><i class='fas fa-times'></i> Missing files: " . implode(', ', $missingFiles) . "</div>";
    $testResults['failed'][] = "Missing files: " . count($missingFiles);
} else {
    echo "<div class='test-section pass'><i class='fas fa-check'></i> All required files exist</div>";
    $testResults['passed'][] = "All files present";
}

// SUMMARY
echo "<h2>Test Summary</h2>";
echo "<div style='display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin: 20px 0;'>";
echo "<div style='background: #d4edda; padding: 20px; border-radius: 8px; text-align: center;'>";
echo "<h3 style='color: #28a745;'>" . count($testResults['passed']) . "</h3>";
echo "<p>Tests Passed</p>";
echo "</div>";
echo "<div style='background: #f8d7da; padding: 20px; border-radius: 8px; text-align: center;'>";
echo "<h3 style='color: #dc3545;'>" . count($testResults['failed']) . "</h3>";
echo "<p>Tests Failed</p>";
echo "</div>";
echo "<div style='background: #fff3cd; padding: 20px; border-radius: 8px; text-align: center;'>";
echo "<h3 style='color: #ffc107;'>" . count($testResults['warnings']) . "</h3>";
echo "<p>Warnings</p>";
echo "</div>";
echo "</div>";

$totalTests = count($testResults['passed']) + count($testResults['failed']) + count($testResults['warnings']);
$passRate = $totalTests > 0 ? round((count($testResults['passed']) / $totalTests) * 100, 2) : 0;

echo "<div style='background: #e3f2fd; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
echo "<h3>Pass Rate: $passRate%</h3>";
echo "<div style='background: #e0e0e0; height: 30px; border-radius: 15px; overflow: hidden;'>";
echo "<div style='background: linear-gradient(90deg, #28a745, #20c997); width: $passRate%; height: 100%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;'>$passRate%</div>";
echo "</div>";
echo "</div>";

// Recommendations
if (count($testResults['failed']) > 0 || count($testResults['warnings']) > 0) {
    echo "<h2>Recommendations</h2>";
    echo "<div style='background: #fff3cd; padding: 20px; border-radius: 8px;'>";
    echo "<ul style='line-height: 2;'>";
    
    if (count($testResults['failed']) > 0) {
        echo "<li><strong>Fix Failed Tests:</strong> " . implode(', ', $testResults['failed']) . "</li>";
    }
    
    if (count($testResults['warnings']) > 0) {
        echo "<li><strong>Address Warnings:</strong> " . implode(', ', $testResults['warnings']) . "</li>";
    }
    
    echo "</ul>";
    echo "</div>";
}

echo "</div></body></html>";

$conn->close();
?>
