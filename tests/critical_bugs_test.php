<?php
/**
 * CRITICAL BUGS TEST
 * Testing the 5 critical functional bugs from the report
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../db.php';
$conn = get_db_connection();

$results = [
    'critical' => [],
    'high' => [],
    'medium' => []
];

echo "<!DOCTYPE html>
<html lang='id'>
<head>
    <meta charset='UTF-8'>
    <title>Critical Bugs Test</title>
    <style>
        body { font-family: 'Segoe UI', Arial; padding: 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .container { max-width: 1400px; margin: 0 auto; background: white; padding: 40px; border-radius: 15px; box-shadow: 0 10px 40px rgba(0,0,0,0.2); }
        .bug-test { margin: 25px 0; padding: 25px; border-radius: 10px; border-left: 6px solid #ccc; }
        .critical { border-left-color: #dc3545; background: #fff5f5; }
        .high { border-left-color: #fd7e14; background: #fff8f0; }
        .medium { border-left-color: #ffc107; background: #fffbf0; }
        .pass { background: #d4edda !important; border-left-color: #28a745 !important; }
        .fail { background: #f8d7da !important; border-left-color: #dc3545 !important; }
        h1 { color: #2c3e50; font-size: 2.5em; margin-bottom: 10px; }
        h2 { color: #34495e; margin-top: 40px; border-bottom: 3px solid #667eea; padding-bottom: 10px; }
        .badge { display: inline-block; padding: 5px 15px; border-radius: 20px; font-size: 0.85em; font-weight: bold; margin-left: 10px; }
        .badge-critical { background: #dc3545; color: white; }
        .badge-high { background: #fd7e14; color: white; }
        .badge-medium { background: #ffc107; color: #333; }
        .badge-pass { background: #28a745; color: white; }
        .badge-fail { background: #dc3545; color: white; }
        .code { background: #f8f9fa; padding: 15px; border-radius: 5px; font-family: 'Courier New', monospace; margin: 10px 0; overflow-x: auto; }
        .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin: 30px 0; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 25px; border-radius: 10px; text-align: center; }
        .stat-number { font-size: 3em; font-weight: bold; margin: 10px 0; }
    </style>
</head>
<body>
<div class='container'>
<h1>🔍 Critical Bugs Test - Nexus Figura</h1>
<p style='color: #666; font-size: 1.1em;'>Testing Date: " . date('d F Y H:i:s') . "</p>
<hr style='border: none; border-top: 2px solid #eee; margin: 30px 0;'>";

// ============================================
// CRITICAL BUG #1: Order Status Inconsistency
// ============================================
echo "<h2>🔴 Critical Bug #1: Order Status Inconsistency <span class='badge badge-critical'>CRITICAL</span></h2>";

$inconsistentOrders = $conn->query("
    SELECT id_order, order_number, order_status, payment_status, created_at
    FROM orders 
    WHERE (order_status = 'completed' AND payment_status != 'paid')
       OR (order_status = 'delivered' AND payment_status != 'paid')
       OR (payment_status = 'paid' AND order_status = 'pending')
    LIMIT 10
");

if ($inconsistentOrders && $inconsistentOrders->num_rows > 0) {
    echo "<div class='bug-test fail'>";
    echo "<h3>❌ FAILED - Found " . $inconsistentOrders->num_rows . " inconsistent orders</h3>";
    echo "<p><strong>Impact:</strong> Customer confusion, wrong order display in purchase history</p>";
    echo "<div class='code'>";
    while ($order = $inconsistentOrders->fetch_assoc()) {
        echo "Order #{$order['order_number']}<br>";
        echo "  - Order Status: {$order['order_status']}<br>";
        echo "  - Payment Status: {$order['payment_status']}<br>";
        echo "  - Created: {$order['created_at']}<br><br>";
    }
    echo "</div>";
    echo "<p><strong>Fix Required:</strong> Synchronize order_status and payment_status in admin/kelola-pesanan.php</p>";
    $results['critical'][] = ['name' => 'Order Status Inconsistency', 'status' => 'FAIL'];
    echo "</div>";
} else {
    echo "<div class='bug-test pass'>";
    echo "<h3>✅ PASSED - All orders have consistent status</h3>";
    echo "<p>Order status and payment status are properly synchronized.</p>";
    $results['critical'][] = ['name' => 'Order Status Inconsistency', 'status' => 'PASS'];
    echo "</div>";
}

// ============================================
// CRITICAL BUG #2: Stock Management
// ============================================
echo "<h2>🔴 Critical Bug #2: Stock Race Condition <span class='badge badge-critical'>CRITICAL</span></h2>";

// Check for negative stock
$negativeStock = $conn->query("
    SELECT id_produk, nama_produk, stok, harga
    FROM produk 
    WHERE stok < 0
");

// Check for products with very low stock that might have race condition
$lowStock = $conn->query("
    SELECT id_produk, nama_produk, stok
    FROM produk 
    WHERE stok BETWEEN 0 AND 2
    LIMIT 5
");

$hasIssue = false;
if ($negativeStock && $negativeStock->num_rows > 0) {
    $hasIssue = true;
    echo "<div class='bug-test fail'>";
    echo "<h3>❌ FAILED - Found products with negative stock</h3>";
    echo "<p><strong>Impact:</strong> Overselling, inventory discrepancy</p>";
    echo "<div class='code'>";
    while ($product = $negativeStock->fetch_assoc()) {
        echo "Product #{$product['id_produk']}: {$product['nama_produk']}<br>";
        echo "  - Stock: {$product['stok']} (NEGATIVE!)<br>";
        echo "  - Price: Rp " . number_format($product['harga'], 0, ',', '.') . "<br><br>";
    }
    echo "</div>";
    $results['critical'][] = ['name' => 'Stock Race Condition', 'status' => 'FAIL'];
} else {
    echo "<div class='bug-test pass'>";
    echo "<h3>✅ PASSED - No negative stock found</h3>";
    $results['critical'][] = ['name' => 'Stock Race Condition', 'status' => 'PASS'];
}

if ($lowStock && $lowStock->num_rows > 0) {
    echo "<p><strong>Warning:</strong> Found " . $lowStock->num_rows . " products with very low stock (0-2 units)</p>";
    echo "<div class='code'>";
    while ($product = $lowStock->fetch_assoc()) {
        echo "Product: {$product['nama_produk']} - Stock: {$product['stok']}<br>";
    }
    echo "</div>";
    echo "<p><strong>Recommendation:</strong> Implement stock locking with transactions in API/create_order.php</p>";
}

if (!$hasIssue) {
    echo "</div>";
}

// ============================================
// CRITICAL BUG #3: Cart Persistence
// ============================================
echo "<h2>🔴 Critical Bug #3: Cart Persistence <span class='badge badge-critical'>CRITICAL</span></h2>";

// Check if cart table has proper structure
$cartStructure = $conn->query("DESCRIBE cart");
$hasTimestamp = false;
$hasUserId = false;

if ($cartStructure) {
    while ($field = $cartStructure->fetch_assoc()) {
        if ($field['Field'] === 'created_at' || $field['Field'] === 'updated_at' || $field['Field'] === 'added_at') {
            $hasTimestamp = true;
        }
        if ($field['Field'] === 'id_account' || $field['Field'] === 'user_id') {
            $hasUserId = true;
        }
    }
}

// Check for abandoned carts (carts older than 7 days)
$abandonedCarts = $conn->query("
    SELECT COUNT(DISTINCT id_account) as count
    FROM cart
    WHERE added_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
");

if ($hasUserId && $hasTimestamp) {
    echo "<div class='bug-test pass'>";
    echo "<h3>✅ PASSED - Cart table has proper structure</h3>";
    echo "<p>Cart persistence is implemented with user tracking and timestamps.</p>";
    
    if ($abandonedCarts) {
        $count = $abandonedCarts->fetch_assoc()['count'];
        if ($count > 0) {
            echo "<p><strong>Info:</strong> Found $count abandoned carts (older than 7 days)</p>";
        }
    }
    
    $results['critical'][] = ['name' => 'Cart Persistence', 'status' => 'PASS'];
    echo "</div>";
} else {
    echo "<div class='bug-test fail'>";
    echo "<h3>❌ FAILED - Cart table missing required fields</h3>";
    echo "<p><strong>Impact:</strong> Cart data lost on session expiry</p>";
    echo "<p><strong>Missing:</strong> ";
    if (!$hasUserId) echo "user_id/id_account ";
    if (!$hasTimestamp) echo "timestamps ";
    echo "</p>";
    $results['critical'][] = ['name' => 'Cart Persistence', 'status' => 'FAIL'];
    echo "</div>";
}

// ============================================
// CRITICAL BUG #4: Payment Expiry
// ============================================
echo "<h2>🔴 Critical Bug #4: Payment Expiry Not Handled <span class='badge badge-critical'>CRITICAL</span></h2>";

// Check for orders pending for more than 24 hours
$expiredOrders = $conn->query("
    SELECT id_order, order_number, payment_status, order_status, created_at,
           TIMESTAMPDIFF(HOUR, created_at, NOW()) as hours_pending
    FROM orders 
    WHERE payment_status = 'pending' 
      AND order_status = 'pending'
      AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)
    LIMIT 10
");

if ($expiredOrders && $expiredOrders->num_rows > 0) {
    echo "<div class='bug-test fail'>";
    echo "<h3>❌ FAILED - Found " . $expiredOrders->num_rows . " expired pending orders</h3>";
    echo "<p><strong>Impact:</strong> Cluttered order list, stock not returned</p>";
    echo "<div class='code'>";
    while ($order = $expiredOrders->fetch_assoc()) {
        echo "Order #{$order['order_number']}<br>";
        echo "  - Status: {$order['payment_status']} / {$order['order_status']}<br>";
        echo "  - Pending for: {$order['hours_pending']} hours<br>";
        echo "  - Created: {$order['created_at']}<br><br>";
    }
    echo "</div>";
    echo "<p><strong>Fix Required:</strong> Auto-cancel expired orders and return stock</p>";
    $results['critical'][] = ['name' => 'Payment Expiry', 'status' => 'FAIL'];
    echo "</div>";
} else {
    echo "<div class='bug-test pass'>";
    echo "<h3>✅ PASSED - No expired pending orders</h3>";
    echo "<p>All pending orders are within 24-hour payment window.</p>";
    $results['critical'][] = ['name' => 'Payment Expiry', 'status' => 'PASS'];
    echo "</div>";
}

// ============================================
// CRITICAL BUG #5: Rating Duplicates
// ============================================
echo "<h2>🔴 Critical Bug #5: Rating Duplicate Prevention <span class='badge badge-critical'>CRITICAL</span></h2>";

$duplicateRatings = $conn->query("
    SELECT id_order, id_produk, id_account, COUNT(*) as duplicate_count
    FROM ratings 
    GROUP BY id_order, id_produk, id_account 
    HAVING duplicate_count > 1
");

if ($duplicateRatings && $duplicateRatings->num_rows > 0) {
    echo "<div class='bug-test fail'>";
    echo "<h3>❌ FAILED - Found duplicate ratings</h3>";
    echo "<p><strong>Impact:</strong> Skewed product ratings, data integrity issues</p>";
    echo "<div class='code'>";
    while ($rating = $duplicateRatings->fetch_assoc()) {
        echo "Order #{$rating['id_order']}, Product #{$rating['id_produk']}<br>";
        echo "  - Duplicate count: {$rating['duplicate_count']}<br><br>";
    }
    echo "</div>";
    echo "<p><strong>Fix Required:</strong> Add unique constraint and check before insert in API/add_rating.php</p>";
    $results['critical'][] = ['name' => 'Rating Duplicates', 'status' => 'FAIL'];
    echo "</div>";
} else {
    echo "<div class='bug-test pass'>";
    echo "<h3>✅ PASSED - No duplicate ratings found</h3>";
    echo "<p>Rating system properly prevents duplicates.</p>";
    $results['critical'][] = ['name' => 'Rating Duplicates', 'status' => 'PASS'];
    echo "</div>";
}

// ============================================
// HIGH PRIORITY BUGS
// ============================================
echo "<h2>🟠 High Priority Bugs <span class='badge badge-high'>HIGH</span></h2>";

// Bug #6: Product Search
echo "<h3>Bug #6: Product Search Functionality</h3>";
$searchTest = $conn->query("
    SELECT COUNT(*) as count 
    FROM produk 
    WHERE LOWER(nama_produk) LIKE '%figure%' 
       OR LOWER(deskripsi) LIKE '%figure%'
");
$searchCount = $searchTest->fetch_assoc()['count'];

echo "<div class='bug-test " . ($searchCount > 0 ? "pass" : "medium") . "'>";
echo "<p>Search test: Found $searchCount products matching 'figure'</p>";
echo "<p><strong>Status:</strong> " . ($searchCount > 0 ? "Search working" : "Needs verification") . "</p>";
$results['high'][] = ['name' => 'Product Search', 'status' => $searchCount > 0 ? 'PASS' : 'WARN'];
echo "</div>";

// Bug #7: Category Filter
echo "<h3>Bug #7: Category Filter</h3>";
$uncategorized = $conn->query("
    SELECT COUNT(*) as count 
    FROM produk 
    WHERE id_kategori IS NULL OR id_kategori = 0
");
$uncatCount = $uncategorized->fetch_assoc()['count'];

echo "<div class='bug-test " . ($uncatCount == 0 ? "pass" : "fail") . "'>";
echo "<p>Uncategorized products: $uncatCount</p>";
echo "<p><strong>Status:</strong> " . ($uncatCount == 0 ? "All products categorized" : "Fix required") . "</p>";
$results['high'][] = ['name' => 'Category Filter', 'status' => $uncatCount == 0 ? 'PASS' : 'FAIL'];
echo "</div>";

// ============================================
// SUMMARY STATISTICS
// ============================================
echo "<h2>📊 Test Summary</h2>";

$criticalPass = count(array_filter($results['critical'], fn($r) => $r['status'] === 'PASS'));
$criticalFail = count(array_filter($results['critical'], fn($r) => $r['status'] === 'FAIL'));
$highPass = count(array_filter($results['high'], fn($r) => $r['status'] === 'PASS'));
$highFail = count(array_filter($results['high'], fn($r) => $r['status'] === 'FAIL'));

$totalTests = count($results['critical']) + count($results['high']);
$totalPass = $criticalPass + $highPass;
$passRate = $totalTests > 0 ? round(($totalPass / $totalTests) * 100, 2) : 0;

echo "<div class='stats'>";
echo "<div class='stat-card'>";
echo "<div>Critical Tests</div>";
echo "<div class='stat-number'>$criticalPass/" . count($results['critical']) . "</div>";
echo "<div>Passed</div>";
echo "</div>";

echo "<div class='stat-card'>";
echo "<div>High Priority</div>";
echo "<div class='stat-number'>$highPass/" . count($results['high']) . "</div>";
echo "<div>Passed</div>";
echo "</div>";

echo "<div class='stat-card'>";
echo "<div>Total Pass Rate</div>";
echo "<div class='stat-number'>$passRate%</div>";
echo "<div>Overall</div>";
echo "</div>";

echo "<div class='stat-card'>";
echo "<div>Issues Found</div>";
echo "<div class='stat-number'>" . ($criticalFail + $highFail) . "</div>";
echo "<div>Need Fixing</div>";
echo "</div>";
echo "</div>";

// Final Recommendations
if ($criticalFail > 0 || $highFail > 0) {
    echo "<div style='background: #fff3cd; padding: 25px; border-radius: 10px; margin: 30px 0; border-left: 6px solid #ffc107;'>";
    echo "<h3>🎯 Next Steps</h3>";
    echo "<ol style='line-height: 2;'>";
    
    if ($criticalFail > 0) {
        echo "<li><strong>Fix Critical Issues First:</strong> $criticalFail critical bugs need immediate attention</li>";
    }
    if ($highFail > 0) {
        echo "<li><strong>Address High Priority:</strong> $highFail high priority issues affecting user experience</li>";
    }
    
    echo "<li><strong>Run Tests Again:</strong> After fixes, re-run this test suite</li>";
    echo "<li><strong>Monitor Production:</strong> Set up logging for these issues</li>";
    echo "</ol>";
    echo "</div>";
} else {
    echo "<div style='background: #d4edda; padding: 25px; border-radius: 10px; margin: 30px 0; border-left: 6px solid #28a745;'>";
    echo "<h3>🎉 Excellent! All Critical Tests Passed</h3>";
    echo "<p>Your application is in good shape. Continue with medium and low priority improvements.</p>";
    echo "</div>";
}

echo "</div></body></html>";

$conn->close();
?>
